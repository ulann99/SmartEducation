
<?php
/**
 * INFORMASI JADWAL SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';

require_permission('informasi_jadwal', 'monitor');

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

$jadwal_filters = [
    'nama_siswa'    => $f_nama_siswa,
    'id_tutor'      => $f_id_tutor,
    'id_paket'      => $f_id_paket,
    'hari'          => $f_hari,
    'tanggal'       => $f_tanggal,
    'id_ruangan'    => $f_id_ruangan,
    'status_jadwal' => $f_status_jadwal,
];

if (($userNow['role'] ?? '') === 'siswa_orang_tua') {
    $jadwal_filters['id_siswa'] = (int)($userNow['id_siswa'] ?? 0);
}

$total_filtered = count_jadwal_list($pdo, $jadwal_filters);
$pg = paginate_params($total_filtered, $per_page, $req_page);
$jadwal_list = get_jadwal_list($pdo, $jadwal_filters, $pg['per_page'], $pg['offset']);
$total_jadwal = $total_jadwal_aktif;

$tutor_aktif_list = $pdo->query("SELECT id_tutor, kode_tutor, nama_tutor, keahlian FROM tutor WHERE status_tutor = 'Aktif' ORDER BY nama_tutor ASC")->fetchAll(PDO::FETCH_ASSOC);
$ruangan_aktif_list = $pdo->query("SELECT id_ruangan, kode_ruangan, nama_ruangan, kapasitas, lokasi FROM ruangan WHERE status_ruangan = 'Aktif' ORDER BY nama_ruangan ASC")->fetchAll(PDO::FETCH_ASSOC);
$paket_aktif_list = $pdo->query("SELECT id_paket, kode_paket, nama_paket, jenjang FROM paket_belajar WHERE LOWER(status) = 'aktif' ORDER BY FIELD(jenjang, 'TK','SD','SMP','SMA','Semua'), nama_paket ASC")->fetchAll(PDO::FETCH_ASSOC);

$konflik_jadwal = audit_jadwal_conflicts($pdo);

$filterQueryParams = [
    'nama_siswa'    => $f_nama_siswa,
    'id_tutor'      => $f_id_tutor,
    'id_paket'      => $f_id_paket,
    'hari'          => $f_hari,
    'tanggal'       => $f_tanggal,
    'id_ruangan'    => $f_id_ruangan,
    'status_jadwal' => $f_status_jadwal,
];
$hasAnyFilter = ($f_nama_siswa !== '' || $f_id_tutor !== '' || $f_id_paket !== '' || $f_hari !== '' || $f_tanggal !== '' || $f_id_ruangan !== '' || $f_status_jadwal !== '');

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
</style>

<div class="schedule-page">

    <!-- JUDUL HALAMAN -->

    <div class="schedule-heading">

        <h2>
            <i class="bi bi-calendar3 text-success me-2"></i>
            Informasi Jadwal Belajar
        </h2>

        <p>
            Daftar jadwal kelas aktif resmi dari database beserta pemeriksaan konflik tutor, ruangan, siswa, dan kapasitas.
        </p>

    </div>

    <?php if (empty($konflik_jadwal)): ?>
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 mb-4" style="background:#E8F7F4;color:#173B38;">
            <i class="bi bi-shield-check fs-5 text-success"></i>
            <div>
                <strong>Audit Konflik Jadwal: 0 Konflik Terdeteksi.</strong>
                <span class="small d-block text-muted">Seluruh jadwal aktif memenuhi aturan bebas bentrok tutor, ruangan, siswa, kapasitas, dan kesesuaian paket.</span>
            </div>
        </div>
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

    <!-- STATISTIK -->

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

    <!-- FILTER JADWAL (7 KRITERIA) -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius:16px;">
        <div class="card-body p-3">
            <form method="GET" action="" id="formFilterJadwal" class="row g-2 align-items-end">
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Nama Siswa</label>
                    <input type="text" name="nama_siswa" class="form-control form-control-sm jadwal-filter-text"
                           placeholder="Nama / S001..." value="<?= htmlspecialchars($f_nama_siswa, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Nama Tutor</label>
                    <select name="id_tutor" class="form-select form-select-sm jadwal-filter-auto">
                        <option value="">-- Semua Tutor --</option>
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
                        <option value="">-- Semua Paket --</option>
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
                        <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'] as $hr): ?>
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
                    <a href="<?= base_url('modules/jadwal/informasi.php'); ?>" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- DAFTAR JADWAL -->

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
                                            <button type="submit"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="Batalkan Jadwal">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>
                                    </div>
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

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Hari</label>
                                        <select name="hari" class="form-select" required>
                                            <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'] as $h): ?>
                                                <option value="<?= $h ?>" <?= ($j['hari'] === $h) ? 'selected' : '' ?>><?= $h ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label fw-semibold">Jam Mulai</label>
                                            <input type="time" name="jam_mulai" class="form-control" value="<?= htmlspecialchars(substr($j['jam_mulai'], 0, 5)) ?>" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-semibold">Jam Selesai</label>
                                            <input type="time" name="jam_selesai" class="form-control" value="<?= htmlspecialchars(substr($j['jam_selesai'], 0, 5)) ?>" required>
                                        </div>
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
    if (!form) return;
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
});
</script>

<?php
require_once BASEPATH . '/includes/footer.php';
?>
