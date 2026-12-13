
<?php
/**
 * Navbar Template
 * SMART EDUCATION
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__));
}

require_once __DIR__ . '/../config/helper.php';

$current_user = current_user();

$nama_user = $current_user['nama_lengkap'] ?? 'Administrator';
$role_user = $current_user['role'] ?? 'admin';
$uid_user  = (int)($current_user['id'] ?? 0);
$sid_user  = (int)($current_user['id_siswa'] ?? 0);
$avatar_url = get_user_avatar_url($current_user['foto'] ?? null);

$page_heading = $page_title ?? 'Dashboard';

$inisial = strtoupper(substr(trim($nama_user), 0, 1)) ?: 'U';

$is_siswa = in_array($role_user, ['siswa', 'siswa_orang_tua'], true);

$label_role = ($role_user === 'superadmin')
    ? 'Super Admin'
    : (($role_user === 'admin') ? 'Admin' : 'Siswa');

$unread_notif_count = 0;
$navbar_notifs = [];
if ($uid_user > 0 && isset($pdo)) {
    sync_user_notifications($pdo, $uid_user, $role_user, $sid_user);
    $unread_notif_count = get_unread_notification_count($pdo, $uid_user, $role_user, $sid_user);
    $navbar_notifs = get_user_notifications($pdo, $uid_user, $role_user, $sid_user, 8, 0, 'all');
}
?>

<div class="app-main">

    <header class="app-navbar">

        <!-- JUDUL HALAMAN -->
        <div class="d-flex align-items-center gap-3">

            <button
                class="btn btn-outline-secondary d-lg-none sidebar-hamburger-btn"
                id="sidebarToggle"
                type="button"
                aria-label="Buka Menu Navigasi"
                aria-expanded="false"
                aria-controls="appSidebar"
            >
                <i class="bi bi-list fs-5"></i>
            </button>

            <h6 class="mb-0 fw-bold text-mint-deep">
                <?= htmlspecialchars($page_heading, ENT_QUOTES, 'UTF-8'); ?>
            </h6>

        </div>

        <!-- BAGIAN KANAN -->
        <div class="d-flex align-items-center gap-3">

            <!-- NOTIFIKASI -->
            <div class="dropdown">
                <button
                    type="button"
                    class="navbar-notification position-relative border-0 bg-transparent"
                    id="notifDropdownBtn"
                    data-bs-toggle="dropdown"
                    data-bs-auto-close="outside"
                    aria-expanded="false"
                    aria-label="Notifikasi"
                    title="Notifikasi"
                >
                    <i class="bi bi-bell"></i>
                    <span
                        id="notifBadgeCount"
                        class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unread_notif_count > 0 ? '' : 'd-none'; ?>"
                        style="font-size:10px;min-width:18px;"
                    >
                        <?= $unread_notif_count > 99 ? '99+' : $unread_notif_count; ?>
                    </span>
                </button>

                <div
                    class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-0 mt-2 notif-dropdown-panel"
                    aria-labelledby="notifDropdownBtn"
                >
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom" style="background:#98EDE1;border-radius:14px 14px 0 0;">
                        <div>
                            <strong style="color:#000000;font-size:13px;">Notifikasi</strong>
                            <span id="notifHeaderUnread" class="badge bg-white text-dark ms-1" style="font-size:10px;">
                                <?= $unread_notif_count; ?> Belum Dibaca
                            </span>
                        </div>
                        <button
                            type="button"
                            id="btnMarkAllNotifRead"
                            class="btn btn-sm py-0 px-2 fw-semibold <?= $unread_notif_count > 0 ? '' : 'd-none'; ?>"
                            style="background:#E8FDFF;color:#000000;font-size:11px;border-radius:6px;"
                        >
                            Tandai Semua Dibaca
                        </button>
                    </div>

                    <div id="notifDropdownList" class="notif-scroll-list">
                        <?php if (!empty($navbar_notifs)): ?>
                            <?php foreach ($navbar_notifs as $nf): ?>
                                <?php
                                $isUnread = ($nf['status_baca'] === 'Belum Dibaca');
                                $meta = notification_category_meta($nf['kategori'] ?? 'umum');
                                $targetLink = !empty($nf['link_tujuan']) ? base_url($nf['link_tujuan']) : '';
                                ?>
                                <a
                                    href="#"
                                    class="dropdown-item notif-dropdown-item p-3 border-bottom <?= $isUnread ? 'notif-unread' : ''; ?>"
                                    style="white-space:normal;<?= $isUnread ? 'background:#E8FDFF;' : 'background:#ffffff;'; ?>"
                                    data-id="<?= (int)$nf['id_notifikasi']; ?>"
                                    data-judul="<?= htmlspecialchars($nf['judul'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-pesan="<?= htmlspecialchars($nf['pesan'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-kategori="<?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-waktu="<?= htmlspecialchars(format_tanggal($nf['created_at']), ENT_QUOTES, 'UTF-8'); ?>"
                                    data-status="<?= htmlspecialchars($nf['status_baca'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-link="<?= htmlspecialchars($targetLink, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-unread="<?= $isUnread ? '1' : '0'; ?>"
                                >
                                    <div class="d-flex align-items-start gap-2">
                                        <span class="rounded-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width:32px;height:32px;background:#98EDE1;color:#000000;font-size:14px;">
                                            <i class="bi <?= htmlspecialchars($meta['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                                        </span>
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                                                <span class="notif-item-title <?= $isUnread ? 'fw-bold' : 'fw-medium'; ?>" style="color:#000000;font-size:12px;">
                                                    <?= htmlspecialchars($nf['judul'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                                <?php if ($isUnread): ?>
                                                    <span class="notif-unread-dot rounded-circle bg-danger flex-shrink-0" style="width:8px;height:8px;"></span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mb-1 text-muted" style="font-size:11px;line-height:1.45;">
                                                <?= htmlspecialchars(mb_strimwidth($nf['pesan'], 0, 88, '...'), ENT_QUOTES, 'UTF-8'); ?>
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted" style="font-size:10px;"><?= format_tanggal($nf['created_at']); ?></small>
                                                <span class="badge notif-item-status <?= $isUnread ? 'bg-danger' : 'bg-light text-muted border'; ?>" style="font-size:9px;">
                                                    <?= htmlspecialchars($nf['status_baca'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4 px-3 text-muted small">
                                <i class="bi bi-bell-slash d-block fs-4 mb-1"></i>
                                Belum ada notifikasi saat ini.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="p-2 text-center border-top bg-white" style="border-radius:0 0 14px 14px;">
                        <a href="<?= base_url('modules/notifikasi/index.php'); ?>" class="text-decoration-none fw-semibold small" style="color:#287E72;">
                            Lihat Semua Notifikasi <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- PROFIL PENGGUNA -->
            <div class="dropdown">

                <button
                    type="button"
                    class="user-profile dropdown-toggle border-0 bg-transparent"
                    id="userMenuDropdown"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                >

                    <!-- INISIAL / FOTO PROFIL -->
                    <span class="user-initial" style="overflow:hidden;">
                        <?php if ($avatar_url): ?>
                            <img src="<?= htmlspecialchars($avatar_url, ENT_QUOTES, 'UTF-8'); ?>" alt="Foto" style="width:100%;height:100%;object-fit:cover;">
                        <?php else: ?>
                            <?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?>
                        <?php endif; ?>
                    </span>

                    <!-- INFORMASI PENGGUNA -->
                    <span class="user-profile-info text-start">

                        <span class="user-profile-name">
                            <?= htmlspecialchars($nama_user, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <small class="user-profile-role">
                            <?= htmlspecialchars(
                                ($role_user === 'admin')
                                    ? 'Administrator Akademik'
                                    : $label_role,
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </small>

                    </span>

                </button>

                <!-- DROPDOWN -->
                <ul
                    class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2"
                    aria-labelledby="userMenuDropdown"
                >

                    <!-- DATA PRIBADI ADMIN / SUPERADMIN -->
                    <?php if ($role_user === 'admin' || $role_user === 'superadmin'): ?>

                        <li>
                            <a
                                class="dropdown-item py-2"
                                href="<?= base_url('modules/users/profil.php'); ?>"
                            >
                                <i class="bi bi-person-circle me-2 text-primary"></i>
                                Data Pribadi
                            </a>
                        </li>

                    <?php endif; ?>

                    <!-- DROPDOWN SISWA -->
                    <?php if ($is_siswa): ?>

                        <li>
                            <a
                                class="dropdown-item py-2"
                                href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=profil'); ?>"
                            >
                                <i class="bi bi-person me-2 text-primary"></i>
                                Data Pribadi
                            </a>
                        </li>

                    <?php endif; ?>

                </ul>

            </div>

        </div>

    </header>

    <main class="content-body">

<style>
/* NAVBAR */
.app-navbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 70px;
}

