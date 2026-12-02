<?php
/**
 * VIEWER AMAN BUKTI STATUS SISWA AKTIF (PNG)
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/pendaftaran/lihat_bukti.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$root = dirname(__DIR__, 2);
if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/database.php';
require_once $root . '/config/helper.php';

require_login();

$user = current_user();
$role = $user['role'] ?? '';
$id_pendaftaran = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id_pendaftaran || $id_pendaftaran <= 0) {
    http_response_code(400);
    exit('Parameter ID pendaftaran tidak valid.');
}

$stmt = $pdo->prepare("
    SELECT id_pendaftaran, id_siswa, bukti_siswa_aktif, nomor_registrasi
    FROM pendaftaran
    WHERE id_pendaftaran = :id
    LIMIT 1
");
$stmt->execute([':id' => $id_pendaftaran]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['bukti_siswa_aktif'])) {
    http_response_code(404);
    exit('Bukti status siswa aktif tidak ditemukan.');
}

/* Cek otorisasi: superadmin/admin atau siswa pemilik pendaftaran */
$isAllowed = false;
if (in_array($role, ['superadmin', 'admin'], true)) {
    $isAllowed = true;
} elseif ($role === 'siswa_orang_tua' && (int)($user['id_siswa'] ?? 0) === (int)$row['id_siswa']) {
    $isAllowed = true;
}

if (!$isAllowed) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$filename = basename((string)$row['bukti_siswa_aktif']);
$filePath = $root . '/uploads/bukti_siswa_aktif/' . $filename;

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('File bukti tidak ditemukan di penyimpanan.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);
if ($mime !== 'image/png') {
    http_response_code(415);
    exit('Format file tidak valid.');
}

header('Content-Type: image/png');
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', ($row['nomor_registrasi'] ?: 'bukti') . '.png') . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');

readfile($filePath);
exit;
