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
$inisial = strtoupper(substr($nama, 0, 1));

// ==========================================
// MENGHITUNG JUMLAH PENGGUNA & STATISTIK SISTEM
// ==========================================
global $pdo;

$totalPengguna = 0;
$totalAdmin = 0;
$totalSiswaAkun = 0;
$totalSuperAdmin = 0;

$queryPengguna = mysqli_query(
    $conn,
    "SELECT role, COUNT(*) AS total
     FROM users
     GROUP BY role"
);

if ($queryPengguna) {
    while ($row = mysqli_fetch_assoc($queryPengguna)) {
        $role = strtolower(trim($row["role"] ?? ""));
        $jumlah = (int)$row["total"];
        $totalPengguna += $jumlah;

        if ($role === "admin") {
            $totalAdmin = $jumlah;
        } elseif ($role === "siswa" || $role === "siswa_orang_tua") {
            $totalSiswaAkun += $jumlah;
        } elseif ($role === "superadmin") {
            $totalSuperAdmin = $jumlah;
        }
    }
}

// Statistik entitas sistem aktual dari database
$statSiswaAktif     = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE status_siswa = 'Aktif'")->fetchColumn();
$statSiswaTotal     = (int)$pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn();
$statTutorAktif     = (int)$pdo->query("SELECT COUNT(*) FROM tutor WHERE status_tutor = 'Aktif'")->fetchColumn();
$statTutorTotal     = (int)$pdo->query("SELECT COUNT(*) FROM tutor")->fetchColumn();
$statKelasAktif     = (int)$pdo->query("SELECT COUNT(*) FROM kelas WHERE status_kelas = 'Aktif'")->fetchColumn();
$statPaketAktif     = (int)$pdo->query("SELECT COUNT(*) FROM paket_belajar WHERE LOWER(status) = 'aktif'")->fetchColumn();
$statPaketTotal     = (int)$pdo->query("SELECT COUNT(*) FROM paket_belajar")->fetchColumn();
$statRuanganAktif   = (int)$pdo->query("SELECT COUNT(*) FROM ruangan WHERE status_ruangan = 'Aktif'")->fetchColumn();
$statRuanganTotal   = (int)$pdo->query("SELECT COUNT(*) FROM ruangan")->fetchColumn();
$statKapasitasRuang = (int)$pdo->query("SELECT COALESCE(SUM(kapasitas), 0) FROM ruangan WHERE status_ruangan = 'Aktif'")->fetchColumn();
$statJadwalAktif    = (int)$pdo->query("SELECT COUNT(*) FROM jadwal WHERE status_jadwal = 'Aktif'")->fetchColumn();
$statAnggotaKelas   = (int)$pdo->query("SELECT COUNT(*) FROM anggota_kelas ak INNER JOIN kelas k ON k.id_kelas = ak.id_kelas WHERE k.status_kelas = 'Aktif'")->fetchColumn();

// Statistik pembayaran & tagihan aktual: Sisa Tagihan = Total Tagihan - Total Pembayaran Terverifikasi
$finSA                  = get_financial_summary($pdo);
$statPembayaranBerhasil = $finSA['total_pembayaran_terverifikasi'];
$statTransaksiBerhasil  = $finSA['cnt_berhasil'];
$statPembayaranMenunggu = $finSA['cnt_menunggu'];
$totalTagihanTunggakan  = $finSA['sisa_tagihan'];
$cntTagihanBelumLunas   = $finSA['tagihan_belum_lunas_count'];

// Ringkasan RFM (Semua Waktu)
$rfmDist = ['Pembayar Rutin' => 0, 'Perlu Pengingat' => 0, 'Berisiko' => 0];
$stmtRfmSA = $pdo->query("SELECT segmentasi, COUNT(*) AS cnt FROM analisis_rfm WHERE periode_analisis = 'Semua Waktu' GROUP BY segmentasi");
while ($rRfm = $stmtRfmSA->fetch(PDO::FETCH_ASSOC)) {
    $seg = strtolower((string)$rRfm['segmentasi']);
    if (strpos($seg, 'rutin') !== false) {
        $rfmDist['Pembayar Rutin'] += (int)$rRfm['cnt'];
    } elseif (strpos($seg, 'pengingat') !== false) {
        $rfmDist['Perlu Pengingat'] += (int)$rRfm['cnt'];
    } elseif (strpos($seg, 'risiko') !== false) {
        $rfmDist['Berisiko'] += (int)$rRfm['cnt'];
    }
}

