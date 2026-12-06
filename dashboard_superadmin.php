<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined("BASEPATH")) {
    define("BASEPATH", __DIR__);
}
require_once __DIR__ . "/config/helper.php";
require_once __DIR__ . "/config/koneksi.php";

// ==========================================
// KEAMANAN HALAMAN
// ==========================================
require_roles(["superadmin"]);

$nama = $_SESSION["nama_lengkap"] ?? "Super Administrator";
$current_page = "dashboard";
$page_title = "Dashboard Super Admin";

// ==========================================
// STATISTIK SISTEM AKTUAL DARI DATABASE
// ==========================================
global $pdo;

$userStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN role = 'superadmin' THEN 1 ELSE 0 END) AS superadmin,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admin,
        SUM(CASE WHEN role IN ('siswa', 'siswa_orang_tua') THEN 1 ELSE 0 END) AS siswa_ortu
    FROM users
")->fetch(PDO::FETCH_ASSOC) ?: [];

$totalPengguna   = (int)($userStats['total'] ?? 0);
$totalSuperAdmin = (int)($userStats['superadmin'] ?? 0);
$totalAdmin      = (int)($userStats['admin'] ?? 0);
$totalSiswaAkun  = (int)($userStats['siswa_ortu'] ?? 0);

$statSiswaTotal = (int)$pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn();
$statSiswaAktif = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE status_siswa = 'Aktif'")->fetchColumn();

$statKelasTotal = (int)$pdo->query("SELECT COUNT(*) FROM kelas")->fetchColumn();
$statKelasAktif = (int)$pdo->query("SELECT COUNT(*) FROM kelas WHERE status_kelas = 'Aktif'")->fetchColumn();

$statTutorTotal = (int)$pdo->query("SELECT COUNT(*) FROM tutor")->fetchColumn();
$statTutorAktif = (int)$pdo->query("SELECT COUNT(*) FROM tutor WHERE status_tutor = 'Aktif'")->fetchColumn();

$finSA                  = get_financial_summary($pdo);
$statPembayaranBerhasil = $finSA['total_pembayaran_terverifikasi'];
$statTransaksiBerhasil  = $finSA['cnt_berhasil'];
$statPembayaranMenunggu = $finSA['cnt_menunggu'];
$totalTagihanTunggakan  = $finSA['sisa_tagihan'];
$cntTagihanBelumLunas   = $finSA['tagihan_belum_lunas_count'];

