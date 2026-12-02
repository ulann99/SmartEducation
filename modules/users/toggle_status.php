<?php
/**
 * AKTIFKAN / NONAKTIFKAN AKUN PENGGUNA
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';

require_permission('users', 'manage');

$redirect_to = ($_POST['redirect'] ?? '') === 'administrator'
    ? base_url('modules/users/administrator.php')
    : base_url('modules/users/index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect_to);
    exit;
}

if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . $redirect_to);
    exit;
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    set_flash('danger', 'ID pengguna tidak valid.');
    header('Location: ' . $redirect_to);
    exit;
}

if ($id === (int)($_SESSION['user_id'] ?? 0)) {
    set_flash('danger', 'Anda tidak dapat menonaktifkan akun sendiri.');
    header('Location: ' . $redirect_to);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, nama_lengkap, role, status FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        set_flash('danger', 'Data pengguna tidak ditemukan.');
    } elseif ($user['role'] === 'superadmin') {
        set_flash('danger', 'Status akun Super Admin tidak dapat diubah.');
    } else {
        $new_status = (($user['status'] ?? 'Aktif') === 'Aktif') ? 'Non-Aktif' : 'Aktif';
        $upd = $pdo->prepare("UPDATE users SET status = :status WHERE id = :id");
        $upd->execute([':status' => $new_status, ':id' => $id]);

        $aksi_label = ($new_status === 'Aktif') ? 'diaktifkan' : 'dinonaktifkan';
        set_flash('success', 'Akun ' . $user['nama_lengkap'] . ' berhasil ' . $aksi_label . '.');
    }
} catch (PDOException $e) {
    error_log('Toggle status user error: ' . $e->getMessage());
    set_flash('danger', 'Gagal mengubah status akun pengguna.');
}

header('Location: ' . $redirect_to);
exit;
