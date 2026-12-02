
<?php
/**
 * MANAJEMEN PAKET BELAJAR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('paket', 'view');

$user = current_user();

$is_admin = has_permission('paket', 'manage');

$current_page = 'paket';
$page_title = 'Paket Belajar';

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Statistik seluruh paket langsung dari database
$all_paket_stats = $pdo->query("SELECT jenjang, status FROM paket_belajar")->fetchAll(PDO::FETCH_ASSOC);

$req_page_paket = (int)($_GET['page'] ?? 1);
$per_page_paket = 9;
$total_paket_rows = count($all_paket_stats);
$pg_paket = paginate_params($total_paket_rows, $per_page_paket, $req_page_paket);

// Mengambil data paket dan jumlah siswa dengan LIMIT/OFFSET
$sql = "
    SELECT
        p.*,
        COALESCE(ps.jumlah_siswa, 0) AS jumlah_siswa
    FROM paket_belajar p
    LEFT JOIN (
        SELECT
            id_paket,
            COUNT(DISTINCT id_siswa) AS jumlah_siswa
        FROM pendaftaran
        GROUP BY id_paket
    ) ps ON p.id_paket = ps.id_paket
    ORDER BY p.id_paket DESC
    LIMIT :lim OFFSET :off
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':lim', $pg_paket['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg_paket['offset'], PDO::PARAM_INT);
$stmt->execute();
$paket_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil daftar jadwal aktif per paket untuk pemantauan keterhubungan paket-kelas-jadwal
$jadwal_by_paket = [];
$stmtJadwalPaket = $pdo->query("
    SELECT
        k.id_paket,
        k.nama_kelas,
        j.hari,
        j.jam_mulai,
        j.jam_selesai,
        r.kapasitas,
        k.max_siswa,
        (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS terisi
    FROM kelas k
    LEFT JOIN jadwal j ON j.id_kelas = k.id_kelas AND j.status_jadwal = 'Aktif'
    LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
    WHERE k.status_kelas = 'Aktif'
    ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC
");
foreach ($stmtJadwalPaket->fetchAll(PDO::FETCH_ASSOC) as $jp) {
    $pid = (int)($jp['id_paket'] ?? 0);
    if ($pid > 0) {
        $jadwal_by_paket[$pid][] = $jp;
    }
}

// Statistik paket
$totalPaket = count($all_paket_stats);
$totalAktif = 0;
$totalNonAktif = 0;

foreach ($all_paket_stats as $pk) {
    if (strtolower(trim((string) $pk['status'])) === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonAktif++;
    }
}

// Jumlah paket berdasarkan jenjang
$jumlahJenjang = [
    'TK' => 0,
    'SD' => 0,
    'SMP' => 0,
    'SMA' => 0,
    'Semua' => 0
];

foreach ($all_paket_stats as $pk) {
    $jenjang = strtoupper(trim((string) ($pk['jenjang'] ?? '')));

    if (isset($jumlahJenjang[$jenjang])) {
        $jumlahJenjang[$jenjang]++;
    } else {
        $jumlahJenjang['Semua']++;
    }
}

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<style>
:root {
    --paket-primary: #98EDE1;
    --paket-dark: #287e72;
    --paket-hover: #176d63;
    --paket-soft: #E8FDFF;
    --paket-text: #173b38;
    --paket-muted: #718582;
    --paket-border: #e4f0ed;
}

/* HALAMAN */
.paket-page {
    padding: 24px 28px 35px;
    background: #f5fbfa;
    min-height: calc(100vh - 140px);
}

/* HEADER */
.paket-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 23px;
}

.paket-heading h3 {
    margin: 0 0 6px;
    color: var(--paket-text);
    font-size: 22px;
    font-weight: 700;
}

.paket-heading p {
    margin: 0;
    color: var(--paket-muted);
    font-size: 13px;
}