/* NOTIFIKASI */
.navbar-notification {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #287E72;
    font-size: 20px;
    text-decoration: none;
    border-radius: 50%;
    transition: .2s ease;
}

.navbar-notification:hover {
    background: #E8FDFF;
    color: #173B38;
}

/* PROFIL */
.user-profile {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    text-decoration: none;
    padding: 5px;
    border-radius: 10px;
}

.user-profile:hover {
    background: #F5FBFA;
}

/* INISIAL FOTO */
.user-initial {
    width: 42px;
    height: 42px;
    min-width: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #98EDE1;
    color: #173B38;
    font-size: 16px;
    font-weight: 700;
}

/* INFORMASI PENGGUNA */
.user-profile-info {
    display: flex;
    flex-direction: column;
    line-height: 1.4;
}

.user-profile-name {
    color: #173B38;
    font-size: 13px;
    font-weight: 600;
}

.user-profile-role {
    color: #718582;
    font-size: 11px;
}

/* DROPDOWN */
.app-navbar .dropdown-menu {
    min-width: 190px;
    padding: 8px;
    margin-top: 10px !important;
    border: 1px solid #E2EFEC;
    border-radius: 12px;
    box-shadow: 0 8px 25px rgba(23, 59, 56, .08);
}

.app-navbar .dropdown-item {
    color: #173B38;
    font-size: 13px;
    padding: 10px 12px;
    border-radius: 8px;
}

.app-navbar .dropdown-item:hover {
    background: #E8FDFF;
}

.notif-dropdown-panel {
    width: 360px !important;
    max-width: 92vw !important;
    padding: 0 !important;
    overflow: hidden;
}

.notif-scroll-list {
    max-height: min(360px, 60dvh);
    overflow-y: auto;
    overscroll-behavior: contain;
}

.notif-dropdown-item {
    border-radius: 0 !important;
    padding: 12px 14px !important;
    transition: background .15s ease;
}

.notif-dropdown-item:hover {
    background: #f2fbf9 !important;
}

/* RESPONSIVE */
.sidebar-hamburger-btn {
    width: 40px;
    height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    border-radius: 10px;
    border-color: #d6e8e4 !important;
    color: #000000 !important;
    background: #ffffff;
}

.sidebar-hamburger-btn:hover {
    background: #E8FDFF !important;
    border-color: #98EDE1 !important;
}

@media (max-width: 575px) {

    .user-profile-info {
        display: none;
    }

    .user-initial {
        width: 34px;
        height: 34px;
        min-width: 34px;
    }

    .app-navbar .dropdown-menu {
        max-width: calc(100vw - 24px);
    }
}
</style>
