
<?php
/**
 * Sidebar Navigation
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__));
}

require_once __DIR__ . '/../config/helper.php';

$role = $_SESSION['role'] ?? '';
$current_page = $current_page ?? '';

$dash_url = ($role === 'superadmin')
    ? 'dashboard_superadmin.php'
    : (($role === 'admin')
        ? 'dashboard.php'
        : 'portal_siswa/dashboard_siswa.php');
?>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="app-sidebar" id="appSidebar">

    <!-- LOGO DAN IDENTITAS -->
    <div class="sidebar-brand">
        <button type="button" class="sidebar-close-btn d-lg-none" id="sidebarCloseBtn" aria-label="Tutup Menu">
            <i class="bi bi-x-lg"></i>
        </button>

        <div class="sidebar-brand-icon">
            <img
                src="<?= base_url('assets/images/logo.png') ?>"
                alt="Logo Smart Education"
                class="brand-logo"
            >
        </div>

        <div class="sidebar-brand-text">
            <h5>Smart Education</h5>
            <small>Bimbingan Belajar Parepare</small>
        </div>

    </div>

    <!-- MENU NAVIGASI -->
    <div class="sidebar-menu">

        <?php if ($role === 'superadmin' || $role === 'admin'): ?>

            <!-- MENU UTAMA -->
            <div class="sidebar-section-title">
                Menu Utama
            </div>

            <a href="<?= base_url($dash_url) ?>"
               class="sidebar-link <?= ($current_page === 'dashboard') ? 'active' : '' ?>">
                <i class="bi bi-house"></i>
                <span>Dashboard</span>
            </a>

            <?php if (has_permission('siswa', 'view')): ?>
            <a href="<?= base_url('modules/siswa/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'siswa') ? 'active' : '' ?>">
                <i class="bi bi-person"></i>
                <span>Data Siswa</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('paket', 'view')): ?>
            <a href="<?= base_url('modules/paket/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'paket') ? 'active' : '' ?>">
                <i class="bi bi-journal"></i>
                <span>Paket Belajar</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('tutor', 'view')): ?>
            <a href="<?= base_url('modules/tutor/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'tutor') ? 'active' : '' ?>">
                <i class="bi bi-person-badge"></i>
                <span>Data Tutor</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('ruangan', 'view')): ?>
            <a href="<?= base_url('modules/ruangan/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'ruangan') ? 'active' : '' ?>">
                <i class="bi bi-door-closed"></i>
                <span>Ruangan</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('kelas', 'view')): ?>
            <a href="<?= base_url('modules/kelas/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'kelas') ? 'active' : '' ?>">
                <i class="bi bi-house-door"></i>
                <span>Kelas</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('pembayaran', 'view')): ?>
            <a href="<?= base_url('modules/pembayaran/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'pembayaran') ? 'active' : '' ?>">
                <i class="bi bi-wallet"></i>
                <span>Pembayaran</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('rfm', 'view')): ?>
            <a href="<?= base_url('modules/rfm/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'rfm') ? 'active' : '' ?>">
                <i class="bi bi-bar-chart"></i>
                <span>Analisis RFM</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('penjadwalan', 'view')): ?>
            <a href="<?= base_url('modules/jadwal/index.php') ?>"
               class="sidebar-link <?= ($current_page === 'penjadwalan') ? 'active' : '' ?>">
                <i class="bi bi-clock"></i>
                <span>Penjadwalan Otomatis</span>
            </a>
            <?php endif; ?>

            <?php if (has_permission('informasi_jadwal', 'view')): ?>
            <a href="<?= base_url('modules/jadwal/informasi.php') ?>"
               class="sidebar-link <?= ($current_page === 'informasi_jadwal') ? 'active' : '' ?>">
                <i class="bi bi-calendar3"></i>
                <span>Informasi Jadwal</span>
            </a>
            <?php endif; ?>

            <!-- MENU PENGELOLAAN SISTEM (RBAC) -->
            <?php if (has_permission('users', 'view') || has_permission('administrator', 'view') || has_permission('hak_akses', 'view') || has_permission('pengaturan', 'view')): ?>

                <div class="sidebar-section-title">
                    Pengelolaan Sistem
                </div>

                <?php if (has_permission('users', 'view')): ?>
                <a href="<?= base_url('modules/users/index.php') ?>"
                   class="sidebar-link <?= ($current_page === 'users') ? 'active' : '' ?>">
                    <i class="bi bi-people"></i>
                    <span>Manajemen Pengguna</span>
                </a>
                <?php endif; ?>

                <?php if (has_permission('administrator', 'view')): ?>
                <a href="<?= base_url('modules/users/administrator.php') ?>"
                   class="sidebar-link <?= ($current_page === 'administrator') ? 'active' : '' ?>">
                    <i class="bi bi-person-gear"></i>
                    <span>Manajemen Administrator</span>
                </a>
                <?php endif; ?>

                <?php if (has_permission('hak_akses', 'view')): ?>
                <a href="<?= base_url('modules/users/hak_akses.php') ?>"
                   class="sidebar-link <?= ($current_page === 'hak_akses') ? 'active' : '' ?>">
                    <i class="bi bi-shield-lock"></i>
                    <span>Pengaturan Hak Akses</span>
                </a>
                <?php endif; ?>

                <?php if (has_permission('pengaturan', 'view')): ?>
                <a href="<?= base_url('modules/pengaturan/index.php') ?>"
                   class="sidebar-link <?= ($current_page === 'pengaturan') ? 'active' : '' ?>">
                    <i class="bi bi-sliders"></i>
                    <span>Pengaturan Sistem</span>
                </a>
                <?php endif; ?>

            <?php endif; ?>

        <?php elseif ($role === 'siswa' || $role === 'siswa_orang_tua'): ?>

            <!-- MENU UTAMA SISWA -->
            <div class="sidebar-section-title">
                Menu Utama
            </div>

            <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=dashboard') ?>"
               class="sidebar-link <?= ($current_page === 'dashboard') ? 'active' : '' ?>">
                <i class="bi bi-house"></i>
                <span>Dashboard</span>
            </a>

            <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=paket') ?>"
               class="sidebar-link <?= ($current_page === 'paket') ? 'active' : '' ?>">
                <i class="bi bi-journal"></i>
                <span>Paket Belajar</span>
            </a>

            <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=jadwal') ?>"
               class="sidebar-link <?= ($current_page === 'jadwal') ? 'active' : '' ?>">
                <i class="bi bi-calendar3"></i>
                <span>Informasi Jadwal</span>
            </a>

            <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=tagihan') ?>"
               class="sidebar-link <?= ($current_page === 'tagihan') ? 'active' : '' ?>">
                <i class="bi bi-receipt"></i>
                <span>Tagihan &amp; Pembayaran</span>
            </a>

            <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=pembayaran') ?>"
               class="sidebar-link <?= ($current_page === 'pembayaran_siswa' || $current_page === 'pembayaran' || $current_page === 'riwayatpembayaran') ? 'active' : '' ?>">
                <i class="bi bi-wallet"></i>
                <span>Riwayat Pembayaran</span>
            </a>

        <?php endif; ?>

        <!-- MENU AKUN -->
        <div class="sidebar-section-title account-title">
            Akun
        </div>

        <a href="<?= base_url('modules/auth/logout.php') ?>"
           class="sidebar-link logout-link">
            <i class="bi bi-box-arrow-right"></i>
            <span>Logout</span>
        </a>

    </div>
</aside>

<style>

/* =====================================
   SIDEBAR BRAND
===================================== */