// Pemantauan Paket Belajar, Jadwal & Audit Konflik untuk Super Admin
$monitoringPaketList = $pdo->query("
    SELECT
        p.id_paket, p.kode_paket, p.nama_paket, p.jenjang, p.harga, p.status,
        COUNT(DISTINCT CASE WHEN k.status_kelas = 'Aktif' THEN k.id_kelas END) AS jumlah_kelas_aktif,
        COUNT(DISTINCT CASE WHEN j.status_jadwal = 'Aktif' THEN j.id_jadwal END) AS jumlah_jadwal_aktif,
        COUNT(DISTINCT pd.id_siswa) AS jumlah_pendaftar
    FROM paket_belajar p
    LEFT JOIN kelas k ON k.id_paket = p.id_paket
    LEFT JOIN jadwal j ON j.id_kelas = k.id_kelas
    LEFT JOIN pendaftaran pd ON pd.id_paket = p.id_paket
    GROUP BY p.id_paket, p.kode_paket, p.nama_paket, p.jenjang, p.harga, p.status
    ORDER BY FIELD(p.jenjang, 'TK','SD','SMP','SMA','Semua'), p.nama_paket ASC
")->fetchAll(PDO::FETCH_ASSOC);

$monitoringJadwalList = $pdo->query("
    SELECT
        j.id_jadwal, j.kode_jadwal, j.hari, j.jam_mulai, j.jam_selesai, j.metode_pembuatan,
        k.nama_kelas, k.kode_kelas,
        pb.nama_paket, pb.jenjang,
        t.nama_tutor,
        r.nama_ruangan, r.kapasitas,
        (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS total_siswa
    FROM jadwal j
    INNER JOIN kelas k ON k.id_kelas = j.id_kelas
    LEFT JOIN paket_belajar pb ON pb.id_paket = k.id_paket
    INNER JOIN tutor t ON t.id_tutor = j.id_tutor
    INNER JOIN ruangan r ON r.id_ruangan = j.id_ruangan
    WHERE j.status_jadwal = 'Aktif'
    ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

$konflikJadwalSA = audit_jadwal_conflicts($pdo);

// ==========================================
// DATA GRAFIK PENGGUNA
// ==========================================

$labelRole = ["Super Admin", "Admin", "Siswa/Orang Tua"];

$dataRole = [
    $totalSuperAdmin,
    $totalAdmin,
    $totalSiswaAkun
];

$labelJSON = json_encode($labelRole);
$dataJSON = json_encode($dataRole);

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard Super Admin - Smart Education</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: "Poppins", sans-serif;
}

:root {
    --primary: #98EDE1;
    --secondary: #E8FDFF;
    --dark: #173B38;
    --accent: #287E72;
    --text: #172B2A;
    --muted: #718582;
    --border: #E2EFEC;
    --shadow: 0 5px 22px rgba(33, 105, 93, .06);
}

body {
    min-height: 100vh;
    background: #F6FBFA;
    color: var(--text);
}

/* SIDEBAR */

/* SIDEBAR */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 270px;
    height: 100vh;
    background: var(--primary);
    padding: 24px 0;
    overflow-y: auto;
    overflow-x: hidden;
    z-index: 100;
    border-radius: 0 18px 18px 0;
}

.brand {
    text-align: center;
    padding: 4px 15px 30px;
}

.brand img {
    width: 58px;
    height: 58px;
    object-fit: contain;
    margin-bottom: 8px;
}

.brand h2 {
    color: var(--dark);
    font-size: 18px;
    font-weight: 800;
}

.brand p {
    color: #315E57;
    font-size: 10px;
    margin-top: 3px;
}

.menu {
    padding: 0 10px;
    width: 100%;
}

.menu-title {
    padding: 12px 14px 8px;
    color: #47746D;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.menu a {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: flex-start;
    width: 100%;
    min-height: 45px;
    padding: 10px 12px;
    margin-bottom: 5px;
    border-radius: 9px;
    gap: 12px;
    color: #173B38;
    text-decoration: none;
    font-size: 12px;
    font-weight: 500;
    white-space: nowrap;
    transition: .2s;
}

.menu a span:not(.menu-icon) {
    display: block;
    flex: 1;
    white-space: nowrap;
    word-break: normal;
    overflow-wrap: normal;
    text-align: left;
}

.menu-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    min-width: 22px;
    flex: 0 0 22px;
    text-align: center;
    font-size: 18px;
}

.menu a:hover,
.menu a.active {
    background: var(--secondary);
    color: #176D63;
}

.menu a.disabled {
    opacity: .65;
    cursor: default;
}

.menu a.logout {
    color: #A93232;
    margin-top: 18px;
}

/* KONTEN */

.main-content {
    width: calc(100% - 270px);
    min-height: 100vh;
    margin-left: 270px;
    padding: 0 30px 35px;
}

/* HEADER */

.topbar {
    height: 82px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 25px;
    margin: 0 -30px 28px;
    background: white;
    border-bottom: 1px solid var(--border);
    box-shadow: 0 3px 14px rgba(30, 80, 72, .035);
}