/* TOMBOL TAMBAH */
.btn-paket-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 46px;
    padding: 10px 19px;
    border: none;
    border-radius: 10px;
    background: var(--paket-dark);
    color: white;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
    white-space: nowrap;
}

.btn-paket-primary:hover {
    background: var(--paket-hover);
    color: white;
}

.btn-paket-secondary {
    padding: 10px 18px;
    border: none;
    border-radius: 9px;
    background: #77818a;
    color: white;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.btn-paket-secondary:hover {
    background: #626c75;
    color: white;
}

/* STATISTIK */
.paket-statistics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.paket-stat-card {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 19px;
    background: white;
    border: 1px solid var(--paket-border);
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(31, 92, 81, .04);
}

.paket-stat-icon {
    width: 44px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--paket-soft);
    color: var(--paket-dark);
    font-size: 20px;
}

.paket-stat-card span {
    display: block;
    color: var(--paket-muted);
    font-size: 11px;
    margin-bottom: 4px;
}

.paket-stat-card h4 {
    margin: 0;
    color: var(--paket-text);
    font-size: 22px;
    font-weight: 700;
}

/* KARTU PAKET */
.paket-card {
    height: 100%;
    overflow: hidden;
    border: 1px solid #e2efec !important;
    border-radius: 15px;
    background: white !important;
    box-shadow: 0 3px 12px rgba(20, 60, 55, .045);
    transition: .2s;
}

.paket-card:hover {
    transform: translateY(-2px);
    border-color: #b9e4dc !important;
    box-shadow: 0 6px 16px rgba(20, 60, 55, .07);
}

.paket-card .card-header {
    padding: 18px 18px 10px;
    background: white !important;
}

.paket-card .card-body {
    padding: 8px 18px 18px;
}

.paket-card-title {
    color: var(--paket-text);
    font-size: 17px;
    font-weight: 700;
    line-height: 1.45;
}

.paket-price {
    color: #173b38;
    font-size: 22px;
    font-weight: 800;
}

.paket-description {
    min-height: 48px;
    color: var(--paket-muted);
    font-size: 12px;
    line-height: 1.7;
}

/* STATUS */
.badge-paket-active {
    padding: 5px 9px;
    border-radius: 20px;
    background: #e3f8ed;
    color: #198754;
    font-size: 10px;
    font-weight: 700;
}

.badge-paket-inactive {
    padding: 5px 9px;
    border-radius: 20px;
    background: #fce8e8;
    color: #c0392b;
    font-size: 10px;
    font-weight: 700;
}

/* INFORMASI SISWA */
.paket-info {
    padding: 13px;
    border: 1px solid #edf3f1;
    border-radius: 10px;
    background: #f5faf9 !important;
    font-size: 12px;
}

/* TOMBOL AKSI */
.btn-paket-edit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    flex: 1;
    padding: 9px 12px;
    border: 1px solid var(--paket-dark);
    border-radius: 9px;
    background: white;
    color: var(--paket-dark);
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
}

.btn-paket-edit:hover {
    background: var(--paket-dark);
    color: white;
}

.btn-paket-delete {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 38px;
    border: 1px solid #f1c4c4;
    border-radius: 9px;
    background: white;
    color: #dc6565;
    cursor: pointer;
    transition: .2s;
}

.btn-paket-delete:hover {
    background: #dc6565;
    color: white;
}


/* =====================================
   WARNA JENJANG - SOFT PASTEL
===================================== */

/* TK - KUNING PASTEL */
.paket-card.jenjang-tk {
    background: #FFF7E6 !important;
    border: 2px solid #EAD9A6 !important;
}

.paket-card.jenjang-tk .badge-jenjang {
    background: #F5E8C5 !important;
    color: #80672E !important;
}

.paket-jenjang-item.tk {
    background: #FFF7E6 !important;
    border: 1px solid #EAD9A6 !important;
    color: #80672E !important;
}

