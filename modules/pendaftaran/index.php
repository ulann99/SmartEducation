<?php
/**
 * DATA PENDAFTARAN & VERIFIKASI BUKTI SISWA AKTIF
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/pendaftaran/index.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$root = dirname(__DIR__, 2);
if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/database.php';
require_once $root . '/config/helper.php';

require_permission('pendaftaran', 'monitor');
$can_manage = has_permission('pendaftaran', 'manage');

/* AJAX endpoint ambil jadwal paket */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'jadwal_paket') {
    header('Content-Type: application/json; charset=utf-8');
    $idp = filter_var($_GET['id_paket'] ?? null, FILTER_VALIDATE_INT);
    if (!$idp || $idp <= 0) {
        echo json_encode(['success' => false, 'schedules' => []]);
        exit;
    }
    $res = get_paket_with_schedules($pdo, (int)$idp);
    echo json_encode([
        'success'   => (bool)$res,
        'paket'     => $res['paket'] ?? null,
        'schedules' => $res['schedules'] ?? [],
    ]);
    exit;
}

if (empty($_SESSION['csrf_pendaftaran'])) {
    $_SESSION['csrf_pendaftaran'] = bin2hex(random_bytes(32));
}

$current_page = 'pendaftaran';
$page_title   = 'Data Pendaftaran & Dokumen Siswa';

function reg_e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Filters */
$search            = trim((string)($_GET['search'] ?? ''));
$filter_jenjang    = strtoupper(trim((string)($_GET['jenjang'] ?? '')));
$filter_paket      = trim((string)($_GET['id_paket'] ?? ''));
$filter_status_reg = trim((string)($_GET['status_pendaftaran'] ?? ''));
$filter_status_dok = trim((string)($_GET['status_dokumen'] ?? ''));
$req_page          = (int)($_GET['page'] ?? 1);
$per_page          = 10;

$where = " WHERE 1=1 ";
$params = [];

if ($search !== '') {
    $where .= " AND (
        pd.nomor_registrasi LIKE :kw_reg
        OR s.kode_siswa LIKE :kw_ks
        OR s.nama_lengkap LIKE :kw_nama
        OR s.sekolah_asal LIKE :kw_sek
    )";
    $kw = '%' . $search . '%';
    $params[':kw_reg']  = $kw;
    $params[':kw_ks']   = $kw;
    $params[':kw_nama'] = $kw;
    $params[':kw_sek']  = $kw;
}

if (in_array($filter_jenjang, ['TK', 'SD', 'SMP', 'SMA'], true)) {
    $where .= " AND s.jenjang = :jenjang ";
    $params[':jenjang'] = $filter_jenjang;
}

if ($filter_paket !== '' && ctype_digit($filter_paket)) {
    $where .= " AND pd.id_paket = :id_paket ";
    $params[':id_paket'] = (int)$filter_paket;
}

if (in_array($filter_status_reg, ['Menunggu', 'Diterima', 'Ditolak'], true)) {
    $where .= " AND pd.status_pendaftaran = :sp ";
    $params[':sp'] = $filter_status_reg;
}

if (in_array($filter_status_dok, ['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'], true)) {
    $where .= " AND pd.status_dokumen = :sd ";
    $params[':sd'] = $filter_status_dok;
}

$sqlCount = "
    SELECT COUNT(*)
    FROM pendaftaran pd
    INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
    LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
    $where
";
$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$total_rows = (int)$stmtCount->fetchColumn();

$pg = paginate_params($total_rows, $per_page, $req_page);

$sqlList = "
    SELECT
        pd.*,
        s.kode_siswa, s.nama_lengkap, s.jenjang AS jenjang_siswa, s.sekolah_asal, s.status_siswa,
        pk.kode_paket, pk.nama_paket, pk.jenjang AS jenjang_paket, pk.harga,
        k.kode_kelas, k.nama_kelas
    FROM pendaftaran pd
    INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
    LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
    LEFT JOIN kelas k ON k.id_kelas = pd.id_kelas
    $where
    ORDER BY pd.id_pendaftaran DESC
    LIMIT :lim OFFSET :off