// Aktivitas terbaru sistem dari database (maksimal 6 item)
$aktivitasTerbaru = [];
try {
    $aktivitasTerbaru = $pdo->query("
        SELECT tipe, judul, detail, status_label, waktu
        FROM (
            SELECT
                'pembayaran' AS tipe,
                CONCAT('Pembayaran ', pb.jenis_pembayaran) AS judul,
                CONCAT(COALESCE(s.nama_lengkap, 'Siswa'), ' • ', FORMAT(pb.jumlah_bayar, 0, 'id_ID'), ' (', pb.metode_pembayaran, ')') AS detail,
                pb.status_pembayaran AS status_label,
                COALESCE(pb.created_at, TIMESTAMP(pb.tanggal_bayar)) AS waktu
            FROM pembayaran pb
            LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
            LEFT JOIN siswa s ON s.id_siswa = COALESCE(pb.id_siswa, pd.id_siswa)

            UNION ALL

            SELECT
                'pendaftaran' AS tipe,
                CONCAT('Pendaftaran ', pd.nomor_registrasi) AS judul,
                CONCAT(s.nama_lengkap, ' • ', COALESCE(pk.nama_paket, 'Paket Belajar')) AS detail,
                pd.status_pendaftaran AS status_label,
                COALESCE(pd.created_at, TIMESTAMP(pd.tanggal_pendaftaran)) AS waktu
            FROM pendaftaran pd
            INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
            LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket

            UNION ALL

            SELECT
                'pengguna' AS tipe,
                CONCAT('Akun ', CASE u.role WHEN 'superadmin' THEN 'Super Admin' WHEN 'admin' THEN 'Admin' ELSE 'Siswa' END) AS judul,
                CONCAT(u.nama_lengkap, ' (@', u.username, ')') AS detail,
                u.status AS status_label,
                u.created_at AS waktu
            FROM users u
        ) AS log_aktivitas
        ORDER BY waktu DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Dashboard Super Admin activity query error: ' . $e->getMessage());
    $aktivitasTerbaru = [];
}

require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
require_once __DIR__ . "/includes/navbar.php";
?>

<style>
.sa-dashboard {
    --sa-ink: #000000;
    --sa-muted: #5a6c68;
    --sa-border: #dcece8;
    --sa-mint: #98EDE1;
    --sa-soft: #E8FDFF;
    --sa-accent: #287E72;
    width: 100%;
    max-width: 100%;
    color: var(--sa-ink);
    padding-bottom: 24px;
}

.sa-welcome-card {
    background: linear-gradient(120deg, #98EDE1 0%, #E8FDFF 100%);
    border: 1px solid #bfeae2;
    border-radius: 16px;
    padding: 22px 24px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
}

.sa-welcome-card h2 {
    margin: 0 0 4px;
    color: #000000;
    font-size: clamp(19px, 2vw, 24px);
    font-weight: 800;
}

.sa-welcome-card p {
    margin: 0;
    color: #173B38;
    font-size: 12px;
}

.sa-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border-radius: 999px;
    background: #ffffff;
    border: 1px solid #c5ece4;
    color: #000000;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

/* 4 KARTU STATISTIK UTAMA (KELAS & TUTOR TERPISAH) */
.sa-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.sa-stat-card {
    min-width: 0;
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 18px 16px;
    background: #ffffff;
    border: 1px solid var(--sa-border);
    border-radius: 14px;
    color: #000000;
    text-decoration: none;
    box-shadow: 0 4px 16px rgba(23, 59, 56, 0.04);
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}

.sa-stat-card:hover {
    color: #000000;
    border-color: #98EDE1;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(23, 59, 56, 0.08);
}

.sa-stat-icon {
    width: 44px;
    height: 44px;
    min-width: 44px;
    border-radius: 12px;
    background: #E8FDFF;
    border: 1px solid #bfeae2;
    color: #000000;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.sa-stat-body {
    min-width: 0;
    flex: 1;
}

.sa-stat-label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: var(--sa-muted);
    margin-bottom: 4px;
}

.sa-stat-value {
    display: block;
    font-size: clamp(20px, 2vw, 24px);
    font-weight: 800;
    color: #000000;
    line-height: 1.2;
}

.sa-stat-note {
    display: block;
    margin-top: 5px;
    font-size: 11px;
    color: var(--sa-muted);
}

/* PANEL BAWAH: PEMBAYARAN & AKTIVITAS TERBARU */
.sa-panels-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.sa-panel {
    min-width: 0;
    background: #ffffff;
    border: 1px solid var(--sa-border);
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 4px 16px rgba(23, 59, 56, 0.04);
    display: flex;
    flex-direction: column;
}

.sa-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #edf4f2;
}

.sa-panel-title {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: #000000;
    display: flex;
    align-items: center;
    gap: 8px;
}

.sa-panel-title i {
    color: var(--sa-accent);
    font-size: 16px;
}

.sa-panel-link {
    font-size: 11px;
    font-weight: 600;
    color: var(--sa-accent);
    text-decoration: none;
    white-space: nowrap;
}

.sa-panel-link:hover {
    text-decoration: underline;
    color: #173B38;
}

.sa-pay-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.sa-pay-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 15px;
    border-radius: 12px;
    background: #F8FCFB;
    border: 1px solid #e6f1ee;
}

.sa-pay-item.highlight {
    background: #E8FDFF;
    border-color: #98EDE1;
}

.sa-pay-item-label {
    font-size: 12px;
    font-weight: 600;
    color: #000000;
}

.sa-pay-item-sub {
    font-size: 11px;
    color: var(--sa-muted);
    margin-top: 2px;
}

.sa-pay-item-val {
    font-size: 15px;
    font-weight: 800;
    color: #000000;
    text-align: right;
    white-space: nowrap;
}

.sa-activity-list {
    display: flex;
    flex-direction: column;
}

.sa-activity-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #edf4f2;
}

.sa-activity-item:first-child {
    padding-top: 0;
}

.sa-activity-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.sa-activity-icon {
    width: 34px;
    height: 34px;
    min-width: 34px;
    border-radius: 10px;
    background: #E8FDFF;
    color: #000000;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.sa-activity-body {
    flex: 1;
    min-width: 0;
}

