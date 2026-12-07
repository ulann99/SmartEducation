
<?php
/**
 * Pengelolaan Status Siswa
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/paket_data_helper.php';

require_permission('siswa', 'manage');

// ========================================
// FUNGSI REDIRECT
// ========================================

function status_siswa_redirect($type, $message)
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;

    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

// ========================================
// VALIDASI METHOD
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    status_siswa_redirect(
        'danger',
        'Permintaan tidak valid.'
    );
}

// ========================================
// VALIDASI CSRF
// ========================================

$csrf_token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_siswa']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_siswa'], $csrf_token)
) {
    status_siswa_redirect(
        'danger',
        'Permintaan tidak valid. Silakan coba kembali.'
    );
}

// ========================================
// VALIDASI ID SISWA
// ========================================

$id_siswa = filter_var(
    $_POST['id_siswa'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    $id_siswa === false ||
    $id_siswa === null ||
    $id_siswa <= 0
) {
    status_siswa_redirect(
        'danger',
        'ID siswa tidak valid.'
    );
}

// ========================================
// VALIDASI AKSI
// ========================================

$aksi = $_POST['aksi'] ?? '';

if (!in_array($aksi, ['nonaktifkan', 'aktifkan', 'verifikasi_pendaftaran'], true)) {
    status_siswa_redirect(
        'danger',
        'Aksi tidak dikenal.'
    );
}

// ========================================
// PROSES VERIFIKASI PENDAFTARAN & PENEMPATAN KELAS
// ========================================
if ($aksi === 'verifikasi_pendaftaran') {
    $id_pendaftaran = filter_var($_POST['id_pendaftaran'] ?? null, FILTER_VALIDATE_INT);
    $status_pendaftaran = trim((string)($_POST['status_pendaftaran'] ?? ''));
    $status_dokumen = trim((string)($_POST['status_dokumen'] ?? ''));
    $alasan_penolakan_dokumen = trim((string)($_POST['alasan_penolakan_dokumen'] ?? ''));
    $id_kelas_penempatan = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT);

    if (!$id_pendaftaran || $id_pendaftaran <= 0 || !in_array($status_pendaftaran, ['Menunggu', 'Diterima', 'Ditolak'], true)) {
        status_siswa_redirect('danger', 'Data verifikasi pendaftaran tidak valid.');
    }
    if ($status_dokumen !== '' && !in_array($status_dokumen, ['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'], true)) {
        status_siswa_redirect('danger', 'Status dokumen siswa aktif tidak valid.');
    }
    if ($status_dokumen === 'Ditolak' && $alasan_penolakan_dokumen === '') {
        status_siswa_redirect('danger', 'Alasan penolakan dokumen wajib diisi apabila dokumen ditolak.');
    }

    try {
        $pdo->beginTransaction();

        $adminUser = current_user();
        $adminUid = (int)($adminUser['id_user'] ?? 0);

        $resVer = sync_pendaftaran_verifikasi(
            $pdo,
            (int)$id_pendaftaran,
            $status_pendaftaran,
            $status_dokumen,
            $alasan_penolakan_dokumen,
            $id_kelas_penempatan ?: null,
            $adminUid,
            (int)$id_siswa
        );
        $daftar = $resVer['daftar'];
        $pesanTambahan = $resVer['pesan_extra'];

        $pdo->commit();
        status_siswa_redirect('success', 'Pendaftaran ' . $daftar['nama_lengkap'] . ' (' . $daftar['nomor_registrasi'] . ') berhasil diverifikasi menjadi ' . $status_pendaftaran . $pesanTambahan . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        status_siswa_redirect('danger', $e->getMessage());
    }
}

// ========================================
// PROSES PERUBAHAN STATUS
// ========================================

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_siswa, nama_lengkap, status_siswa
        FROM siswa
        WHERE id_siswa = :id_siswa
        FOR UPDATE
    ");

    $stmt->execute([
        ':id_siswa' => $id_siswa
    ]);

    $siswa = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$siswa) {
        throw new Exception('Data siswa tidak ditemukan.');
    }

    if (
        $aksi === 'nonaktifkan' &&
        $siswa['status_siswa'] === 'Nonaktif'
    ) {
        throw new Exception('Siswa sudah berstatus Nonaktif.');
    }

    if (
        $aksi === 'aktifkan' &&
        $siswa['status_siswa'] === 'Aktif'
    ) {
        throw new Exception('Siswa sudah berstatus Aktif.');
    }

    $status_baru = (
        $aksi === 'nonaktifkan'
    ) ? 'Nonaktif' : 'Aktif';

    $stmt_update = $pdo->prepare("
        UPDATE siswa
        SET status_siswa = :status
        WHERE id_siswa = :id_siswa
    ");

    $stmt_update->execute([
        ':status' => $status_baru,
        ':id_siswa' => $id_siswa
    ]);

    $nama_siswa = $siswa['nama_lengkap'];

    $pdo->commit();

    if ($aksi === 'nonaktifkan') {
        status_siswa_redirect(
            'success',
            'Siswa ' . $nama_siswa .
            ' berhasil dinonaktifkan. Riwayat pendaftaran dan pembayaran tetap tersimpan.'
        );
    }

    status_siswa_redirect(
        'success',
        'Siswa ' . $nama_siswa .
        ' berhasil diaktifkan kembali.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Gagal mengubah status siswa: ' . $e->getMessage()
    );

    $pesan = $e->getMessage();

    if (
        $pesan === 'Data siswa tidak ditemukan.' ||
        $pesan === 'Siswa sudah berstatus Aktif.' ||
        $pesan === 'Siswa sudah berstatus Nonaktif.'
    ) {
        status_siswa_redirect('warning', $pesan);
    }

    status_siswa_redirect(
        'danger',
        'Status siswa gagal diperbarui. Silakan coba kembali.'
    );
}
