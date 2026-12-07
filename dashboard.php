
<?php
// =====================================
// INISIALISASI DAN KONEKSI
// =====================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined("BASEPATH")) {
    define("BASEPATH", __DIR__);
}

require_once __DIR__ . "/config/helper.php";
require_once __DIR__ . "/config/koneksi.php";

// =====================================
// PEMERIKSAAN LOGIN & HAK AKSES
// =====================================
require_roles(["superadmin", "admin"]);

$nama = $_SESSION["nama_lengkap"] ?? "Administrator";
$role = $_SESSION["role"] ?? "admin";

// =====================================
// KONFIGURASI TEMPLATE
// =====================================
$current_page = "dashboard";
$page_title = "Dashboard";

// =====================================
// FUNGSI BANTUAN DATABASE
// =====================================
function dashboardQuery($conn, $sql)
{
    try {
        return mysqli_query($conn, $sql);
    } catch (Throwable $e) {
        error_log("Dashboard query error: " . $e->getMessage());
        return false;
    }
}

function jumlahData($conn, $tabel)
{
    $whereMap = [
        "siswa" => "status_siswa = 'Aktif'",
        "kelas" => "status_kelas = 'Aktif'",
        "tutor" => "1=1",
    ];

    if (!array_key_exists($tabel, $whereMap)) {
        return 0;
    }

    $where = $whereMap[$tabel];
    $query = dashboardQuery(
        $conn,
        "SELECT COUNT(*) AS total FROM `$tabel` WHERE $where"
    );

    if (!$query) {
        return 0;
    }

    $data = mysqli_fetch_assoc($query);

    return (int) ($data["total"] ?? 0);
}

function persentase($jumlah, $total)
{
    return $total > 0
        ? (int) round(($jumlah / $total) * 100)
        : 0;
}

// =====================================
// STATISTIK DASHBOARD
// =====================================
$totalSiswa = jumlahData($conn, "siswa");
$totalSiswaAll = (int)$pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn();
$totalKelas = jumlahData($conn, "kelas");
$totalTutor = jumlahData($conn, "tutor");
$totalTutorAktif = (int)$pdo->query("SELECT COUNT(*) FROM tutor WHERE status_tutor = 'Aktif'")->fetchColumn();

// Ringkasan Keuangan: Sisa Tagihan = Total Tagihan - Total Pembayaran Terverifikasi
$finSummary = get_financial_summary($pdo);
$totalPembayaran = $finSummary['total_pembayaran_terverifikasi'];
$sisaTagihan = $finSummary['sisa_tagihan'];
$tagihanBelumDibayarCount = $finSummary['tagihan_belum_lunas_count'];
$pembayaranMenungguCount = $finSummary['cnt_menunggu'];