.sa-activity-title {
    font-size: 12px;
    font-weight: 700;
    color: #000000;
}

.sa-activity-detail {
    font-size: 11px;
    color: var(--sa-muted);
    margin-top: 2px;
    overflow-wrap: anywhere;
}

.sa-activity-meta {
    text-align: right;
    flex-shrink: 0;
}

.sa-activity-time {
    display: block;
    font-size: 10px;
    color: var(--sa-muted);
    margin-top: 4px;
}

@media (max-width: 1199px) {
    .sa-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 991px) {
    .sa-panels-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 576px) {
    .sa-welcome-card {
        padding: 18px 16px;
    }

    .sa-stats-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .sa-panel {
        padding: 16px 14px;
    }

    .sa-pay-item {
        flex-direction: column;
        align-items: flex-start;
    }

    .sa-pay-item-val {
        text-align: left;
    }

    .sa-activity-item {
        flex-wrap: wrap;
    }

    .sa-activity-meta {
        width: 100%;
        text-align: left;
        padding-left: 46px;
    }
}
</style>

<div class="sa-dashboard">

    <!-- SAPAAN RINGKAS -->
    <section class="sa-welcome-card">
        <div>
            <h2>Selamat Datang, <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>!</h2>
            <p>Ringkasan informasi utama sistem informasi Smart Education Parepare.</p>
        </div>
        <div class="sa-date-pill">
            <i class="bi bi-calendar3"></i>
            <span><?= htmlspecialchars(format_tanggal(date('Y-m-d'), true), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </section>

    <!-- 4 KARTU STATISTIK UTAMA (KELAS & TUTOR DIPISAH) -->
    <section class="sa-stats-grid" aria-label="Ringkasan Statistik Sistem">
        <a href="<?= base_url('modules/siswa/index.php'); ?>" class="sa-stat-card">
            <div class="sa-stat-icon">
                <i class="bi bi-mortarboard"></i>
            </div>
            <div class="sa-stat-body">
                <span class="sa-stat-label">Total Siswa</span>
                <strong class="sa-stat-value"><?= number_format($statSiswaTotal, 0, ',', '.'); ?> siswa</strong>
                <span class="sa-stat-note"><?= number_format($statSiswaAktif, 0, ',', '.'); ?> siswa berstatus aktif</span>
            </div>
        </a>

        <a href="<?= base_url('modules/users/index.php'); ?>" class="sa-stat-card">
            <div class="sa-stat-icon">
                <i class="bi bi-people"></i>
            </div>
            <div class="sa-stat-body">
                <span class="sa-stat-label">Total Pengguna</span>
                <strong class="sa-stat-value"><?= number_format($totalPengguna, 0, ',', '.'); ?> akun</strong>
                <span class="sa-stat-note"><?= $totalSuperAdmin; ?> Super Admin &bull; <?= $totalAdmin; ?> Admin &bull; <?= $totalSiswaAkun; ?> Siswa</span>
            </div>
        </a>

        <a href="<?= base_url('modules/kelas/index.php'); ?>" class="sa-stat-card">
            <div class="sa-stat-icon">
                <i class="bi bi-easel"></i>
            </div>
            <div class="sa-stat-body">
                <span class="sa-stat-label">Jumlah Kelas</span>
                <strong class="sa-stat-value"><?= number_format($statKelasAktif, 0, ',', '.'); ?> kelas</strong>
                <span class="sa-stat-note">Dari <?= number_format($statKelasTotal, 0, ',', '.'); ?> total kelas terdaftar</span>
            </div>
        </a>

        <a href="<?= base_url('modules/tutor/index.php'); ?>" class="sa-stat-card">
            <div class="sa-stat-icon">
                <i class="bi bi-person-badge"></i>
            </div>
            <div class="sa-stat-body">
                <span class="sa-stat-label">Tutor Aktif</span>
                <strong class="sa-stat-value"><?= number_format($statTutorAktif, 0, ',', '.'); ?> tutor</strong>
                <span class="sa-stat-note">Dari <?= number_format($statTutorTotal, 0, ',', '.'); ?> total tutor terdaftar</span>
            </div>
        </a>
    </section>

    <!-- RINGKASAN PEMBAYARAN & AKTIVITAS TERBARU SISTEM -->
    <section class="sa-panels-grid">

        <div class="sa-panel">
            <div class="sa-panel-header">
                <h3 class="sa-panel-title">
                    <i class="bi bi-wallet2"></i>
                    Ringkasan Pembayaran
                </h3>
                <a href="<?= base_url('modules/pembayaran/index.php'); ?>" class="sa-panel-link">
                    Kelola Pembayaran <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <div class="sa-pay-list">
                <div class="sa-pay-item highlight">
                    <div>
                        <div class="sa-pay-item-label">Pembayaran Terverifikasi</div>
                        <div class="sa-pay-item-sub"><?= number_format($statTransaksiBerhasil, 0, ',', '.'); ?> transaksi berstatus Berhasil</div>
                    </div>
                    <div class="sa-pay-item-val">Rp <?= number_format($statPembayaranBerhasil, 0, ',', '.'); ?></div>
                </div>

                <div class="sa-pay-item">
                    <div>
                        <div class="sa-pay-item-label">Sisa Tagihan Belum Lunas</div>
                        <div class="sa-pay-item-sub"><?= number_format($cntTagihanBelumLunas, 0, ',', '.'); ?> tagihan perlu diselesaikan</div>
                    </div>
                    <div class="sa-pay-item-val">Rp <?= number_format($totalTagihanTunggakan, 0, ',', '.'); ?></div>
                </div>

                <div class="sa-pay-item">
                    <div>
                        <div class="sa-pay-item-label">Menunggu Verifikasi Admin</div>
                        <div class="sa-pay-item-sub">Transaksi pembayaran yang perlu diperiksa</div>
                    </div>
                    <div class="sa-pay-item-val"><?= number_format($statPembayaranMenunggu, 0, ',', '.'); ?> transaksi</div>
                </div>
            </div>
        </div>

        <div class="sa-panel">
            <div class="sa-panel-header">
                <h3 class="sa-panel-title">
                    <i class="bi bi-activity"></i>
                    Aktivitas Terbaru Sistem
                </h3>
                <a href="<?= base_url('modules/notifikasi/index.php'); ?>" class="sa-panel-link">
                    Notifikasi <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if (!empty($aktivitasTerbaru)): ?>
                <div class="sa-activity-list">
                    <?php foreach ($aktivitasTerbaru as $akt): ?>
                        <?php
                        $iconCls = 'bi-bell';
                        if ($akt['tipe'] === 'pembayaran') {
                            $iconCls = 'bi-cash-coin';
                        } elseif ($akt['tipe'] === 'pendaftaran') {
                            $iconCls = 'bi-person-plus';
                        } elseif ($akt['tipe'] === 'pengguna') {
                            $iconCls = 'bi-person-check';
                        }

                        $stLow = strtolower((string)($akt['status_label'] ?? ''));
                        $badgeCls = 'bg-secondary-subtle text-dark';
                        if (in_array($stLow, ['berhasil', 'diterima', 'aktif'], true)) {
                            $badgeCls = 'bg-success-subtle text-success';
                        } elseif ($stLow === 'menunggu') {
                            $badgeCls = 'bg-warning-subtle text-warning-emphasis';
                        } elseif (in_array($stLow, ['ditolak', 'non-aktif'], true)) {
                            $badgeCls = 'bg-danger-subtle text-danger';
                        }
                        ?>
                        <div class="sa-activity-item">
                            <div class="sa-activity-icon">
                                <i class="bi <?= $iconCls; ?>"></i>
                            </div>
                            <div class="sa-activity-body">
                                <div class="sa-activity-title"><?= htmlspecialchars($akt['judul'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="sa-activity-detail"><?= htmlspecialchars($akt['detail'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                            <div class="sa-activity-meta">
                                <span class="badge <?= $badgeCls; ?>" style="font-size:10px;">
                                    <?= htmlspecialchars($akt['status_label'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="sa-activity-time">
                                    <?= !empty($akt['waktu']) ? htmlspecialchars(date('d/m/Y H:i', strtotime($akt['waktu'])), ENT_QUOTES, 'UTF-8') : '-'; ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">Belum ada aktivitas terbaru yang tercatat.</p>
            <?php endif; ?>
        </div>

    </section>

</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