";
$stmtList = $pdo->prepare($sqlList);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':lim', $pg['per_page'], PDO::PARAM_INT);
$stmtList->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmtList->execute();
$pendaftaran_list = $stmtList->fetchAll(PDO::FETCH_ASSOC);

/* Master dropdowns */
$paket_list = $pdo->query("
    SELECT id_paket, kode_paket, nama_paket, jenjang, harga
    FROM paket_belajar
    WHERE LOWER(status) = 'aktif'
    ORDER BY FIELD(jenjang, 'TK', 'SD', 'SMP', 'SMA', 'Semua'), nama_paket ASC
")->fetchAll(PDO::FETCH_ASSOC);

$siswa_dropdown = $pdo->query("
    SELECT id_siswa, kode_siswa, nama_lengkap, jenjang, sekolah_asal
    FROM siswa
    WHERE status_siswa = 'Aktif'
    ORDER BY nama_lengkap ASC
")->fetchAll(PDO::FETCH_ASSOC);

$kelas_raw = $pdo->query("
    SELECT k.id_kelas, k.kode_kelas, k.nama_kelas, k.id_paket, k.max_siswa,
           r.kapasitas AS kapasitas_ruangan,
           j.hari, j.jam_mulai, j.jam_selesai, t.nama_tutor,
           (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS jumlah_siswa
    FROM kelas k
    LEFT JOIN jadwal j ON j.id_kelas = k.id_kelas AND j.status_jadwal = 'Aktif'
    LEFT JOIN tutor t ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
    LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
    WHERE k.status_kelas = 'Aktif'
    ORDER BY k.id_paket ASC, k.nama_kelas ASC
")->fetchAll(PDO::FETCH_ASSOC);

$kelas_by_paket = [];
foreach ($kelas_raw as $kr) {
    $kelas_by_paket[(int)$kr['id_paket']][] = $kr;
}

$filterQueryParams = [
    'search'             => $search,
    'jenjang'            => $filter_jenjang,
    'id_paket'           => $filter_paket,
    'status_pendaftaran' => $filter_status_reg,
    'status_dokumen'     => $filter_status_dok,
];
$currentReturnUrl = $_SERVER['REQUEST_URI'] ?? base_url('modules/pendaftaran/index.php');

require_once $root . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1" style="color:#1b4d44;">
            <i class="bi bi-clipboard2-check me-2" style="color:#2ca89a;"></i>
            Data Pendaftaran &amp; Dokumen Siswa
        </h4>
        <p class="text-muted small mb-0">
            Kelola seluruh pendaftaran paket belajar siswa (termasuk multi-paket per siswa) serta verifikasi bukti status siswa aktif (PNG).
        </p>
    </div>
    <?php if ($can_manage): ?>
        <button type="button" class="btn text-white fw-semibold" style="background:linear-gradient(135deg,#248a7e,#36b4a5);" data-bs-toggle="modal" data-bs-target="#modalTambahPendaftaran">
            <i class="bi bi-plus-circle me-1"></i> Daftarkan Paket untuk Siswa
        </button>
    <?php endif; ?>
</div>

<! FILTER >
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Cari Siswa / Kode / Sekolah</label>
                <input type="text" name="search" class="form-control" placeholder="REG001, S001, nama..." value="<?= reg_e($search); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted">Jenjang</label>
                <select name="jenjang" class="form-select">
                    <option value=""> Semua </option>
                    <?php foreach (['SD', 'SMP', 'SMA', 'TK'] as $jOpt): ?>
                        <option value="<?= $jOpt; ?>" <?= $filter_jenjang === $jOpt ? 'selected' : ''; ?>><?= $jOpt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted">Paket Belajar</label>
                <select name="id_paket" class="form-select">
                    <option value=""> Semua Paket </option>
                    <?php foreach ($paket_list as $pk): ?>
                        <option value="<?= (int)$pk['id_paket']; ?>" <?= ($filter_paket == $pk['id_paket']) ? 'selected' : ''; ?>>
                            <?= reg_e(($pk['kode_paket'] ?? '') . ' - ' . $pk['nama_paket']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted">Status Daftar</label>
                <select name="status_pendaftaran" class="form-select">
                    <option value=""> Semua </option>
                    <?php foreach (['Menunggu', 'Diterima', 'Ditolak'] as $sp): ?>
                        <option value="<?= $sp; ?>" <?= $filter_status_reg === $sp ? 'selected' : ''; ?>><?= $sp; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted">Status Dokumen</label>
                <select name="status_dokumen" class="form-select">
                    <option value=""> Semua </option>
                    <?php foreach (['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'] as $sd): ?>
                        <option value="<?= $sd; ?>" <?= $filter_status_dok === $sd ? 'selected' : ''; ?>><?= $sd; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn text-white w-100" style="background:#248a7e;" title="Filter">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= base_url('modules/pendaftaran/index.php'); ?>" class="btn btn-outline-secondary" title="Reset Filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<! TABEL PENDAFTARAN >
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold" style="color:#1b4d44;">
            <i class="bi bi-list-check me-2 text-success"></i>Daftar Pendaftaran
            <span class="badge bg-success-subtle text-success border border-success-subtle ms-1"><?= $total_rows; ?></span>
        </h6>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>No</th>
                    <th>Kode Reg &amp; Periode</th>
                    <th>Siswa</th>
                    <th>Paket &amp; Kelas</th>
                    <th>Status Daftar</th>
                    <th>Bukti Siswa Aktif (PNG)</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pendaftaran_list)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Belum ada data pendaftaran yang sesuai dengan filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = $pg['start_item']; ?>
                    <?php foreach ($pendaftaran_list as $row): ?>
                        <?php
                        $idReg = (int)$row['id_pendaftaran'];
                        $stReg = $row['status_pendaftaran'] ?? 'Menunggu';
                        $bgReg = $stReg === 'Diterima' ? 'bg-success' : ($stReg === 'Ditolak' ? 'bg-danger' : 'bg-warning text-dark');
                        $stDok = $row['status_dokumen'] ?? 'Belum Diunggah';
                        $bgDok = $stDok === 'Diterima' ? 'bg-success-subtle text-success border border-success-subtle'
                            : ($stDok === 'Ditolak' ? 'bg-danger-subtle text-danger border border-danger-subtle'
                            : ($stDok === 'Menunggu Verifikasi' ? 'bg-info-subtle text-info-emphasis border border-info-subtle'
                            : 'bg-secondary-subtle text-secondary border'));
                        ?>
                        <tr>
                            <td><?= $no++; ?></td>
                            <td>
                                <span class="badge bg-light text-dark border fw-bold"><?= reg_e($row['nomor_registrasi']); ?></span>
                                <div class="small text-muted mt-1"><?= format_tanggal($row['tanggal_pendaftaran']); ?></div>
                                <?php if (!empty($row['periode'])): ?>
                                    <div class="small text-muted">Periode: <?= reg_e($row['periode']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-1">
                                    <span class="badge bg-dark-subtle text-dark" style="font-size:11px;"><?= reg_e($row['kode_siswa'] ?: ('S' . str_pad((string)$row['id_siswa'], 3, '0', STR_PAD_LEFT))); ?></span>
                                    <?php if (!empty($row['jenjang_siswa'])): ?>
                                        <span class="badge bg-primary-subtle text-primary" style="font-size:11px;"><?= reg_e($row['jenjang_siswa']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="fw-semibold text-dark mt-1"><?= reg_e($row['nama_lengkap']); ?></div>
                                <div class="small text-muted"><?= reg_e($row['sekolah_asal']); ?></div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= reg_e($row['kode_paket'] ?? '-'); ?></span>
                                <span class="fw-semibold"><?= reg_e($row['nama_paket'] ?? '-'); ?></span>
                                <div class="small text-muted">
                                    <?= format_rupiah($row['harga'] ?? 0); ?>/bln &bull; <?= reg_e($row['jenis_program']); ?>
                                </div>
                                <div class="small text-muted">
                                    <i class="bi bi-calendar3 me-1"></i><?= reg_e($row['pilihan_hari']); ?> <?= !empty($row['pilihan_jam']) ? substr((string)$row['pilihan_jam'], 0, 5) : ''; ?>
                                    <?php if (!empty($row['nama_kelas'])): ?>
                                        &bull; <span class="text-success fw-medium"><?= reg_e(($row['kode_kelas'] ?? '') . ' ' . $row['nama_kelas']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $bgReg; ?>"><?= reg_e($stReg); ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $bgDok; ?>"><?= reg_e($stDok); ?></span>
                                <?php if (!empty($row['bukti_siswa_aktif'])): ?>
                                    <div class="mt-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 btn-lihat-bukti"
                                                data-bukti-url="<?= base_url('modules/pendaftaran/lihat_bukti.php?id=' . $idReg); ?>"
                                                data-bukti-title="Bukti Siswa Aktif - <?= reg_e($row['nama_lengkap'] . ' (' . $row['nomor_registrasi'] . ')'); ?>">
                                            <i class="bi bi-image me-1"></i>Lihat PNG
                                        </button>
                                    </div>
                                <?php endif; ?>
                                <?php if ($stDok === 'Ditolak' && !empty($row['alasan_penolakan_dokumen'])): ?>
                                    <div class="small text-danger mt-1">
                                        <i class="bi bi-info-circle me-1"></i><?= reg_e($row['alasan_penolakan_dokumen']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($can_manage): ?>
                                    <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalVerifReg<?= $idReg; ?>">
                                        <i class="bi bi-patch-check me-1"></i>Verifikasi
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">Monitor</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pg['total_rows'] > 0): ?>
        <div class="card-footer bg-white">
            <?= render_pagination($pg['total_rows'], $pg['per_page'], $pg['current'], $filterQueryParams); ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($can_manage): ?>
<! MODAL TAMBAH PENDAFTARAN PAKET UNTUK SISWA EKSISTING >
<div class="modal fade" id="modalTambahPendaftaran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= base_url('modules/pendaftaran/aksi.php'); ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= reg_e($_SESSION['csrf_pendaftaran']); ?>">
                <input type="hidden" name="aksi" value="tambah_pendaftaran">
                <input type="hidden" name="return_url" value="<?= reg_e($currentReturnUrl); ?>">
                <div class="modal-header" style="background:#e8f8f5;">
                    <h5 class="modal-title fw-bold" style="color:#1b4d44;">
                        <i class="bi bi-journal-plus me-2"></i>Daftarkan Paket Belajar Tambahan untuk Siswa
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2">
                        Satu siswa dapat memiliki beberapa pendaftaran paket belajar yang berbeda tanpa menduplikasi data siswa.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Pilih Siswa *</label>
                            <select name="id_siswa" class="form-select" required>
                                <option value=""> Pilih Siswa Aktif </option>
                                <?php foreach ($siswa_dropdown as $sdRow): ?>
                                    <option value="<?= (int)$sdRow['id_siswa']; ?>">
                                        <?= reg_e(($sdRow['kode_siswa'] ?: ('S' . str_pad((string)$sdRow['id_siswa'], 3, '0', STR_PAD_LEFT))) . ' - ' . $sdRow['nama_lengkap'] . ($sdRow['jenjang'] ? ' (' . $sdRow['jenjang'] . ')' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Paket Belajar *</label>
                            <select name="id_paket" id="regAddPaket" class="form-select" required>
                                <option value=""> Pilih Paket Belajar </option>
                                <?php foreach ($paket_list as $pk): ?>
                                    <option value="<?= (int)$pk['id_paket']; ?>">
                                        <?= reg_e(($pk['kode_paket'] ?? '') . ' - ' . $pk['nama_paket'] . ' (' . $pk['jenjang'] . ') - ' . format_rupiah($pk['harga'])); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Pilih Jadwal Kelas</label>
                            <select name="id_jadwal" id="regAddJadwal" class="form-select">
                                <option value=""> Pilih Paket Terlebih Dahulu </option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Periode</label>
                            <input type="month" name="periode" class="form-control" value="<?= date('Y-m'); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Status Awal</label>
                            <select name="status_pendaftaran" class="form-select">
                                <option value="Diterima">Diterima &amp; Masuk Kelas</option>
                                <option value="Menunggu">Menunggu Verifikasi</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tanggal Pendaftaran</label>
                            <input type="date" name="tanggal_pendaftaran" class="form-control" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Bukti Status Siswa Aktif (PNG, Opsional)</label>
                            <input type="file" name="bukti_siswa_aktif" class="form-control" accept="image/png,.png">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn text-white" style="background:#248a7e;">
                        <i class="bi bi-save me-1"></i>Simpan Pendaftaran
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<! MODAL VERIFIKASI PER BARIS >
<?php foreach ($pendaftaran_list as $row): ?>
    <?php
    $idReg = (int)$row['id_pendaftaran'];
    $idPkt = (int)$row['id_paket'];
    $opsiKelas = $kelas_by_paket[$idPkt] ?? [];
    ?>
    <div class="modal fade" id="modalVerifReg<?= $idReg; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="<?= base_url('modules/pendaftaran/aksi.php'); ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= reg_e($_SESSION['csrf_pendaftaran']); ?>">
                    <input type="hidden" name="aksi" value="verifikasi">
                    <input type="hidden" name="id_pendaftaran" value="<?= $idReg; ?>">
                    <input type="hidden" name="return_url" value="<?= reg_e($currentReturnUrl); ?>">
                    <div class="modal-header" style="background:#e8f8f5;">
                        <h5 class="modal-title fw-bold" style="color:#1b4d44;">
                            Verifikasi <?= reg_e($row['nomor_registrasi']); ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="p-3 rounded mb-3 bg-light border small">
                            <div><strong><?= reg_e($row['nama_lengkap']); ?></strong> (<?= reg_e($row['kode_siswa'] ?? '-'); ?>)</div>
                            <div>Paket: <strong><?= reg_e($row['nama_paket'] ?? '-'); ?></strong> &bull; Periode: <?= reg_e($row['periode'] ?? '-'); ?></div>
                            <div>Kelas saat ini: <strong><?= reg_e($row['nama_kelas'] ?? 'Belum ditempatkan'); ?></strong></div>
                        </div>

                        <?php if (!empty($row['bukti_siswa_aktif'])): ?>
                            <div class="mb-3 text-center">
                                <label class="form-label d-block text-start fw-semibold small">Bukti Status Siswa Aktif (PNG)</label>
                                <img src="<?= base_url('modules/pendaftaran/lihat_bukti.php?id=' . $idReg); ?>"
                                     alt="Bukti Siswa Aktif" class="img-thumbnail" style="max-height:190px;">
                            </div>
                        <?php else: ?>
                            <div class="alert alert-secondary small py-2 mb-3">
                                Dokumen bukti status siswa aktif (PNG) belum diunggah siswa.
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Status Dokumen Siswa Aktif</label>
                            <select name="status_dokumen" class="form-select select-status-dok" data-target="alasanWrap<?= $idReg; ?>">
                                <?php foreach (['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'] as $sdOpt): ?>
                                    <option value="<?= $sdOpt; ?>" <?= (($row['status_dokumen'] ?? 'Belum Diunggah') === $sdOpt) ? 'selected' : ''; ?>>
                                        <?= $sdOpt; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3 <?= (($row['status_dokumen'] ?? '') === 'Ditolak') ? '' : 'd-none'; ?>" id="alasanWrap<?= $idReg; ?>">
                            <label class="form-label fw-semibold text-danger">Alasan Penolakan Dokumen *</label>
                            <textarea name="alasan_penolakan_dokumen" class="form-control" rows="2" placeholder="Jelaskan alasan penolakan agar siswa dapat mengunggah ulang..."><?= reg_e($row['alasan_penolakan_dokumen'] ?? ''); ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Status Pendaftaran Paket</label>
                            <select name="status_pendaftaran" class="form-select" required>
                                <?php foreach (['Menunggu', 'Diterima', 'Ditolak'] as $spOpt): ?>
                                    <option value="<?= $spOpt; ?>" <?= (($row['status_pendaftaran'] ?? '') === $spOpt) ? 'selected' : ''; ?>>
                                        <?= $spOpt; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-semibold">Penempatan Kelas (Jika Diterima)</label>
                            <select name="id_kelas" class="form-select">
                                <option value=""> Pertahankan / Tempatkan Nanti </option>
                                <?php foreach ($opsiKelas as $ok): ?>
                                    <?php
                                    $kap = (int)$ok['kapasitas_ruangan'];
                                    $maxK = (int)$ok['max_siswa'];
                                    if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) $kap = $maxK;
                                    $terisi = (int)$ok['jumlah_siswa'];
                                    $sisa = max(0, $kap - $terisi);
                                    $jStr = !empty($ok['hari']) ? $ok['hari'] . ' ' . substr((string)$ok['jam_mulai'], 0, 5) : 'Belum terjadwal';
                                    ?>
                                    <option value="<?= (int)$ok['id_kelas']; ?>" <?= ((int)$row['id_kelas'] === (int)$ok['id_kelas']) ? 'selected' : ''; ?> <?= ($sisa <= 0 && (int)$row['id_kelas'] !== (int)$ok['id_kelas']) ? 'disabled' : ''; ?>>
                                        <?= reg_e(($ok['kode_kelas'] ?? '') . ' - ' . $ok['nama_kelas'] . ' (' . $jStr . ', ' . $terisi . '/' . $kap . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
                        <button type="submit" class="btn text-white" style="background:#248a7e;">
                            <i class="bi bi-check2-circle me-1"></i>Simpan Verifikasi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>
<?php endif; ?>

<! MODAL PREVIEW BUKTI PNG >
<div class="modal fade" id="modalPreviewBuktiSiswa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="previewBuktiTitle">Bukti Status Siswa Aktif</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center bg-light">
                <img id="previewBuktiImg" src="" alt="Bukti Status Siswa Aktif" class="img-fluid rounded shadow-sm" style="max-height:70vh;">
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pktSelect = document.getElementById('regAddPaket');
    const jdlSelect = document.getElementById('regAddJadwal');
    if (pktSelect && jdlSelect) {
        pktSelect.addEventListener('change', function () {
            const val = this.value;
            jdlSelect.innerHTML = '<option value="">Memuat jadwal...</option>';
            if (!val) {
                jdlSelect.innerHTML = '<option value=""> Pilih Paket Terlebih Dahulu </option>';
                return;
            }
            fetch('index.php?ajax=jadwal_paket&id_paket=' + encodeURIComponent(val))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    jdlSelect.innerHTML = '<option value=""> Pilih Jadwal / Tempatkan Nanti </option>';
                    if (data && data.success && Array.isArray(data.schedules)) {
                        data.schedules.forEach(function (sch) {
                            const opt = document.createElement('option');
                            opt.value = sch.id_jadwal;
                            opt.textContent = sch.hari + ' ' + sch.jam_mulai + '-' + sch.jam_selesai + ' (' + sch.nama_kelas + ' - sisa ' + sch.sisa_kuota + ')';
                            jdlSelect.appendChild(opt);
                        });
                    }
                })
                .catch(function () {
                    jdlSelect.innerHTML = '<option value="">Gagal memuat jadwal</option>';
                });
        });
    }

    document.querySelectorAll('.select-status-dok').forEach(function (sel) {
        sel.addEventListener('change', function () {
            const wrap = document.getElementById(this.dataset.target);
            if (!wrap) return;
            const ta = wrap.querySelector('textarea');
            if (this.value === 'Ditolak') {
                wrap.classList.remove('d-none');
                if (ta) ta.required = true;
            } else {
                wrap.classList.add('d-none');
                if (ta) ta.required = false;
            }
        });
    });

    const modalEl = document.getElementById('modalPreviewBuktiSiswa');
    const modalImg = document.getElementById('previewBuktiImg');
    const modalTitle = document.getElementById('previewBuktiTitle');
    document.querySelectorAll('.btn-lihat-bukti').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!modalEl || !modalImg) return;
            modalImg.src = this.dataset.buktiUrl;
            modalTitle.textContent = this.dataset.buktiTitle || 'Bukti Status Siswa Aktif';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });
});
</script>

<?php require_once $root . '/includes/footer.php'; ?>