// Paket Belajar & Ruangan aktual dari database
$paketStats = $pdo->query("
    SELECT
        COUNT(*) AS total_all,
        SUM(CASE WHEN LOWER(status) = 'aktif' THEN 1 ELSE 0 END) AS total_aktif
    FROM paket_belajar
")->fetch(PDO::FETCH_ASSOC) ?: [];
$totalPaketAll   = (int)($paketStats['total_all'] ?? 0);
$totalPaketAktif = (int)($paketStats['total_aktif'] ?? 0);

$ruangStats = $pdo->query("
    SELECT
        COUNT(*) AS total_all,
        SUM(CASE WHEN status_ruangan = 'Aktif' THEN 1 ELSE 0 END) AS total_aktif,
        COALESCE(SUM(CASE WHEN status_ruangan = 'Aktif' THEN kapasitas ELSE 0 END), 0) AS total_kapasitas
    FROM ruangan
")->fetch(PDO::FETCH_ASSOC) ?: [];
$totalRuanganAll       = (int)($ruangStats['total_all'] ?? 0);
$totalRuanganAktif     = (int)($ruangStats['total_aktif'] ?? 0);
$totalKapasitasRuangan = (int)($ruangStats['total_kapasitas'] ?? 0);

$totalJadwalAktif = (int)$pdo->query("SELECT COUNT(*) FROM jadwal WHERE status_jadwal = 'Aktif'")->fetchColumn();

// Statistik Pengguna aktual untuk kartu Total Pengguna khusus
$userStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN role = 'superadmin' THEN 1 ELSE 0 END) AS superadmin,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admin,
        SUM(CASE WHEN role IN ('siswa', 'siswa_orang_tua') THEN 1 ELSE 0 END) AS siswa_ortu
    FROM users
")->fetch(PDO::FETCH_ASSOC) ?: [];
$dashTotalPengguna   = (int)($userStats['total'] ?? 0);
$dashTotalSuperAdmin = (int)($userStats['superadmin'] ?? 0);
$dashTotalAdmin      = (int)($userStats['admin'] ?? 0);
$dashTotalSiswaAkun  = (int)($userStats['siswa_ortu'] ?? 0);

// Jadwal Kelas Aktif terbaru untuk panel operasional
$daftarJadwalOperasional = [];
$qJadwalList = dashboardQuery(
    $conn,
    "SELECT j.id_jadwal, j.kode_jadwal, j.hari, j.tanggal, j.jam_mulai, j.jam_selesai,
            k.kode_kelas, k.nama_kelas, t.nama_tutor, r.nama_ruangan,
            (SELECT COUNT(*) FROM anggota_kelas ak INNER JOIN siswa s ON s.id_siswa = ak.id_siswa WHERE ak.id_kelas = k.id_kelas AND s.status_siswa = 'Aktif') AS jumlah_anggota
     FROM kelas k
     INNER JOIN jadwal j
         ON j.id_jadwal = (
             SELECT ja.id_jadwal
             FROM jadwal ja
             WHERE ja.id_kelas = k.id_kelas
               AND ja.status_jadwal = 'Aktif'
             ORDER BY (ja.tanggal IS NULL) ASC, (ja.tanggal < CURDATE()) ASC, ja.tanggal ASC, ja.id_jadwal ASC
             LIMIT 1
         )
     LEFT JOIN tutor t ON t.id_tutor = j.id_tutor
     LEFT JOIN ruangan r ON r.id_ruangan = j.id_ruangan
     WHERE k.status_kelas = 'Aktif'
     ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC
     LIMIT 8"
);
if ($qJadwalList) {
    while ($rowJ = mysqli_fetch_assoc($qJadwalList)) {
        $daftarJadwalOperasional[] = $rowJ;
    }
}

// =====================================
// GRAFIK PEMBAYARAN ENAM BULAN TERAKHIR
// =====================================
$labelBulan = [];
$dataGrafikPembayaran = [];

$queryGrafik = dashboardQuery(
    $conn,
    "SELECT
        DATE_FORMAT(tanggal_bayar, '%b %Y') AS bulan,
        SUM(jumlah_bayar) AS total
     FROM pembayaran
     WHERE status_pembayaran = 'Berhasil'
       AND tanggal_bayar >= DATE_FORMAT(
           DATE_SUB(CURDATE(), INTERVAL 5 MONTH),
           '%Y-%m-01'
       )
     GROUP BY YEAR(tanggal_bayar), MONTH(tanggal_bayar)
     ORDER BY YEAR(tanggal_bayar), MONTH(tanggal_bayar)"
);

if ($queryGrafik) {
    while ($row = mysqli_fetch_assoc($queryGrafik)) {
        $labelBulan[] = $row["bulan"] ?? "";
        $dataGrafikPembayaran[] = (float) ($row["total"] ?? 0);
    }
}

// =====================================
// SEGMENTASI RFM (SEMUA WAKTU)
// =====================================
$jumlahRutin = 0;
$jumlahPengingat = 0;
$jumlahBerisiko = 0;

$queryRFM = dashboardQuery(
    $conn,
    "SELECT segmentasi, COUNT(*) AS total
     FROM analisis_rfm
     WHERE periode_analisis = 'Semua Waktu'
     GROUP BY segmentasi"
);

if ($queryRFM) {
    while ($row = mysqli_fetch_assoc($queryRFM)) {
        $segmentasi = strtolower((string) ($row["segmentasi"] ?? ""));
        $total = (int) ($row["total"] ?? 0);

        if (strpos($segmentasi, "rutin") !== false) {
            $jumlahRutin += $total;
        } elseif (strpos($segmentasi, "pengingat") !== false) {
            $jumlahPengingat += $total;
        } elseif (
            strpos($segmentasi, "risiko") !== false ||
            strpos($segmentasi, "berisiko") !== false
        ) {
            $jumlahBerisiko += $total;
        }
    }
}

// =====================================
// PERSENTASE RFM
// =====================================
$totalRFM = $jumlahRutin + $jumlahPengingat + $jumlahBerisiko;

$persenRutin = persentase($jumlahRutin, $totalRFM);
$persenPengingat = persentase($jumlahPengingat, $totalRFM);
$persenBerisiko = persentase($jumlahBerisiko, $totalRFM);

// =====================================
// DATA GRAFIK JSON
// =====================================
$labelBulanJSON = json_encode(
    $labelBulan,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$dataPembayaranJSON = json_encode(
    $dataGrafikPembayaran,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

// =====================================
// TEMPLATE HEADER
// =====================================
require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
require_once __DIR__ . "/includes/navbar.php";
?>
<style>
/* =========================================================
   DASHBOARD ADMIN — MINIMALIS & MODERN
   Gaya ini hanya berlaku pada konten dashboard.
   Sidebar dan komponen navigasi tidak diubah.
========================================================= */
.dashboard-page {
    --dash-ink: #173b38;
    --dash-muted: #758783;
    --dash-border: #e5efed;
    --dash-soft: #f4fbf9;
    --dash-mint: #98ede1;
    --dash-green: #287e72;
    width: 100%;
    max-width: 100%;
    padding-bottom: 28px;
}

.dashboard-page * { box-sizing: border-box; }

.dashboard-intro {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 18px;
    margin: 2px 0 22px;
}

.dashboard-intro-copy { min-width: 0; }
.dashboard-eyebrow {
    margin: 0 0 7px;
    color: var(--dash-green);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.25px;
    text-transform: uppercase;
}
.dashboard-intro h2 {
    margin: 0 0 5px;
    color: var(--dash-ink);
    font-size: clamp(20px, 2vw, 25px);
    font-weight: 700;
    letter-spacing: -.45px;
}
.dashboard-intro p {
    margin: 0;
    color: var(--dash-muted);
    font-size: 12px;
}
.dashboard-date {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    border: 1px solid var(--dash-border);
    border-radius: 10px;
    background: #fff;
    color: #5b716c;
    font-size: 11px;
    white-space: nowrap;
}
.dashboard-date i { color: var(--dash-green); }

/* Empat informasi prioritas */
.dashboard-primary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 13px;
    margin-bottom: 16px;
}
.dashboard-metric {
    min-width: 0;
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 17px 16px;
    border: 1px solid var(--dash-border);
    border-radius: 13px;
    background: #fff;
    color: inherit;
    text-decoration: none;
    transition: border-color .18s ease, transform .18s ease, box-shadow .18s ease;
}
.dashboard-metric:hover {
    color: inherit;
    border-color: #b9e8df;
    box-shadow: 0 7px 18px rgba(33, 105, 93, .07);
    transform: translateY(-2px);
}
.dashboard-metric-icon {
    flex: 0 0 39px;
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: #e8f9f6;
    color: var(--dash-green);
    font-size: 18px;
}
.dashboard-metric-icon.warning { background: #fff5e9; color: #bd741c; }
.dashboard-metric-icon.blue { background: #edf5ff; color: #477bb0; }
.dashboard-metric-body { min-width: 0; }
.dashboard-metric-label {
    display: block;
    margin: 1px 0 5px;
    color: var(--dash-muted);
    font-size: 11px;
    line-height: 1.4;
}
.dashboard-metric-value {
    display: block;
    color: var(--dash-ink);
    font-size: clamp(19px, 1.8vw, 23px);
    font-weight: 700;
    line-height: 1.2;
    overflow-wrap: anywhere;
}
.dashboard-metric-value.money { font-size: clamp(15px, 1.35vw, 18px); }
.dashboard-metric-note {
    display: block;
    margin-top: 5px;
    color: #91a09c;
    font-size: 10px;
    line-height: 1.45;
}

/* Statistik pendukung dibuat sebagai satu baris, bukan kartu besar */
.dashboard-ops-strip {
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 13px 17px;
    margin-bottom: 20px;
    border: 1px solid var(--dash-border);
    border-radius: 12px;
    background: #fbfefd;
}
.dashboard-ops-heading {
    flex: 0 0 auto;
    color: #687d78;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .75px;
    text-transform: uppercase;
}
.dashboard-ops-items {
    flex: 1;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    min-width: 0;
}
.dashboard-ops-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-width: 0;
    padding: 2px 12px;
    border-left: 1px solid var(--dash-border);
    color: inherit;
    text-decoration: none;
}
.dashboard-ops-item:first-child { border-left: 0; }
.dashboard-ops-item span {
    color: var(--dash-muted);
    font-size: 11px;
}
.dashboard-ops-item strong {
    color: var(--dash-ink);
    font-size: 14px;
    font-weight: 700;
}
.dashboard-ops-item:hover strong { color: var(--dash-green); }

/* Grafik dan segmentasi */
.dashboard-analysis-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(280px, .85fr);
    gap: 15px;
    align-items: stretch;
    margin-bottom: 18px;
}
.dashboard-panel {
    min-width: 0;
    padding: 19px;
    border: 1px solid var(--dash-border);
    border-radius: 13px;
    background: #fff;
}
.dashboard-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}
.dashboard-panel-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    color: var(--dash-ink);
    font-size: 13px;
    font-weight: 650;
}
.dashboard-panel-title i { color: var(--dash-green); font-size: 15px; }
.dashboard-panel-caption {
    color: #8b9a96;
    font-size: 10px;
    white-space: nowrap;
}
.dashboard-chart-container { position: relative; width: 100%; height: 238px; }
.dashboard-rfm-list { display: flex; flex-direction: column; gap: 19px; padding: 9px 1px 4px; }
.dashboard-rfm-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 7px 12px; align-items: center; }
.dashboard-rfm-name { color: #526761; font-size: 11px; }
.dashboard-rfm-value { color: var(--dash-ink); font-size: 11px; font-weight: 700; white-space: nowrap; }
.dashboard-rfm-progress { grid-column: 1 / -1; height: 7px; overflow: hidden; border-radius: 20px; background: #eef5f3; }
.dashboard-rfm-progress span { display: block; height: 100%; border-radius: inherit; }
.rfm-orange { background: #e8a36c; }
.rfm-purple { background: #a995c7; }
.rfm-green { background: #58a99b; }
.dashboard-empty {
    min-height: 190px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #8b9a96;
    font-size: 11px;
    text-align: center;
}

/* Jadwal kelas */
.dashboard-schedule { margin-top: 0; }
.dashboard-table-wrap { width: 100%; overflow-x: auto; }
.dashboard-table {
    width: 100%;
    min-width: 650px;
    margin: 0;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 11px;
}
.dashboard-table thead th {
    padding: 10px 12px;
    border-bottom: 1px solid var(--dash-border);
    background: #f8fcfb;
    color: #82928d;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .55px;
    text-transform: uppercase;
    white-space: nowrap;
}
.dashboard-table tbody td {
    padding: 12px;
    border-bottom: 1px solid #eef3f1;
    color: #52645f;
    vertical-align: middle;
}
.dashboard-table tbody tr:last-child td { border-bottom: 0; }
.dashboard-table tbody tr:hover { background: #fbfefd; }
.dashboard-class-name { display: block; color: var(--dash-ink); font-weight: 600; }
.dashboard-class-code { display: block; margin-top: 3px; color: #98a6a2; font-size: 9px; }
.dashboard-day-badge,
.dashboard-student-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 20px;
    background: #f0f8f6;
    color: #55736b;
    font-size: 10px;
    white-space: nowrap;
}
.dashboard-student-badge { background: #edf7ff; color: #52789b; }
.dashboard-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--dash-green);
    font-size: 10px;
    font-weight: 600;
    text-decoration: none;
}
.dashboard-link:hover { color: #175e54; }

@media (max-width: 1200px) {
    .dashboard-primary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dashboard-analysis-grid { grid-template-columns: minmax(0, 1.2fr) minmax(250px, .8fr); }
}
@media (max-width: 850px) {
    .dashboard-analysis-grid { grid-template-columns: 1fr; }
    .dashboard-ops-strip { align-items: flex-start; flex-direction: column; gap: 10px; }
    .dashboard-ops-items { width: 100%; }
    .dashboard-ops-item:first-child { justify-content: flex-start; }
}
@media (max-width: 575px) {
    .dashboard-intro { align-items: flex-start; flex-direction: column; gap: 10px; margin-bottom: 16px; }
    .dashboard-date { padding: 7px 10px; }
    .dashboard-primary-grid { grid-template-columns: 1fr 1fr; gap: 9px; }
    .dashboard-metric { gap: 9px; padding: 12px 10px; }
    .dashboard-metric-icon { flex-basis: 32px; width: 32px; height: 32px; font-size: 15px; }
    .dashboard-metric-label { font-size: 10px; }
    .dashboard-metric-value { font-size: 18px; }
    .dashboard-metric-value.money { font-size: 13px; }
    .dashboard-metric-note { font-size: 9px; }
    .dashboard-ops-strip { padding: 12px; }
    .dashboard-ops-items { grid-template-columns: 1fr; gap: 8px; }
    .dashboard-ops-item,
    .dashboard-ops-item:first-child { justify-content: space-between; border-left: 0; border-top: 1px solid var(--dash-border); padding: 8px 0 0; }
    .dashboard-ops-item:first-child { border-top: 0; }
    .dashboard-panel { padding: 14px 12px; }
    .dashboard-chart-container { height: 215px; }
    .dashboard-panel-title { font-size: 12px; }
    .dashboard-panel-caption { font-size: 9px; }
}


/* Perbaikan lebar halaman desktop.
   Sidebar tetap fixed seperti desain yang sudah dipilih.
   Kerangka utama menggunakan seluruh sisa lebar viewport. */
@media (min-width: 992px) {
    .app-wrapper {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
    }

    .app-main {
        display: flex !important;
        flex-direction: column !important;
        flex: none !important;
        width: calc(100% - var(--layout-sidebar-offset, 265px)) !important;
        max-width: none !important;
        min-width: 0 !important;
        margin-left: var(--layout-sidebar-offset, 265px) !important;
    }

    .content-body,
    .dashboard-content,
    .dashboard-page {
        width: 100% !important;
        max-width: none !important;
        min-width: 0 !important;
    }
}

</style>

<div class="dashboard-content dashboard-page">

    <!-- SAPAAN SINGKAT -->
    <section class="dashboard-intro">
        <div class="dashboard-intro-copy">
            <p class="dashboard-eyebrow"></p>
            <h2>Selamat datang, <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>!</h2>
        </div>
    </section>

    <!-- EMPAT INFORMASI PRIORITAS -->
    <section class="dashboard-primary-grid" aria-label="Statistik utama">
        <a href="<?= base_url('modules/siswa/index.php'); ?>" class="dashboard-metric">
            <span class="dashboard-metric-icon"><i class="bi bi-people"></i></span>
            <span class="dashboard-metric-body">
                <span class="dashboard-metric-label">Siswa aktif</span>
                <strong class="dashboard-metric-value"><?= number_format($totalSiswa, 0, ',', '.'); ?></strong>
                <span class="dashboard-metric-note">Dari <?= number_format($totalSiswaAll, 0, ',', '.'); ?> siswa terdaftar</span>
            </span>
        </a>

        <a href="<?= base_url('modules/jadwal/informasi.php'); ?>" class="dashboard-metric">
            <span class="dashboard-metric-icon blue"><i class="bi bi-calendar-check"></i></span>
            <span class="dashboard-metric-body">
                <span class="dashboard-metric-label">Jadwal aktif</span>
                <strong class="dashboard-metric-value"><?= number_format($totalJadwalAktif, 0, ',', '.'); ?></strong>
                <span class="dashboard-metric-note"><?= number_format($totalKelas, 0, ',', '.'); ?> kelas · <?= number_format($totalTutorAktif, 0, ',', '.'); ?> tutor aktif</span>
            </span>
        </a>

        <a href="<?= base_url('modules/pembayaran/index.php?tab=tagihan'); ?>" class="dashboard-metric">
            <span class="dashboard-metric-icon warning"><i class="bi bi-wallet2"></i></span>
            <span class="dashboard-metric-body">
                <span class="dashboard-metric-label">Sisa tagihan</span>
                <strong class="dashboard-metric-value money">Rp <?= number_format($sisaTagihan, 0, ',', '.'); ?></strong>
                <span class="dashboard-metric-note"><?= number_format($tagihanBelumDibayarCount, 0, ',', '.'); ?> tagihan belum lunas</span>
            </span>
        </a>

        <a href="<?= base_url('modules/pembayaran/index.php?tab=kelola'); ?>" class="dashboard-metric">
            <span class="dashboard-metric-icon"><i class="bi bi-hourglass-split"></i></span>
            <span class="dashboard-metric-body">
                <span class="dashboard-metric-label">Menunggu verifikasi</span>
                <strong class="dashboard-metric-value"><?= number_format($pembayaranMenungguCount, 0, ',', '.'); ?></strong>
                <span class="dashboard-metric-note">Pembayaran perlu diperiksa</span>
            </span>
        </a>
    </section>

    <!-- RINGKASAN OPERASIONAL SEKUNDER -->
    <section class="dashboard-ops-strip" aria-label="Ringkasan operasional">
        <div class="dashboard-ops-heading">Ringkasan operasional</div>
        <div class="dashboard-ops-items">
            <a href="<?= base_url('modules/paket/index.php'); ?>" class="dashboard-ops-item">
                <span>Paket belajar aktif</span>
                <strong><?= number_format($totalPaketAktif, 0, ',', '.'); ?></strong>
            </a>
            <a href="<?= base_url('modules/tutor/index.php'); ?>" class="dashboard-ops-item">
                <span>Tutor aktif</span>
                <strong><?= number_format($totalTutorAktif, 0, ',', '.'); ?></strong>
            </a>
            <a href="<?= base_url('modules/ruangan/index.php'); ?>" class="dashboard-ops-item">
                <span>Ruangan aktif</span>
                <strong><?= number_format($totalRuanganAktif, 0, ',', '.'); ?></strong>
            </a>
        </div>
    </section>

    <!-- ANALISIS PEMBAYARAN DAN RFM -->
    <section class="dashboard-analysis-grid">
        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h3 class="dashboard-panel-title"><i class="bi bi-bar-chart-line"></i> Pembayaran terverifikasi</h3>
                <span class="dashboard-panel-caption">6 bulan terakhir</span>
            </div>
            <div class="dashboard-chart-container">
                <canvas id="grafikPembayaran"></canvas>
            </div>
        </div>

        <div class="dashboard-panel">
            <div class="dashboard-panel-header">
                <h3 class="dashboard-panel-title"><i class="bi bi-pie-chart"></i> Segmentasi siswa</h3>
            </div>

            <?php if ($totalRFM > 0): ?>
                <div class="dashboard-rfm-list">
                    <div class="dashboard-rfm-item">
                        <span class="dashboard-rfm-name">Pembayar rutin (8–9)</span>
                        <strong class="dashboard-rfm-value"><?= number_format($jumlahRutin, 0, ',', '.'); ?> · <?= $persenRutin; ?>%</strong>
                        <div class="dashboard-rfm-progress"><span class="rfm-green" style="width: <?= $persenRutin; ?>%"></span></div>
                    </div>
                    <div class="dashboard-rfm-item">
                        <span class="dashboard-rfm-name">Perlu pengingat (5–7)</span>
                        <strong class="dashboard-rfm-value"><?= number_format($jumlahPengingat, 0, ',', '.'); ?> · <?= $persenPengingat; ?>%</strong>
                        <div class="dashboard-rfm-progress"><span class="rfm-orange" style="width: <?= $persenPengingat; ?>%"></span></div>
                    </div>
                    <div class="dashboard-rfm-item">
                        <span class="dashboard-rfm-name">Berisiko (3–4)</span>
                        <strong class="dashboard-rfm-value"><?= number_format($jumlahBerisiko, 0, ',', '.'); ?> · <?= $persenBerisiko; ?>%</strong>
                        <div class="dashboard-rfm-progress"><span class="rfm-purple" style="width: <?= $persenBerisiko; ?>%"></span></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="dashboard-empty">
                    <div><i class="bi bi-bar-chart fs-3 d-block mb-2"></i>Belum ada data segmentasi RFM.</div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- JADWAL KELAS -->
    <section class="dashboard-panel dashboard-schedule">
        <div class="dashboard-panel-header">
            <h3 class="dashboard-panel-title"><i class="bi bi-calendar-week"></i> Jadwal kelas aktif</h3>
           
        </div>

        <?php if (!empty($daftarJadwalOperasional)): ?>
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                        <tr>
                            <th>Kelas</th>
                            <th>Hari</th>
                            <th>Waktu</th>
                            <th>Tutor</th>
                            <th>Ruangan</th>
                            <th>Siswa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftarJadwalOperasional as $jo): ?>
                            <tr>
                                <td>
                                    <span class="dashboard-class-name"><?= htmlspecialchars($jo['nama_kelas'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="dashboard-class-code"><?= htmlspecialchars($jo['kode_jadwal'] ?? '-', ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($jo['kode_kelas'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td><span class="dashboard-day-badge"><?= htmlspecialchars($jo['hari'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td><?= htmlspecialchars(date('H:i', strtotime($jo['jam_mulai'])), ENT_QUOTES, 'UTF-8'); ?>–<?= htmlspecialchars(date('H:i', strtotime($jo['jam_selesai'])), ENT_QUOTES, 'UTF-8'); ?> WITA</td>
                                <td><?= htmlspecialchars($jo['nama_tutor'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($jo['nama_ruangan'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><span class="dashboard-student-badge"><?= (int)$jo['jumlah_anggota']; ?> siswa</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="dashboard-empty">Belum ada jadwal kelas aktif tersimpan.</div>
        <?php endif; ?>
    </section>

</div>

<!-- GRAFIK PEMBAYARAN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const labelBulan = <?= $labelBulanJSON ?: "[]"; ?>;
const dataPembayaran = <?= $dataPembayaranJSON ?: "[]"; ?>;

const canvasPembayaran = document.getElementById("grafikPembayaran");

if (canvasPembayaran && typeof Chart !== "undefined") {

    new Chart(canvasPembayaran, {

        type: "bar",

        data: {
            labels: labelBulan,

            datasets: [{
                label: "Total Pembayaran",
                data: dataPembayaran,

                backgroundColor: "#68B7AA",
                hoverBackgroundColor: "#287E72",

                borderRadius: 8,
                barThickness: 35,
                maxBarThickness: 45
            }]
        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {

                    backgroundColor: "#173B38",
                    padding: 12,

                    callbacks: {

                        label: function(context) {
                            return "Rp " +
                                new Intl.NumberFormat("id-ID")
                                .format(context.raw);
                        }

                    }

                }

            },

            scales: {

                x: {

                    grid: {
                        display: false
                    },

                    ticks: {
                        color: "#718582",
                        font: {
                            size: 11
                        }
                    },

                    border: {
                        display: false
                    }

                },

                y: {

                    beginAtZero: true,

                    grid: {
                        color: "#E8F2EF"
                    },

                    ticks: {

                        color: "#718582",

                        font: {
                            size: 10
                        },

                        callback: function(value) {
                            return new Intl.NumberFormat("id-ID", {
                                notation: "compact"
                            }).format(value);
                        }

                    },

                    border: {
                        display: false
                    }

                }

            }

        }

    });

}
</script>


<?php
// =====================================
// TEMPLATE FOOTER
// =====================================
require_once __DIR__ . "/includes/footer.php";
?>
