
<?php
/**
 * INFORMASI JADWAL SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';

require_permission('informasi_jadwal', 'view');

$current_page = 'informasi_jadwal';
$page_title = 'Informasi Jadwal';

if (empty($_SESSION['csrf_jadwal'])) {
    $_SESSION['csrf_jadwal'] = bin2hex(random_bytes(32));
}

$is_admin_role = in_array($_SESSION['role'] ?? '', ['superadmin', 'admin'], true);
$can_manage_jadwal = has_permission('informasi_jadwal', 'manage');
$can_manage_csp = has_permission('penjadwalan', 'manage');
$userNow = current_user();

/* Statistik global dari database */
$statRow = $pdo->query("
    SELECT
        COUNT(*) AS total_aktif,
        SUM(CASE WHEN metode_pembuatan = 'CSP_Backtracking' THEN 1 ELSE 0 END) AS total_csp,
        SUM(CASE WHEN metode_pembuatan <> 'CSP_Backtracking' THEN 1 ELSE 0 END) AS total_manual
    FROM jadwal
    WHERE status_jadwal = 'Aktif'
")->fetch(PDO::FETCH_ASSOC);
$total_jadwal_aktif = (int)($statRow['total_aktif'] ?? 0);
$total_csp          = (int)($statRow['total_csp'] ?? 0);
$total_manual       = (int)($statRow['total_manual'] ?? 0);

/* Bulan & Tahun Kalender Bulanan */
$monthsId = jadwal_indonesian_months();
$calYear = isset($_GET['tahun']) && $_GET['tahun'] !== '' ? (int)$_GET['tahun'] : (int)date('Y');
$calMonth = isset($_GET['bulan']) && $_GET['bulan'] !== '' ? (int)$_GET['bulan'] : (int)date('n');

/* Filter 7 kriteria simultan + Reset */
$f_nama_siswa    = trim((string)($_GET['nama_siswa'] ?? ''));
$f_id_tutor      = trim((string)($_GET['id_tutor'] ?? ''));
$f_id_paket      = trim((string)($_GET['id_paket'] ?? ''));
$f_hari          = trim((string)($_GET['hari'] ?? ''));
$f_tanggal       = trim((string)($_GET['tanggal'] ?? ''));
$f_id_ruangan    = trim((string)($_GET['id_ruangan'] ?? ''));
$f_status_jadwal = trim((string)($_GET['status_jadwal'] ?? ''));
$req_page        = (int)($_GET['page'] ?? 1);
$per_page        = 10;

if ($f_tanggal !== '' && preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $f_tanggal, $mDt)) {
    if (!isset($_GET['bulan'])) $calMonth = (int)$mDt[2];
    if (!isset($_GET['tahun'])) $calYear = (int)$mDt[1];
}
$calYear = max(2020, min(2100, $calYear));
$calMonth = max(1, min(12, $calMonth));
$calPeriode = sprintf('%04d-%02d', $calYear, $calMonth);
$calMonthName = $monthsId[$calMonth] ?? '';

$jadwal_filters = [
    'nama_siswa'    => $f_nama_siswa,
    'id_tutor'      => $f_id_tutor,
    'id_paket'      => $f_id_paket,
    'hari'          => $f_hari,
    'tanggal'       => $f_tanggal,
    'id_ruangan'    => $f_id_ruangan,
    'status_jadwal' => $f_status_jadwal,
    'periode'       => $calPeriode,
];

if (rbac_normalize_role($userNow['role'] ?? '') === 'siswa_orang_tua') {
    $jadwal_filters['id_siswa'] = (int)($userNow['id_siswa'] ?? 0);
}

$total_filtered = count_jadwal_list($pdo, $jadwal_filters);
$pg = paginate_params($total_filtered, $per_page, $req_page);
$jadwal_list = get_jadwal_list($pdo, $jadwal_filters, $pg['per_page'], $pg['offset']);
$total_jadwal = $total_jadwal_aktif;

// Data untuk kalender bulanan (tanpa limit pagination; default hanya status Aktif kecuali difilter manual)
$calendarFilters = $jadwal_filters;
if ($calendarFilters['status_jadwal'] === '') {
    $calendarFilters['status_jadwal'] = 'Aktif';
}
$calendar_rows = get_jadwal_list($pdo, $calendarFilters, null, 0);

