
<?php
/**
 * PROSES PENGINGAT PEMBAYARAN INTERNAL
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/rfm_helper.php';

require_permission('rfm', 'manage');

// ========================================
// 1. HANYA MENERIMA PERMINTAAN POST
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header(
        'Location: ' . base_url('modules/rfm/index.php')
    );

    exit;
}

$csrf_token = $_POST['csrf_token'] ?? '';
if (
    empty($_SESSION['csrf_rfm']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_rfm'], $csrf_token)
) {
    set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
    header('Location: ' . base_url('modules/rfm/index.php'));
    exit;
}

// ========================================
// 2. MENGAMBIL DATA DARI FORM
// ========================================

$id_siswa = filter_input(
    INPUT_POST,
    'id_siswa',
    FILTER_VALIDATE_INT
);

$periode = trim(
    $_POST['periode'] ?? 'Semua Waktu'
);

// ========================================
// 3. VALIDASI PERIODE
// ========================================

$periode_valid = [
    'Semua Waktu',
    '3 Bulan Terakhir',
    '6 Bulan Terakhir',
    '1 Tahun Terakhir'
];

if (!in_array($periode, $periode_valid, true)) {
    $periode = 'Semua Waktu';
}

// ========================================
// 4. VALIDASI ID SISWA
// ========================================

if (!$id_siswa || $id_siswa <= 0) {

    set_flash(
        'danger',
        'Data siswa tidak valid.'
    );

    header(
        'Location: ' .
        base_url(
            'modules/rfm/index.php?periode=' .
            urlencode($periode)
        )
    );

    exit;
}

try {

    // ========================================
    // 5. MEMERIKSA DATA SISWA DAN TAGIHAN
    // ========================================

    /*
     * Relasi:
     *
     * siswa.id_siswa
     *      |
     *      v
     * pendaftaran.id_siswa
     *      |
     *      v
     * pembayaran.id_pendaftaran
     *
     * Pembayaran berstatus Menunggu
     * dianggap sebagai tagihan yang
     * perlu mendapatkan pengingat.
     */

    $sql = "
        SELECT
            s.id_siswa,
            s.nama_lengkap,

            COUNT(DISTINCT t.id_tagihan)
                AS jumlah_tagihan,

            COALESCE(
                SUM(t.nominal),
                0
            ) AS total_tagihan

        FROM siswa s

        LEFT JOIN tagihan t
            ON s.id_siswa = t.id_siswa
            AND t.status_tagihan IN ('Belum Dibayar', 'Menunggu Verifikasi')

        WHERE s.id_siswa = :id_siswa

        GROUP BY
            s.id_siswa,
            s.nama_lengkap
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':id_siswa' => $id_siswa
    ]);

    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$data) {

        throw new RuntimeException(
            'Data siswa tidak ditemukan.'
        );
    }

    // ========================================
    // 6. MEMERIKSA TAGIHAN YANG MENUNGGU
    // ========================================

    $jumlah_tagihan = (int) $data['jumlah_tagihan'];

    $total_tagihan = (float) $data['total_tagihan'];

    if ($jumlah_tagihan < 1) {

        set_flash(
            'warning',
            'Pengingat tidak dibuat karena siswa tidak memiliki tagihan yang belum dibayar.'
        );

        header(
            'Location: ' .
            base_url(
                'modules/rfm/index.php?periode=' .
                urlencode($periode)
            )
        );

        exit;
    }

    // ========================================
    // 7. MENYIAPKAN PESAN PENGINGAT
    // ========================================

    $judul = 'Pengingat Pembayaran';

    $pesan =
        'Yth. Siswa/Orang Tua dari ' .
        $data['nama_lengkap'] .
        ', terdapat ' .
        $jumlah_tagihan .
        ' pembayaran yang masih menunggu penyelesaian ' .
        'dengan total nominal Rp' .
        number_format(
            $total_tagihan,
            0,
            ',',
            '.'
        ) .
        '. Silakan periksa dan selesaikan pembayaran ' .
        'melalui sistem Smart Education.';

    // ========================================
    // 8. MENYIMPAN NOTIFIKASI INTERNAL & RIWAYAT PENGINGAT
    // ========================================

    $eventKey = 'rfm_remind_' . $id_siswa . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(2));

    $catatanTambahan = trim((string)($_POST['catatan'] ?? ''));

    notify_siswa(
        $pdo,
        (int)$id_siswa,
        $judul,
        $pesan,
        'pengingat_pembayaran',
        'tagihan',
        null,
        $eventKey,
        'portal_siswa/dashboard_siswa.php?menu=tagihan'
    );

    $stmtNotifId = $pdo->prepare("SELECT id_notifikasi FROM notifikasi WHERE id_siswa = :sid AND event_key = :ek ORDER BY id_notifikasi DESC LIMIT 1");
    $stmtNotifId->execute([':sid' => (int)$id_siswa, ':ek' => $eventKey]);
    $idNotifikasiSaved = $stmtNotifId->fetchColumn() ?: null;

    $stmtSeg = $pdo->prepare("SELECT segmentasi FROM analisis_rfm WHERE id_siswa = :sid AND periode_analisis = :periode LIMIT 1");
    $stmtSeg->execute([':sid' => (int)$id_siswa, ':periode' => $periode]);
    $segmenSaatIni = $stmtSeg->fetchColumn() ?: 'Perlu Pengingat';

    $stmtRegLast = $pdo->prepare("SELECT id_pendaftaran, id_paket FROM pendaftaran WHERE id_siswa = :sid ORDER BY id_pendaftaran DESC LIMIT 1");
    $stmtRegLast->execute([':sid' => (int)$id_siswa]);
    $regLast = $stmtRegLast->fetch(PDO::FETCH_ASSOC) ?: [];

    $adminAktif = current_user();
    rfm_record_action($pdo, [
        'id_siswa'                => (int)$id_siswa,
        'id_admin'                => $adminAktif['id'] ?? null,
        'id_pendaftaran'          => $regLast['id_pendaftaran'] ?? null,
        'id_paket_terkait'        => $regLast['id_paket'] ?? null,
        'periode_analisis'        => $periode,
        'segmen_saat_tindakan'    => $segmenSaatIni,
        'kategori_tindakan'       => 'pengingat_pembayaran',
        'tanggal_tindakan'        => date('Y-m-d H:i:s'),
        'jenis_tindakan'          => 'Pengingat Pembayaran Internal',
        'status_tindakan'         => 'Terkirim (Internal)',
        'hasil_komunikasi'        => $pesan,
        'catatan'                 => $catatanTambahan,
        'jumlah_tagihan_saat_itu' => $jumlah_tagihan,
        'total_nominal_saat_itu'  => $total_tagihan,
        'id_notifikasi'           => $idNotifikasiSaved ? (int)$idNotifikasiSaved : null,
    ]);

    // ========================================
    // 9. PESAN BERHASIL
    // ========================================

    set_flash(
        'success',
        'Pengingat pembayaran berhasil disimpan sebagai notifikasi internal pada akun Siswa/Orang Tua dan dicatat ke riwayat tindakan untuk ' .
        $data['nama_lengkap'] .
        '.'
    );

} catch (Throwable $e) {

    // ========================================
    // 10. MENANGANI KESALAHAN
    // ========================================

    set_flash(
        'danger',
        'Gagal membuat pengingat: ' .
        $e->getMessage()
    );

}

// ========================================
// 11. KEMBALI KE HALAMAN ANALISIS RFM
// ========================================

header(
    'Location: ' .
    base_url(
        'modules/rfm/index.php?periode=' .
        urlencode($periode)
    )
);

exit;
