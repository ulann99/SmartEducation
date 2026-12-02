
<?php
/**
 * PENGELOLAAN DATA RUANGAN
 * SMART EDUCATION PAREPARE
 */

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once BASEPATH . '/config/helper.php';
require_permission('ruangan', 'monitor');

$can_manage_ruangan = has_permission('ruangan', 'manage');

$current_page = 'ruangan';
$page_title = 'Ruangan';

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['csrf_token'];

// FILTER PENCARIAN
$cari = trim($_GET['cari'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$req_page = (int)($_GET['page'] ?? 1);
$per_page = 9;

$whereR = " WHERE 1=1 ";
$params = [];

if ($cari !== '') {
    $whereR .= "
        AND (
            r.kode_ruangan LIKE :cari_kode
            OR r.nama_ruangan LIKE :cari_nama
            OR r.lokasi LIKE :cari_lok
        )
    ";
    $kwR = '%' . $cari . '%';
    $params[':cari_kode'] = $kwR;
    $params[':cari_nama'] = $kwR;
    $params[':cari_lok']  = $kwR;
}

if (in_array($filter_status, ['Aktif', 'Non-Aktif'], true)) {
    $whereR .= " AND r.status_ruangan = :status";
    $params[':status'] = $filter_status;
}

$stmtCountR = $pdo->prepare("SELECT COUNT(*) FROM ruangan r $whereR");
$stmtCountR->execute($params);
$total_ruangan_filtered = (int)$stmtCountR->fetchColumn();
$pg_ruangan = paginate_params($total_ruangan_filtered, $per_page, $req_page);

// AMBIL DATA RUANGAN DENGAN PAGINATION
$sql = "
    SELECT
        r.*,
        (
            SELECT COUNT(*)
            FROM kelas k
            WHERE k.id_ruangan = r.id_ruangan
        ) AS total_kelas
    FROM ruangan r
    $whereR
    ORDER BY r.id_ruangan DESC
    LIMIT :lim OFFSET :off
";

$stmt = $pdo->prepare($sql);
foreach ($params as $kR => $vR) {
    $stmt->bindValue($kR, $vR);
}
$stmt->bindValue(':lim', $pg_ruangan['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg_ruangan['offset'], PDO::PARAM_INT);
$stmt->execute();
$ruangan_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// STATISTIK RUANGAN
$total_ruangan = (int)$pdo->query("
    SELECT COUNT(*) FROM ruangan
")->fetchColumn();

$total_aktif = (int)$pdo->query("
    SELECT COUNT(*)
    FROM ruangan
    WHERE status_ruangan = 'Aktif'
")->fetchColumn();

$total_nonaktif = (int)$pdo->query("
    SELECT COUNT(*)
    FROM ruangan
    WHERE status_ruangan = 'Non-Aktif'
")->fetchColumn();

// AMBIL NOTIFIKASI FLASH
$flash = get_flash();

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';
?>

<style>
:root {
    --room-primary: #287e72;
    --room-dark: #173b38;
    --room-mint: #98ede1;
    --room-soft: #e8fdff;
    --room-text: #173f3b;
    --room-muted: #718582;
    --room-border: #e2efec;
    --room-bg: #f6fbfa;
}

/* HALAMAN */

.room-page {
    padding: 12px 16px 25px;
    color: var(--room-text);
}

/* HEADER */

.room-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 17px;
}

.room-heading h4 {
    margin: 0 0 4px;
    color: var(--room-dark);
    font-size: 19px;
    font-weight: 700;
}

.room-heading p {
    margin: 0;
    color: var(--room-muted);
    font-size: 12px;
}

/* TOMBOL TAMBAH */

.room-toolbar {
    display: flex;
    justify-content: flex-end;
}

.btn-room-primary,
.btn-room-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 16px;
    min-height: 40px;
    border: 1px solid var(--room-primary);
    border-radius: 9px;
    background: var(--room-primary);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: .2s ease;
}

.btn-room-primary:hover,
.btn-room-save:hover {
    background: var(--room-dark);
    border-color: var(--room-dark);
    color: #fff;
}

/* STATISTIK */

.room-stat {
    height: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    background: #fff;
    border: 1px solid var(--room-border);
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(20,60,50,.04);
}

.room-stat-icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--room-soft);
    color: var(--room-primary);
    font-size: 18px;
}

.room-stat small {
    display: block;
    color: var(--room-muted);
    font-size: 11px;
}

.room-stat strong {
    display: block;
    margin-top: 3px;
    color: var(--room-text);
    font-size: 19px;
    font-weight: 700;
}

/* KARTU RUANGAN */

.room-card {
    height: 100%;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--room-border);
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(20,60,50,.04);
    transition: box-shadow .2s ease, transform .2s ease;
}

.room-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(20,60,50,.08);
}

.room-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 13px 15px;
    background: #fbfefd;
    border-bottom: 1px solid var(--room-border);
}

