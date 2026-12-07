
<?php
/**
 * PENGELOLAAN DATA KELAS
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_permission('kelas', 'monitor');

$can_manage_kelas = has_permission('kelas', 'manage');

$current_page = 'kelas';
$page_title = 'Kelas';

if (empty($_SESSION['csrf_kelas'])) {
    $_SESSION['csrf_kelas'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_kelas'];
$search_kelas = trim((string)($_GET['search'] ?? ''));
$req_page_kelas = (int)($_GET['page'] ?? 1);
$per_page_kelas = 10;

$whereKelas = " WHERE 1=1 ";
$paramsKelas = [];
if ($search_kelas !== '') {
    $whereKelas .= " AND (k.kode_kelas LIKE :kw_k OR k.nama_kelas LIKE :kw_n OR p.nama_paket LIKE :kw_p OR t.nama_tutor LIKE :kw_t) ";
    $kwK = '%' . $search_kelas . '%';
    $paramsKelas[':kw_k'] = $kwK;
    $paramsKelas[':kw_n'] = $kwK;
    $paramsKelas[':kw_p'] = $kwK;
    $paramsKelas[':kw_t'] = $kwK;
}

$stmtCountK = $pdo->prepare("
    SELECT COUNT(*)
    FROM kelas k
    LEFT JOIN paket_belajar p ON k.id_paket = p.id_paket
    LEFT JOIN tutor t ON k.id_tutor = t.id_tutor
    $whereKelas
");
$stmtCountK->execute($paramsKelas);
$total_kelas_rows = (int)$stmtCountK->fetchColumn();
$pg_kelas = paginate_params($total_kelas_rows, $per_page_kelas, $req_page_kelas);

// Ambil data kelas dengan pagination database
$sql = "
    SELECT
        k.id_kelas,
        k.kode_kelas,
        k.nama_kelas,
        k.max_siswa,
        k.hari,
        k.jam_mulai,
        k.jam_selesai,
        k.status_kelas,
        k.id_paket,
        k.id_tutor,
        k.id_ruangan,
        p.nama_paket,
        p.jenjang,
        t.nama_tutor,
        t.keahlian,
        t.status_tutor,
        r.nama_ruangan,
        r.kapasitas,
        r.lokasi,
        j.hari AS jadwal_hari,
        j.jam_mulai AS jadwal_mulai,
        j.jam_selesai AS jadwal_selesai,
        (
            SELECT COUNT(*)
            FROM anggota_kelas ak
            WHERE ak.id_kelas = k.id_kelas
        ) AS total_siswa
    FROM kelas k
    LEFT JOIN paket_belajar p ON k.id_paket = p.id_paket
    LEFT JOIN tutor t ON k.id_tutor = t.id_tutor
    LEFT JOIN ruangan r ON k.id_ruangan = r.id_ruangan
    LEFT JOIN jadwal j ON j.id_jadwal = (
        SELECT ja.id_jadwal
        FROM jadwal ja
        WHERE ja.id_kelas = k.id_kelas
          AND ja.status_jadwal = 'Aktif'
        ORDER BY (ja.tanggal IS NULL) ASC, ja.tanggal ASC, ja.id_jadwal ASC
        LIMIT 1
    )
    $whereKelas
    ORDER BY k.id_kelas ASC
    LIMIT :lim OFFSET :off
";

$stmtK = $pdo->prepare($sql);
foreach ($paramsKelas as $kKey => $kVal) {
    $stmtK->bindValue($kKey, $kVal);
}
$stmtK->bindValue(':lim', $pg_kelas['per_page'], PDO::PARAM_INT);
$stmtK->bindValue(':off', $pg_kelas['offset'], PDO::PARAM_INT);
$stmtK->execute();
$kelas_list = $stmtK->fetchAll(PDO::FETCH_ASSOC);

// Dropdown paket belajar
$paket_list = $pdo->query("
    SELECT id_paket, nama_paket, jenjang
    FROM paket_belajar
    WHERE status = 'aktif'
    ORDER BY nama_paket ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Dropdown tutor
$tutor_list = $pdo->query("
    SELECT id_tutor, nama_tutor, keahlian
    FROM tutor
    WHERE status_tutor = 'Aktif'
    ORDER BY nama_tutor ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Dropdown ruangan
$ruangan_list = $pdo->query("
    SELECT id_ruangan, nama_ruangan, kapasitas, lokasi
    FROM ruangan
    WHERE status_ruangan = 'Aktif'
    ORDER BY nama_ruangan ASC
")->fetchAll(PDO::FETCH_ASSOC);

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';
?>

<style>
/* =====================================================
   DATA KELAS — CLEAN MINIMAL UI
   Sidebar, navbar, query, modal, and business logic stay intact.
===================================================== */
.kelas-page {
    width: 100%;
    max-width: 100%;
    padding: 14px 18px 28px;
    color: #173f3b;
}

