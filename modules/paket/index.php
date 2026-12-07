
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
require_once $root . '/includes/paket_data_helper.php';
require_permission('paket', 'view');

$user = current_user();

$is_admin = has_permission('paket', 'manage');
$can_manage_csp = has_permission('penjadwalan', 'manage');
$is_siswa = rbac_normalize_role($user['role'] ?? '') === 'siswa_orang_tua';
$jenjang_siswa_login = $is_siswa
    ? get_student_jenjang_from_db($pdo, (int)($user['id_siswa'] ?? 0))
    : '';

$current_page = 'paket';
$page_title = 'Paket Belajar';

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Statistik seluruh paket langsung dari database (untuk siswa dibatasi sesuai jenjang profilnya)
if ($is_siswa) {
    if ($jenjang_siswa_login !== '') {
        $stmtStatsS = $pdo->prepare("
            SELECT jenjang, status
            FROM paket_belajar
            WHERE LOWER(status) = 'aktif'
              AND UPPER(TRIM(jenjang)) = :jenjang
        ");
        $stmtStatsS->execute([':jenjang' => $jenjang_siswa_login]);
        $all_paket_stats = $stmtStatsS->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $all_paket_stats = [];
    }
} else {
    $all_paket_stats = $pdo->query("SELECT jenjang, status FROM paket_belajar")->fetchAll(PDO::FETCH_ASSOC);
}

$req_page_paket = (int)($_GET['page'] ?? 1);
$per_page_paket = 9;
$total_paket_rows = count($all_paket_stats);
$pg_paket = paginate_params($total_paket_rows, $per_page_paket, $req_page_paket);

// Mengambil data paket dan jumlah siswa dengan LIMIT/OFFSET
if ($is_siswa) {
    if ($jenjang_siswa_login !== '') {
        $sql = "
            SELECT
                p.*,
                0 AS jumlah_siswa
            FROM paket_belajar p
            WHERE LOWER(p.status) = 'aktif'
              AND UPPER(TRIM(p.jenjang)) = :jenjang
            ORDER BY p.nama_paket ASC, p.id_paket ASC
            LIMIT :lim OFFSET :off
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':jenjang', $jenjang_siswa_login, PDO::PARAM_STR);
        $stmt->bindValue(':lim', $pg_paket['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':off', $pg_paket['offset'], PDO::PARAM_INT);
        $stmt->execute();
        $paket_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $paket_list = [];
    }
} else {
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
            WHERE status_pendaftaran = 'Diterima'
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
}

// Ambil daftar jadwal aktif per paket untuk pemantauan keterhubungan paket-kelas-jadwal
$jadwal_by_paket = get_jadwal_by_paket_map($pdo);

$unscheduled_paket_classes = [];
if ($can_manage_csp) {
    foreach ($jadwal_by_paket as $pidMap => $kelasItems) {
        foreach ($kelasItems as $ki) {
            if (empty($ki['hari'])) {
                $unscheduled_paket_classes[] = $ki;
            }
        }
    }
}

$siswa_paket_overview = ['paket_diikuti' => [], 'riwayat_paket' => []];
if ($is_siswa) {
    $siswa_paket_overview = get_student_paket_overview($pdo, (int)($user['id_siswa'] ?? 0));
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

/* MODAL KONFIRMASI HAPUS PAKET */
.modal-hapus-paket .modal-dialog {
    width: 100%;
    max-width: 390px !important;
    margin: 1rem auto;
}

.modal-hapus-paket .modal-content {
    border: 0;
    border-radius: 16px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 14px 38px rgba(20, 60, 55, .16);
}

.modal-hapus-paket .modal-header {
    padding: 14px 19px;
    background: #E8FDFF;
    border-bottom: 0;
}

.modal-hapus-paket .modal-title {
    color: #173b38;
    font-size: 16px;
    font-weight: 700;
}

.modal-hapus-paket .modal-body {
    padding: 20px 22px 18px;
}

.modal-hapus-paket .icon-hapus {
    width: 58px;
    height: 58px;
    margin: 0 auto 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #FDE8EA;
    color: #DC3545;
}

.modal-hapus-paket .icon-hapus i {
    font-size: 25px;
}

.modal-hapus-paket .judul-konfirmasi {
    margin: 0 0 7px;
    color: #173b38;
    font-size: 18px;
    font-weight: 700;
}

.modal-hapus-paket .deskripsi-hapus {
    margin: 0 0 13px;
    color: #718582;
    font-size: 12px;
    line-height: 1.5;
}

.modal-hapus-paket .nama-paket-hapus {
    display: block;
    width: fit-content;
    max-width: 100%;
    margin: 0 auto 14px;
    padding: 8px 16px;
    border: 1px solid #cceee8;
    border-radius: 10px;
    background: #E8FDFF;
    color: #173b38;
    font-size: 14px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.modal-hapus-paket .peringatan-hapus {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 10px 12px;
    border-radius: 10px;
    background: #FFF1F2;
    color: #B42332;
    text-align: left;
    font-size: 11px;
    line-height: 1.45;
}

.modal-hapus-paket .peringatan-hapus i {
    flex: 0 0 auto;
    font-size: 17px;
}

.modal-hapus-paket .modal-footer {
    display: flex;
    justify-content: center;
    gap: 9px;
    padding: 12px 18px 16px;
    border-top: 1px solid #edf2f1;
}

.modal-hapus-paket .btn-paket-secondary,
.modal-hapus-paket .btn-konfirmasi-hapus {
    min-height: 36px;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

.modal-hapus-paket .btn-paket-secondary {
    border: 1px solid #d9e0df;
    background: #f4f6f6;
    color: #465452;
}

.modal-hapus-paket .btn-paket-secondary:hover {
    background: #e8eeee;
    color: #263432;
}

.modal-hapus-paket .btn-konfirmasi-hapus {
    border: 1px solid #DC3545;
    background: #DC3545;
    color: #fff;
    transition: .2s;
}

.modal-hapus-paket .btn-konfirmasi-hapus:hover {
    border-color: #BB2D3B;
    background: #BB2D3B;
    color: #fff;
}

/* RESPONSIVE */
@media (max-width: 576px) {
    .modal-hapus-paket .modal-dialog {
        max-width: calc(100% - 28px) !important;
        margin: 14px auto;
    }

    .modal-hapus-paket .modal-body {
        padding: 18px 16px 16px;
    }
}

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
            <p><?= $is_admin ? '' : 'Lihat daftar paket belajar, detail fasilitas, paket yang sedang diikuti, serta riwayat paket Anda.'; ?></p>
        </div>

        <?php if ($is_admin): ?>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($can_manage_csp): ?>
                    
                <?php endif; ?>
                <button
                    type="button"
                    class="btn-paket-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalTambahPaket"
                >
                    <i class="bi bi-plus-lg"></i>
                    Tambah Paket Baru
                </button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($can_manage_csp && !empty($unscheduled_paket_classes)): ?>
        <div class="alert alert-warning border-0 shadow-sm d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4" style="border-radius:12px;">
            <div>
                <div class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-1"></i> Terdapat <?= count($unscheduled_paket_classes); ?> kelas aktif yang belum memiliki jadwal aktif</div>
                <div class="small">
                    <?php
                    $namesUnsched = array_map(function ($u) {
                        $reason = !empty($u['latest_status_jadwal']) && $u['latest_status_jadwal'] === 'Dibatalkan'
                            ? 'jadwal sebelumnya dibatalkan'
                            : (empty($u['id_tutor']) ? 'belum ada tutor' : 'belum dijadwalkan');
                        return $u['nama_kelas'] . ' (' . $reason . ')';
                    }, array_slice($unscheduled_paket_classes, 0, 4));
                    echo htmlspecialchars(implode(', ', $namesUnsched), ENT_QUOTES, 'UTF-8');
                    if (count($unscheduled_paket_classes) > 4) {
                        echo ' +' . (count($unscheduled_paket_classes) - 4) . ' lainnya';
                    }
                    ?>.
                </div>
            </div>
            <a href="<?= base_url('modules/jadwal/index.php'); ?>" class="btn btn-sm btn-dark text-nowrap">
                <i class="bi bi-play-circle me-1"></i> Jadwalkan via CSP
            </a>
        </div>
    <?php endif; ?>

    <?php if ($is_siswa): ?>
        <!-- PAKET YANG SEDANG DIIKUTI SISWA (HANYA STATUS DITERIMA) -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius:15px;border:1px solid #d5eee9 !important;">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-bold" style="color:#000000;font-size:15px;">
                    <i class="bi bi-bookmark-star-fill me-2" style="color:#287e72;"></i>
                    Paket Belajar yang Sedang Diikuti
                </h5>
                <span class="badge rounded-pill" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;">
                    <?= count($siswa_paket_overview['paket_diikuti']); ?> Paket Aktif (Diterima)
                </span>
            </div>
            <div class="card-body">
                <?php if (!empty($siswa_paket_overview['paket_diikuti'])): ?>
                    <div class="row g-3">
                        <?php foreach ($siswa_paket_overview['paket_diikuti'] as $pkIkut): ?>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 h-100" style="background:#E8FDFF;border:1px solid #98EDE1;color:#000000;">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <span class="badge bg-white text-dark border me-1"><?= htmlspecialchars($pkIkut['nomor_registrasi']); ?></span>
                                            <span class="badge bg-white text-dark border"><?= htmlspecialchars($pkIkut['jenjang']); ?></span>
                                        </div>
                                        <span class="badge bg-success">Diterima</span>
                                    </div>
                                    <h6 class="fw-bold mb-1" style="color:#000000;"><?= htmlspecialchars($pkIkut['nama_paket']); ?></h6>
                                    <div class="small mb-2" style="color:#000000;">
                                        <strong><?= format_rupiah($pkIkut['harga']); ?></strong> / <?= htmlspecialchars($pkIkut['durasi'] ?? '1 Bulan'); ?>
                                        &bull; Program <?= htmlspecialchars($pkIkut['jenis_program']); ?>
                                    </div>
                                    <div class="small mb-1" style="color:#000000;">
                                        <?php if (!empty($pkIkut['is_penempatan_sah']) && !empty($pkIkut['nama_kelas'])): ?>
                                            <strong>Kelas:</strong> <?= htmlspecialchars($pkIkut['nama_kelas']); ?>
                                            <?php if (!empty($pkIkut['jadwal_hari'])): ?>
                                                (<?= htmlspecialchars($pkIkut['jadwal_hari'] . ' ' . substr((string)$pkIkut['jam_mulai'], 0, 5) . '-' . substr((string)$pkIkut['jam_selesai'], 0, 5)); ?> WITA
                                                <?= !empty($pkIkut['nama_tutor']) ? ' &bull; ' . htmlspecialchars($pkIkut['nama_tutor']) : ''; ?>
                                                <?= !empty($pkIkut['nama_ruangan']) ? ' &bull; ' . htmlspecialchars($pkIkut['nama_ruangan']) : ''; ?>)
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">Belum dijadwalkan</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <strong>Kelas:</strong> <span class="text-muted">Menunggu penempatan kelas oleh Admin</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($pkIkut['fasilitas'])): ?>
                                        <div class="small mt-2 pt-2 border-top" style="border-color:rgba(0,0,0,.08) !important;color:#000000;">
                                            <strong>Fasilitas:</strong> <?= htmlspecialchars($pkIkut['fasilitas']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0 small">Belum ada paket belajar berstatus Diterima yang sedang diikuti saat ini.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$is_siswa): ?>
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
                <span>Paket Tidak Aktif</span>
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
    <?php else: ?>
    <div class="alert border-0 shadow-sm mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2" style="background:#E8FDFF;border:1px solid #98EDE1 !important;border-radius:14px;color:#173B38;">
        <div>
            <i class="bi bi-mortarboard-fill me-2" style="color:#287e72;"></i>
            Menampilkan paket belajar aktif sesuai jenjang pendidikan Anda:
            <strong><?= htmlspecialchars($jenjang_siswa_login !== '' ? $jenjang_siswa_login : 'Belum Terdaftar', ENT_QUOTES, 'UTF-8'); ?></strong>
        </div>
        <a href="<?= base_url('portal_siswa/dashboard_siswa.php?menu=paket'); ?>" class="btn btn-sm fw-semibold" style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:8px;">
            Buka Pemilihan Paket
        </a>
    </div>
    <?php endif; ?>

    <!-- DAFTAR PAKET -->
    <div class="row g-4">

        <?php if (!empty($paket_list)): ?>

            <?php foreach ($paket_list as $pk): ?>

                <?php
                $statusAktif = strtolower(trim((string) $pk['status'])) === 'aktif';
                $statusLabel = $statusAktif ? 'Aktif' : 'Tidak Aktif';
                $durasiPaket = trim((string) ($pk['durasi'] ?? '')) !== '' ? $pk['durasi'] : '1 Bulan';
                $fasilitasPaket = trim((string) ($pk['fasilitas'] ?? ''));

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
                                <?= htmlspecialchars($statusLabel); ?>
                            </span>

                        </div>

                        <div class="card-body d-flex flex-column">

                            <h5 class="paket-card-title mb-2" style="color:#000000;">
                                <?= htmlspecialchars($pk['nama_paket']); ?>
                            </h5>

                            <div class="d-flex align-items-baseline mb-2">
                                <span class="paket-price" style="color:#000000;">
                                    <?= format_rupiah($pk['harga']); ?>
                                </span>

                                <span class="text-muted small ms-1">
                                    / <?= htmlspecialchars($durasiPaket); ?>
                                </span>
                            </div>

                            <p class="paket-description mb-2" style="color:#000000;">
                                <?= nl2br(htmlspecialchars(
                                    $pk['deskripsi'] ?: 'Program bimbingan belajar intensif.'
                                )); ?>
                            </p>

                            <div class="small mb-3 p-2 rounded-2" style="background:rgba(232,253,255,0.75);border:1px solid #cceee8;color:#000000;">
                                <div class="fw-semibold mb-1"><i class="bi bi-stars me-1 text-success"></i>Fasilitas / Materi:</div>
                                <div><?= htmlspecialchars($fasilitasPaket !== '' ? mb_strimwidth($fasilitasPaket, 0, 110, '...') : 'Modul pembelajaran, latihan soal, dan pendampingan tutor.'); ?></div>
                            </div>

                            <div class="paket-info mb-3 mt-auto">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">
                                        <i class="bi bi-clock me-1"></i>
                                        Durasi:
                                    </span>
                                    <strong style="color:#000000;">
                                        <?= htmlspecialchars($durasiPaket); ?>
                                    </strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">
                                        <i class="bi bi-bookmark-check me-1"></i>
                                        Program:
                                    </span>
                                    <strong style="color:#000000;">
                                        <?= htmlspecialchars(derive_program_by_paket($pk['nama_paket'])); ?>
                                    </strong>
                                </div>
                                <?php if ($is_admin): ?>
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="text-muted">
                                        <i class="bi bi-people me-1"></i>
                                        Siswa Terdaftar:
                                    </span>
                                    <strong style="color:#000000;">
                                        <?= (int) $pk['jumlah_siswa']; ?> Siswa
                                    </strong>
                                </div>
                                <?php endif; ?>
                                <?php $jadwalPaketItems = $jadwal_by_paket[(int)$pk['id_paket']] ?? []; ?>
                                <div class="pt-2 border-top" style="border-color:#e2efec !important;">
                                    <div class="small text-muted mb-1">
                                        <i class="bi bi-calendar3 me-1"></i>
                                        Kelas &amp; Jadwal Aktif (<?= count($jadwalPaketItems); ?>):
                                    </div>
                                    <?php if (!empty($jadwalPaketItems)): ?>
                                        <?php foreach (array_slice($jadwalPaketItems, 0, 2) as $jpi): ?>
                                            <div class="small d-flex justify-content-between align-items-center py-1 gap-2">
                                                <span class="text-dark fw-medium">
                                                    <?= htmlspecialchars($jpi['nama_kelas']); ?>:
                                                    <?php if (!empty($jpi['hari'])): ?>
                                                        <?= htmlspecialchars($jpi['hari'] . ' ' . substr((string)$jpi['jam_mulai'], 0, 5) . '-' . substr((string)$jpi['jam_selesai'], 0, 5)); ?>
                                                    <?php elseif (($jpi['latest_status_jadwal'] ?? '') === 'Dibatalkan'): ?>
                                                        <span class="text-danger">Belum dijadwalkan (jadwal lama dibatalkan)</span>
                                                    <?php elseif (empty($jpi['id_tutor'])): ?>
                                                        <span class="text-warning-emphasis">Belum dijadwalkan (tutor belum dipilih)</span>
                                                    <?php else: ?>
                                                        <span class="text-warning-emphasis">Belum dijadwalkan</span>
                                                    <?php endif; ?>
                                                </span>
                                                <?php
                                                $kapJ = (int)($jpi['kapasitas'] ?? 0);
                                                $maxJ = (int)($jpi['max_siswa'] ?? 0);
                                                if ($maxJ > 0 && ($kapJ <= 0 || $maxJ < $kapJ)) $kapJ = $maxJ;
                                                ?>
                                                <span class="badge bg-white text-dark border"><?= (int)$jpi['terisi']; ?>/<?= $kapJ; ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if (count($jadwalPaketItems) > 2): ?>
                                            <div class="small text-muted">+<?= count($jadwalPaketItems) - 2; ?> kelas lainnya (lihat Detail)</div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="small text-warning-emphasis">Belum ada kelas/jadwal aktif</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm flex-fill fw-semibold"
                                    style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;border-radius:9px;min-height:38px;"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalDetailPaket<?= (int) $pk['id_paket']; ?>"
                                >
                                    <i class="bi bi-eye me-1"></i>
                                    Detail
                                </button>

                                <?php if ($is_admin): ?>
                                    <!-- TOMBOL EDIT -->
                                    <button
                                        type="button"
                                        class="btn-paket-edit"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalEditPaket<?= (int) $pk['id_paket']; ?>"
                                    >
                                        <i class="bi bi-pencil"></i>
                                        Edit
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
                                <?php endif; ?>
                            </div>

                        </div>
                    </div>

                </div>

                <!-- MODAL DETAIL PAKET (SEMUA ROLE) -->
                <div
                    class="modal fade paket-modal"
                    id="modalDetailPaket<?= (int) $pk['id_paket']; ?>"
                    tabindex="-1"
                    aria-hidden="true"
                >
                    <div class="modal-dialog modal-dialog-centered modal-lg">
                        <div class="modal-content" style="color:#000000;">
                            <div class="modal-header" style="background:#98EDE1;">
                                <h5 class="modal-title fw-bold" style="color:#000000;">
                                    <i class="bi bi-journal-bookmark-fill me-2"></i>
                                    Detail Paket Belajar: <?= htmlspecialchars($pk['nama_paket']); ?>
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                                            <div class="small text-muted">Kode &amp; Jenjang</div>
                                            <div class="fw-bold fs-6" style="color:#000000;">
                                                <?= htmlspecialchars($pk['kode_paket'] ?: ('P' . str_pad((string)$pk['id_paket'], 3, '0', STR_PAD_LEFT))); ?>
                                                &bull; Jenjang <?= htmlspecialchars($pk['jenjang']); ?>
                                            </div>
                                            <div class="small mt-1">Program: <strong><?= htmlspecialchars(derive_program_by_paket($pk['nama_paket'])); ?></strong></div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                                            <div class="small text-muted">Biaya &amp; Durasi</div>
                                            <div class="fw-bold fs-5" style="color:#000000;">
                                                <?= format_rupiah($pk['harga']); ?>
                                                <span class="fs-6 fw-normal">/ <?= htmlspecialchars($durasiPaket); ?></span>
                                            </div>
                                            <div class="mt-1">
                                                Status:
                                                <span class="<?= $statusAktif ? 'badge-paket-active' : 'badge-paket-inactive'; ?>">
                                                    <?= htmlspecialchars($statusLabel); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <h6 class="fw-bold mb-1" style="color:#000000;">Deskripsi Paket</h6>
                                    <p class="mb-0 small" style="color:#000000;line-height:1.7;">
                                        <?= nl2br(htmlspecialchars($pk['deskripsi'] ?: 'Program bimbingan belajar intensif Smart Education Parepare.')); ?>
                                    </p>
                                </div>

                                <div class="mb-3 p-3 rounded-3" style="background:#f8fcfb;border:1px solid #e2efec;">
                                    <h6 class="fw-bold mb-1" style="color:#000000;"><i class="bi bi-check2-circle me-1 text-success"></i>Fasilitas &amp; Materi yang Diperoleh</h6>
                                    <p class="mb-0 small" style="color:#000000;line-height:1.7;">
                                        <?= nl2br(htmlspecialchars($fasilitasPaket !== '' ? $fasilitasPaket : 'Materi pembelajaran terstruktur, modul cetak/latihan soal, serta evaluasi perkembangan belajar.')); ?>
                                    </p>
                                </div>

                                <div>
                                    <h6 class="fw-bold mb-2" style="color:#000000;"><i class="bi bi-calendar3 me-1"></i>Kelas &amp; Jadwal Terkait</h6>
                                    <?php if (!empty($jadwalPaketItems)): ?>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Kelas</th>
                                                        <th>Hari &amp; Jam</th>
                                                        <th>Tutor</th>
                                                        <th>Ruangan</th>
                                                        <th>Kuota</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($jadwalPaketItems as $jpi): ?>
                                                        <?php
                                                        $kapJ = (int)($jpi['kapasitas'] ?? 0);
                                                        $maxJ = (int)($jpi['max_siswa'] ?? 0);
                                                        if ($maxJ > 0 && ($kapJ <= 0 || $maxJ < $kapJ)) $kapJ = $maxJ;
                                                        ?>
                                                        <tr>
                                                            <td><strong><?= htmlspecialchars($jpi['nama_kelas']); ?></strong></td>
                                                            <td>
                                                                <?php if (!empty($jpi['hari'])): ?>
                                                                    <?= htmlspecialchars($jpi['hari'] . ', ' . substr((string)$jpi['jam_mulai'], 0, 5) . '-' . substr((string)$jpi['jam_selesai'], 0, 5) . ' WITA'); ?>
                                                                <?php elseif (($jpi['latest_status_jadwal'] ?? '') === 'Dibatalkan'): ?>
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum dijadwalkan (Dibatalkan)</span>
                                                                    <?php if ($can_manage_csp): ?>
                                                                        <a href="<?= base_url('modules/jadwal/index.php'); ?>" class="small d-block mt-1 text-decoration-none">Jadwalkan via CSP &rarr;</a>
                                                                    <?php endif; ?>
                                                                <?php else: ?>
                                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Belum dijadwalkan</span>
                                                                    <?php if ($can_manage_csp && !empty($jpi['id_tutor'])): ?>
                                                                        <a href="<?= base_url('modules/jadwal/index.php'); ?>" class="small d-block mt-1 text-decoration-none">Jadwalkan via CSP &rarr;</a>
                                                                    <?php endif; ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td><?= htmlspecialchars($jpi['nama_tutor'] ?? '-'); ?></td>
                                                            <td><?= htmlspecialchars($jpi['nama_ruangan'] ?? '-'); ?></td>
                                                            <td><?= (int)$jpi['terisi']; ?> / <?= $kapJ; ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted small mb-0">Belum ada kelas/jadwal aktif untuk paket ini.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn-paket-secondary" data-bs-dismiss="modal">Tutup</button>
                            </div>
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

                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label">
                                                    Harga Paket (Rp) *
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

                                            <div class="col-md-6">
                                                <label class="form-label">
                                                    Durasi Paket *
                                                </label>

                                                <input
                                                    type="text"
                                                    name="durasi"
                                                    class="form-control"
                                                    maxlength="50"
                                                    value="<?= htmlspecialchars($durasiPaket); ?>"
                                                    placeholder="Contoh: 1 Bulan / 3 Bulan"
                                                    required
                                                >
                                            </div>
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
                                                    Tidak Aktif
                                                </option>

                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Deskripsi Paket
                                            </label>

                                            <textarea
                                                name="deskripsi"
                                                class="form-control"
                                                rows="3"
                                                placeholder="Ringkasan program belajar..."
                                            ><?= htmlspecialchars($pk['deskripsi'] ?? ''); ?></textarea>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label">
                                                Fasilitas &amp; Materi yang Diperoleh
                                            </label>

                                            <textarea
                                                name="fasilitas"
                                                class="form-control"
                                                rows="3"
                                                placeholder="Contoh: Modul cetak, latihan soal mingguan, try out, konsultasi PR..."
                                            ><?= htmlspecialchars($pk['fasilitas'] ?? ''); ?></textarea>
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
                        aria-labelledby="judulHapusPaket<?= (int) $pk['id_paket']; ?>"
                        aria-hidden="true"
                    >
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">

                                <div class="modal-header">
                                    <h5 class="modal-title" id="judulHapusPaket<?= (int) $pk['id_paket']; ?>">
                                        Konfirmasi Hapus
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                </div>

                                <div class="modal-body text-center">
                                    <div class="icon-hapus">
                                        <i class="bi bi-trash3"></i>
                                    </div>

                                    <h4 class="judul-konfirmasi">Hapus Paket Belajar?</h4>
                                    <p class="deskripsi-hapus">
                                        Apakah Anda yakin ingin menghapus paket belajar berikut?
                                    </p>

                                    <div class="nama-paket-hapus">
                                        <?= htmlspecialchars($pk['nama_paket'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>

                                    <div class="peringatan-hapus">
                                        <i class="bi bi-exclamation-circle"></i>
                                        <span>Data yang sudah dihapus tidak dapat dikembalikan. Paket yang masih digunakan siswa atau kelas tidak dapat dihapus.</span>
                                    </div>
                                </div>

                                <div class="modal-footer">
                                    <button type="button" class="btn-paket-secondary" data-bs-dismiss="modal">
                                        Batal
                                    </button>

                                    <form action="<?= base_url('modules/paket/delete.php'); ?>" method="POST">
                                        <input type="hidden" name="id_paket" value="<?= (int) $pk['id_paket']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" class="btn-konfirmasi-hapus">
                                            <i class="bi bi-trash3 me-1"></i>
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
                    <span><?= $is_siswa ? 'Belum tersedia paket belajar untuk jenjang pendidikan Anda.' : 'Silakan tambahkan paket belajar baru.'; ?></span>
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

    <?php if ($is_siswa): ?>
        <!-- RIWAYAT PAKET BELAJAR SISWA -->
        <div class="card border-0 shadow-sm mt-4" style="border-radius:15px;border:1px solid #e2efec !important;">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                <h5 class="mb-0 fw-bold" style="color:#000000;font-size:15px;">
                    <i class="bi bi-clock-history me-2" style="color:#287e72;"></i>
                    Riwayat Paket Belajar
                </h5>
                <span class="badge bg-light text-dark border"><?= count($siswa_paket_overview['riwayat_paket']); ?> Riwayat</span>
            </div>
            <div class="card-body">
                <?php if (!empty($siswa_paket_overview['riwayat_paket'])): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>No. Registrasi</th>
                                    <th>Paket Belajar</th>
                                    <th>Durasi</th>
                                    <th>Harga</th>
                                    <th>Kelas &amp; Jadwal Resmi</th>
                                    <th>Tanggal Daftar</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($siswa_paket_overview['riwayat_paket'] as $rw): ?>
                                    <?php
                                    $stRw = $rw['status_pendaftaran'] ?? 'Menunggu';
                                    $clsRw = $stRw === 'Diterima' ? 'bg-success' : ($stRw === 'Menunggu' ? 'bg-warning text-dark' : 'bg-danger');
                                    ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($rw['nomor_registrasi']); ?></strong></td>
                                        <td>
                                            <strong><?= htmlspecialchars($rw['nama_paket']); ?></strong>
                                            <small class="d-block text-muted"><?= htmlspecialchars($rw['jenjang']); ?> &bull; <?= htmlspecialchars($rw['jenis_program']); ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($rw['durasi'] ?? '1 Bulan'); ?></td>
                                        <td><?= format_rupiah($rw['harga']); ?></td>
                                        <td>
                                            <?php if ($stRw === 'Diterima' && !empty($rw['is_penempatan_sah']) && !empty($rw['nama_kelas'])): ?>
                                                <strong><?= htmlspecialchars($rw['nama_kelas']); ?></strong>
                                                <?php if (!empty($rw['jadwal_hari'])): ?>
                                                    <small class="d-block text-muted">
                                                        <?= htmlspecialchars($rw['jadwal_hari'] . ' ' . substr((string)$rw['jam_mulai'], 0, 5) . '-' . substr((string)$rw['jam_selesai'], 0, 5)); ?> WITA
                                                        <?= !empty($rw['nama_tutor']) ? ' &bull; ' . htmlspecialchars($rw['nama_tutor']) : ''; ?>
                                                        <?= !empty($rw['nama_ruangan']) ? ' &bull; ' . htmlspecialchars($rw['nama_ruangan']) : ''; ?>
                                                    </small>
                                                <?php else: ?>
                                                    <small class="d-block text-muted">Belum dijadwalkan</small>
                                                <?php endif; ?>
                                            <?php elseif ($stRw === 'Diterima'): ?>
                                                <span class="text-muted small">Menunggu penempatan kelas</span>
                                            <?php elseif ($stRw === 'Menunggu'): ?>
                                                <span class="text-muted small">Belum ditempatkan (menunggu verifikasi)</span>
                                            <?php else: ?>
                                                <span class="text-muted small">Tidak ditempatkan</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= format_tanggal($rw['tanggal_pendaftaran']); ?></td>
                                        <td>
                                            <span class="badge <?= $clsRw; ?>"><?= htmlspecialchars($stRw); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted small mb-0">Belum ada riwayat paket belajar yang tercatat.</p>
                <?php endif; ?>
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

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label">
                                    Harga Paket (Rp) *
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

                            <div class="col-md-6">
                                <label class="form-label">
                                    Durasi Paket *
                                </label>

                                <input
                                    type="text"
                                    name="durasi"
                                    class="form-control"
                                    maxlength="50"
                                    value="1 Bulan"
                                    placeholder="Contoh: 1 Bulan / 3 Bulan"
                                    required
                                >
                            </div>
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
                                    Tidak Aktif
                                </option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Deskripsi Paket
                            </label>

                            <textarea
                                name="deskripsi"
                                class="form-control"
                                rows="3"
                                placeholder="Ringkasan program belajar..."
                            ></textarea>
                        </div>

                        <div class="mb-2">
                            <label class="form-label">
                                Fasilitas &amp; Materi yang Diperoleh
                            </label>

                            <textarea
                                name="fasilitas"
                                class="form-control"
                                rows="3"
                                placeholder="Contoh: Modul cetak, latihan soal mingguan, try out, konsultasi PR..."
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