$tutor_aktif_list = $pdo->query("SELECT id_tutor, kode_tutor, nama_tutor, keahlian FROM tutor WHERE status_tutor = 'Aktif' ORDER BY nama_tutor ASC")->fetchAll(PDO::FETCH_ASSOC);
$ruangan_aktif_list = $pdo->query("SELECT id_ruangan, kode_ruangan, nama_ruangan, kapasitas, lokasi FROM ruangan WHERE status_ruangan = 'Aktif' ORDER BY nama_ruangan ASC")->fetchAll(PDO::FETCH_ASSOC);
$paket_aktif_list = $pdo->query("SELECT id_paket, kode_paket, nama_paket, jenjang FROM paket_belajar WHERE LOWER(status) = 'aktif' ORDER BY FIELD(jenjang, 'TK','SD','SMP','SMA','Semua'), nama_paket ASC")->fetchAll(PDO::FETCH_ASSOC);

$konflik_jadwal = audit_jadwal_conflicts($pdo);

$filterQueryParams = [
    'bulan'         => $calMonth,
    'tahun'         => $calYear,
    'nama_siswa'    => $f_nama_siswa,
    'id_tutor'      => $f_id_tutor,
    'id_paket'      => $f_id_paket,
    'hari'          => $f_hari,
    'tanggal'       => $f_tanggal,
    'id_ruangan'    => $f_id_ruangan,
    'status_jadwal' => $f_status_jadwal,
];
$hasAnyFilter = ($f_nama_siswa !== '' || $f_id_tutor !== '' || $f_id_paket !== '' || $f_hari !== '' || $f_tanggal !== '' || $f_id_ruangan !== '' || $f_status_jadwal !== '');

$prevDt = new DateTime("{$calYear}-{$calMonth}-01");
$prevDt->modify('-1 month');
$nextDt = new DateTime("{$calYear}-{$calMonth}-01");
$nextDt->modify('+1 month');
$prevParams = $filterQueryParams;
$prevParams['bulan'] = (int)$prevDt->format('n');
$prevParams['tahun'] = (int)$prevDt->format('Y');
$nextParams = $filterQueryParams;
$nextParams['bulan'] = (int)$nextDt->format('n');
$nextParams['tahun'] = (int)$nextDt->format('Y');
$prevCalUrl = base_url('modules/jadwal/informasi.php?' . http_build_query($prevParams));
$nextCalUrl = base_url('modules/jadwal/informasi.php?' . http_build_query($nextParams));

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';
?>

<style>
/* INFORMASI JADWAL */

.schedule-page {
    padding-bottom: 30px;
}

.schedule-heading {
    margin-bottom: 24px;
}

.schedule-heading h2 {
    color: #173B38;
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 7px;
}

.schedule-heading p {
    color: #718582;
    font-size: 13px;
    margin: 0;
}

/* STATISTIK */

.schedule-stat {
    background: #FFFFFF;
    border: 1px solid #E1EFEB;
    border-radius: 13px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 3px 12px rgba(23,59,56,.04);
}

.schedule-stat-label {
    color: #718582;
    font-size: 12px;
    margin-bottom: 8px;
}

.schedule-stat-number {
    color: #173B38;
    font-size: 25px;
    font-weight: 700;
    margin: 0;
}

/* CARD */

.schedule-card {
    background: #FFFFFF;
    border: 1px solid #E1EFEB;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(23,59,56,.04);
}

.schedule-card-header {
    padding: 18px 20px;
    border-bottom: 1px solid #E6F0ED;
}

.schedule-card-header h5 {
    color: #173B38;
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

/* TOMBOL */

.btn-schedule {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 17px;
    border-radius: 8px;
    background: #269889;
    color: #FFFFFF;
    text-decoration: none;
    border: 1px solid #269889;
    font-size: 12px;
    font-weight: 600;
    transition: .2s;
}

.btn-schedule:hover {
    background: #1D786D;
    color: #FFFFFF;
}

/* TABEL */

.schedule-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

.schedule-table thead th {
    background: #E8F7F4;
    color: #173B38;
    padding: 14px 12px;
    font-weight: 700;
    white-space: nowrap;
    border-bottom: 1px solid #DCEDE8;
}

.schedule-table tbody td {
    padding: 15px 12px;
    border-bottom: 1px solid #EDF2F0;
    color: #526D68;
    vertical-align: middle;
}

.schedule-table tbody tr:hover {
    background: #F7FCFA;
}

.class-name {
    color: #173B38;
    font-weight: 700;
    margin-bottom: 3px;
}

.class-code {
    font-size: 10px;
    color: #8A9D99;
}

.time-badge {
    display: inline-block;
    background: #E8F7F4;
    color: #176B60;
    border: 1px solid #D0EEE6;
    padding: 6px 9px;
    border-radius: 7px;
    white-space: nowrap;
    font-weight: 600;
}

.status-badge {
    display: inline-block;
    background: #E1F5E9;
    color: #18834B;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.method-badge {
    display: inline-block;
    background: #E8F7F4;
    color: #267F73;
    padding: 6px 9px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 600;
}

/* EMPTY STATE */

.empty-schedule {
    text-align: center;
    padding: 55px 20px;
}

.empty-schedule i {
    font-size: 45px;
    color: #98DCD1;
    margin-bottom: 15px;
}

.empty-schedule h5 {
    color: #173B38;
    font-weight: 700;
}

.empty-schedule p {
    color: #718582;
    font-size: 13px;
}

@media(max-width: 768px) {
    .schedule-heading h2 {
        font-size: 20px;
    }

    .schedule-table {
        min-width: 950px;
    }
}

/* FILTER JADWAL: FONT KECIL DAN DROPDOWN TIDAK BERTABRAKAN */
#formFilterJadwal label.form-label {
    font-size: 10px !important;
    line-height: 1.2 !important;
    white-space: nowrap;
}