.app-sidebar .sidebar-brand {
    position: relative;
    text-align: center;
    padding: 12px 10px 24px;
}

.app-sidebar .sidebar-close-btn {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.55);
    color: #000000;
    font-size: 16px;
    cursor: pointer;
    transition: background .2s ease;
}

.app-sidebar .sidebar-close-btn:hover {
    background: #E8FDFF;
}

.app-sidebar .sidebar-brand-icon {
    width: 58px;
    height: 58px;
    margin: 0 auto 10px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.app-sidebar .sidebar-brand-icon .brand-logo {
    width: 52px;
    height: 52px;
    object-fit: contain;
    border-radius: 50%;
}

.app-sidebar .sidebar-brand-text h5 {
    margin: 0 0 5px;
    color: #000000;
    font-size: 17px;
    font-weight: 800;
}

.app-sidebar .sidebar-brand-text small {
    color: #173B38;
    font-size: 11px;
}

/* =====================================
   SIDEBAR MENU
===================================== */

.app-sidebar .sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    justify-content: flex-start !important;
    align-items: stretch !important;
    gap: 3px !important;
    width: 100%;
    height: auto !important;
    padding: 0 12px 25px;
}

/* JUDUL KELOMPOK MENU */

.app-sidebar .sidebar-section-title {
    display: block;
    width: 100%;
    padding: 14px 12px 9px;
    color: #47746D;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* LINK MENU */

.app-sidebar .sidebar-menu > a.sidebar-link {
    display: flex !important;
    flex-direction: row !important;
    align-items: center !important;
    justify-content: flex-start !important;
    width: 100% !important;
    height: 42px !important;
    min-height: 42px !important;
    flex: 0 0 42px !important;
    padding: 8px 12px !important;
    margin: 0 !important;
    gap: 12px !important;
    border: none !important;
    border-radius: 10px;
    background: transparent;
    color: #000000;
    text-decoration: none;
    font-size: 12px !important;
    font-weight: 500 !important;
    line-height: 1.4 !important;
    white-space: nowrap !important;
    box-sizing: border-box !important;
    transition: background .2s ease, color .2s ease;
}

/* IKON MENU */

.app-sidebar .sidebar-menu > a.sidebar-link > i {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;

    width: 22px !important;
    min-width: 22px !important;
    height: auto !important;

    flex: 0 0 22px !important;

    padding: 0 !important;
    margin: 0 !important;

    background: transparent !important;

    font-size: 17px;
    line-height: 1;
}

/* TULISAN MENU */

.app-sidebar .sidebar-menu > a.sidebar-link > span {
    display: block !important;

    flex: 1 1 auto !important;
    min-width: 0;

    margin: 0 !important;
    padding: 0 !important;

    white-space: nowrap !important;
    overflow: hidden;
    text-overflow: ellipsis;

    line-height: 1.4;
    text-align: left;
}

/* HOVER DAN MENU AKTIF */

.app-sidebar .sidebar-menu > a.sidebar-link:hover,
.app-sidebar .sidebar-menu > a.sidebar-link.active {
    background: #E8FDFF !important;
    color: #000000 !important;
}

.app-sidebar .sidebar-menu > a.sidebar-link.active {
    font-weight: 600 !important;
}

/* LOGOUT */

.app-sidebar .sidebar-section-title.account-title {
    margin-top: 12px;
}

.app-sidebar .sidebar-menu > a.sidebar-link.logout-link {
    margin-top: 8px !important;
    color: #C83232;
}

.app-sidebar .sidebar-menu > a.sidebar-link.logout-link:hover {
    background: #FFF0F0 !important;
    color: #A93232 !important;
}

/* =====================================
   MOBILE DRAWER OVERLAY
===================================== */

.sidebar-overlay {
    display: none;
}

@media (max-width: 991px) {
    .sidebar-overlay {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(15, 35, 27, 0.48);
        z-index: 1040;
        opacity: 0;
        visibility: hidden;
        transition: opacity 0.25s ease, visibility 0.25s ease;
    }

    .sidebar-overlay.show {
        opacity: 1;
        visibility: visible;
    }

    .app-sidebar .sidebar-brand {
        padding-top: 14px;
    }
}

</style>