/* SD - MERAH MUDA PASTEL */
.paket-card.jenjang-sd {
    background: #FFF0F0 !important;
    border: 2px solid #E8BDBD !important;
}

.paket-card.jenjang-sd .badge-jenjang {
    background: #F8DCDC !important;
    color: #985858 !important;
}

.paket-jenjang-item.sd {
    background: #FFF0F0 !important;
    border: 1px solid #E8BDBD !important;
    color: #985858 !important;
}

/* SMP - BIRU PASTEL */
.paket-card.jenjang-smp {
    background: #EEF5FF !important;
    border: 2px solid #B8CDEB !important;
}

.paket-card.jenjang-smp .badge-jenjang {
    background: #DCE9FA !important;
    color: #46688F !important;
}

.paket-jenjang-item.smp {
    background: #EEF5FF !important;
    border: 1px solid #B8CDEB !important;
    color: #46688F !important;
}

/* SMA - ABU-ABU PASTEL */
.paket-card.jenjang-sma {
    background: #F1F2F5 !important;
    border: 2px solid #CDD1D9 !important;
}

.paket-card.jenjang-sma .badge-jenjang {
    background: #E1E4E9 !important;
    color: #59616D !important;
}

.paket-jenjang-item.sma {
    background: #F1F2F5 !important;
    border: 1px solid #CDD1D9 !important;
    color: #59616D !important;
}

/* SEMUA JENJANG - HIJAU PASTEL */
.paket-card.jenjang-semua {
    background: #EAF6EE !important;
    border: 2px solid #BBDCC6 !important;
}

.paket-card.jenjang-semua .badge-jenjang {
    background: #D5EBDD !important;
    color: #477653 !important;
}

.paket-jenjang-item.semua {
    background: #EAF6EE !important;
    border: 1px solid #BBDCC6 !important;
    color: #477653 !important;
}

/* HEADER KARTU */
.paket-card.jenjang-tk .card-header,
.paket-card.jenjang-sd .card-header,
.paket-card.jenjang-smp .card-header,
.paket-card.jenjang-sma .card-header,
.paket-card.jenjang-semua .card-header {
    background: transparent !important;
}

/* INFORMASI SISWA */
.paket-card.jenjang-tk .paket-info,
.paket-card.jenjang-sd .paket-info,
.paket-card.jenjang-smp .paket-info,
.paket-card.jenjang-sma .paket-info,
.paket-card.jenjang-semua .paket-info {
    background: rgba(255,255,255,.65) !important;
}


/* RINGKASAN JENJANG */
.paket-jenjang-summary {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    margin: 0 0 24px;
}

.paket-jenjang-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 13px 16px;
    border: 1px solid #e2efec;
    border-radius: 12px;
    background: white;
}

.paket-jenjang-item strong {
    font-size: 13px;
}

.paket-jenjang-item span {
    font-size: 19px;
    font-weight: 800;
}

