<?php
/**
 * DATA PRIBADI & KEAMANAN AKUN
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_once $root . '/includes/profile_helper.php';

require_login();

$ownUserId = (int)($_SESSION['user_id'] ?? 0);
$profileData = fetch_own_profile_data($pdo, $ownUserId);

if (!$profileData) {
    set_flash('danger', 'Data akun Anda tidak ditemukan.');
    header('Location: ' . base_url('modules/auth/login.php'));
    exit;
}

if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}

$profileActionUrl = base_url('modules/users/profil.php');
$profileCsrfToken = $_SESSION['csrf_profil'];

handle_own_profile_post($pdo, $profileData['user'], 'csrf_profil', $profileActionUrl);

$current_page = 'datapribadi';
$page_title   = 'Data Pribadi';

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<div class="container-fluid py-3 px-3 px-md-4" style="background:#f5fbfa;min-height:calc(100vh - 140px);">
    <?php require $root . '/includes/profile_view.php'; ?>
</div>

<?php require_once $root . '/includes/footer.php'; ?>