.kelas-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin: 4px 0 16px;
}
.kelas-page-heading__text { min-width: 0; }
.kelas-page-eyebrow {
    display: block;
    margin-bottom: 4px;
    color: #718a84;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .12em;
    text-transform: uppercase;
}
.kelas-page-title {
    margin: 0 0 4px;
    color: #173f3b;
    font-size: 23px;
    line-height: 1.25;
    font-weight: 750;
}
.kelas-page-description {
    margin: 0;
    color: #7d8d88;
    font-size: 12px;
}
.kelas-toolbar { display: flex; justify-content: flex-end; flex: 0 0 auto; }
.btn-kelas {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    padding: 9px 15px;
    border: 1px solid #258879;
    border-radius: 9px;
    background: #258879;
    color: #fff;
    font-size: 12px;
    font-weight: 650;
    white-space: nowrap;
    transition: background .18s ease, border-color .18s ease;
}
.btn-kelas:hover { background: #1d7165; border-color: #1d7165; color: #fff; }

.kelas-card {
    width: 100%;
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid #e5efec;
    border-radius: 14px;
    box-shadow: 0 4px 16px rgba(20,60,50,.035);
}
.kelas-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    padding: 14px 17px;
    border-bottom: 1px solid #e8f0ed;
}
.kelas-card-heading { min-width: 190px; }
.kelas-card-header h5 {
    margin: 0 0 3px;
    color: #21473f;
    font-size: 14px;
    font-weight: 750;
}
.kelas-card-header h5 i { color: #27877b; }
.kelas-card-caption { margin: 0; color: #899792; font-size: 10px; }
.kelas-card-tools {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    flex-wrap: wrap;
    margin-left: auto;
}
.kelas-search-form { display: flex; align-items: center; gap: 6px; }
.kelas-search-form .form-control {
    width: min(260px, 28vw);
    min-width: 180px;
    height: 36px;
    padding: 7px 10px;
    border: 1px solid #dceae6;
    border-radius: 8px;
    color: #405650;
    font-size: 11px;
    box-shadow: none;
}
.kelas-search-form .form-control:focus {
    border-color: #8bd9cd;
    box-shadow: 0 0 0 3px rgba(152,237,225,.18);
}
.kelas-search-btn, .kelas-reset-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    height: 36px;
    padding: 7px 11px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}
.kelas-search-btn { border: 1px solid #258879; background: #258879; color: #fff; }
.kelas-search-btn:hover { background: #1d7165; color: #fff; }
.kelas-reset-btn { border: 1px solid #dce7e4; background: #fff; color: #687a74; }
.kelas-reset-btn:hover { background: #f6fbf9; color: #315b52; }
.kelas-count {
    display: inline-flex;
    align-items: center;
    min-height: 28px;
    padding: 5px 9px;
    border: 1px solid #ccebe5;
    border-radius: 8px;
    background: #effbf8;
    color: #287e72;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.kelas-table-wrap { width: 100%; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.kelas-table {
    width: 100%;
    min-width: 990px;
    margin: 0;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
    color: #405650;
}
.kelas-table thead th {
    padding: 11px 10px !important;
    background: #f2faf7;
    border-top: 0;
    border-bottom: 1px solid #e5efec;
    color: #58716a;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .025em;
    line-height: 1.3;
    white-space: normal;
    vertical-align: middle;
}
.kelas-table tbody td {
    padding: 11px 10px !important;
    border-bottom: 1px solid #edf2f0;
    color: #465b56;
    font-size: 11px;
    line-height: 1.4;
    vertical-align: middle !important;
    overflow-wrap: break-word;
}
.kelas-table tbody tr:last-child td { border-bottom: 0; }
.kelas-table tbody tr:hover td { background: #fbfefd; }
.kelas-number { color: #8a9994 !important; text-align: center; font-variant-numeric: tabular-nums; }
.kelas-name-block, .kelas-tutor-block, .kelas-room-block { min-width: 0; }
.kelas-name-top { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 6px; margin-bottom: 3px; }
.kelas-name-top strong { color: #203f39; font-size: 12px; font-weight: 750; line-height: 1.35; overflow-wrap: anywhere; }
.kelas-code {
    display: inline-flex;
    align-items: center;
    padding: 2px 6px;
    border: 1px solid #e1ebe8;
    border-radius: 5px;
    background: #f7faf9;
    color: #70817b;
    font-size: 9px;
    font-weight: 650;
    white-space: nowrap;
}
.kelas-subline { display: block; margin-top: 2px; color: #81908b; font-size: 10px; line-height: 1.35; }
.kelas-schedule { display: block; margin-top: 4px; color: #27877b; font-size: 10px; font-weight: 650; line-height: 1.35; }
.kelas-schedule.pending { color: #a97923; font-weight: 550; }
.kelas-tutor-name, .kelas-room-name { color: #314b44; font-size: 11px; font-weight: 650; line-height: 1.4; overflow-wrap: anywhere; }
.kelas-tutor-skill, .kelas-room-location { display: block; margin-top: 3px; color: #899792; font-size: 10px; line-height: 1.35; overflow-wrap: anywhere; }
.kelas-warning-badge { display: inline-block; margin: 3px 0 0; padding: 3px 6px; border-radius: 5px; background: #fff4d9; color: #8b681f; font-size: 9px; font-weight: 650; }
.kelas-capacity, .kelas-student-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 62px;
    padding: 5px 8px;
    border: 1px solid #dcece8;
    border-radius: 7px;
    background: #f8fbfa;
    color: #59726b;
    font-size: 10px;
    font-weight: 650;
    white-space: nowrap;
}
.kelas-student-count { border-color: #ccebe5; background: #effbf8; color: #287e72; }
.kelas-student-limit { display: block; margin-top: 3px; color: #91a09a; font-size: 9px; text-align: center; }
.kelas-actions { display: flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap; }
.btn-kelas-icon {
    display: inline-flex;
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    align-items: center;
    justify-content: center;
    border: 1px solid #dbe8e4;
    border-radius: 8px;
    background: #fff;
    font-size: 11px;
    text-decoration: none;
    cursor: pointer;
    transition: background .18s ease, border-color .18s ease, color .18s ease;
}
.btn-anggota { color: #258879; border-color: #bfe3da; }
.btn-anggota:hover { background: #effbf8; color: #1d7165; }
.btn-edit { color: #3979b7; border-color: #c8dcef; }
.btn-edit:hover { background: #f0f6fc; color: #28649f; }
.btn-hapus { color: #c44755; border-color: #efcbd0; }
.btn-hapus:hover { background: #c44755; border-color: #c44755; color: #fff; }
.kelas-empty { padding: 48px 20px !important; color: #899792 !important; text-align: center; }
.kelas-pagination { padding: 11px 16px; border-top: 1px solid #edf2f0; background: #fff; }

/* Modal styles */
.kelas-modal .modal-content { border: 0; border-radius: 14px; overflow: hidden; box-shadow: 0 15px 45px rgba(20,43,34,.15); }
.kelas-modal .modal-header { padding: 15px 18px; background: #e8fdff; color: #194b44; border-bottom: 1px solid #d9efeb; }
.kelas-modal .modal-title { font-size: 15px; font-weight: 700; }
.kelas-modal .form-label { margin-bottom: 6px; color: #254b45; font-size: 11px; font-weight: 650; }
.kelas-modal .form-control, .kelas-modal .form-select { min-height: 40px; border: 1px solid #dceae8; border-radius: 8px; color: #344b46; font-size: 12px; }
.kelas-modal .form-control:focus, .kelas-modal .form-select:focus { border-color: #75cfc2; box-shadow: 0 0 0 3px rgba(152,237,225,.2); }
.kelas-modal .modal-footer { padding: 12px 18px; border-top: 1px solid #edf2f0; }
.modal-hapus-icon { width: 68px; height: 68px; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; background: #fff0f0; color: #dc3545; border-radius: 50%; font-size: 29px; }
.btn-konfirmasi-hapus { padding: 9px 16px; border: 0; border-radius: 8px; background: #dc3545; color: #fff; font-size: 12px; font-weight: 650; }
.btn-konfirmasi-hapus:hover { background: #bb2d3b; color: #fff; }

@media (max-width: 768px) {
    .kelas-page { padding: 12px 10px 22px; }
    .kelas-page-heading { align-items: flex-start; flex-direction: column; }
    .kelas-toolbar, .kelas-toolbar .btn-kelas { width: 100%; }
    .kelas-card-header { align-items: flex-start; }
    .kelas-card-tools { width: 100%; justify-content: flex-start; margin-left: 0; }
    .kelas-search-form { flex: 1 1 100%; }
    .kelas-search-form .form-control { width: 100%; min-width: 0; flex: 1 1 auto; }
}
@media (max-width: 480px) {
    .kelas-page-title { font-size: 20px; }
    .kelas-card-header { padding: 12px; }
    .kelas-count { margin-left: auto; }
    .kelas-table { min-width: 990px; }
}
</style>

<div class="kelas-page">

    <div class="kelas-page-heading">
        <div class="kelas-page-heading__text">
            <span class="kelas-page-eyebrow"></span>
            <h1 class="kelas-page-title"></h1>
            <p class="kelas-page-description"></p>
        </div>
        <?php if ($can_manage_kelas): ?>
        <div class="kelas-toolbar">
            <button type="button" class="btn-kelas" data-bs-toggle="modal" data-bs-target="#modalTambah">
                <i class="bi bi-plus-lg"></i> Tambah Kelas
            </button>
        </div>
        <?php endif; ?>
    </div>

    <div class="kelas-card">

        <div class="kelas-card-header">
            <div class="kelas-card-heading">
                <h5><i class="bi bi-collection me-2"></i>Daftar Kelas Bimbingan</h5>
                <p class="kelas-card-caption">Daftar kelas beserta tutor, ruangan, dan kapasitasnya.</p>
            </div>
            <div class="kelas-card-tools">
                <form method="GET" action="" class="kelas-search-form">
                    <input type="text" name="search" class="form-control" placeholder="Cari nama kelas, kode, paket, atau tutor..." value="<?= htmlspecialchars($search_kelas, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Cari kelas">
                    <button type="submit" class="kelas-search-btn"><i class="bi bi-search"></i><span>Cari</span></button>
                    <?php if ($search_kelas !== ''): ?>
                        <a href="<?= base_url('modules/kelas/index.php'); ?>" class="kelas-reset-btn"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
                    <?php endif; ?>
                </form>
                <span class="kelas-count"><?= number_format($total_kelas_rows); ?> Kelas</span>
            </div>
        </div>

        <div class="kelas-table-wrap">
            <table class="table table-hover kelas-table">
                <colgroup>
                    <col style="width:4%;">
                    <col style="width:24%;">
                    <col style="width:20%;">
                    <col style="width:15%;">
                    <col style="width:12%;">
                    <col style="width:12%;">
                    <col style="width:13%;">
                </colgroup>
                <thead>
                    <tr>
                        <th class="text-center">No</th>
                        <th>Nama Kelas</th>
                        <th>Tutor Pengajar</th>
                        <th>Ruangan</th>
                        <th class="text-center">Kapasitas Ruangan</th>
                        <th class="text-center">Jumlah Siswa</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($kelas_list)): ?>
                    <tr>
                        <td colspan="7" class="kelas-empty">
                            <i class="bi bi-collection fs-3 d-block mb-2"></i>
                            Belum ada kelas yang terdaftar.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php $no = $pg_kelas['start_item']; ?>

                    <?php foreach ($kelas_list as $k): ?>
                    <tr>
                        <td class="kelas-number"><?= $no++ ?></td>

                        <td>
                            <div class="kelas-name-block">
                                <div class="kelas-name-top">
                                    <strong><?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if (!empty($k['kode_kelas'])): ?>
                                        <span class="kelas-code"><?= htmlspecialchars($k['kode_kelas'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($k['nama_paket'])): ?>
                                    <small class="kelas-subline">
                                        <?= htmlspecialchars($k['nama_paket'], ENT_QUOTES, 'UTF-8') ?><?= !empty($k['jenjang']) ? ' · ' . htmlspecialchars($k['jenjang'], ENT_QUOTES, 'UTF-8') : '' ?>
                                    </small>
                                <?php endif; ?>
                                <?php
                                $jHari = $k['jadwal_hari'] ?? null;
                                $jMulai = $k['jadwal_mulai'] ?? null;
                                $jSelesai = $k['jadwal_selesai'] ?? null;
                                ?>
                                <?php if (!empty($jHari) && !empty($jMulai)): ?>
                                    <span class="kelas-schedule"><i class="bi bi-calendar3 me-1"></i><?= htmlspecialchars($jHari, ENT_QUOTES, 'UTF-8') ?> · <?= substr((string)$jMulai, 0, 5) ?>–<?= substr((string)$jSelesai, 0, 5) ?> WITA</span>
                                <?php else: ?>
                                    <span class="kelas-schedule pending">Belum dijadwalkan</span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td>
                            <div class="kelas-tutor-block">
                                <div class="kelas-tutor-name"><?= htmlspecialchars($k['nama_tutor'] ?? 'Belum ditentukan', ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($k['status_tutor']) && $k['status_tutor'] !== 'Aktif'): ?>
                                    <span class="kelas-warning-badge"><?= htmlspecialchars($k['status_tutor'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($k['keahlian'])): ?>
                                    <small class="kelas-tutor-skill"><?= htmlspecialchars($k['keahlian'], ENT_QUOTES, 'UTF-8') ?></small>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td>
                            <div class="kelas-room-block">
                                <div class="kelas-room-name"><?= htmlspecialchars($k['nama_ruangan'] ?? 'Belum ditentukan', ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($k['lokasi'])): ?>
                                    <small class="kelas-room-location"><?= htmlspecialchars($k['lokasi'], ENT_QUOTES, 'UTF-8') ?></small>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td class="text-center">
                            <span class="kelas-capacity"><?= $k['kapasitas'] !== null ? (int)$k['kapasitas'] . ' siswa' : '-' ?></span>
                        </td>

                        <td class="text-center">
                            <span class="kelas-student-count"><?= (int)$k['total_siswa'] ?> siswa</span>
                            <?php if (!empty($k['max_siswa'])): ?>
                                <small class="kelas-student-limit">Maks. <?= (int)$k['max_siswa'] ?></small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <div class="kelas-actions">
                                <a href="<?= base_url('modules/kelas/anggota.php?id=' . (int)$k['id_kelas']) ?>"
                                   class="btn-kelas-icon btn-anggota"
                                   title="<?= $can_manage_kelas ? 'Kelola Anggota' : 'Lihat Anggota' ?>"
                                   aria-label="<?= $can_manage_kelas ? 'Kelola Anggota' : 'Lihat Anggota' ?>">
                                    <i class="bi bi-people"></i>
                                </a>
                                <?php if ($can_manage_kelas): ?>
                                <button type="button" class="btn-kelas-icon btn-edit"
                                        data-bs-toggle="modal" data-bs-target="#edit<?= (int)$k['id_kelas'] ?>"
                                        title="Edit Kelas" aria-label="Edit Kelas">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button" class="btn-kelas-icon btn-hapus"
                                        title="Hapus Kelas" data-bs-toggle="modal"
                                        data-bs-target="#modalHapusKelas"
                                        data-id="<?= (int)$k['id_kelas'] ?>"
                                        data-nama="<?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>"
                                        aria-label="Hapus Kelas">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
        <?php if ($pg_kelas['total_rows'] > 0): ?>
            <div class="kelas-pagination">
                <?= render_pagination($pg_kelas['total_rows'], $pg_kelas['per_page'], $pg_kelas['current'], ['search' => $search_kelas]); ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($can_manage_kelas): ?>
<!-- MODAL EDIT -->
<?php foreach ($kelas_list as $k): ?>
<div class="modal fade kelas-modal"
     id="edit<?= (int)$k['id_kelas'] ?>"
     tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/kelas/edit.php') ?>"
                  method="POST"
                  data-confirm="Simpan perubahan kelas <?= htmlspecialchars($k['nama_kelas'], ENT_QUOTES) ?>? Perubahan tutor, ruangan, atau status akan disinkronkan ke jadwal aktif kelas."
                  data-confirm-title="Konfirmasi Ubah Data Kelas"
                  data-confirm-ok="Ya, Simpan"
                  data-confirm-icon="question">

                <div class="modal-header">
                    <h5 class="modal-title">Edit Data Kelas</h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($csrf) ?>">

                    <input type="hidden"
                           name="id_kelas"
                           value="<?= (int)$k['id_kelas'] ?>">

                    <div class="mb-3">
                        <label class="form-label">Nama Kelas</label>

                        <input type="text"
                               name="nama_kelas"
                               class="form-control"
                               value="<?= htmlspecialchars($k['nama_kelas']) ?>"
                               maxlength="100"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Paket Belajar</label>

                        <select name="id_paket" class="form-select">
                            <option value="">Belum ditentukan</option>

                            <?php foreach ($paket_list as $pk): ?>
                            <option value="<?= (int)$pk['id_paket'] ?>"
                                <?= ($k['id_paket'] == $pk['id_paket']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($pk['nama_paket']) ?>
                                (<?= htmlspecialchars($pk['jenjang']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Tutor Pengajar</label>

                        <select name="id_tutor" class="form-select">
                            <option value="">Belum ditentukan</option>

                            <?php foreach ($tutor_list as $t): ?>
                            <option value="<?= (int)$t['id_tutor'] ?>"
                                <?= ($k['id_tutor'] == $t['id_tutor']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['nama_tutor']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Ruangan</label>

                        <select name="id_ruangan" class="form-select">
                            <option value="">Belum ditentukan</option>

                            <?php foreach ($ruangan_list as $r): ?>
                            <option value="<?= (int)$r['id_ruangan'] ?>"
                                <?= ($k['id_ruangan'] == $r['id_ruangan']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($r['nama_ruangan']) ?>
                                (<?= (int)$r['kapasitas'] ?> siswa)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label">Maksimal Siswa</label>
                            <input type="number" name="max_siswa" class="form-control" min="1" value="<?= (int)($k['max_siswa'] ?? 15) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Status Kelas</label>
                            <select name="status_kelas" class="form-select" required>
                                <?php foreach (['Aktif', 'Selesai', 'Batal'] as $sk): ?>
                                    <option value="<?= $sk ?>" <?= (($k['status_kelas'] ?? 'Aktif') === $sk) ? 'selected' : '' ?>><?= $sk ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn-kelas">
                        <i class="bi bi-save me-1"></i>
                        Simpan Perubahan
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- MODAL TAMBAH -->
<div class="modal fade kelas-modal"
     id="modalTambah"
     tabindex="-1">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/kelas/create.php') ?>"
                  method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">Tambah Kelas Baru</h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($csrf) ?>">

                    <div class="mb-3">
                        <label class="form-label">Nama Kelas</label>

                        <input type="text"
                               name="nama_kelas"
                               class="form-control"
                               maxlength="100"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Paket Belajar <span class="text-danger">*</span></label>

                        <select name="id_paket" class="form-select" required>
                            <option value="">-- Pilih Paket Belajar --</option>

                            <?php foreach ($paket_list as $pk): ?>
                            <option value="<?= (int)$pk['id_paket'] ?>">
                                <?= htmlspecialchars($pk['nama_paket']) ?>
                                (<?= htmlspecialchars($pk['jenjang']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Tutor Pengajar</label>

                        <select name="id_tutor" class="form-select">
                            <option value="">Belum ditentukan</option>

                            <?php foreach ($tutor_list as $t): ?>
                            <option value="<?= (int)$t['id_tutor'] ?>">
                                <?= htmlspecialchars($t['nama_tutor']) ?>
                                - <?= htmlspecialchars($t['keahlian']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Ruangan</label>

                        <select name="id_ruangan" class="form-select">
                            <option value="">Belum ditentukan</option>

                            <?php foreach ($ruangan_list as $r): ?>
                            <option value="<?= (int)$r['id_ruangan'] ?>">
                                <?= htmlspecialchars($r['nama_ruangan']) ?>
                                (<?= (int)$r['kapasitas'] ?> siswa)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="btn-kelas">
                        <i class="bi bi-check-circle me-1"></i>
                        Simpan Kelas
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<!-- MODAL KONFIRMASI HAPUS -->
<div class="modal fade kelas-modal"
     id="modalHapusKelas"
     tabindex="-1"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/kelas/delete.php') ?>"
                  method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle text-danger me-2"></i>
                        Konfirmasi Hapus Kelas
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body text-center py-4">

                    <div class="modal-hapus-icon">
                        <i class="bi bi-trash3"></i>
                    </div>

                    <p class="mb-2">
                        Apakah Anda yakin ingin menghapus kelas:
                    </p>

                    <h5 class="fw-bold text-danger"
                        id="namaKelasHapus">
                        -
                    </h5>

                    <small class="text-muted">
                        Data kelas yang dihapus tidak dapat dikembalikan.
                    </small>

                    <input type="hidden"
                           name="id_kelas"
                           id="idKelasHapus">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($csrf) ?>">

                </div>

                <div class="modal-footer justify-content-center">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit"
                            class="btn-konfirmasi-hapus">
                        <i class="bi bi-trash me-1"></i>
                        Ya, Hapus
                    </button>

                </div>

            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const modalHapus = document.getElementById('modalHapusKelas');

    if (modalHapus) {

        modalHapus.addEventListener('show.bs.modal', function (event) {

            const tombol = event.relatedTarget;

            const id = tombol.getAttribute('data-id');
            const nama = tombol.getAttribute('data-nama');

            document.getElementById('idKelasHapus').value = id;

            document.getElementById('namaKelasHapus').textContent = nama;

        });

    }

});
</script>

<?php require_once BASEPATH . '/includes/footer.php'; ?>
