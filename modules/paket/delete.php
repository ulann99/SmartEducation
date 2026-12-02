<?php
/**
 * HAPUS PAKET BELAJAR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('paket', 'manage');

$redirect = base_url('modules/paket/index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . $redirect);
    exit;
}

$id_paket = filter_var($_POST['id_paket'] ?? null, FILTER_VALIDATE_INT);

if (!$id_paket || $id_paket <= 0) {
    set_flash('danger', 'ID paket belajar tidak valid.');
    header('Location: ' . $redirect);
    exit;
}

try {
    // Pastikan paket tersedia
    $stmt = $pdo->prepare("SELECT id_paket, nama_paket FROM paket_belajar WHERE id_paket = :id LIMIT 1");
    $stmt->execute([':id' => $id_paket]);
    $paket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paket) {
        set_flash('danger', 'Data paket belajar tidak ditemukan.');
        header('Location: ' . $redirect);
        exit;
    }

    // Periksa relasi pada tabel pendaftaran (siswa)
    $cekPendaftaran = $pdo->prepare("SELECT COUNT(*) FROM pendaftaran WHERE id_paket = :id");
    $cekPendaftaran->execute([':id' => $id_paket]);
    $jmlPendaftaran = (int) $cekPendaftaran->fetchColumn();

    // Periksa relasi pada tabel kelas
    $cekKelas = $pdo->prepare("SELECT COUNT(*) FROM kelas WHERE id_paket = :id");
    $cekKelas->execute([':id' => $id_paket]);
    $jmlKelas = (int) $cekKelas->fetchColumn();

    if ($jmlPendaftaran > 0 || $jmlKelas > 0) {
        $alasan = [];
        if ($jmlPendaftaran > 0) {
            $alasan[] = $jmlPendaftaran . ' pendaftaran siswa';
        }
        if ($jmlKelas > 0) {
            $alasan[] = $jmlKelas . ' kelas';
        }
        set_flash(
            'danger',
            'Paket belajar "' . $paket['nama_paket'] . '" tidak dapat dihapus karena masih digunakan oleh ' .
            implode(' dan ', $alasan) . '. Ubah status paket menjadi Non-Aktif jika tidak ingin ditawarkan lagi.'
        );
        header('Location: ' . $redirect);
        exit;
    }

    $hapus = $pdo->prepare("DELETE FROM paket_belajar WHERE id_paket = :id");
    $hapus->execute([':id' => $id_paket]);

    set_flash('success', 'Paket belajar "' . $paket['nama_paket'] . '" berhasil dihapus.');
} catch (PDOException $e) {
    error_log('Hapus paket error: ' . $e->getMessage());
    set_flash('danger', 'Paket belajar gagal dihapus karena masih memiliki relasi atau transaksi terkait.');
}

header('Location: ' . $redirect);
exit;
