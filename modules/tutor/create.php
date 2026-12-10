
<?php
/**
 * TAMBAH DATA TUTOR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('tutor', 'manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

$nip = trim($_POST['nip'] ?? '');
$nama = trim($_POST['nama_tutor'] ?? '');
$keahlian = trim($_POST['keahlian'] ?? '');
$telepon = trim($_POST['no_telepon'] ?? '');
$email = trim($_POST['email'] ?? '');
$status = $_POST['status_tutor'] ?? 'Aktif';

$allowed_hari_op = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$hari_raw = $_POST['hari_tersedia'] ?? $allowed_hari_op;
if (!is_array($hari_raw)) {
    $hari_raw = array_map('trim', explode(',', (string)$hari_raw));
}
$hari_clean = array_values(array_intersect($allowed_hari_op, array_map('trim', $hari_raw)));
if (empty($hari_clean)) {
    set_flash('danger', 'Pilih minimal satu hari tersedia mengajar (Senin–Sabtu).');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}
$hari_tersedia = implode(',', $hari_clean);

$jam_mulai_in = trim($_POST['jam_tersedia_mulai'] ?? '10:00');
$jam_selesai_in = trim($_POST['jam_tersedia_selesai'] ?? '17:00');
$jam_tersedia_mulai = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_mulai_in) ? substr($jam_mulai_in, 0, 5) . ':00' : '10:00:00';
$jam_tersedia_selesai = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_selesai_in) ? substr($jam_selesai_in, 0, 5) . ':00' : '17:00:00';
if ($jam_tersedia_mulai >= $jam_tersedia_selesai) {
    set_flash('danger', 'Jam tersedia selesai tutor harus lebih besar dari jam mulai.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (
    $nip === '' ||
    $nama === '' ||
    $keahlian === '' ||
    !in_array($status, ['Aktif', 'Cuti', 'Non-Aktif'], true)
) {
    set_flash('danger', 'NIP, nama, dan keahlian wajib diisi.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (!preg_match('/^[0-9]{4,20}$/', $nip)) {
    set_flash('danger', 'Format NIP Tutor tidak valid. NIP hanya boleh berisi angka (0–9) sepanjang 4 hingga 20 digit.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (
    mb_strlen($nip) > 20 ||
    mb_strlen($nama) > 100 ||
    mb_strlen($keahlian) > 100 ||
    mb_strlen($telepon) > 20 ||
    mb_strlen($email) > 100
) {
    set_flash('danger', 'Panjang salah satu data melebihi batas kolom database.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('danger', 'Format email tidak valid.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

try {
    // Cek NIP duplikat
    $cek = $pdo->prepare("SELECT id_tutor FROM tutor WHERE nip = ? LIMIT 1");
    $cek->execute([$nip]);

    if ($cek->fetch()) {
        set_flash('danger', 'NIP Tutor sudah terdaftar. Silakan gunakan NIP lain yang unik.');
        header('Location: ' . base_url('modules/tutor/index.php'));
        exit;
    }

    $kode_tutor = generate_entity_code($pdo, 'tutor');
    $stmt = $pdo->prepare("
        INSERT INTO tutor
            (kode_tutor, nip, nama_tutor, no_telepon, email, keahlian, hari_tersedia, jam_tersedia_mulai, jam_tersedia_selesai, status_tutor)
        VALUES
            (:kode, :nip, :nama, :telepon, :email, :keahlian, :hari_tersedia, :jam_mulai, :jam_selesai, :status)
    ");

    $stmt->execute([
        ':kode' => $kode_tutor,
        ':nip' => $nip,
        ':nama' => $nama,
        ':telepon' => $telepon !== '' ? $telepon : null,
        ':email' => $email !== '' ? $email : null,
        ':keahlian' => $keahlian,
        ':hari_tersedia' => $hari_tersedia,
        ':jam_mulai' => $jam_tersedia_mulai,
        ':jam_selesai' => $jam_tersedia_selesai,
        ':status' => $status
    ]);

    set_flash('success', 'Data tutor (' . $kode_tutor . ') berhasil ditambahkan.');

} catch (PDOException $e) {
    set_flash('danger', 'Data tutor gagal ditambahkan. Periksa kembali data yang dimasukkan.');
}

header('Location: ' . base_url('modules/tutor/index.php'));
exit;