/* RESPONSIVE */
@media (max-width: 768px) {
    .paket-page {
        padding: 20px 15px;
    }

    .paket-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .paket-statistics {
        grid-template-columns: 1fr;
    }

    .paket-heading .btn-paket-primary {
        width: 100%;
    }

    .paket-jenjang-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 576px) {
    .paket-modal .modal-dialog {
        margin: 10px;
    }

    .paket-modal .modal-header,
    .paket-modal .modal-body,
    .paket-modal .modal-footer {
        padding-left: 16px;
        padding-right: 16px;
    }

    .paket-modal .modal-footer {
        flex-wrap: wrap;
    }

    .paket-jenjang-summary {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="paket-page">

    <!-- HEADER -->
    <div class="paket-heading">
        <div>
            <h3></h3>
            <p></p>
        </div>

        <?php if ($is_admin): ?>
            <button
                type="button"
                class="btn-paket-primary"
                data-bs-toggle="modal"
                data-bs-target="#modalTambahPaket"
            >
                <i class="bi bi-plus-lg"></i>
                Tambah Paket Baru
            </button>
        <?php endif; ?>
    </div>

    <!-- STATISTIK -->
    <div class="paket-statistics">

        <div class="paket-stat-card">
            <div class="paket-stat-icon">
                <i class="bi bi-journals"></i>
            </div>
            <div>
                <span>Total Paket</span>
                <h4><?= number_format($totalPaket, 0, ',', '.'); ?></h4>
            </div>
        </div>

        <div class="paket-stat-card">
            <div class="paket-stat-icon">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <span>Paket Aktif</span>
                <h4><?= number_format($totalAktif, 0, ',', '.'); ?></h4>
            </div>
        </div>

        <div class="paket-stat-card">
            <div class="paket-stat-icon">
                <i class="bi bi-pause-circle"></i>
            </div>
            <div>
                <span>Paket Non-Aktif</span>
                <h4><?= number_format($totalNonAktif, 0, ',', '.'); ?></h4>
            </div>
        </div>

    </div>

    <!-- RINGKASAN JENJANG -->
    <div class="paket-jenjang-summary">

        <div class="paket-jenjang-item tk">
            <strong>TK</strong>
            <span><?= (int) $jumlahJenjang['TK']; ?></span>
        </div>

        <div class="paket-jenjang-item sd">
            <strong>SD</strong>
            <span><?= (int) $jumlahJenjang['SD']; ?></span>
        </div>

        <div class="paket-jenjang-item smp">
            <strong>SMP</strong>
            <span><?= (int) $jumlahJenjang['SMP']; ?></span>
        </div>

        <div class="paket-jenjang-item sma">
            <strong>SMA</strong>
            <span><?= (int) $jumlahJenjang['SMA']; ?></span>
        </div>

        <div class="paket-jenjang-item semua">
            <strong>Semua Jenjang</strong>
            <span><?= (int) $jumlahJenjang['Semua']; ?></span>
        </div>

    </div>

    <!-- DAFTAR PAKET -->
    <div class="row g-4">

        <?php if (!empty($paket_list)): ?>

            <?php foreach ($paket_list as $pk): ?>

                <?php
                $statusAktif = strtolower(trim((string) $pk['status'])) === 'aktif';

                $jenjangKey = strtolower(trim((string) ($pk['jenjang'] ?? 'semua')));

                $kelasJenjang = in_array(
                    $jenjangKey,
                    ['tk', 'sd', 'smp', 'sma'],
                    true
                )
                    ? 'jenjang-' . $jenjangKey
                    : 'jenjang-semua';
                ?>

                <div class="col-lg-4 col-md-6">

                    <div class="card paket-card <?= htmlspecialchars($kelasJenjang); ?>">

                        <div class="card-header border-0 d-flex justify-content-between align-items-center">

                            <div class="d-flex align-items-center gap-1">
                                <span class="badge bg-light text-dark border">
                                    <?= htmlspecialchars($pk['kode_paket'] ?: ('P' . str_pad((string)$pk['id_paket'], 3, '0', STR_PAD_LEFT))); ?>
                                </span>
                                <span class="badge badge-jenjang">
                                    <?= htmlspecialchars($pk['jenjang']); ?>
                                </span>
                            </div>

                            <span class="<?= $statusAktif ? 'badge-paket-active' : 'badge-paket-inactive'; ?>">
                                <?= htmlspecialchars($pk['status']); ?>
                            </span>

                        </div>

                        <div class="card-body">

                            <h5 class="paket-card-title mb-2">
                                <?= htmlspecialchars($pk['nama_paket']); ?>
                            </h5>

                            <div class="d-flex align-items-baseline mb-3">
                                <span class="paket-price">
                                    <?= format_rupiah($pk['harga']); ?>
                                </span>

                                <span class="text-muted small ms-1">
                                    / bulan
                                </span>
                            </div>

                            <p class="paket-description mb-3">
                                <?= nl2br(htmlspecialchars(
                                    $pk['deskripsi'] ?? 'Program bimbingan belajar intensif.'
                                )); ?>
                            </p>

                            <div class="paket-info mb-3">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">
                                        <i class="bi bi-bookmark-check me-1"></i>
                                        Program:
                                    </span>
                                    <strong>
                                        <?= htmlspecialchars(derive_program_by_paket($pk['nama_paket'])); ?>
                                    </strong>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="text-muted">
                                        <i class="bi bi-people me-1"></i>
                                        Siswa Terdaftar:
                                    </span>
                                    <strong>
                                        <?= (int) $pk['jumlah_siswa']; ?> Siswa
                                    </strong>
                                </div>
                                <?php $jadwalPaketItems = $jadwal_by_paket[(int)$pk['id_paket']] ?? []; ?>
                                <div class="pt-2 border-top" style="border-color:#e2efec !important;">
                                    <div class="small text-muted mb-1">
                                        <i class="bi bi-calendar3 me-1"></i>
                                        Kelas &amp; Jadwal Aktif (<?= count($jadwalPaketItems); ?>):
                                    </div>
                                    <?php if (!empty($jadwalPaketItems)): ?>
                                        <?php foreach ($jadwalPaketItems as $jpi): ?>
                                            <div class="small d-flex justify-content-between align-items-center py-1">
                                                <span class="text-dark fw-medium">
                                                    <?= htmlspecialchars($jpi['nama_kelas']); ?>:
                                                    <?= !empty($jpi['hari'])
                                                        ? htmlspecialchars($jpi['hari'] . ' ' . substr((string)$jpi['jam_mulai'], 0, 5) . '-' . substr((string)$jpi['jam_selesai'], 0, 5))
                                                        : '<span class="text-warning-emphasis">Belum dijadwalkan</span>'; ?>
                                                </span>
                                                <?php
                                                $kapJ = (int)($jpi['kapasitas'] ?? 0);
                                                $maxJ = (int)($jpi['max_siswa'] ?? 0);
                                                if ($maxJ > 0 && ($kapJ <= 0 || $maxJ < $kapJ)) $kapJ = $maxJ;
                                                ?>
                                                <span class="badge bg-white text-dark border"><?= (int)$jpi['terisi']; ?>/<?= $kapJ; ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="small text-warning-emphasis">Belum ada kelas/jadwal aktif</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($is_admin): ?>

                                <div class="d-flex gap-2">

                                    <!-- TOMBOL EDIT -->
                                    <button
                                        type="button"
                                        class="btn-paket-edit"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditPaket<?= (int) $pk['id_paket']; ?>"
                                    >
                                        <i class="bi bi-pencil"></i>
                                        Edit Paket
                                    </button>

                                    <!-- TOMBOL HAPUS -->
                                    <button
                                        type="button"
                                        class="btn-paket-delete"
                                        title="Hapus Paket"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalHapusPaket<?= (int) $pk['id_paket']; ?>"
                                    >
                                        <i class="bi bi-trash"></i>
                                    </button>

                                </div>

                            <?php endif; ?>

                        </div>
                    </div>

                </div>

                <?php if ($is_admin): ?>

                    <!-- MODAL EDIT -->
                    <div
                        class="modal fade paket-modal"
                        id="modalEditPaket<?= (int) $pk['id_paket']; ?>"
                        tabindex="-1"
                        aria-hidden="true"
                    >

                        <div class="modal-dialog modal-dialog-centered">

                            <div class="modal-content">

                                <form
                                    action="<?= base_url('modules/paket/edit.php'); ?>"
                                    method="POST"
                                    data-confirm="Simpan perubahan paket <?= htmlspecialchars($pk['nama_paket'], ENT_QUOTES); ?>? Perubahan harga atau status akan disinkronkan dengan tagihan belum dibayar dan pendaftaran terkait."
                                    data-confirm-title="Konfirmasi Ubah Paket Belajar"
                                    data-confirm-ok="Ya, Simpan Perubahan"
                                    data-confirm-icon="question"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_paket"
                                        value="<?= (int) $pk['id_paket']; ?>"
                                    >

                                    <div class="modal-header">

                                        <h5 class="modal-title">
                                            <i class="bi bi-pencil-square"></i>
                                            Edit Paket Belajar
                                        </h5>

                                        <button
                                            type="button"
                                            class="btn-close"
                                            data-bs-dismiss="modal"
                                            aria-label="Close"
                                        ></button>

                                    </div>

                                    <div class="modal-body">

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Nama Paket Belajar *
                                            </label>

                                            <input
                                                type="text"
                                                name="nama_paket"
                                                class="form-control"
                                                maxlength="100"
                                                value="<?= htmlspecialchars($pk['nama_paket']); ?>"
                                                required
                                            >
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Jenjang Pendidikan *
                                            </label>

                                            <select
                                                name="jenjang"
                                                class="form-select"
                                                required
                                            >

                                                <?php
                                                $jenjangList = [
                                                    'TK',
                                                    'SD',
                                                    'SMP',
                                                    'SMA',
                                                    'Semua'
                                                ];
                                                ?>

                                                <?php foreach ($jenjangList as $jenjang): ?>

                                                    <option
                                                        value="<?= $jenjang; ?>"
                                                        <?= $pk['jenjang'] === $jenjang ? 'selected' : ''; ?>
                                                    >
                                                        <?= $jenjang; ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Harga per Bulan (Rp) *
                                            </label>

                                            <input
                                                type="number"
                                                name="harga"
                                                class="form-control"
                                                value="<?= htmlspecialchars((string) $pk['harga']); ?>"
                                                min="1"
                                                step="0.01"
                                                required
                                            >
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Status Paket
                                            </label>

                                            <select
                                                name="status"
                                                class="form-select"
                                            >

                                                <option
                                                    value="aktif"
                                                    <?= $statusAktif ? 'selected' : ''; ?>
                                                >
                                                    Aktif
                                                </option>

                                                <option
                                                    value="nonaktif"
                                                    <?= !$statusAktif ? 'selected' : ''; ?>
                                                >
                                                    Nonaktif
                                                </option>

                                            </select>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label">
                                                Deskripsi dan Keunggulan Paket
                                            </label>

                                            <textarea
                                                name="deskripsi"
                                                class="form-control"
                                                rows="4"
                                                placeholder="Fasilitas, kurikulum pengajaran, dan target pembelajaran..."
                                            ><?= htmlspecialchars($pk['deskripsi'] ?? ''); ?></textarea>
                                        </div>

                                    </div>

                                    <div class="modal-footer">

                                        <button
                                            type="button"
                                            class="btn-paket-secondary"
                                            data-bs-dismiss="modal"
                                        >
                                            Batal
                                        </button>

                                        <button
                                            type="submit"
                                            class="btn-paket-primary"
                                        >
                                            <i class="bi bi-check-circle"></i>
                                            Simpan Perubahan
                                        </button>

                                    </div>

                                </form>

                            </div>
                        </div>
                    </div>

                    <!-- MODAL KONFIRMASI HAPUS -->
                    <div
                        class="modal fade modal-hapus-paket"
                        id="modalHapusPaket<?= (int) $pk['id_paket']; ?>"
                        tabindex="-1"
                        aria-hidden="true"
                    >

                        <div class="modal-dialog modal-dialog-centered modal-sm">
                            <div class="modal-content">

                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        Konfirmasi Hapus
                                    </h5>

                                    <button
                                        type="button"
                                        class="btn-close"
                                        data-bs-dismiss="modal"
                                        aria-label="Close"
                                    ></button>
                                </div>

                                <div class="modal-body text-center">

                                    <div class="icon-hapus">
                                        <i class="bi bi-trash3"></i>
                                    </div>

                                    <h6 class="fw-bold mb-2">
                                        Hapus Paket Belajar?
                                    </h6>

                                    <p class="text-muted small mb-2">
                                        Apakah Anda yakin ingin menghapus paket berikut?
                                    </p>

                                    <div class="nama-paket-hapus">
                                        <?= htmlspecialchars($pk['nama_paket']); ?>
                                    </div>

                                    <p class="text-muted small mt-3 mb-0">
                                        Data yang sudah dihapus tidak dapat dikembalikan.
                                    </p>

                                </div>

                                <div class="modal-footer justify-content-center">

                                    <button
                                        type="button"
                                        class="btn-paket-secondary"
                                        data-bs-dismiss="modal"
                                    >
                                        Batal
                                    </button>

                                    <form
                                        action="<?= base_url('modules/paket/delete.php'); ?>"
                                        method="POST"
                                    >

                                        <input
                                            type="hidden"
                                            name="id_paket"
                                            value="<?= (int) $pk['id_paket']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-konfirmasi-hapus"
                                        >
                                            <i class="bi bi-trash"></i>
                                            Ya, Hapus
                                        </button>

                                    </form>

                                </div>

                            </div>
                        </div>
                    </div>

                <?php endif; ?>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="col-12">
                <div class="paket-empty">
                    <i class="bi bi-journals"></i>
                    <strong>Belum Ada Paket Belajar</strong>
                    <span>Silakan tambahkan paket belajar baru.</span>
                </div>
            </div>

        <?php endif; ?>

    </div>

    <?php if ($pg_paket['total_rows'] > 0): ?>
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body py-3">
                <?= render_pagination($pg_paket['total_rows'], $pg_paket['per_page'], $pg_paket['current'], []); ?>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php if ($is_admin): ?>

    <!-- MODAL TAMBAH PAKET -->
    <div
        class="modal fade paket-modal"
        id="modalTambahPaket"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form
                    action="<?= base_url('modules/paket/create.php'); ?>"
                    method="POST"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                    >

                    <div class="modal-header">

                        <h5 class="modal-title">
                            <i class="bi bi-plus-circle"></i>
                            Tambah Paket Belajar Baru
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close"
                        ></button>

                    </div>

                    <div class="modal-body">

                        <div class="mb-3">
                            <label class="form-label">
                                Nama Paket Belajar *
                            </label>

                            <input
                                type="text"
                                name="nama_paket"
                                class="form-control"
                                maxlength="100"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Jenjang Pendidikan *
                            </label>

                            <select
                                name="jenjang"
                                class="form-select"
                                required
                            >
                                <option value="">Pilih Jenjang</option>
                                <option value="TK">TK</option>
                                <option value="SD">SD</option>
                                <option value="SMP">SMP</option>
                                <option value="SMA">SMA</option>
                                <option value="Semua">Semua</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Harga per Bulan (Rp) *
                            </label>

                            <input
                                type="number"
                                name="harga"
                                class="form-control"
                                min="1"
                                step="0.01"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Status Paket
                            </label>

                            <select
                                name="status"
                                class="form-select"
                            >
                                <option value="aktif" selected>
                                    Aktif
                                </option>

                                <option value="nonaktif">
                                    Nonaktif
                                </option>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">
                                Deskripsi dan Keunggulan Paket
                            </label>

                            <textarea
                                name="deskripsi"
                                class="form-control"
                                rows="4"
                                placeholder="Fasilitas, kurikulum pengajaran, dan target pembelajaran..."
                            ></textarea>
                        </div>

                    </div>

                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn-paket-secondary"
                            data-bs-dismiss="modal"
                        >
                            Batal
                        </button>

                        <button
                            type="submit"
                            class="btn-paket-primary"
                        >
                            <i class="bi bi-check-circle"></i>
                            Simpan Paket
                        </button>

                    </div>

                </form>

            </div>
        </div>
    </div>

<?php endif; ?>

<?php require_once $root . '/includes/footer.php'; ?>
