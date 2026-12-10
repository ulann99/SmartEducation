<?php
/**
 * SIMPAN TINDAKAN ADMIN & RIWAYAT TINDAK LANJUT ANALISIS RFM
 * SMART EDUCATION PAREPARE
 *
 * Catatan:
 * - Hanya mencatat tindakan Admin untuk segmen Pembayar Rutin & Berisiko serta pembaruan status.
 * - Tidak pernah mengubah skor atau segmentasi RFM secara manual.
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/rfm_helper.php';

require_permission('rfm', 'manage');

function rfm_action_redirect(string $type, string $message, string $periode = 'Semua Waktu', array $extraQuery = []): void
{
    set_flash($type, $message);
    $query = array_merge(['periode' => $periode], $extraQuery);
    header('Location: ' . base_url('modules/rfm/index.php?' . http_build_query($query)));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/rfm/index.php'));
    exit;
}

$periode_valid = ['Semua Waktu', '3 Bulan Terakhir', '6 Bulan Terakhir', '1 Tahun Terakhir'];
$periode = trim((string)($_POST['periode'] ?? 'Semua Waktu'));
if (!in_array($periode, $periode_valid, true)) {
    $periode = 'Semua Waktu';
}

$extraReturn = [];
if (!empty($_POST['filter_segmen'])) {
    $extraReturn['segmen'] = trim((string)$_POST['filter_segmen']);
}
if (!empty($_POST['search_siswa'])) {
    $extraReturn['search'] = trim((string)$_POST['search_siswa']);
}

$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_rfm']) || !is_string($csrf_token) || !hash_equals($_SESSION['csrf_rfm'], $csrf_token)) {
    rfm_action_redirect('danger', 'Permintaan tidak valid (CSRF token tidak cocok).', $periode, $extraReturn);
}

$aksi = trim((string)($_POST['aksi'] ?? ''));
$currentUser = current_user();
$adminId = (int)($currentUser['id'] ?? 0);

if ($aksi === 'simpan_penawaran') {
    $id_siswa = filter_input(INPUT_POST, 'id_siswa', FILTER_VALIDATE_INT);
    $tanggal_in = trim((string)($_POST['tanggal_tindakan'] ?? date('Y-m-d')));
    $jenis_penawaran = trim((string)($_POST['jenis_tindakan'] ?? ''));
    $status_penawaran = trim((string)($_POST['status_tindakan'] ?? ''));
    $hasil_komunikasi = trim((string)($_POST['hasil_komunikasi'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $id_paket_terkait = filter_input(INPUT_POST, 'id_paket_terkait', FILTER_VALIDATE_INT);

    $allowed_jenis = [
        'Perpanjangan Paket Saat Ini',
        'Upgrade Paket Belajar',
        'Penawaran Paket Tambahan',
        'Penawaran Program Privat',
        'Apresiasi & Diskon Loyalitas',
    ];
    $allowed_status = ['Ditawarkan', 'Berminat', 'Melanjutkan', 'Menunda', 'Tidak Melanjutkan'];

    if (!$id_siswa || $id_siswa <= 0) {
        rfm_action_redirect('danger', 'Data siswa tidak valid.', $periode, $extraReturn);
    }
    if (!in_array($jenis_penawaran, $allowed_jenis, true)) {
        rfm_action_redirect('danger', 'Jenis penawaran perpanjangan tidak valid.', $periode, $extraReturn);
    }
    if (!in_array($status_penawaran, $allowed_status, true)) {
        rfm_action_redirect('danger', 'Status penawaran tidak valid.', $periode, $extraReturn);
    }
    if ($hasil_komunikasi === '') {
        rfm_action_redirect('danger', 'Hasil komunikasi dengan siswa/orang tua wajib diisi.', $periode, $extraReturn);
    }

    $dt = DateTime::createFromFormat('Y-m-d', $tanggal_in);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal_in) {
        rfm_action_redirect('danger', 'Format tanggal penawaran tidak valid.', $periode, $extraReturn);
    }
    $tanggal_simpan = $tanggal_in . ' ' . date('H:i:s');

    try {
        $stmtS = $pdo->prepare("SELECT id_siswa, nama_lengkap FROM siswa WHERE id_siswa = :sid LIMIT 1");
        $stmtS->execute([':sid' => $id_siswa]);
        $siswaRow = $stmtS->fetch(PDO::FETCH_ASSOC);
        if (!$siswaRow) {
            rfm_action_redirect('danger', 'Data siswa tidak ditemukan.', $periode, $extraReturn);
        }

        $stmtReg = $pdo->prepare("SELECT id_pendaftaran, id_paket FROM pendaftaran WHERE id_siswa = :sid ORDER BY id_pendaftaran DESC LIMIT 1");
        $stmtReg->execute([':sid' => $id_siswa]);
        $regRow = $stmtReg->fetch(PDO::FETCH_ASSOC) ?: [];

        $paketIdSave = null;
        if ($id_paket_terkait && $id_paket_terkait > 0) {
            $stmtPk = $pdo->prepare("SELECT id_paket FROM paket_belajar WHERE id_paket = :pid LIMIT 1");
            $stmtPk->execute([':pid' => $id_paket_terkait]);
            if ($stmtPk->fetchColumn()) {
                $paketIdSave = (int)$id_paket_terkait;
            }
        } elseif (!empty($regRow['id_paket'])) {
            $paketIdSave = (int)$regRow['id_paket'];
        }

        $stmtSeg = $pdo->prepare("SELECT segmentasi FROM analisis_rfm WHERE id_siswa = :sid AND periode_analisis = :periode LIMIT 1");
        $stmtSeg->execute([':sid' => $id_siswa, ':periode' => $periode]);
        $segmenAktual = $stmtSeg->fetchColumn() ?: 'Pembayar Rutin';

        rfm_record_action($pdo, [
            'id_siswa'             => (int)$id_siswa,
            'id_admin'             => $adminId ?: null,
            'id_pendaftaran'       => $regRow['id_pendaftaran'] ?? null,
            'id_paket_terkait'     => $paketIdSave,
            'periode_analisis'     => $periode,
            'segmen_saat_tindakan' => $segmenAktual,
            'kategori_tindakan'    => 'penawaran_perpanjangan',
            'tanggal_tindakan'     => $tanggal_simpan,
            'jenis_tindakan'       => $jenis_penawaran,
            'status_tindakan'      => $status_penawaran,
            'hasil_komunikasi'     => $hasil_komunikasi,
            'catatan'              => $catatan,
        ]);

        rfm_action_redirect(
            'success',
            'Penawaran perpanjangan paket untuk ' . $siswaRow['nama_lengkap'] . ' berhasil dicatat.',
            $periode,
            $extraReturn
        );
    } catch (Throwable $e) {
        error_log('RFM simpan_penawaran error: ' . $e->getMessage());
        rfm_action_redirect('danger', 'Gagal menyimpan penawaran perpanjangan paket.', $periode, $extraReturn);
    }
}

if ($aksi === 'simpan_berisiko') {
    $id_siswa = filter_input(INPUT_POST, 'id_siswa', FILTER_VALIDATE_INT);
    $tanggal_in = trim((string)($_POST['tanggal_tindakan'] ?? date('Y-m-d')));
    $tindakan_arr = $_POST['tindakan_dilakukan'] ?? [];
    $status_tindakan = trim((string)($_POST['status_tindakan'] ?? 'Belum Selesai'));
    $hasil_komunikasi = trim((string)($_POST['hasil_komunikasi'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $id_paket_terkait = filter_input(INPUT_POST, 'id_paket_terkait', FILTER_VALIDATE_INT);

    $allowed_tindakan = [
        'Menghubungi Orang Tua',
        'Menanyakan Kendala Pembayaran',
        'Mengonfirmasi Kelanjutan Belajar',
        'Menawarkan Pilihan Paket',
    ];

    if (!$id_siswa || $id_siswa <= 0) {
        rfm_action_redirect('danger', 'Data siswa tidak valid.', $periode, $extraReturn);
    }

    if (!is_array($tindakan_arr)) {
        $tindakan_arr = [$tindakan_arr];
    }
    $tindakan_clean = array_values(array_intersect($allowed_tindakan, array_map('trim', $tindakan_arr)));
    if (empty($tindakan_clean)) {
        rfm_action_redirect('danger', 'Pilih minimal satu bentuk tindakan untuk siswa kategori Berisiko.', $periode, $extraReturn);
    }

    if (!in_array($status_tindakan, ['Belum Selesai', 'Selesai'], true)) {
        rfm_action_redirect('danger', 'Status tindak lanjut harus Belum Selesai atau Selesai.', $periode, $extraReturn);
    }

    if ($hasil_komunikasi === '') {
        rfm_action_redirect('danger', 'Hasil tindak lanjut wajib diisi.', $periode, $extraReturn);
    }

    $dt = DateTime::createFromFormat('Y-m-d', $tanggal_in);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal_in) {
        rfm_action_redirect('danger', 'Format tanggal tindak lanjut tidak valid.', $periode, $extraReturn);
    }
    $tanggal_simpan = $tanggal_in . ' ' . date('H:i:s');

    try {
        $stmtS = $pdo->prepare("SELECT id_siswa, nama_lengkap FROM siswa WHERE id_siswa = :sid LIMIT 1");
        $stmtS->execute([':sid' => $id_siswa]);
        $siswaRow = $stmtS->fetch(PDO::FETCH_ASSOC);
        if (!$siswaRow) {
            rfm_action_redirect('danger', 'Data siswa tidak ditemukan.', $periode, $extraReturn);
        }

        $stmtReg = $pdo->prepare("SELECT id_pendaftaran, id_paket FROM pendaftaran WHERE id_siswa = :sid ORDER BY id_pendaftaran DESC LIMIT 1");
        $stmtReg->execute([':sid' => $id_siswa]);
        $regRow = $stmtReg->fetch(PDO::FETCH_ASSOC) ?: [];

        $paketIdSave = null;
        if ($id_paket_terkait && $id_paket_terkait > 0) {
            $stmtPk = $pdo->prepare("SELECT id_paket FROM paket_belajar WHERE id_paket = :pid LIMIT 1");
            $stmtPk->execute([':pid' => $id_paket_terkait]);
            if ($stmtPk->fetchColumn()) {
                $paketIdSave = (int)$id_paket_terkait;
            }
        } elseif (!empty($regRow['id_paket'])) {
            $paketIdSave = (int)$regRow['id_paket'];
        }

        $stmtSeg = $pdo->prepare("SELECT segmentasi FROM analisis_rfm WHERE id_siswa = :sid AND periode_analisis = :periode LIMIT 1");
        $stmtSeg->execute([':sid' => $id_siswa, ':periode' => $periode]);
        $segmenAktual = $stmtSeg->fetchColumn() ?: 'Berisiko';

        rfm_record_action($pdo, [
            'id_siswa'             => (int)$id_siswa,
            'id_admin'             => $adminId ?: null,
            'id_pendaftaran'       => $regRow['id_pendaftaran'] ?? null,
            'id_paket_terkait'     => $paketIdSave,
            'periode_analisis'     => $periode,
            'segmen_saat_tindakan' => $segmenAktual,
            'kategori_tindakan'    => 'tindak_lanjut_berisiko',
            'tanggal_tindakan'     => $tanggal_simpan,
            'jenis_tindakan'       => implode(', ', $tindakan_clean),
            'status_tindakan'      => $status_tindakan,
            'hasil_komunikasi'     => $hasil_komunikasi,
            'catatan'              => $catatan,
        ]);

        rfm_action_redirect(
            'success',
            'Tindak lanjut siswa berisiko atas nama ' . $siswaRow['nama_lengkap'] . ' berhasil disimpan.',
            $periode,
            $extraReturn
        );
    } catch (Throwable $e) {
        error_log('RFM simpan_berisiko error: ' . $e->getMessage());
        rfm_action_redirect('danger', 'Gagal menyimpan catatan tindak lanjut siswa.', $periode, $extraReturn);
    }
}

if ($aksi === 'update_status_tindakan') {
    $id_tl = filter_input(INPUT_POST, 'id_tindak_lanjut', FILTER_VALIDATE_INT);
    $status_baru = trim((string)($_POST['status_tindakan'] ?? ''));
    $hasil_baru = trim((string)($_POST['hasil_komunikasi'] ?? ''));
    $catatan_baru = trim((string)($_POST['catatan'] ?? ''));

    if (!$id_tl || $id_tl <= 0) {
        rfm_action_redirect('danger', 'ID riwayat tindakan tidak valid.', $periode, $extraReturn);
    }

    try {
        $stmtCek = $pdo->prepare("SELECT id_tindak_lanjut, kategori_tindakan FROM rfm_tindak_lanjut WHERE id_tindak_lanjut = :id LIMIT 1");
        $stmtCek->execute([':id' => $id_tl]);
        $rowTl = $stmtCek->fetch(PDO::FETCH_ASSOC);
        if (!$rowTl) {
            rfm_action_redirect('danger', 'Data riwayat tindakan tidak ditemukan.', $periode, $extraReturn);
        }

        $kat = $rowTl['kategori_tindakan'];
        $allowedMap = [
            'tindak_lanjut_berisiko' => ['Belum Selesai', 'Selesai'],
            'penawaran_perpanjangan' => ['Ditawarkan', 'Berminat', 'Melanjutkan', 'Menunda', 'Tidak Melanjutkan'],
            'pengingat_pembayaran'   => ['Terkirim (Internal)', 'Selesai'],
        ];
        if (!in_array($status_baru, $allowedMap[$kat] ?? [], true)) {
            rfm_action_redirect('danger', 'Status tindakan tidak sesuai dengan kategori tindakan.', $periode, $extraReturn);
        }

        rfm_update_action_status($pdo, (int)$id_tl, $status_baru, $hasil_baru, $catatan_baru, $adminId ?: null);
        rfm_action_redirect('success', 'Status dan hasil tindak lanjut berhasil diperbarui.', $periode, $extraReturn);
    } catch (Throwable $e) {
        error_log('RFM update_status_tindakan error: ' . $e->getMessage());
        rfm_action_redirect('danger', 'Gagal memperbarui status tindakan.', $periode, $extraReturn);
    }
}

rfm_action_redirect('danger', 'Aksi tindak lanjut RFM tidak dikenali.', $periode, $extraReturn);