.topbar-title {
    color: var(--dark);
    font-size: 19px;
    font-weight: 700;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.top-profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

.top-avatar {
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #DDF7EF;
    color: var(--accent);
    font-weight: 700;
}

.top-profile-text strong {
    display: block;
    color: var(--dark);
    font-size: 11px;
}

.top-profile-text span {
    display: block;
    color: var(--muted);
    font-size: 10px;
}

/* SAMBUTAN */

.welcome {
    margin-bottom: 25px;
}

.welcome h1 {
    color: var(--dark);
    font-size: clamp(23px, 2vw, 29px);
    margin-bottom: 6px;
}

.welcome p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
}

/* STATISTIK */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 23px;
}

.stat-card {
    min-height: 135px;
    padding: 20px 14px;
    border-radius: 16px;
    background: white;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    transition: .2s;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.stat-icon {
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 9px;
    border-radius: 10px;
    background: var(--secondary);
    color: var(--accent);
    font-size: 19px;
}

.stat-card h3 {
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 12px;
    font-weight: 500;
}

.number {
    color: var(--dark);
    font-size: 25px;
    font-weight: 700;
}

/* BAGIAN GRAFIK DAN INFORMASI */

.content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.content-card {
    min-width: 0;
    min-height: 360px;
    padding: 24px;
    border-radius: 17px;
    background: white;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
}

.card-heading {
    margin-bottom: 22px;
}

.card-heading h2 {
    color: var(--dark);
    font-size: 15px;
    font-weight: 600;
}

.card-heading p {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 270px;
}

/* HAK AKSES */

.role-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.role-item {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 14px;
    background: #F7FCFA;
    border: 1px solid var(--border);
    border-radius: 12px;
}

.role-icon {
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--secondary);
    color: var(--accent);
    font-size: 18px;
}

.role-info h3 {
    color: var(--dark);
    font-size: 12px;
    margin-bottom: 4px;
}

.role-info p {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

/* INFORMASI SISTEM */

.info-card {
    padding: 21px 23px;
    border-radius: 16px;
    background: white;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
}

.info-card h2 {
    color: var(--dark);
    font-size: 15px;
    margin-bottom: 10px;
}

.info-card p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

.footer {
    margin-top: 25px;
    color: var(--muted);
    text-align: center;
    font-size: 10px;
}

/* RESPONSIVE */

/* RESPONSIVE */

@media (max-width: 1150px) {
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .sidebar {
        width: 68px;
    }

    .brand {
        padding: 4px 5px 22px;
    }

    .brand img {
        width: 42px;
        height: 42px;
    }

    .brand h2,
    .brand p,
    .menu a span:not(.menu-icon),
    .menu-title {
        display: none;
    }

    .menu {
        padding: 0 7px;
    }

    .menu a {
        justify-content: center;
        padding: 10px 4px;
    }

    .main-content {
        width: calc(100% - 68px);
        margin-left: 68px;
        padding: 0 12px 24px;
    }

    .topbar {
        height: 68px;
        margin: 0 -12px 22px;
        padding: 0 12px;
    }

    .topbar-title {
        font-size: 14px;
    }

    .top-profile-text strong,
    .top-profile-text span {
        font-size: 9px;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        min-height: 110px;
        padding: 13px 7px;
    }

    .stat-card h3 {
        font-size: 10px;
    }

    .number {
        font-size: 21px;
    }

    .content-card {
        padding: 17px 13px;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">
        <img src="assets/images/logo.png" alt="Logo Smart Education">
        <h2>Smart Education</h2>
        <p>Bimbingan Belajar Parepare</p>
    </div>

    <nav class="menu">

    <div class="menu-title">Menu Utama</div>

    <a href="dashboard_superadmin.php" class="active">
        <span class="menu-icon">⌂</span>
        <span>Dashboard</span>
    </a>

    <div class="menu-title">Pengelolaan Sistem</div>

    <a href="modules/users/index.php">
        <span class="menu-icon"><i class="bi bi-people"></i></span>
        <span>Manajemen Pengguna</span>
    </a>

    <a href="modules/users/administrator.php">
        <span class="menu-icon"><i class="bi bi-person-gear"></i></span>
        <span>Manajemen Administrator</span>
    </a>

    <a href="modules/users/hak_akses.php">
        <span class="menu-icon"><i class="bi bi-shield-lock"></i></span>
        <span>Pengaturan Hak Akses</span>
    </a>

    <a href="modules/pengaturan/index.php">
        <span class="menu-icon"><i class="bi bi-sliders"></i></span>
        <span>Pengaturan Sistem</span>
    </a>

    <div class="menu-title">Pemantauan Data</div>

    <?php if (has_permission('siswa', 'view')): ?>
    <a href="modules/siswa/index.php">
        <span class="menu-icon"><i class="bi bi-person-vcard"></i></span>
        <span>Data Siswa</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('pendaftaran', 'view')): ?>
    <a href="modules/pendaftaran/index.php">
        <span class="menu-icon"><i class="bi bi-clipboard-check"></i></span>
        <span>Data Pendaftaran</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('tutor', 'view')): ?>
    <a href="modules/tutor/index.php">
        <span class="menu-icon"><i class="bi bi-person-badge"></i></span>
        <span>Data Tutor</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('paket', 'view')): ?>
    <a href="modules/paket/index.php">
        <span class="menu-icon"><i class="bi bi-journal-bookmark"></i></span>
        <span>Paket Belajar</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('ruangan', 'view')): ?>
    <a href="modules/ruangan/index.php">
        <span class="menu-icon"><i class="bi bi-door-closed"></i></span>
        <span>Data Ruangan</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('kelas', 'view')): ?>
    <a href="modules/kelas/index.php">
        <span class="menu-icon"><i class="bi bi-easel"></i></span>
        <span>Data Kelas</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('penjadwalan', 'view')): ?>
    <a href="modules/jadwal/index.php">
        <span class="menu-icon"><i class="bi bi-cpu"></i></span>
        <span>Penjadwalan Otomatis</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('informasi_jadwal', 'view')): ?>
    <a href="modules/jadwal/informasi.php">
        <span class="menu-icon"><i class="bi bi-calendar3"></i></span>
        <span>Jadwal Belajar</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('pembayaran', 'view')): ?>
    <a href="modules/pembayaran/index.php">
        <span class="menu-icon"><i class="bi bi-wallet2"></i></span>
        <span>Tagihan &amp; Pembayaran</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('rfm', 'view')): ?>
    <a href="modules/rfm/index.php">
        <span class="menu-icon"><i class="bi bi-bar-chart"></i></span>
        <span>Analisis RFM</span>
    </a>
    <?php endif; ?>

    <div class="menu-title">Akun</div>

    <a href="modules/auth/logout.php" class="logout">
        <span class="menu-icon">⇥</span>
        <span>Logout</span>
    </a>

