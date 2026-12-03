
<?php
/**
 * TAMBAH PAKET BELAJAR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('paket', 'manage');

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Ambil data
$nama_paket = trim($_POST['nama_paket'] ?? '');
$jenjang = trim($_POST['jenjang'] ?? '');
$harga = trim($_POST['harga'] ?? '');
$durasi = trim($_POST['durasi'] ?? '1 Bulan');
$status = strtolower(trim($_POST['status'] ?? 'aktif'));
$deskripsi = trim($_POST['deskripsi'] ?? '');
$fasilitas = trim($_POST['fasilitas'] ?? '');

// Validasi jenjang sesuai enum database
$jenjang_valid = ['TK', 'SD', 'SMP', 'SMA', 'Semua'];

if (
    $nama_paket === '' ||
    !in_array($jenjang, $jenjang_valid, true) ||
    $harga === '' ||
    !is_numeric($harga) ||
    (float) $harga <= 0 ||
    $durasi === '' ||
    !in_array($status, ['aktif', 'nonaktif'], true)
) {
    set_flash('danger', 'Data paket tidak valid. Periksa kembali isian Anda.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Validasi panjang teks
if (mb_strlen($nama_paket) > 100) {
    set_flash('danger', 'Nama paket maksimal 100 karakter.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}
if (mb_strlen($durasi) > 50) {
    set_flash('danger', 'Durasi paket maksimal 50 karakter.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

try {
    $kode_paket = generate_entity_code($pdo, 'paket');
    $stmt = $pdo->prepare("
        INSERT INTO paket_belajar
            (kode_paket, nama_paket, jenjang, harga, durasi, deskripsi, fasilitas, status)
        VALUES
            (:kode, :nama, :jenjang, :harga, :durasi, :deskripsi, :fasilitas, :status)
    ");

    $stmt->execute([
        ':kode' => $kode_paket,
        ':nama' => $nama_paket,
        ':jenjang' => $jenjang,
        ':harga' => $harga,
        ':durasi' => $durasi,
        ':deskripsi' => $deskripsi !== '' ? $deskripsi : null,
        ':fasilitas' => $fasilitas !== '' ? $fasilitas : null,
        ':status' => $status
    ]);
    $newPaketId = (int)$pdo->lastInsertId();

    notify_role_users(
        $pdo,
        ['admin', 'superadmin'],
        'perubahan_data',
        'Paket Belajar Baru Ditambahkan',
        "Paket belajar {$nama_paket} ({$kode_paket} - {$jenjang}) sebesar " . format_rupiah($harga) . " / {$durasi} telah ditambahkan.",
        'paket_belajar',
        $newPaketId,
        'adm_paket_new_' . $newPaketId,
        'modules/paket/index.php'
    );

    set_flash('success', 'Paket belajar (' . $kode_paket . ') berhasil ditambahkan.');

} catch (PDOException $e) {
    set_flash('danger', 'Paket belajar gagal ditambahkan. Silakan periksa kembali data Anda.');
}

header('Location: ' . base_url('modules/paket/index.php'));
exit;