#formFilterJadwal input.form-control,
#formFilterJadwal select.form-select {
    width: 100%;
    min-width: 0;
    font-size: 11px !important;
    box-sizing: border-box;
}

#formFilterJadwal input.form-control::placeholder {
    font-size: 11px !important;
}

#formFilterJadwal select.form-select {
    padding-right: 2rem !important;
    background-position: right 0.55rem center !important;
    background-size: 12px 9px !important;
    text-overflow: ellipsis;
}

#formFilterJadwal button,
#formFilterJadwal a.btn {
    font-size: 11px !important;
}

/* Pada layar desktop, atur lebar setiap filter agar dropdown cukup luas */
@media (min-width: 1200px) {
    #formFilterJadwal {
        display: grid !important;
        grid-template-columns:
            minmax(125px, 1.3fr)
            minmax(125px, 1.3fr)
            minmax(145px, 1.5fr)
            minmax(82px, 0.8fr)
            minmax(155px, 1.5fr)
            minmax(100px, 1fr)
            minmax(100px, 1fr)
            minmax(72px, 0.7fr);
        gap: 8px !important;
        margin: 0 !important;
        --bs-gutter-x: 0;
        --bs-gutter-y: 0;
    }

    #formFilterJadwal > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
    }
}

/* Tablet: susun filter menjadi beberapa kolom agar tidak saling berhimpitan */
@media (min-width: 768px) and (max-width: 1199.98px) {
    #formFilterJadwal {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px !important;
        margin: 0 !important;
        --bs-gutter-x: 0;
        --bs-gutter-y: 0;
    }

    #formFilterJadwal > [class*="col-"] {
        width: auto !important;
        max-width: none !important;
        padding: 0 !important;
    }
}


/* FILTER BULAN, TAHUN, DAN GENERATE - TETAP SEJAJAR */
.schedule-month-toolbar {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: nowrap;
    margin: 0;
    min-width: 0;
}

.schedule-month-toolbar select[name="bulan"] {
    width: 145px;
    min-width: 145px;
    height: 42px;
    flex: 0 0 145px;
    border-radius: 9px;
    font-size: 13px;
}

.schedule-month-toolbar select[name="tahun"] {
    width: 95px;
    min-width: 95px;
    height: 42px;
    flex: 0 0 95px;
    border-radius: 9px;
    font-size: 13px;
}

.schedule-month-toolbar .btn-schedule {
    min-height: 42px;
    padding: 9px 14px;
    white-space: nowrap;
    flex: 0 0 auto;
}

@media (max-width: 576px) {
    .schedule-month-toolbar {
        width: 100%;
        justify-content: flex-start;
        overflow-x: auto;
        padding-bottom: 4px;
    }

    .schedule-month-toolbar select[name="bulan"] {
        width: 120px;
        min-width: 120px;
        flex-basis: 120px;
    }

    .schedule-month-toolbar select[name="tahun"] {
        width: 82px;
        min-width: 82px;
        flex-basis: 82px;
    }

    .schedule-month-toolbar .btn-schedule {
        font-size: 11px;
        padding: 9px 11px;
    }
}

</style>