.room-number {
    padding: 5px 9px;
    border-radius: 7px;
    background: var(--room-soft);
    color: var(--room-dark);
    font-size: 10px;
    font-weight: 700;
}

/* STATUS */

.room-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.status-active {
    background: #e3f8ed;
    color: #198754;
}

.status-inactive {
    background: #fce8e8;
    color: #c0392b;
}

/* ISI KARTU */

.room-card-body {
    padding: 15px;
}

.room-heading-info {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
}

.room-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--room-soft);
    color: var(--room-primary);
    font-size: 19px;
}

.room-name {
    margin: 0 0 4px;
    color: var(--room-dark);
    font-size: 15px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* INFORMASI RUANGAN */

.room-info {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    margin-bottom: 7px;
    color: var(--room-muted);
    font-size: 11px;
    line-height: 1.5;
}

.room-info i {
    flex-shrink: 0;
    color: var(--room-primary);
}

.room-info strong {
    color: var(--room-text);
}

/* FASILITAS */

.room-facilities {
    min-height: 58px;
    margin: 13px 0;
    padding: 10px 12px;
    border: 1px solid #edf3f1;
    border-radius: 9px;
    background: #f7faf9;
}

.room-facilities small {
    display: block;
    margin-bottom: 4px;
    color: var(--room-primary);
    font-size: 10px;
    font-weight: 700;
}

.room-facilities p {
    margin: 0;
    color: #40564f;
    font-size: 11px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* TOMBOL AKSI */

.room-actions {
    display: flex;
    gap: 8px;
}

.btn-room-edit {
    flex: 1;
    min-height: 34px;
    border: 1px solid #b9e4dc;
    border-radius: 8px;
    background: #fff;
    color: var(--room-primary);
    font-size: 11px;
    font-weight: 600;
    transition: .2s ease;
}

.btn-room-edit:hover {
    background: var(--room-primary);
    color: #fff;
}

.btn-room-delete {
    width: 36px;
    min-height: 34px;
    border: 1px solid #f2c5ca;
    border-radius: 8px;
    background: #fff;
    color: #dc3545;
    transition: .2s ease;
}

.btn-room-delete:hover {
    background: #dc3545;
    color: #fff;
}

/* KARTU KOSONG */

.room-empty {
    padding: 45px 20px;
    color: var(--room-muted);
    text-align: center;
}

.room-empty i {
    display: block;
    margin-bottom: 10px;
    color: var(--room-primary);
    font-size: 32px;
}

/* PENCARIAN */

.room-search-card {
    margin-bottom: 17px;
    border: 1px solid var(--room-border);
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(20,60,50,.04);
}

.room-search-card .card-body {
    padding: 13px 15px;
}

.room-search-card .form-control,
.room-search-card .form-select {
    min-height: 37px;
    border: 1px solid var(--room-border);
    border-radius: 8px;
    font-size: 12px;
}

.room-search-card .form-control:focus,
.room-search-card .form-select:focus {
    border-color: var(--room-primary);
    box-shadow: 0 0 0 3px rgba(40,126,114,.09);
}

.room-search-card .btn {
    min-height: 37px;
    padding: 8px 13px;
    border-radius: 8px;
    font-size: 11px;
}

/* MODAL FORM */

.room-modal .modal-content {
    overflow: hidden;
    border: 1px solid var(--room-border);
    border-radius: 14px;
}

.room-modal .modal-header {
    padding: 14px 18px;
    background: var(--room-soft);
    border-bottom: 1px solid var(--room-border);
}

.room-modal .modal-title {
    color: var(--room-dark);
    font-size: 15px;
    font-weight: 700;
}

.room-modal .modal-body {
    padding: 18px;
}

.room-modal .form-label {
    margin-bottom: 6px;
    color: #254b45;
    font-size: 11px;
    font-weight: 600;
}

.room-modal .form-control,
.room-modal .form-select {
    min-height: 38px;
    padding: 8px 11px;
    border: 1px solid #d5e7e2;
    border-radius: 8px;
    font-size: 12px;
    box-shadow: none;
}

.room-modal .form-control:focus,
.room-modal .form-select:focus {
    border-color: var(--room-primary);
    box-shadow: 0 0 0 3px rgba(40,126,114,.10);
}

.room-modal textarea.form-control {
    min-height: 75px;
}

.room-modal .modal-footer {
    padding: 12px 18px;
    border-top: 1px solid var(--room-border);
}

.btn-room-cancel {
    min-height: 36px;
    padding: 8px 14px;
    border: 0;
    border-radius: 8px;
    background: #737e85;
    color: white;
    font-size: 11px;
    font-weight: 600;
}

/* RESPONSIVE */

@media (max-width: 768px) {
    .room-page {
        padding: 12px;
    }

    .room-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .room-toolbar {
        width: 100%;
        justify-content: flex-start;
    }

    .room-stat {
        padding: 12px;
    }
}

@media (max-width: 576px) {
    .room-heading h4 {
        font-size: 17px;
    }

    .btn-room-primary {
        min-height: 38px;
        font-size: 11px;
    }

    .room-stat strong {
        font-size: 17px;
    }
}

/* SWEETALERT */

.swal-room-popup {
    border-radius: 18px !important;
    padding: 25px !important;
    font-family: inherit;
}

.swal-room-popup .swal2-title {
    color: #173b38;
    font-size: 21px;
    font-weight: 700;
}

.swal-room-popup .swal2-html-container {
    color: #718582;
    font-size: 13px;
    line-height: 1.7;
}

.swal-room-popup .swal2-styled {
    padding: 10px 20px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

.swal-room-popup .swal2-styled:focus {
    box-shadow: none;
}
</style>

<div class="room-page">

    <!-- HEADER HALAMAN -->
    <div class="room-heading">
        <div>
            <h4></h4>
            <p></p>
        </div>

        <?php if ($can_manage_ruangan): ?>
        <div class="room-toolbar">
            <button
                type="button"
                class="btn-room-primary"
                data-bs-toggle="modal"
                data-bs-target="#modalTambahRuangan"
            >
                <i class="bi bi-plus-lg"></i>
                Tambah Ruangan Baru
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- STATISTIK -->
    <div class="row g-3 mb-3">

        <div class="col-md-4">
            <div class="room-stat">
                <div class="room-stat-icon">
                    <i class="bi bi-door-closed"></i>
                </div>
                <div>
                    <small>Total Ruangan</small>
                    <strong><?= $total_ruangan ?></strong>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="room-stat">
                <div class="room-stat-icon">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <small>Ruangan Aktif</small>
                    <strong><?= $total_aktif ?></strong>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="room-stat">
                <div class="room-stat-icon">
                    <i class="bi bi-pause-circle"></i>
                </div>
                <div>
                    <small>Ruangan Non-Aktif</small>
                    <strong><?= $total_nonaktif ?></strong>
                </div>
            </div>
        </div>

    </div>

    <!-- PENCARIAN DAN FILTER -->
    <div class="room-search-card">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-center">

                <div class="col-md-6">
                    <input
                        type="text"
                        name="cari"
                        class="form-control"
                        value="<?= htmlspecialchars($cari) ?>"
                        placeholder="Cari nama atau lokasi ruangan..."
                    >
                </div>

                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">Semua Status</option>

                        <option value="Aktif"
                            <?= $filter_status === 'Aktif' ? 'selected' : '' ?>>
                            Aktif
                        </option>

                        <option value="Non-Aktif"
                            <?= $filter_status === 'Non-Aktif' ? 'selected' : '' ?>>
                            Non-Aktif
                        </option>
                    </select>
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-search"></i>
                        Cari
                    </button>

                    <a
                        href="<?= base_url('modules/ruangan/index.php') ?>"
                        class="btn btn-outline-secondary"
                    >
                        Reset
                    </a>
                </div>

            </form>
        </div>
    </div>

    <!-- DAFTAR RUANGAN -->
    <div class="row g-3">

        <?php if (empty($ruangan_list)): ?>

            <div class="col-12">
                <div class="room-card room-empty">
                    <i class="bi bi-door-closed"></i>
                    <strong>Belum Ada Data Ruangan</strong>
                    <p class="small mb-0 mt-2">
                        Silakan tambahkan data ruangan baru.
                    </p>
                </div>
            </div>

        <?php else: ?>

            <?php foreach ($ruangan_list as $r): ?>

                <div class="col-xl-4 col-md-6">
                    <div class="room-card">

                        <div class="room-card-header">

                            <span class="room-number">
                                <?= htmlspecialchars($r['kode_ruangan'] ?: ('R' . str_pad((string)$r['id_ruangan'], 3, '0', STR_PAD_LEFT))) ?>
                            </span>

                            <?php if ($r['status_ruangan'] === 'Aktif'): ?>
                                <span class="room-status status-active">
                                    Aktif
                                </span>
                            <?php else: ?>
                                <span class="room-status status-inactive">
                                    Non-Aktif
                                </span>
                            <?php endif; ?>

                        </div>

                        <div class="room-card-body">

                            <div class="room-heading-info">

                                <div class="room-icon">
                                    <i class="bi bi-door-closed-fill"></i>
                                </div>

                                <div>
                                    <h5 class="room-name">
                                        <?= htmlspecialchars($r['nama_ruangan']) ?>
                                    </h5>

                                    <div class="room-info">
                                        <i class="bi bi-people"></i>
                                        <span>
                                            Kapasitas:
                                            <strong>
                                                <?= (int)$r['kapasitas'] ?> Siswa
                                            </strong>
                                        </span>
                                    </div>

                                    <div class="room-info">
                                        <i class="bi bi-geo-alt"></i>
                                        <span>
                                            <?= htmlspecialchars($r['lokasi']) ?>
                                        </span>
                                    </div>

                                    <div class="room-info">
                                        <i class="bi bi-calendar-check"></i>
                                        <span>
                                            <?= (int)$r['total_kelas'] ?> Kelas
                                        </span>
                                    </div>
                                </div>

                            </div>

                            <div class="room-facilities">
                                <small>
                                    <i class="bi bi-stars me-1"></i>
                                    Fasilitas Ruangan
                                </small>

                                <p>
                                    <?= htmlspecialchars(
                                        $r['fasilitas'] ?: 'Belum ada informasi fasilitas'
                                    ) ?>
                                </p>
                            </div>

                            <?php if ($can_manage_ruangan): ?>
                            <div class="room-actions">

                                <!-- TOMBOL EDIT -->
                                <button
                                    type="button"
                                    class="btn-room-edit"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditRuangan<?= (int)$r['id_ruangan'] ?>"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                    Edit Ruangan
                                </button>

                                <!-- TOMBOL HAPUS -->
                                <button
                                    type="button"
                                    class="btn-room-delete tombol-hapus-ruangan"
                                    data-id="<?= (int)$r['id_ruangan'] ?>"
                                    data-nama="<?= htmlspecialchars(
                                        $r['nama_ruangan'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                    title="Hapus Ruangan"
                                >
                                    <i class="bi bi-trash"></i>
                                </button>

                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

    <?php if ($pg_ruangan['total_rows'] > 0): ?>
        <div class="card border-0 shadow-sm mt-3">
            <div class="card-body py-3">
                <?= render_pagination($pg_ruangan['total_rows'], $pg_ruangan['per_page'], $pg_ruangan['current'], ['cari' => $cari, 'status' => $filter_status]); ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($can_manage_ruangan): ?>
<!-- ========================================
     MODAL TAMBAH RUANGAN
========================================= -->

<div
    class="modal fade room-modal"
    id="modalTambahRuangan"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form
                action="<?= base_url('modules/ruangan/create.php') ?>"
                method="POST"
                class="form-konfirmasi"
                data-judul="Tambah Ruangan?"
                data-pesan="Apakah Anda yakin ingin menambahkan ruangan ini?"
                data-tombol="Ya, Tambahkan"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrf_token) ?>"
                >

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-door-open me-2"></i>
                        Tambah Ruangan Baru
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">

                    <div class="mb-3">
                        <label class="form-label">
                            Nama Ruangan *
                        </label>

                        <input
                            type="text"
                            name="nama_ruangan"
                            class="form-control"
                            maxlength="100"
                            required
                        >
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">
                                Kapasitas Siswa *
                            </label>

                            <input
                                type="number"
                                name="kapasitas"
                                class="form-control"
                                min="1"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Status Ruangan
                            </label>

                            <select
                                name="status_ruangan"
                                class="form-select"
                                required
                            >
                                <option value="Aktif" selected>
                                    Aktif
                                </option>

                                <option value="Non-Aktif">
                                    Non-Aktif
                                </option>
                            </select>
                        </div>

                    </div>

                    <div class="mt-3">
                        <label class="form-label">
                            Lokasi *
                        </label>

                        <input
                            type="text"
                            name="lokasi"
                            class="form-control"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="mt-3">
                        <label class="form-label">
                            Fasilitas Ruangan
                        </label>

                        <textarea
                            name="fasilitas"
                            class="form-control"
                            rows="3"
                        ></textarea>
                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn-room-cancel"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn-room-save">
                        <i class="bi bi-check-circle"></i>
                        Simpan Ruangan
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>

<!-- ========================================
     MODAL EDIT RUANGAN
========================================= -->

<?php foreach ($ruangan_list as $r): ?>

    <div
        class="modal fade room-modal"
        id="modalEditRuangan<?= (int)$r['id_ruangan'] ?>"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <form
                    action="<?= base_url('modules/ruangan/edit.php') ?>"
                    method="POST"
                    class="form-konfirmasi"
                    data-judul="Simpan Perubahan?"
                    data-pesan="Apakah Anda yakin ingin menyimpan perubahan data ruangan ini?"
                    data-tombol="Ya, Simpan"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($csrf_token) ?>"
                    >

                    <input
                        type="hidden"
                        name="id_ruangan"
                        value="<?= (int)$r['id_ruangan'] ?>"
                    >

                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-pencil-square me-2"></i>
                            Edit Data Ruangan
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>
                    </div>

                    <div class="modal-body">

                        <div class="mb-3">
                            <label class="form-label">
                                Nama Ruangan *
                            </label>

                            <input
                                type="text"
                                name="nama_ruangan"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($r['nama_ruangan']) ?>"
                                required
                            >
                        </div>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">
                                    Kapasitas Siswa *
                                </label>

                                <input
                                    type="number"
                                    name="kapasitas"
                                    class="form-control"
                                    min="1"
                                    value="<?= (int)$r['kapasitas'] ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Status Ruangan
                                </label>

                                <select
                                    name="status_ruangan"
                                    class="form-select"
                                    required
                                >
                                    <option
                                        value="Aktif"
                                        <?= $r['status_ruangan'] === 'Aktif' ? 'selected' : '' ?>
                                    >
                                        Aktif
                                    </option>

                                    <option
                                        value="Non-Aktif"
                                        <?= $r['status_ruangan'] === 'Non-Aktif' ? 'selected' : '' ?>
                                    >
                                        Non-Aktif
                                    </option>
                                </select>
                            </div>

                        </div>

                        <div class="mt-3">
                            <label class="form-label">
                                Lokasi *
                            </label>

                            <input
                                type="text"
                                name="lokasi"
                                class="form-control"
                                maxlength="150"
                                value="<?= htmlspecialchars($r['lokasi']) ?>"
                                required
                            >
                        </div>

                        <div class="mt-3">
                            <label class="form-label">
                                Fasilitas Ruangan
                            </label>

                            <textarea
                                name="fasilitas"
                                class="form-control"
                                rows="3"
                            ><?= htmlspecialchars($r['fasilitas'] ?? '') ?></textarea>
                        </div>

                    </div>

                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn-room-cancel"
                            data-bs-dismiss="modal"
                        >
                            Batal
                        </button>

                        <button type="submit" class="btn-room-save">
                            <i class="bi bi-save"></i>
                            Simpan Perubahan
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </div>

<?php endforeach; ?>
<?php endif; ?>


<!-- ========================================
     SWEETALERT2
========================================= -->

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const warnaUtama = '#287e72';

    // KONFIGURASI SWEETALERT
    const notifikasi = Swal.mixin({
        confirmButtonColor: warnaUtama,
        cancelButtonColor: '#737e85',
        buttonsStyling: true,
        customClass: {
            popup: 'swal-room-popup'
        }
    });


    // =====================================
    // 1. NOTIFIKASI BERHASIL / GAGAL
    // =====================================

    const flash = <?= json_encode(
        $flash,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    if (flash && flash.message) {

        const berhasil = flash.type === 'success';

        notifikasi.fire({
            icon: berhasil ? 'success' : 'error',
            title: berhasil ? 'Berhasil!' : 'Terjadi Kesalahan',
            text: flash.message,
            confirmButtonText: 'Mengerti',
            confirmButtonColor: berhasil ? warnaUtama : '#dc3545',
            allowOutsideClick: false
        });
    }


    // =====================================
    // 2. KONFIRMASI TAMBAH DAN EDIT
    // =====================================

    document.querySelectorAll('.form-konfirmasi').forEach(function (form) {

        form.addEventListener('submit', function (event) {

            // Jika sudah dikonfirmasi, lanjutkan submit
            if (form.dataset.dikonfirmasi === 'ya') {
                return;
            }

            event.preventDefault();

            if (form.dataset.menunggu === 'ya') {
                return;
            }

            form.dataset.menunggu = 'ya';

            notifikasi.fire({
                icon: 'question',
                title: form.dataset.judul,
                text: form.dataset.pesan,
                showCancelButton: true,
                confirmButtonText: form.dataset.tombol,
                cancelButtonText: 'Batal',
                confirmButtonColor: warnaUtama,
                cancelButtonColor: '#737e85',
                reverseButtons: true,
                focusCancel: true
            }).then(function (result) {

                if (result.isConfirmed) {

                    form.dataset.dikonfirmasi = 'ya';

                    notifikasi.fire({
                        title: 'Sedang Memproses...',
                        text: 'Mohon tunggu sebentar.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        didOpen: function () {
                            Swal.showLoading();
                        }
                    });

                    form.requestSubmit();

                } else {

                    form.dataset.menunggu = 'tidak';

                }

            });

        });

    });


    // =====================================
    // 3. KONFIRMASI HAPUS RUANGAN
    // =====================================

    document.querySelectorAll('.tombol-hapus-ruangan').forEach(function (button) {

        button.addEventListener('click', function () {

            const id = this.dataset.id;
            const nama = this.dataset.nama;

            notifikasi.fire({
                icon: 'warning',
                title: 'Hapus Ruangan?',
                html: 'Apakah Anda yakin ingin menghapus ruangan <strong>' +
                      escapeHtml(nama) +
                      '</strong>?<br><br>' +
                      '<small>Data yang sudah dihapus tidak dapat dikembalikan.</small>',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#737e85',
                reverseButtons: true,
                focusCancel: true
            }).then(function (result) {

                if (result.isConfirmed) {

                    // BUAT FORM PENGHAPUSAN
                    const form = document.createElement('form');

                    form.method = 'POST';
                    form.action = <?= json_encode(
                        base_url('modules/ruangan/delete.php')
                    ) ?>;

                    const csrf = document.createElement('input');
                    csrf.type = 'hidden';
                    csrf.name = 'csrf_token';
                    csrf.value = <?= json_encode($csrf_token) ?>;

                    const inputId = document.createElement('input');
                    inputId.type = 'hidden';
                    inputId.name = 'id_ruangan';
                    inputId.value = id;

                    form.appendChild(csrf);
                    form.appendChild(inputId);

                    document.body.appendChild(form);

                    notifikasi.fire({
                        title: 'Sedang Menghapus...',
                        text: 'Mohon tunggu sebentar.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        didOpen: function () {
                            Swal.showLoading();
                        }
                    });

                    form.submit();
                }

            });

        });

    });


    // =====================================
    // 4. PENGAMAN TEKS NAMA RUANGAN
    // =====================================

    function escapeHtml(text) {

        const div = document.createElement('div');

        div.textContent = text;

        return div.innerHTML;
    }

});
</script>

<?php require_once BASEPATH . '/includes/footer.php'; ?>