</nav>

</aside>


<!-- KONTEN UTAMA -->

<main class="main-content">

    <!-- HEADER -->

    <header class="topbar">

        <div class="topbar-title">
            Dashboard Super Admin
        </div>

        <div class="topbar-right">

            <div class="top-profile">

                <div class="top-avatar">
                    <?= htmlspecialchars($inisial); ?>
                </div>

                <div class="top-profile-text">
                    <strong><?= htmlspecialchars($nama); ?></strong>
                    <span>Super Admin</span>
                </div>

            </div>

        </div>

    </header>


    <!-- SAMBUTAN -->

    <section class="welcome">

        <h1>Selamat Datang, Super Admin!</h1>

        <p>
            Kelola akun pengguna, atur hak akses, dan pantau
            pengelolaan sistem Smart Education Parepare.
        </p>

    </section>


    <!-- KARTU KHUSUS TOTAL PENGGUNA -->
    <?php
    $pctSA  = $totalPengguna > 0 ? round(($totalSuperAdmin / $totalPengguna) * 100, 1) : 0;
    $pctAdm = $totalPengguna > 0 ? round(($totalAdmin / $totalPengguna) * 100, 1) : 0;
    $pctSis = $totalPengguna > 0 ? round(($totalSiswaAkun / $totalPengguna) * 100, 1) : 0;
    ?>
    <section style="background:linear-gradient(135deg,#173B38 0%,#246E64 60%,#287E72 100%);color:#fff;border-radius:18px;padding:24px;margin-bottom:23px;box-shadow:0 12px 28px rgba(23,59,56,.15);">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:18px;">
            <div style="min-width:220px;">
                <div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#98EDE1;font-weight:700;margin-bottom:6px;">
                    <i class="bi bi-people-fill"></i> Total Pengguna Sistem
                </div>
                <div style="font-size:38px;font-weight:800;line-height:1.1;color:#98EDE1;">
                    <?= number_format($totalPengguna, 0, ',', '.'); ?>
                    <span style="font-size:14px;font-weight:500;color:#E8FDFF;">Akun Terdaftar</span>
                </div>
                <p style="font-size:11px;color:#CBEAE5;margin-top:6px;">
                    Rincian akun aktif dan terdaftar berdasarkan peran di database.
                </p>
                <div style="height:9px;border-radius:999px;background:rgba(255,255,255,.16);overflow:hidden;display:flex;margin-top:12px;max-width:340px;">
                    <div style="width:<?= $pctSA; ?>%;background:#FFD166;" title="Super Admin"></div>
                    <div style="width:<?= $pctAdm; ?>%;background:#4CC9F0;" title="Admin"></div>
                    <div style="width:<?= $pctSis; ?>%;background:#98EDE1;" title="Siswa/Orang Tua"></div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(3,minmax(140px,1fr));gap:12px;flex:1;">
                <a href="modules/users/index.php?role=superadmin" style="text-decoration:none;color:#fff;background:rgba(255,255,255,.12);border:1px solid rgba(152,237,225,.28);border-radius:14px;padding:15px;">
                    <div style="font-size:11px;color:#FFD166;font-weight:600;margin-bottom:6px;"><i class="bi bi-shield-fill-check"></i> Super Admin</div>
                    <div style="font-size:26px;font-weight:800;"><?= number_format($totalSuperAdmin, 0, ',', '.'); ?></div>
                    <div style="font-size:10px;color:#DDF7F3;"><?= $pctSA; ?>% dari total akun</div>
                </a>

                <a href="modules/users/administrator.php" style="text-decoration:none;color:#fff;background:rgba(255,255,255,.12);border:1px solid rgba(152,237,225,.28);border-radius:14px;padding:15px;">
                    <div style="font-size:11px;color:#4CC9F0;font-weight:600;margin-bottom:6px;"><i class="bi bi-person-gear"></i> Admin</div>
                    <div style="font-size:26px;font-weight:800;"><?= number_format($totalAdmin, 0, ',', '.'); ?></div>
                    <div style="font-size:10px;color:#DDF7F3;"><?= $pctAdm; ?>% dari total akun</div>
                </a>

                <a href="modules/users/index.php?role=siswa_orang_tua" style="text-decoration:none;color:#fff;background:rgba(255,255,255,.12);border:1px solid rgba(152,237,225,.28);border-radius:14px;padding:15px;">
                    <div style="font-size:11px;color:#98EDE1;font-weight:600;margin-bottom:6px;"><i class="bi bi-mortarboard-fill"></i> Siswa/Orang Tua</div>
                    <div style="font-size:26px;font-weight:800;"><?= number_format($totalSiswaAkun, 0, ',', '.'); ?></div>
                    <div style="font-size:10px;color:#DDF7F3;"><?= $pctSis; ?>% dari total akun</div>
                </a>
            </div>
        </div>
    </section>


    <!-- STATISTIK SISTEM AKTUAL -->

    <section class="stats">

        <a href="modules/siswa/index.php" class="stat-card" style="text-decoration:none;">
            <div class="stat-icon"><i class="bi bi-person-vcard"></i></div>
            <h3>Total Siswa</h3>
            <div class="number"><?= number_format($statSiswaTotal, 0, ',', '.'); ?></div>
            <small style="color:var(--muted);font-size:10px;margin-top:4px;"><?= number_format($statSiswaAktif, 0, ',', '.'); ?> Siswa Aktif</small>
        </a>

        <a href="modules/paket/index.php" class="stat-card" style="text-decoration:none;">
            <div class="stat-icon"><i class="bi bi-journal-bookmark"></i></div>
            <h3>Paket Belajar Aktif</h3>
            <div class="number"><?= number_format($statPaketAktif, 0, ',', '.'); ?></div>
            <small style="color:var(--muted);font-size:10px;margin-top:4px;">Dari <?= number_format($statPaketTotal, 0, ',', '.'); ?> total paket &bull; Kelola</small>
        </a>

        <a href="modules/ruangan/index.php" class="stat-card" style="text-decoration:none;">
            <div class="stat-icon"><i class="bi bi-door-open"></i></div>
            <h3>Ruangan Aktif</h3>
            <div class="number"><?= number_format($statRuanganAktif, 0, ',', '.'); ?></div>
            <small style="color:var(--muted);font-size:10px;margin-top:4px;"><?= number_format($statKapasitasRuang, 0, ',', '.'); ?> kursi (<?= number_format($statRuanganTotal, 0, ',', '.'); ?> total)</small>
        </a>

        <a href="modules/kelas/index.php" class="stat-card" style="text-decoration:none;">
            <div class="stat-icon"><i class="bi bi-easel"></i></div>
            <h3>Kelas &amp; Tutor Aktif</h3>
            <div class="number"><?= number_format($statKelasAktif, 0, ',', '.'); ?> / <?= number_format($statTutorAktif, 0, ',', '.'); ?></div>
            <small style="color:var(--muted);font-size:10px;margin-top:4px;"><?= number_format($statAnggotaKelas, 0, ',', '.'); ?> Anggota &bull; <?= number_format($statJadwalAktif, 0, ',', '.'); ?> Jadwal</small>
        </a>

    </section>


    <!-- RINGKASAN KEUANGAN & RFM -->

    <section class="content-grid">

        <div class="content-card" style="min-height:auto;">
            <div class="card-heading">
                <h2>Ringkasan Sisa Tagihan &amp; Pembayaran</h2>
                <p>Sisa Tagihan = Total Tagihan &minus; Total Pembayaran Terverifikasi (Berhasil).</p>
            </div>

            <div class="role-list">
                <div class="role-item" style="border-left:4px solid #E65100;">
                    <div class="role-icon" style="background:#FFF3E0;color:#E65100;"><i class="bi bi-exclamation-circle"></i></div>
                    <div class="role-info">
                        <h3>Sisa Tagihan Belum Lunas (<?= number_format($cntTagihanBelumLunas, 0, ',', '.'); ?> tagihan)</h3>
                        <p style="font-size:16px;font-weight:800;color:#BF360C;margin-top:2px;">
                            Rp <?= number_format($totalTagihanTunggakan, 0, ',', '.'); ?>
                        </p>
                        <p>Pembayaran menunggu verifikasi: <strong><?= number_format($statPembayaranMenunggu, 0, ',', '.'); ?></strong> transaksi (belum dihitung lunas).</p>
                    </div>
                </div>

                <div class="role-item" style="border-left:4px solid #287E72;">
                    <div class="role-icon"><i class="bi bi-cash-coin"></i></div>
                    <div class="role-info">
                        <h3>Total Pembayaran Terverifikasi (<?= number_format($statTransaksiBerhasil, 0, ',', '.'); ?> Transaksi)</h3>
                        <p style="font-size:15px;font-weight:700;color:var(--dark);margin-top:2px;">
                            Rp <?= number_format($statPembayaranBerhasil, 0, ',', '.'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-card" style="min-height:auto;">
            <div class="card-heading">
                <h2>Pemantauan Segmentasi RFM</h2>
                <p>Distribusi perilaku pembayaran siswa periode Semua Waktu.</p>
            </div>

            <div class="role-list">
                <div class="role-item">
                    <div class="role-icon"><i class="bi bi-award"></i></div>
                    <div class="role-info">
                        <h3>Pembayar Rutin (Skor 8–9)</h3>
                        <p style="font-size:14px;font-weight:700;color:var(--dark);"><?= number_format($rfmDist['Pembayar Rutin'], 0, ',', '.'); ?> Siswa</p>
                    </div>
                </div>

                <div class="role-item">
                    <div class="role-icon"><i class="bi bi-bell"></i></div>
                    <div class="role-info">
                        <h3>Perlu Pengingat (Skor 5–7)</h3>
                        <p style="font-size:14px;font-weight:700;color:var(--dark);"><?= number_format($rfmDist['Perlu Pengingat'], 0, ',', '.'); ?> Siswa</p>
                    </div>
                </div>

                <div class="role-item">
                    <div class="role-icon"><i class="bi bi-exclamation-triangle"></i></div>
                    <div class="role-info">
                        <h3>Berisiko (Skor 3–4)</h3>
                        <p style="font-size:14px;font-weight:700;color:var(--dark);"><?= number_format($rfmDist['Berisiko'], 0, ',', '.'); ?> Siswa</p>
                    </div>
                </div>
            </div>
        </div>

    </section>


    <!-- GRAFIK DAN HAK AKSES -->

    <section class="content-grid">

        <!-- GRAFIK PENGGUNA -->

        <div class="content-card">

            <div class="card-heading">

                <h2>Distribusi Pengguna</h2>

                <p>
                    Perbandingan jumlah akun berdasarkan peran pengguna.
                </p>

            </div>

            <div class="chart-container">
                <canvas id="grafikPengguna"></canvas>
            </div>

        </div>


        <!-- INFORMASI HAK AKSES -->

        <div class="content-card">

            <div class="card-heading">

                <h2>Pengawasan Hak Akses</h2>

                <p>
                    Ringkasan tanggung jawab setiap peran dalam sistem.
                </p>

            </div>

            <div class="role-list">

                <div class="role-item">

                    <div class="role-icon">★</div>

                    <div class="role-info">

                        <h3>Super Admin</h3>

                        <p>
                            Mengelola akun pengguna, mengatur hak akses,
                            dan mengawasi keseluruhan sistem.
                        </p>

                    </div>

                </div>


                <div class="role-item">

                    <div class="role-icon">♧</div>

                    <div class="role-info">

                        <h3>Admin</h3>

                        <p>
                            Mengelola data siswa, paket belajar, tutor,
                            ruangan, kelas, pembayaran, RFM, dan jadwal.
                        </p>

                    </div>

                </div>


                <div class="role-item">

                    <div class="role-icon">♙</div>

                    <div class="role-info">

                        <h3>Siswa/Orang Tua</h3>

                        <p>
                            Mengakses informasi data pribadi, paket belajar,
                            jadwal, tagihan, dan riwayat pembayaran.
                        </p>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- PEMANTAUAN PAKET BELAJAR, JADWAL & AUDIT KONFLIK -->

    <section class="content-card" style="min-height:auto;margin-bottom:24px;">
        <div class="card-heading" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
                <h2>Audit Konflik &amp; Pemantauan Penjadwalan</h2>
                <p>Verifikasi otomatis aturan tutor, ruangan, siswa, kapasitas, dan kesesuaian paket belajar.</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a href="modules/jadwal/index.php" style="padding:8px 14px;border-radius:8px;background:#E8FDFF;color:#173B38;font-size:12px;font-weight:600;text-decoration:none;border:1px solid #bcece4;">
                    <i class="bi bi-cpu"></i> Hasil CSP Backtracking
                </a>
                <a href="modules/jadwal/informasi.php" style="padding:8px 14px;border-radius:8px;background:#287E72;color:#fff;font-size:12px;font-weight:600;text-decoration:none;">
                    <i class="bi bi-calendar3"></i> Semua Jadwal
                </a>
            </div>
        </div>

        <?php if (empty($konflikJadwalSA)): ?>
            <div style="padding:14px 16px;border-radius:10px;background:#E8F7F4;border:1px solid #98EDE1;color:#173B38;font-size:12px;margin-bottom:16px;">
                <strong><i class="bi bi-shield-check"></i> Status Audit: 0 Konflik Terdeteksi.</strong>
                Seluruh <?= number_format($statJadwalAktif, 0, ',', '.'); ?> jadwal aktif bebas bentrok tutor, ruangan, siswa, dan kapasitas.
            </div>
        <?php else: ?>
            <div style="padding:14px 16px;border-radius:10px;background:#FFECEC;border:1px solid #f5b7b1;color:#9B3939;font-size:12px;margin-bottom:16px;">
                <strong><i class="bi bi-exclamation-triangle-fill"></i> Ditemukan <?= count($konflikJadwalSA); ?> Konflik Jadwal:</strong>
                <ul style="margin:6px 0 0 18px;">
                    <?php foreach ($konflikJadwalSA as $kf): ?>
                        <li><strong>[<?= htmlspecialchars($kf['jenis']); ?>]</strong> <?= htmlspecialchars($kf['detail']); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                <thead>
                    <tr style="background:#E8F7F4;color:#173B38;text-align:left;">
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Kelas</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Paket</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Tutor</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Ruangan</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Hari &amp; Jam</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Siswa / Kapasitas</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Metode</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($monitoringJadwalList)): ?>
                        <tr><td colspan="7" style="padding:14px;text-align:center;color:var(--muted);">Belum ada jadwal aktif tersimpan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($monitoringJadwalList as $mj): ?>
                            <tr>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><strong><?= htmlspecialchars($mj['nama_kelas']); ?></strong><small style="display:block;color:var(--muted);font-size:10px;"><?= htmlspecialchars($mj['kode_jadwal'] ?? '-'); ?> &bull; <?= htmlspecialchars($mj['kode_kelas'] ?? '-'); ?></small></td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mj['nama_paket'] ?? '-'); ?> (<?= htmlspecialchars($mj['jenjang'] ?? '-'); ?>)</td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mj['nama_tutor']); ?></td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mj['nama_ruangan']); ?></td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mj['hari']); ?>, <?= substr((string)$mj['jam_mulai'], 0, 5); ?> - <?= substr((string)$mj['jam_selesai'], 0, 5); ?> WITA</td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= (int)$mj['total_siswa']; ?> / <?= (int)$mj['kapasitas']; ?></td>
                                <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mj['metode_pembuatan']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="content-card" style="min-height:auto;margin-bottom:24px;">
        <div class="card-heading" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
                <h2>Pemantauan Paket Belajar &amp; Ketersediaan Kelas</h2>
                <p>Ringkasan paket belajar, jumlah pendaftar, kelas aktif, dan jadwal tersedia.</p>
            </div>
            <a href="modules/paket/index.php" style="padding:8px 14px;border-radius:8px;background:#E8FDFF;color:#173B38;font-size:12px;font-weight:600;text-decoration:none;border:1px solid #bcece4;">
                <i class="bi bi-journal-bookmark"></i> Lihat Modul Paket
            </a>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                <thead>
                    <tr style="background:#E8F7F4;color:#173B38;text-align:left;">
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Paket Belajar</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Jenjang</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Program</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Harga/Bulan</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Kelas / Jadwal Aktif</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Pendaftar</th>
                        <th style="padding:10px;border-bottom:1px solid #dcefeb;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($monitoringPaketList as $mp): ?>
                        <tr>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><strong><?= htmlspecialchars($mp['nama_paket']); ?></strong><small style="display:block;color:var(--muted);font-size:10px;"><?= htmlspecialchars($mp['kode_paket'] ?? '-'); ?></small></td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mp['jenjang']); ?></td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars(derive_program_by_paket($mp['nama_paket'])); ?></td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= format_rupiah($mp['harga']); ?></td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= (int)$mp['jumlah_kelas_aktif']; ?> Kelas / <?= (int)$mp['jumlah_jadwal_aktif']; ?> Jadwal</td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= (int)$mp['jumlah_pendaftar']; ?> Siswa</td>
                            <td style="padding:10px;border-bottom:1px solid #eef5f3;"><?= htmlspecialchars($mp['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>


    <!-- INFORMASI PENGELOLAAN -->

    <section class="info-card">

        <h2>Informasi Pengelolaan Sistem</h2>

        <p>
            Dashboard ini digunakan oleh Super Admin untuk memantau
            jumlah akun yang terdaftar dan pembagian peran pengguna.
            Pengelolaan akun, perubahan informasi pengguna, serta
            pengaturan hak akses dilakukan melalui modul manajemen
            pengguna yang akan dikembangkan sesuai kebutuhan sistem.
        </p>

    </section>


    <div class="footer">
        © <?= date("Y"); ?> Smart Education Parepare. All Rights Reserved.
    </div>

</main>


<!-- GRAFIK -->

<script>

const labelRole = <?= $labelJSON ?: "[]"; ?>;
const dataRole = <?= $dataJSON ?: "[]"; ?>;

new Chart(document.getElementById("grafikPengguna"), {

    type: "doughnut",

    data: {

        labels: labelRole,

        datasets: [{

            data: dataRole,

            backgroundColor: [
                "#287E72",
                "#68B7AA",
                "#B5E9DF"
            ],

            borderWidth: 3,
            borderColor: "#FFFFFF",
            hoverOffset: 7

        }]

    },

    options: {

        responsive: true,
        maintainAspectRatio: false,

        plugins: {

            legend: {

                position: "bottom",

                labels: {
                    usePointStyle: true,
                    padding: 20,
                    color: "#173B38",
                    font: {
                        family: "Poppins",
                        size: 11
                    }
                }

            },

            tooltip: {

                backgroundColor: "#173B38",
                padding: 12

            }

        },

        cutout: "65%"

    }

});

</script>

<div id="logoutConfirmModal" style="display:none;position:fixed;inset:0;background:rgba(15,35,27,.45);z-index:9999;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#fff;border-radius:16px;max-width:360px;width:100%;padding:28px 24px;text-align:center;box-shadow:0 18px 45px rgba(0,0,0,.18);">
        <div style="width:56px;height:56px;border-radius:50%;background:#FFF0F0;color:#DC3545;display:inline-flex;align-items:center;justify-content:center;font-size:24px;margin-bottom:14px;">&#x21AA;</div>
        <h3 style="color:#173B38;font-size:18px;font-weight:700;margin-bottom:8px;">Konfirmasi Logout</h3>
        <p style="color:#718582;font-size:13px;margin-bottom:22px;">Apakah Anda yakin ingin keluar dari akun?</p>
        <div style="display:flex;gap:10px;justify-content:center;">
            <button type="button" id="cancelLogoutBtn" style="padding:10px 18px;border-radius:10px;border:1px solid #d5e4e0;background:#f5f9f8;color:#315b56;font-weight:600;font-size:13px;cursor:pointer;">Batal</button>
            <a href="modules/auth/logout.php" style="padding:10px 18px;border-radius:10px;background:#dc3545;color:#fff;font-weight:600;font-size:13px;text-decoration:none;">Ya, Logout</a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const logoutLink = document.querySelector('a.logout');
    const modal = document.getElementById('logoutConfirmModal');
    const cancelBtn = document.getElementById('cancelLogoutBtn');
    if (logoutLink && modal) {
        logoutLink.addEventListener('click', function (e) {
            e.preventDefault();
            modal.style.display = 'flex';
        });
        cancelBtn.addEventListener('click', function () {
            modal.style.display = 'none';
        });
        modal.addEventListener('click', function (e) {
            if (e.target === modal) modal.style.display = 'none';
        });
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<?php
$flash_sa = get_flash();
if (!empty($flash_sa)):
    $sa_icon = 'success';
    $sa_title = 'Berhasil!';
    if (($flash_sa['type'] ?? '') === 'danger' || ($flash_sa['type'] ?? '') === 'error') {
        $sa_icon = 'error';
        $sa_title = 'Gagal!';
    } elseif (($flash_sa['type'] ?? '') === 'warning') {
        $sa_icon = 'warning';
        $sa_title = 'Perhatian!';
    } elseif (($flash_sa['type'] ?? '') === 'info') {
        $sa_icon = 'info';
        $sa_title = 'Informasi';
    }
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: <?= json_encode($sa_icon); ?>,
        title: <?= json_encode($sa_title); ?>,
        text: <?= json_encode($flash_sa['message']); ?>,
        confirmButtonText: 'OK',
        confirmButtonColor: '#27877B',
        background: '#FFFFFF',
        color: '#172B2A',
        allowOutsideClick: false
    });
});
</script>
<?php endif; ?>

</body>
</html>