<div class="schedule-page">

    <! JUDUL HALAMAN >

    <div class="schedule-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2><i></i></h2>
            <p></p>
        </div>
        <form method="GET" action="" class="schedule-month-toolbar">
            <select name="bulan" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($monthsId as $mNum => $mLbl): ?>
                    <option value="<?= (int)$mNum; ?>" <?= $calMonth === (int)$mNum ? 'selected' : ''; ?>><?= htmlspecialchars($mLbl, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php for ($y = (int)date('Y') - 1; $y <= (int)date('Y') + 2; $y++): ?>
                    <option value="<?= $y; ?>" <?= $calYear === $y ? 'selected' : ''; ?>><?= $y; ?></option>
                <?php endfor; ?>
            </select>
            <?php if ($can_manage_csp): ?>
                <a href="<?= base_url('modules/jadwal/index.php?bulan=' . $calMonth . '&tahun=' . $calYear); ?>" class="btn-schedule">
                    <i class="bi bi-cpu"></i> Generate Jadwal Bulanan
                </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($is_admin_role): ?>
    <?php if (empty($konflik_jadwal)): ?>
       
    <?php else: ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4">
            <div class="fw-bold mb-1">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Ditemukan <?= count($konflik_jadwal) ?> Konflik Jadwal Aktif:
            </div>
            <ul class="mb-0 small">
                <?php foreach ($konflik_jadwal as $kf): ?>
                    <li><strong>[<?= htmlspecialchars($kf['jenis']) ?>]</strong> <?= htmlspecialchars($kf['detail']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <! STATISTIK >

    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-4">

            <div class="schedule-stat">

                <div class="schedule-stat-label">
                    Total Jadwal Aktif
                </div>

                <p class="schedule-stat-number">
                    <?= $total_jadwal ?>
                </p>

                <small class="text-muted">
                    Jadwal tersimpan dalam sistem
                </small>

            </div>

        </div>

        <div class="col-md-6 col-xl-4">

            <div class="schedule-stat">

                <div class="schedule-stat-label">
                    Jadwal Otomatis CSP
                </div>

                <p class="schedule-stat-number">
                    <?= $total_csp ?>
                </p>

                <small class="text-muted">
                    Dihasilkan menggunakan CSP Backtracking
                </small>

            </div>

        </div>

        <div class="col-md-6 col-xl-4">

            <div class="schedule-stat">

                <div class="schedule-stat-label">
                    Jadwal Manual
                </div>

                <p class="schedule-stat-number">
                    <?= $total_manual ?>
                </p>

                <small class="text-muted">
                    Jadwal yang dibuat secara manual
                </small>

            </div>

        </div>

    </div>

    <! FILTER JADWAL (7 KRITERIA) >
    <div class="card border-0 shadow-sm mb-4" style="border-radius:16px;">
        <div class="card-body p-3">
            <form method="GET" action="" id="formFilterJadwal" class="row g-2 align-items-end">
                <input type="hidden" name="bulan" value="<?= (int)$calMonth; ?>">
                <input type="hidden" name="tahun" value="<?= (int)$calYear; ?>">
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Nama Siswa</label>
                    <input type="text" name="nama_siswa" class="form-control form-control-sm jadwal-filter-text"
                           placeholder="Nama / S001..." value="<?= htmlspecialchars($f_nama_siswa, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Nama Tutor</label>
                    <select name="id_tutor" class="form-select form-select-sm jadwal-filter-auto">
                        <option value=""> Semua Tutor </option>
                        <?php foreach ($tutor_aktif_list as $ta): ?>
                            <option value="<?= (int)$ta['id_tutor']; ?>" <?= ($f_id_tutor == $ta['id_tutor']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($ta['nama_tutor'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Paket Belajar</label>
                    <select name="id_paket" class="form-select form-select-sm jadwal-filter-auto">
                        <option value=""> Semua Paket </option>
                        <?php foreach ($paket_aktif_list as $pa): ?>
                            <option value="<?= (int)$pa['id_paket']; ?>" <?= ($f_id_paket == $pa['id_paket']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars(($pa['kode_paket'] ?? '') . ' - ' . $pa['nama_paket'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-1">
                    <label class="form-label small fw-semibold text-muted mb-1">Hari</label>
                    <select name="hari" class="form-select form-select-sm jadwal-filter-auto">
                        <option value="">Semua</option>
                        <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu',] as $hr): ?>
                            <option value="<?= $hr; ?>" <?= $f_hari === $hr ? 'selected' : ''; ?>><?= $hr; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Tanggal</label>
                    <input type="date" name="tanggal" class="form-control form-control-sm jadwal-filter-auto" value="<?= htmlspecialchars($f_tanggal, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-3 col-lg-1">
                    <label class="form-label small fw-semibold text-muted mb-1">Ruangan</label>
                    <select name="id_ruangan" class="form-select form-select-sm jadwal-filter-auto">
                        <option value="">Semua</option>
                        <?php foreach ($ruangan_aktif_list as $ra): ?>
                            <option value="<?= (int)$ra['id_ruangan']; ?>" <?= ($f_id_ruangan == $ra['id_ruangan']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($ra['nama_ruangan'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-1">
                    <label class="form-label small fw-semibold text-muted mb-1">Status</label>
                    <select name="status_jadwal" class="form-select form-select-sm jadwal-filter-auto">
                        <option value="">Semua</option>
                        <?php foreach (['Aktif', 'Selesai', 'Dibatalkan'] as $stJ): ?>
                            <option value="<?= $stJ; ?>" <?= $f_status_jadwal === $stJ ? 'selected' : ''; ?>><?= $stJ; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-1 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-success w-100" title="Terapkan Filter">
                        <i class="bi bi-funnel"></i>
                    </button>
                    <a href="<?= base_url('modules/jadwal/informasi.php?bulan=' . $calMonth . '&tahun=' . $calYear); ?>" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- KALENDER BULANAN PENUH (SENIN - MINGGU) -->
    <?php
    echo jadwal_render_monthly_calendar($calYear, $calMonth, $calendar_rows, [
        'title'        => "Kalender Jadwal Bulanan — {$calMonthName} {$calYear}",
        'subtitle'     => 'Klik jadwal untuk detail lengkap',
        'prev_url'     => $prevCalUrl,
        'next_url'     => $nextCalUrl,
        'can_manage'   => $can_manage_jadwal,
        'modal_prefix' => 'infoCalModal',
    ]);
    ?>

    <! DAFTAR JADWAL >

    <div class="schedule-card">

        <div class="schedule-card-header
                    d-flex justify-content-between
                    align-items-center flex-wrap gap-2">

            <div>

                <h5>
                    <i class="bi bi-list-check text-success me-2"></i>
                    Daftar Jadwal Kelas
                </h5>

                <small class="text-muted">
                    Data jadwal resmi dari database
                </small>

            </div>

            <?php if ($can_manage_csp): ?>
            <a
                href="<?= base_url('modules/jadwal/index.php') ?>"
                class="btn-schedule">

                <i class="bi bi-cpu"></i>
                Penjadwalan Otomatis

            </a>
            <?php endif; ?>

        </div>

        <?php if (!empty($jadwal_list)): ?>

            <div class="table-responsive">

                <table class="schedule-table">

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Kode &amp; Kelas</th>
                            <th>Paket Belajar</th>
                            <th>Tutor</th>
                            <th>Ruangan</th>
                            <th>Hari</th>
                            <th>Waktu</th>
                            <th>Kapasitas</th>
                            <th>Metode</th>
                            <th>Status</th>
                            <?php if ($can_manage_jadwal): ?>
                            <th>Aksi</th>
                            <?php endif; ?>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $noUrut = $pg['start_item']; ?>
                        <?php foreach ($jadwal_list as $j): ?>
                            <?php
                            $kodeJdw = $j['kode_jadwal'] ?: ('JDW' . str_pad((string)$j['id_jadwal'], 3, '0', STR_PAD_LEFT));
                            $stBadgeCls = ($j['status_jadwal'] === 'Aktif') ? 'status-badge'
                                : (($j['status_jadwal'] === 'Dibatalkan') ? 'badge bg-danger-subtle text-danger' : 'badge bg-secondary-subtle text-secondary');
                            ?>

                            <tr>

                                <td>
                                    <?= $noUrut++ ?>
                                </td>

                                <td>
                                    <span class="badge bg-light text-dark border mb-1"><?= htmlspecialchars($kodeJdw) ?></span>
                                    <div class="class-name">
                                        <?= htmlspecialchars($j['nama_kelas']) ?>
                                    </div>

                                    <div class="class-code">
                                        <?= htmlspecialchars($j['kode_kelas']) ?>
                                    </div>

                                </td>

                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($j['nama_paket'] ?? '-') ?></div>
                                    <?php if (!empty($j['jenjang_paket'])): ?>
                                        <small class="text-muted"><?= htmlspecialchars(($j['kode_paket'] ?? '') . ' • ' . $j['jenjang_paket']) ?></small>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <i class="bi bi-person text-success me-1"></i>

                                    <?= htmlspecialchars($j['nama_tutor']) ?>

                                </td>

                                <td>

                                    <div class="fw-semibold text-dark">
                                        <?= htmlspecialchars($j['nama_ruangan']) ?>
                                    </div>

                                    <small class="text-muted">
                                        <?= htmlspecialchars($j['lokasi'] ?? '-') ?>
                                    </small>

                                </td>

                                <td>

                                    <span class="badge bg-light text-dark border">
                                        <?= htmlspecialchars($j['hari']) ?>
                                    </span>
                                    <?php if (!empty($j['tanggal'])): ?>
                                        <div class="small text-muted mt-1"><?= format_tanggal($j['tanggal']); ?></div>
                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="time-badge">

                                        <?= date('H:i', strtotime($j['jam_mulai'])) ?>

                                        -

                                        <?= date('H:i', strtotime($j['jam_selesai'])) ?>

                                        WITA

                                    </span>

                                </td>

                                <td>
                                    <?= (int) $j['total_siswa'] ?> / <?= (int) $j['kapasitas'] ?> Siswa
                                </td>

                                <td>

                                    <?php if ($j['metode_pembuatan'] === 'CSP_Backtracking'): ?>

                                        <span class="method-badge">
                                            CSP Backtracking
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-light text-dark border">
                                            Manual
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="<?= $stBadgeCls; ?>">
                                        <?= htmlspecialchars($j['status_jadwal']) ?>
                                    </span>

                                </td>

                                <?php if ($can_manage_jadwal): ?>
                                <td>
                                    <?php if ($j['status_jadwal'] === 'Aktif'): ?>
                                    <div class="d-flex gap-1">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditJadwal<?= (int)$j['id_jadwal'] ?>"
                                                title="Ubah Jadwal">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>

                                        <form method="POST"
                                              action="<?= base_url('modules/jadwal/kelola_aksi.php') ?>"
                                              data-confirm="Batalkan jadwal kelas <?= htmlspecialchars($j['nama_kelas'], ENT_QUOTES) ?>? Jadwal yang dibatalkan tidak lagi tampil sebagai jadwal aktif siswa."
                                              data-confirm-title="Konfirmasi Pembatalan Jadwal"
                                              data-confirm-ok="Ya, Batalkan"
                                              data-confirm-color="#dc3545"
                                              style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal']) ?>">
                                            <input type="hidden" name="id_jadwal" value="<?= (int)$j['id_jadwal'] ?>">
                                            <input type="hidden" name="aksi" value="batalkan">
                                            <input type="hidden" name="return_bulan" value="<?= (int)$calMonth ?>">
                                            <input type="hidden" name="return_tahun" value="<?= (int)$calYear ?>">
                                            <button type="submit"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="Batalkan Jadwal">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>
                                    </div>
                                    <?php elseif ($j['status_jadwal'] === 'Dibatalkan' && $can_manage_csp): ?>
                                        <a href="<?= base_url('modules/jadwal/index.php'); ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="Jadwalkan ulang melalui Penjadwalan Otomatis CSP">
                                            <i class="bi bi-cpu me-1"></i>Jadwalkan CSP
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <?php if ($pg['total_rows'] > 0): ?>
                <div class="p-3 border-top bg-white">
                    <?= render_pagination($pg['total_rows'], $pg['per_page'], $pg['current'], $filterQueryParams); ?>
                </div>
            <?php endif; ?>

            <?php if ($can_manage_jadwal): ?>
            <?php foreach ($jadwal_list as $j): ?>
                <?php if (($j['status_jadwal'] ?? '') !== 'Aktif') continue; ?>
                <div class="modal fade" id="modalEditJadwal<?= (int)$j['id_jadwal'] ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0 shadow">
                            <form method="POST"
                                  action="<?= base_url('modules/jadwal/kelola_aksi.php') ?>"
                                  data-confirm="Simpan perubahan jadwal kelas <?= htmlspecialchars($j['nama_kelas'], ENT_QUOTES) ?>? Perubahan akan langsung memperbarui jadwal kelas dan portal siswa."
                                  data-confirm-title="Konfirmasi Ubah Jadwal"
                                  data-confirm-ok="Ya, Simpan Jadwal"
                                  data-confirm-icon="question">
                                <div class="modal-header" style="background:#E8FDFF;color:#173B38;">
                                    <h5 class="modal-title fw-bold">Ubah Jadwal: <?= htmlspecialchars($j['nama_kelas']) ?></h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal']) ?>">
                                    <input type="hidden" name="id_jadwal" value="<?= (int)$j['id_jadwal'] ?>">
                                    <input type="hidden" name="aksi" value="ubah">
                                    <input type="hidden" name="return_bulan" value="<?= (int)$calMonth ?>">
                                    <input type="hidden" name="return_tahun" value="<?= (int)$calYear ?>">

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Tutor Pengajar</label>
                                        <select name="id_tutor" class="form-select" required>
                                            <?php foreach ($tutor_aktif_list as $ta): ?>
                                                <option value="<?= (int)$ta['id_tutor'] ?>" <?= ((int)$j['id_tutor'] === (int)$ta['id_tutor']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($ta['nama_tutor']) ?> (<?= htmlspecialchars($ta['keahlian']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Ruangan</label>
                                        <select name="id_ruangan" class="form-select" required>
                                            <?php foreach ($ruangan_aktif_list as $ra): ?>
                                                <option value="<?= (int)$ra['id_ruangan'] ?>" <?= ((int)$j['id_ruangan'] === (int)$ra['id_ruangan']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($ra['nama_ruangan']) ?> (Kapasitas: <?= (int)$ra['kapasitas'] ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label fw-semibold">Tanggal (Opsional / Sesi Spesifik)</label>
                                            <input type="date" name="tanggal" class="form-control js-jadwal-tanggal" value="<?= htmlspecialchars((string)($j['tanggal'] ?? '')) ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-semibold">Hari Operasional</label>
                                            <select name="hari" class="form-select js-jadwal-hari" required>
                                                <?php foreach (jadwal_operational_days() as $h): ?>
                                                    <option value="<?= $h ?>" <?= ($j['hari'] === $h) ? 'selected' : '' ?>><?= $h ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <?php
                                    $curSlotVal = substr((string)$j['jam_mulai'], 0, 5) . ':00-' . substr((string)$j['jam_selesai'], 0, 5) . ':00';
                                    $validSlotsForDay = jadwal_slots_by_day((string)$j['hari']);
                                    ?>
                                    <div class="mb-2">
                                        <label class="form-label fw-semibold">Sesi Waktu Operasional</label>
                                        <select name="sesi_slot" class="form-select js-jadwal-slot" data-current="<?= htmlspecialchars($curSlotVal, ENT_QUOTES, 'UTF-8') ?>" required>
                                            <?php foreach ($validSlotsForDay as $vs): ?>
                                                <?php $sVal = $vs['mulai'] . '-' . $vs['selesai']; ?>
                                                <option value="<?= htmlspecialchars($sVal) ?>" <?= ($curSlotVal === $sVal) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($vs['label']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted d-block mt-1">Senin/Rabu/Jumat: 14.00–17.00 | Selasa/Kamis/Sabtu: 10.00–12.00 &amp; 14.00–17.00.</small>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-save me-1"></i> Simpan Perubahan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Modal Edit Dinamis saat mengklik sesi langsung di Kalender -->
            <div class="modal fade" id="modalEditJadwalDynamic" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <form method="POST"
                              action="<?= base_url('modules/jadwal/kelola_aksi.php') ?>"
                              data-confirm="Simpan perubahan jadwal ini? Sistem akan memvalidasi bentrok tutor, ruangan, siswa, dan jam sekolah."
                              data-confirm-title="Konfirmasi Ubah Jadwal"
                              data-confirm-ok="Ya, Simpan Jadwal"
                              data-confirm-icon="question">
                            <div class="modal-header" style="background:#E8FDFF;color:#173B38;">
                                <h5 class="modal-title fw-bold">Ubah Jadwal: <span id="dynEditNamaKelas">-</span></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal']) ?>">
                                <input type="hidden" name="id_jadwal" id="dynEditIdJadwal" value="">
                                <input type="hidden" name="aksi" value="ubah">
                                <input type="hidden" name="return_bulan" value="<?= (int)$calMonth ?>">
                                <input type="hidden" name="return_tahun" value="<?= (int)$calYear ?>">

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Tutor Pengajar</label>
                                    <select name="id_tutor" id="dynEditIdTutor" class="form-select" required>
                                        <?php foreach ($tutor_aktif_list as $ta): ?>
                                            <option value="<?= (int)$ta['id_tutor'] ?>"><?= htmlspecialchars($ta['nama_tutor']) ?> (<?= htmlspecialchars($ta['keahlian']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Ruangan</label>
                                    <select name="id_ruangan" id="dynEditIdRuangan" class="form-select" required>
                                        <?php foreach ($ruangan_aktif_list as $ra): ?>
                                            <option value="<?= (int)$ra['id_ruangan'] ?>"><?= htmlspecialchars($ra['nama_ruangan']) ?> (Kapasitas: <?= (int)$ra['kapasitas'] ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label fw-semibold">Tanggal</label>
                                        <input type="date" name="tanggal" id="dynEditTanggal" class="form-control js-jadwal-tanggal">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label fw-semibold">Hari Operasional</label>
                                        <select name="hari" id="dynEditHari" class="form-select js-jadwal-hari" required>
                                            <?php foreach (jadwal_operational_days() as $h): ?>
                                                <option value="<?= $h ?>"><?= $h ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Sesi Waktu Operasional</label>
                                    <select name="sesi_slot" id="dynEditSlot" class="form-select js-jadwal-slot" required></select>
                                    <small class="text-muted d-block mt-1">Validasi bentrok &amp; jam sekolah siswa dijalankan otomatis saat menyimpan.</small>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        <?php else: ?>

            <div class="empty-schedule">

                <i class="bi bi-calendar-x d-block"></i>

                <h5>Belum Ada Jadwal Aktif</h5>

                <p>
                    Belum terdapat jadwal kelas aktif di dalam database.
                    Silakan jalankan penjadwalan otomatis terlebih dahulu.
                </p>

                <?php if ($can_manage_csp): ?>
                <a
                    href="<?= base_url('modules/jadwal/index.php') ?>"
                    class="btn-schedule">

                    <i class="bi bi-cpu"></i>
                    Buka Penjadwalan Otomatis

                </a>
                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('formFilterJadwal');
    if (form) {
        form.querySelectorAll('.jadwal-filter-auto').forEach(function (el) {
            el.addEventListener('change', function () {
                form.submit();
            });
        });
        let timer = null;
        form.querySelectorAll('.jadwal-filter-text').forEach(function (inp) {
            inp.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    form.submit();
                }, 600);
            });
        });
    }

    const slotsByGroup = {
        mwf: [
            { value: '14:00:00-15:00:00', label: '14.00–15.00 WITA' },
            { value: '15:00:00-16:00:00', label: '15.00–16.00 WITA' },
            { value: '16:00:00-17:00:00', label: '16.00–17.00 WITA' }
        ],
        tts: [
            { value: '10:00:00-11:00:00', label: '10.00–11.00 WITA' },
            { value: '11:00:00-12:00:00', label: '11.00–12.00 WITA' },
            { value: '14:00:00-15:00:00', label: '14.00–15.00 WITA' },
            { value: '15:00:00-16:00:00', label: '15.00–16.00 WITA' },
            { value: '16:00:00-17:00:00', label: '16.00–17.00 WITA' }
        ]
    };
    const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    function refreshSlotSelect(modalEl, preferredSlot) {
        const hariEl = modalEl.querySelector('.js-jadwal-hari');
        const slotEl = modalEl.querySelector('.js-jadwal-slot');
        if (!hariEl || !slotEl) return;
        const h = hariEl.value;
        const list = (h === 'Senin' || h === 'Rabu' || h === 'Jumat') ? slotsByGroup.mwf : slotsByGroup.tts;
        const current = preferredSlot || slotEl.value || slotEl.getAttribute('data-current') || '';
        slotEl.innerHTML = '';
        let matched = false;
        list.forEach(function (it) {
            const opt = document.createElement('option');
            opt.value = it.value;
            opt.textContent = it.label;
            if (it.value === current) {
                opt.selected = true;
                matched = true;
            }
            slotEl.appendChild(opt);
        });
        if (!matched && slotEl.options.length > 0) {
            slotEl.options[0].selected = true;
        }
    }

    document.querySelectorAll('.js-jadwal-hari').forEach(function (sel) {
        sel.addEventListener('change', function () {
            const modalEl = sel.closest('.modal');
            if (modalEl) refreshSlotSelect(modalEl);
        });
    });

    document.querySelectorAll('.js-jadwal-tanggal').forEach(function (inp) {
        inp.addEventListener('change', function () {
            const modalEl = inp.closest('.modal');
            if (!modalEl || !inp.value) return;
            const d = new Date(inp.value + 'T00:00:00');
            if (isNaN(d.getTime())) return;
            const dayName = dayNames[d.getDay()];
            const hariEl = modalEl.querySelector('.js-jadwal-hari');
            if (dayName === 'Minggu') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: 'Hari Minggu Libur', text: 'Tidak ada kegiatan pembelajaran pada hari Minggu.' });
                }
                inp.value = '';
                return;
            }
            if (hariEl && dayName) {
                hariEl.value = dayName;
                refreshSlotSelect(modalEl);
            }
        });
    });

    window.openDynamicEditJadwal = function (data) {
        const modalEl = document.getElementById('modalEditJadwalDynamic');
        if (!modalEl || typeof bootstrap === 'undefined') return;
        document.getElementById('dynEditNamaKelas').textContent = data.nama_kelas || '-';
        document.getElementById('dynEditIdJadwal').value = data.id_jadwal || '';
        if (data.id_tutor) document.getElementById('dynEditIdTutor').value = String(data.id_tutor);
        if (data.id_ruangan) document.getElementById('dynEditIdRuangan').value = String(data.id_ruangan);
        document.getElementById('dynEditTanggal').value = data.tanggal_raw || '';
        document.getElementById('dynEditHari').value = data.hari || 'Senin';
        const curSlot = (data.jam_mulai && data.jam_selesai) ? (data.jam_mulai + ':00-' + data.jam_selesai + ':00') : '';
        refreshSlotSelect(modalEl, curSlot);
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };
});
</script>

<?php
require_once BASEPATH . '/includes/footer.php';
?>
