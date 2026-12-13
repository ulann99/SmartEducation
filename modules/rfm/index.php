
<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/**
 * ANALISIS RFM & SEGMENTASI SISWA
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/rfm_helper.php';

require_permission('rfm', 'monitor');

if (empty($_SESSION['csrf_rfm'])) {
    $_SESSION['csrf_rfm'] = bin2hex(random_bytes(32));
}

$current_page = 'rfm';
$page_title = 'Analisis RFM & Segmentasi Siswa';

$periode_raw = trim($_GET['periode'] ?? 'Semua Waktu');
$req_tgl_awal = trim($_GET['tanggal_awal'] ?? '');
$req_tgl_akhir = trim($_GET['tanggal_akhir'] ?? '');
$periode_error = null;

try {
    $resolved_periode = rfm_resolve_period(
        $pdo,
        $periode_raw,
        $req_tgl_awal !== '' ? $req_tgl_awal : null,
        $req_tgl_akhir !== '' ? $req_tgl_akhir : null
    );
} catch (InvalidArgumentException $e) {
    $periode_error = $e->getMessage();
    $resolved_periode = rfm_resolve_period($pdo, 'Semua Waktu');
}

$periode = $resolved_periode['periode_key'];
$periode_mode = $resolved_periode['mode'];
$periode_start_date = $resolved_periode['start_date'];
$periode_end_date = $resolved_periode['end_date'];
$periode_today = $resolved_periode['today'];

$filter_segmen = trim($_GET['segmen'] ?? '');
$allowed_filter_segmen = ['Pembayar Rutin', 'Perlu Pengingat', 'Berisiko'];
if (!in_array($filter_segmen, $allowed_filter_segmen, true)) {
    $filter_segmen = '';
}
$search_siswa = trim($_GET['search'] ?? '');
$req_page_rfm = (int)($_GET['page'] ?? 1);
$per_page_rfm = 10;

/* =====================================================
   PEMETAAN NAMA SEGMENTASI
===================================================== */

$segment_mapping = [
    'Champions'            => 'Pembayar Unggulan',
    'Loyal Students'       => 'Siswa Loyal',
    'Potential Loyalists'  => 'Berpotensi Loyal',
    'Promising'            => 'Berpotensi Berkembang',
    'Recent Customers'     => 'Siswa Baru Aktif',
    'At Risk'              => 'Berisiko',
    'Hibernating'           => 'Tidak Aktif',
    'Pembayar Rutin'       => 'Pembayar Rutin',
    'Perlu Pengingat'      => 'Perlu Pengingat',
    'Berisiko'             => 'Berisiko',
];

$segment_colors = [
    'Pembayar Unggulan'       => '#198754',
    'Siswa Loyal'             => '#20a779',
    'Berpotensi Loyal'        => '#0d9bb5',
    'Berpotensi Berkembang'   => '#e5a000',
    'Siswa Baru Aktif'        => '#6c9bd2',
    'Berisiko'                => '#e65b5b',
    'Tidak Aktif'             => '#8b9299',
    'Pembayar Rutin'          => '#198754',
    'Perlu Pengingat'         => '#e5a000',
];

/* =====================================================
   MENGAMBIL DATA RFM DAN TAGIHAN
===================================================== */

$whereRfm = " WHERE r.periode_analisis = :periode ";
$rfmQueryParams = [':periode' => $periode];

if ($filter_segmen !== '') {
    if ($filter_segmen === 'Pembayar Rutin') {
        $whereRfm .= " AND r.segmentasi IN ('Pembayar Rutin', 'Champions', 'Loyal Students') ";
    } elseif ($filter_segmen === 'Perlu Pengingat') {
        $whereRfm .= " AND r.segmentasi IN ('Perlu Pengingat', 'Potential Loyalists', 'Promising', 'Recent Customers') ";
    } elseif ($filter_segmen === 'Berisiko') {
        $whereRfm .= " AND r.segmentasi IN ('Berisiko', 'At Risk', 'Hibernating') ";
    }
}

if ($search_siswa !== '') {
    $whereRfm .= " AND (s.nama_lengkap LIKE :search_nama OR s.kode_siswa LIKE :search_kode) ";
    $kwRfm = '%' . $search_siswa . '%';
    $rfmQueryParams[':search_nama'] = $kwRfm;
    $rfmQueryParams[':search_kode'] = $kwRfm;
}

$sqlCountRfm = "
    SELECT COUNT(*)
    FROM analisis_rfm r
    INNER JOIN siswa s ON r.id_siswa = s.id_siswa
    {$whereRfm}
";
$stmtCountRfm = $pdo->prepare($sqlCountRfm);
$stmtCountRfm->execute($rfmQueryParams);
$total_filtered_rfm = (int)$stmtCountRfm->fetchColumn();

$sql = "
    SELECT
        r.*,
        s.kode_siswa,
        s.nama_lengkap AS nama_siswa,
        s.jenjang AS jenjang_siswa,
        s.no_hp AS no_hp_siswa,
        s.status_siswa,
        ot.nama_ayah,
        ot.nama_ibu,
        ot.no_hp_ayah,
        ot.no_hp_ibu,
        pd.id_pendaftaran AS id_pendaftaran_terakhir,
        pd.id_paket AS id_paket_terakhir,
        pd.status_pendaftaran AS status_pendaftaran_terakhir,
        paket.nama_paket,
        paket.jenjang AS jenjang_paket,
        paket.harga AS harga_paket,
        COALESCE(tagihan.jumlah_belum_lunas, 0) AS jumlah_belum_lunas,
        COALESCE(tagihan.total_belum_lunas, 0) AS total_belum_lunas,
        CASE WHEN lifetime_pay.id_siswa IS NOT NULL THEN 1 ELSE 0 END AS pernah_bayar_sebelumnya

    FROM analisis_rfm r

    INNER JOIN siswa s
        ON r.id_siswa = s.id_siswa

    LEFT JOIN orang_tua ot
        ON ot.id_siswa = s.id_siswa

    LEFT JOIN (
        SELECT
            pd.id_siswa,
            MAX(pd.id_pendaftaran) AS id_pendaftaran_terakhir
        FROM pendaftaran pd
        GROUP BY pd.id_siswa
    ) pendaftaran_terakhir
        ON pendaftaran_terakhir.id_siswa = s.id_siswa

    LEFT JOIN pendaftaran pd
        ON pd.id_pendaftaran = pendaftaran_terakhir.id_pendaftaran_terakhir

    LEFT JOIN paket_belajar paket
        ON paket.id_paket = pd.id_paket

    LEFT JOIN (
        SELECT
            t2.id_siswa,
            COUNT(t2.id_tagihan) AS jumlah_belum_lunas,
            SUM(t2.nominal) AS total_belum_lunas

        FROM tagihan t2

        WHERE t2.status_tagihan IN ('Belum Dibayar', 'Menunggu Verifikasi')

        GROUP BY t2.id_siswa
    ) tagihan
        ON tagihan.id_siswa = r.id_siswa

    LEFT JOIN (
        SELECT DISTINCT
            COALESCE(NULLIF(pb2.id_siswa, 0), pd2.id_siswa) AS id_siswa
        FROM pembayaran pb2
        LEFT JOIN pendaftaran pd2 ON pd2.id_pendaftaran = pb2.id_pendaftaran
        WHERE pb2.status_pembayaran = 'Berhasil'
          AND pb2.tanggal_bayar <= CURDATE()
    ) lifetime_pay
        ON lifetime_pay.id_siswa = r.id_siswa

    {$whereRfm}

    ORDER BY
        r.total_rfm_score DESC,
        r.monetary_amount DESC
    LIMIT :lim OFFSET :off
";

$stmtStatsRfm = $pdo->prepare("SELECT segmentasi, r_score, f_score, m_score, tanggal_analisis FROM analisis_rfm WHERE periode_analisis = :periode ORDER BY id_rfm DESC");
$stmtStatsRfm->execute([':periode' => $periode]);
$rfm_stats_all = $stmtStatsRfm->fetchAll(PDO::FETCH_ASSOC);

$total_siswa = count($rfm_stats_all);
$pg_rfm = paginate_params($total_filtered_rfm, $per_page_rfm, $req_page_rfm);

$stmt = $pdo->prepare($sql);
foreach ($rfmQueryParams as $kRfm => $vRfm) {
    $stmt->bindValue($kRfm, $vRfm);
}
$stmt->bindValue(':lim', $pg_rfm['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg_rfm['offset'], PDO::PARAM_INT);
$stmt->execute();

$rfm_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageStudentIds = array_map(fn($r) => (int)$r['id_siswa'], $rfm_data);
$actionsByStudent = rfm_get_student_actions_map($pdo, $pageStudentIds);
$evaluationsByStudent = rfm_get_student_evaluations_map($pdo, $pageStudentIds, $actionsByStudent);

$paketOpsiRfm = $pdo->query("
    SELECT id_paket, nama_paket, jenjang, harga
    FROM paket_belajar
    WHERE LOWER(status) = 'aktif'
    ORDER BY FIELD(jenjang, 'TK', 'SD', 'SMP', 'SMA', 'Semua'), nama_paket ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   STATISTIK DAN GRAFIK
===================================================== */

$sum_r = 0;
$sum_f = 0;
$sum_m = 0;

$segment_counts = [];

foreach ($rfm_stats_all as $row) {

    $nama_segment = $segment_mapping[$row['segmentasi']]
        ?? $row['segmentasi'];

    $segment_counts[$nama_segment] =
        ($segment_counts[$nama_segment] ?? 0) + 1;

    $sum_r += (int) $row['r_score'];
    $sum_f += (int) $row['f_score'];
    $sum_m += (int) $row['m_score'];
}

$avg_r = $total_siswa > 0
    ? round($sum_r / $total_siswa, 1) : 0;

$avg_f = $total_siswa > 0
    ? round($sum_f / $total_siswa, 1) : 0;

$avg_m = $total_siswa > 0
    ? round($sum_m / $total_siswa, 1) : 0;

$pembayar_unggulan =
    ($segment_counts['Pembayar Unggulan'] ?? 0) +
    ($segment_counts['Siswa Loyal'] ?? 0) +
    ($segment_counts['Pembayar Rutin'] ?? 0);

$perlu_perhatian =
    ($segment_counts['Berpotensi Loyal'] ?? 0) +
    ($segment_counts['Berpotensi Berkembang'] ?? 0) +
    ($segment_counts['Siswa Baru Aktif'] ?? 0) +
    ($segment_counts['Perlu Pengingat'] ?? 0);

$siswa_berisiko =
    ($segment_counts['Berisiko'] ?? 0) +
    ($segment_counts['Tidak Aktif'] ?? 0);

$tanggal_analisis = !empty($rfm_data)
    ? format_tanggal($rfm_data[0]['tanggal_analisis'])
    : '-';

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';

/* =====================================================
   DATA PERIODE ANALISIS
===================================================== */

$daftar_periode = [
    'Semua Waktu',
    '3 Bulan Terakhir',
    '6 Bulan Terakhir',
    '1 Tahun Terakhir',
    'Rentang Tanggal'
];
?>

<style>
.rfm-page {
    width: 100%;
    max-width: 100%;
    padding: 24px;
    margin: 0;
    box-sizing: border-box;
    color: #173d32;
}

.rfm-page * {
    box-sizing: border-box;
}

.rfm-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    width: 100%;
    margin-bottom: 24px;
    text-align: left;
}

.rfm-page-header h1 {
    margin: 0 0 6px;
    color: #173d32;
    font-size: 25px;
    font-weight: 750;
}

.rfm-page-header p {
    margin: 0;
    color: #718078;
    font-size: 13px;
}

.rfm-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
}

.rfm-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 10px 17px;
    border: 1px solid transparent;
    border-radius: 9px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.4;
    text-decoration: none !important;
    cursor: pointer;
    transition: .2s ease;
}

.rfm-btn-primary {
    background: #287f73;
    color: #ffffff !important;
    border-color: #287f73;
    box-shadow: 0 3px 8px rgba(40, 127, 115, .15);
}

.rfm-btn-primary:hover {
    background: #206d63;
    border-color: #206d63;
    color: #ffffff !important;
    transform: translateY(-1px);
}

.rfm-btn-secondary {
    background: #ffffff;
    color: #287f73 !important;
    border-color: #287f73;
}

.rfm-btn-secondary:hover {
    background: #287f73;
    color: #ffffff !important;
}

.rfm-btn-small {
    min-height: 36px;
    padding: 7px 13px;
    font-size: 12px;
}

.rfm-filter-card,
.rfm-stat-card,
.rfm-card {
    background: #ffffff;
    border: 1px solid #e8efec;
    border-radius: 13px;
    box-shadow: 0 2px 8px rgba(20, 60, 45, .045);
}

.rfm-filter-card {
    padding: 17px 19px;
    margin-bottom: 20px;
}

.rfm-stat-card {
    height: 100%;
    padding: 18px;
}

.rfm-stat-label {
    color: #718078;
    font-size: 12px;
    font-weight: 600;
}

.rfm-stat-value {
    margin: 7px 0;
    color: #173d32;
    font-size: 27px;
    font-weight: 750;
}

.rfm-stat-icon {
    display: flex;
    width: 43px;
    height: 43px;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: #e8fdff;
    color: #287f73;
    font-size: 19px;
}

.rfm-card {
    height: 100%;
    overflow: hidden;
}

.rfm-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding: 15px 18px;
    background: #ffffff;
    border-bottom: 1px solid #edf2ef;
}

.rfm-card-header h5 {
    margin: 0;
    color: #173d32;
    font-size: 15px;
    font-weight: 700;
}

.rfm-card-body {
    padding: 18px;
}

.rfm-filter-card label {
    display: block;
    margin-bottom: 7px;
    color: #34483f;
    font-size: 12px;
    font-weight: 650;
}

.rfm-filter-card .form-select {
    min-height: 42px;
    border: 1px solid #d8e8e2;
    border-radius: 8px;
    font-size: 13px;
}

.rfm-filter-card .form-select:focus {
    border-color: #287f73;
    box-shadow: 0 0 0 3px rgba(40, 127, 115, .1);
}

.rfm-table {
    width: 100%;
    min-width: 1180px;
    margin: 0;
}

.rfm-table thead th {
    padding: 14px 12px;
    background: #e8f8f5;
    color: #173d32;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    border-bottom: 1px solid #e1eeea;
}

.rfm-table tbody td {
    padding: 15px 12px;
    color: #34483f;
    font-size: 12px;
    vertical-align: middle;
    border-bottom: 1px solid #edf2ef;
}

.rfm-table tbody tr:last-child td {
    border-bottom: 0;
}

.rfm-table tbody tr:hover {
    background: #f8fcfa;
}

.rfm-table .student-name {
    color: #173d32;
    font-weight: 700;
}

.rfm-table .student-nis {
    margin-top: 4px;
    color: #829087;
    font-size: 10px;
}

.rfm-score {
    display: inline-flex;
    min-width: 39px;
    min-height: 35px;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 8px;
    background: #98ede1;
    color: #174d48;
    font-size: 15px;
    font-weight: 750;
}

.rfm-score-detail {
    margin-top: 5px;
    color: #829087;
    font-size: 10px;
    text-align: center;
}

.rfm-segment-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 11px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.rfm-empty {
    padding: 55px 20px !important;
    text-align: center;
}

.rfm-empty-icon {
    margin-bottom: 12px;
    color: #7b9d91;
    font-size: 40px;
}

.rfm-empty h6 {
    color: #173d32;
    font-weight: 700;
}

.rfm-empty p {
    color: #84938b;
    font-size: 12px;
}

.rfm-average-box {
    padding: 14px;
    margin-top: 15px;
    border-radius: 9px;
    background: #f3faf7;
}

.rfm-average-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 9px;
    font-size: 12px;
}

.rfm-average-row:last-child {
    margin-bottom: 0;
}

#modalPanduanRFM .modal-content,
#modalKonfirmasiPengingat .modal-content,
#modalPenawaranPerpanjangan .modal-content,
#modalTindakLanjutBerisiko .modal-content,
#modalRiwayatTindakan .modal-content {
    overflow: hidden;
    border: 0;
    border-radius: 14px;
}

#modalPanduanRFM .modal-header,
#modalKonfirmasiPengingat .modal-header,
#modalPenawaranPerpanjangan .modal-header,
#modalTindakLanjutBerisiko .modal-header,
#modalRiwayatTindakan .modal-header {
    background: #e8fdff;
    border-bottom: 1px solid #e3efeb;
}

#modalPanduanRFM .modal-title,
#modalKonfirmasiPengingat .modal-title,
#modalPenawaranPerpanjangan .modal-title,
#modalTindakLanjutBerisiko .modal-title,
#modalRiwayatTindakan .modal-title {
    color: #173d32;
    font-weight: 700;
}

.rfm-eval-stack {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 175px;
}

.rfm-eval-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.3;
    width: fit-content;
    max-width: 100%;
}

.rfm-timeline-item {
    border: 1px solid #e3efeb;
    border-radius: 11px;
    padding: 13px 15px;
    background: #fbfefd;
}

.rfm-timeline-item + .rfm-timeline-item {
    margin-top: 10px;
}

.rfm-filter-inline {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    padding: 12px 18px;
    border-bottom: 1px solid #edf2ef;
    background: #fbfefd;
}

#modalPanduanRFM .modal-body,
#modalKonfirmasiPengingat .modal-body {
    color: #34483f;
    font-size: 13px;
    line-height: 1.7;
}

#modalPanduanRFM .list-group-item {
    padding: 13px 15px;
    border-color: #e8efec;
}

#modalKonfirmasiPengingat .modal-footer {
    background: #fafcfb;
    border-top: 1px solid #edf2ef;
}

@media (max-width: 768px) {
    .rfm-page {
        padding: 15px;
    }

    .rfm-page-header {
        align-items: flex-start;
    }

    .rfm-page-header h1 {
        font-size: 21px;
    }

    .rfm-actions {
        width: 100%;
        justify-content: flex-start;
    }

    .rfm-actions .rfm-btn {
        flex: 1;
    }
}
</style>

<?php
$chart_labels = array_keys($segment_counts);
$chart_values = array_values($segment_counts);
?>


<div class="rfm-page">

    <!-- HEADER HALAMAN -->
    <div class="rfm-page-header">

        <div>
            <h1>
              
            </h1>

            <p>
    
            </p>
        </div>

        <div class="rfm-actions">

            <button type="button"
                    class="rfm-btn rfm-btn-secondary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalPanduanRFM">

                <i class="bi bi-info-circle"></i>
                Panduan RFM

            </button>

            <a href="<?= base_url('modules/rfm/cetak.php?periode=' . urlencode($periode)) ?>"
               target="_blank"
               class="rfm-btn rfm-btn-primary">

                <i class="bi bi-printer"></i>
                Cetak Laporan

            </a>

        </div>

    </div>

    <!-- FILTER PERIODE -->
    <div class="rfm-filter-card">
        <?php if ($periode_error !== null): ?>
            <div class="alert alert-danger py-2 px-3 mb-3 small">
                <i class="bi bi-exclamation-circle me-1"></i>
                <?= htmlspecialchars($periode_error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <?php $can_manage_rfm = has_permission('rfm', 'manage'); ?>
        <form method="GET"
              id="formFilterPeriodeRfm"
              action="<?= $can_manage_rfm ? base_url('modules/rfm/hitung.php') : base_url('modules/rfm/index.php') ?>"
              <?php if ($can_manage_rfm): ?>
              data-confirm="Jalankan perhitungan ulang Analisis RFM untuk periode yang dipilih? Hasil analisis sebelumnya pada periode ini akan diperbarui."
              data-confirm-title="Konfirmasi Hitung RFM"
              data-confirm-ok="Ya, Hitung RFM"
              data-confirm-icon="question"
              <?php endif; ?>>

            <div class="row align-items-end g-3">

                <div class="col-md-4">

                    <label for="periode">Periode Analisis</label>

                    <select name="periode"
                            id="periode"
                            class="form-select">

                        <?php foreach ($daftar_periode as $item_periode): ?>

                            <option value="<?= htmlspecialchars($item_periode) ?>"
                                <?= $periode_mode === $item_periode ? 'selected' : '' ?>>

                                <?= htmlspecialchars($item_periode === 'Rentang Tanggal' ? 'Rentang Tanggal Kustom' : $item_periode) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2 rfm-custom-date-wrap <?= $periode_mode === 'Rentang Tanggal' ? '' : 'd-none' ?>">
                    <label for="rfmTanggalAwal">Tanggal Awal</label>
                    <input type="date"
                           name="tanggal_awal"
                           id="rfmTanggalAwal"
                           class="form-control"
                           max="<?= htmlspecialchars($periode_today, ENT_QUOTES, 'UTF-8') ?>"
                           value="<?= htmlspecialchars($periode_start_date, ENT_QUOTES, 'UTF-8') ?>"
                           <?= $periode_mode === 'Rentang Tanggal' ? 'required' : 'disabled' ?>>
                </div>

                <div class="col-md-2 rfm-custom-date-wrap <?= $periode_mode === 'Rentang Tanggal' ? '' : 'd-none' ?>">
                    <label for="rfmTanggalAkhir">Tanggal Akhir</label>
                    <input type="date"
                           name="tanggal_akhir"
                           id="rfmTanggalAkhir"
                           class="form-control"
                           max="<?= htmlspecialchars($periode_today, ENT_QUOTES, 'UTF-8') ?>"
                           value="<?= htmlspecialchars($periode_end_date, ENT_QUOTES, 'UTF-8') ?>"
                           <?= $periode_mode === 'Rentang Tanggal' ? 'required' : 'disabled' ?>>
                </div>

                <div class="col-md-auto">

                    <button type="submit"
                            class="rfm-btn rfm-btn-primary">

                        <i class="bi bi-funnel"></i>
                        Terapkan Filter

                    </button>

                </div>

                <div class="col text-md-end">

                    <small class="text-muted d-block">
                        Rentang Data:
                        <strong><?= htmlspecialchars(format_tanggal($periode_start_date) . ' s/d ' . format_tanggal($periode_end_date)) ?></strong>
                    </small>
                    <small class="text-muted">
                        Tanggal Analisis:
                        <strong><?= htmlspecialchars($tanggal_analisis) ?></strong>
                    </small>

                </div>

            </div>

        </form>

    </div>

    <!-- KARTU STATISTIK -->
    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">
            <div class="rfm-stat-card">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="rfm-stat-label">
                            Total Siswa Dianalisis
                        </div>

                        <div class="rfm-stat-value">
                            <?= number_format($total_siswa) ?>
                        </div>

                        <small class="text-muted">
                            Data hasil analisis RFM
                        </small>
                    </div>

                    <div class="rfm-stat-icon">
                        <i class="bi bi-people"></i>
                    </div>

                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="rfm-stat-card">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="rfm-stat-label">
                            Pembayar Unggulan
                        </div>

                        <div class="rfm-stat-value">
                            <?= number_format($pembayar_unggulan) ?>
                        </div>

                        <small class="text-success">
                            Siswa dengan pembayaran baik
                        </small>
                    </div>

                    <div class="rfm-stat-icon">
                        <i class="bi bi-award"></i>
                    </div>

                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="rfm-stat-card">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="rfm-stat-label">
                            Perlu Perhatian
                        </div>

                        <div class="rfm-stat-value">
                            <?= number_format($perlu_perhatian) ?>
                        </div>

                        <small class="text-warning">
                            Perlu pemantauan pembayaran
                        </small>
                    </div>

                    <div class="rfm-stat-icon">
                        <i class="bi bi-bell"></i>
                    </div>

                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="rfm-stat-card">

                <div class="d-flex justify-content-between align-items-center">

                    <div>
                        <div class="rfm-stat-label">
                            Siswa Berisiko
                        </div>

                        <div class="rfm-stat-value">
                            <?= number_format($siswa_berisiko) ?>
                        </div>

                        <small class="text-danger">
                            Memerlukan perhatian khusus
                        </small>
                    </div>

                    <div class="rfm-stat-icon">
                        <i class="bi bi-exclamation-triangle"></i>
                    </div>

                </div>

            </div>
        </div>

    </div>

    <!-- GRAFIK SEGMENTASI -->
    <div class="row g-3 mb-4">

        <div class="col-lg-7">
            <div class="rfm-card">

                <div class="rfm-card-header">
                    <h5>
                        <i class="bi bi-pie-chart me-2"></i>
                        Distribusi Segmentasi Siswa
                    </h5>
                </div>

                <div class="rfm-card-body">

                    <?php if ($total_siswa > 0): ?>

                        <?php foreach ($segment_counts as $nama_segment => $jumlah_segment): ?>

                            <?php
                            $warna_segment = $segment_colors[$nama_segment] ?? '#8b9299';
                            $persentase = ($jumlah_segment / $total_siswa) * 100;
                            ?>

                            <div class="mb-3">

                                <div class="d-flex justify-content-between mb-2">

                                    <span class="fw-semibold small">
                                        <?= htmlspecialchars($nama_segment) ?>
                                    </span>

                                    <span class="small text-muted">
                                        <?= $jumlah_segment ?> siswa
                                        (<?= number_format($persentase, 1) ?>%)
                                    </span>

                                </div>

                                <div class="progress"
                                     style="height: 11px; border-radius: 20px; background: #edf3f1;">

                                    <div class="progress-bar"
                                         role="progressbar"
                                         style="width: <?= $persentase ?>%; background-color: <?= htmlspecialchars($warna_segment) ?>; border-radius: 20px;">
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="text-center text-muted py-5">
                            Belum terdapat data segmentasi siswa.
                        </div>

                    <?php endif; ?>

                </div>
            </div>
        </div>

        <!-- RATA-RATA RFM -->
        <div class="col-lg-5">
            <div class="rfm-card">

                <div class="rfm-card-header">
                    <h5>
                        <i class="bi bi-graph-up me-2"></i>
                        Rata-rata Skor RFM
                    </h5>
                </div>

                <div class="rfm-card-body">

                    <div class="rfm-average-box">

                        <div class="rfm-average-row">
                            <strong>Recency (R)</strong>
                            <strong><?= number_format($avg_r, 1) ?></strong>
                        </div>

                        <div class="progress mb-3" style="height: 9px;">
                            <div class="progress-bar bg-success"
                                 style="width: <?= ($avg_r / 3) * 100 ?>%">
                            </div>
                        </div>

                        <div class="rfm-average-row">
                            <strong>Frequency (F)</strong>
                            <strong><?= number_format($avg_f, 1) ?></strong>
                        </div>

                        <div class="progress mb-3" style="height: 9px;">
                            <div class="progress-bar bg-info"
                                 style="width: <?= ($avg_f / 3) * 100 ?>%">
                            </div>
                        </div>

                        <div class="rfm-average-row">
                            <strong>Monetary (M)</strong>
                            <strong><?= number_format($avg_m, 1) ?></strong>
                        </div>

                        <div class="progress" style="height: 9px;">
                            <div class="progress-bar bg-warning"
                                 style="width: <?= ($avg_m / 3) * 100 ?>%">
                            </div>
                        </div>

                    </div>

                    <small class="text-muted d-block mt-3">
                        Rata-rata skor setiap komponen RFM pada periode analisis terpilih.
                    </small>

                </div>
            </div>
        </div>

    </div>

    <!-- TABEL HASIL ANALISIS -->
    <div class="rfm-card">

        <div class="rfm-card-header">

            <div>
                <h5>
                    <i class="bi bi-table me-2"></i>
                    Hasil Analisis RFM Siswa
                </h5>

                <small class="text-muted">
                    Daftar hasil perhitungan dan segmentasi pembayaran siswa.
                </small>
            </div>

            <span class="badge text-bg-light">
                <?= number_format($total_filtered_rfm) ?> Siswa
            </span>

        </div>

        <form method="GET" action="<?= base_url('modules/rfm/index.php') ?>" class="rfm-filter-inline">
            <input type="hidden" name="periode" value="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>">
            <div style="flex:1 1 220px; min-width:180px;">
                <input type="text"
                       name="search"
                       class="form-control form-control-sm"
                       placeholder="Cari nama atau kode siswa..."
                       value="<?= htmlspecialchars($search_siswa, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div style="flex:0 1 200px; min-width:160px;">
                <select name="segmen" class="form-select form-select-sm">
                    <option value="">Semua Segmentasi</option>
                    <option value="Pembayar Rutin" <?= $filter_segmen === 'Pembayar Rutin' ? 'selected' : '' ?>>Pembayar Rutin</option>
                    <option value="Perlu Pengingat" <?= $filter_segmen === 'Perlu Pengingat' ? 'selected' : '' ?>>Perlu Pengingat</option>
                    <option value="Berisiko" <?= $filter_segmen === 'Berisiko' ? 'selected' : '' ?>>Berisiko</option>
                </select>
            </div>
            <button type="submit" class="rfm-btn rfm-btn-primary rfm-btn-small">
                <i class="bi bi-search"></i> Saring
            </button>
            <?php if ($filter_segmen !== '' || $search_siswa !== ''): ?>
                <a href="<?= base_url('modules/rfm/index.php?periode=' . urlencode($periode)) ?>" class="rfm-btn rfm-btn-secondary rfm-btn-small">
                    Reset
                </a>
            <?php endif; ?>
        </form>

        <div class="rfm-card-body">

            <div class="table-responsive">

                <table class="table rfm-table align-middle">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama Siswa</th>
                            <th>Paket Belajar</th>
                            <th>Recency</th>
                            <th>Frequency</th>
                            <th>Monetary</th>
                            <th>Total Skor</th>
                            <th>Segmentasi</th>
                            <th>Status &amp; Evaluasi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($rfm_data)): ?>

                        <tr>
                            <td colspan="10" class="rfm-empty">

                                <div class="rfm-empty-icon">
                                    <i class="bi bi-inbox"></i>
                                </div>

                                <h6>Belum Ada Data Analisis RFM</h6>

                                <p>
                                    Silakan lakukan perhitungan RFM terlebih dahulu atau ubah filter pencarian.
                                </p>

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php
                        $no = $pg_rfm['start_item'];
                        $rfmClientPayload = [];
                        ?>

                        <?php foreach ($rfm_data as $row): ?>

                            <?php
                            $sid = (int)$row['id_siswa'];
                            $nama_segment = $segment_mapping[$row['segmentasi']]
                                ?? $row['segmentasi'];

                            $warna_segment = $segment_colors[$nama_segment]
                                ?? '#8b9299';

                            $jumlah_belum_lunas = (int) $row['jumlah_belum_lunas'];
                            $total_belum_lunas = (float) $row['total_belum_lunas'];

                            $actionsList = $actionsByStudent[$sid] ?? [];
                            $eval = $evaluationsByStudent[$sid] ?? [];
                            $latestAction = $eval['latest_action'] ?? null;
                            $totalActions = (int)($eval['total_actions'] ?? 0);

                            $isSegRutin = in_array($nama_segment, ['Pembayar Rutin', 'Pembayar Unggulan', 'Siswa Loyal'], true);
                            $isSegPengingat = in_array($nama_segment, ['Perlu Pengingat', 'Berpotensi Loyal', 'Berpotensi Berkembang', 'Siswa Baru Aktif'], true);
                            $isSegBerisiko = in_array($nama_segment, ['Berisiko', 'Tidak Aktif'], true);

                            $rfmClientPayload[$sid] = [
                                'id_siswa'          => $sid,
                                'kode_siswa'        => $row['kode_siswa'] ?: ('S' . str_pad((string)$sid, 3, '0', STR_PAD_LEFT)),
                                'nama_siswa'        => $row['nama_siswa'],
                                'jenjang_siswa'     => $row['jenjang_siswa'] ?? '-',
                                'no_hp_siswa'       => $row['no_hp_siswa'] ?? '-',
                                'nama_ayah'         => $row['nama_ayah'] ?? '-',
                                'no_hp_ayah'        => $row['no_hp_ayah'] ?? '-',
                                'nama_ibu'          => $row['nama_ibu'] ?? '-',
                                'no_hp_ibu'         => $row['no_hp_ibu'] ?? '-',
                                'id_paket_terakhir' => $row['id_paket_terakhir'] ? (int)$row['id_paket_terakhir'] : null,
                                'nama_paket'        => $row['nama_paket'] ?? '-',
                                'jenjang_paket'     => $row['jenjang_paket'] ?? '-',
                                'harga_paket'       => $row['harga_paket'] !== null ? format_rupiah($row['harga_paket']) : '-',
                                'segmentasi'        => $nama_segment,
                                'jumlah_tagihan'    => $jumlah_belum_lunas,
                                'total_tagihan'     => format_rupiah($total_belum_lunas),
                                'evaluation'        => [
                                    'total_actions'          => $totalActions,
                                    'has_paid_after_action'  => !empty($eval['has_paid_after_action']),
                                    'bayar_kembali_count'    => (int)($eval['bayar_kembali_count'] ?? 0),
                                    'bayar_kembali_total'    => format_rupiah($eval['bayar_kembali_total'] ?? 0),
                                    'bayar_kembali_tanggal'  => !empty($eval['bayar_kembali_terakhir']['tanggal_bayar']) ? format_tanggal($eval['bayar_kembali_terakhir']['tanggal_bayar']) : null,
                                    'status_kelanjutan'      => $eval['status_kelanjutan'] ?? '-',
                                    'badge_kelanjutan'       => $eval['badge_kelanjutan'] ?? 'secondary',
                                    'detail_kelanjutan'      => $eval['detail_kelanjutan'] ?? '-',
                                ],
                                'actions' => array_map(function ($a) {
                                    return [
                                        'id_tindak_lanjut'   => (int)$a['id_tindak_lanjut'],
                                        'kategori_tindakan'  => $a['kategori_tindakan'],
                                        'segmen'             => $a['segmen_saat_tindakan'],
                                        'periode_analisis'   => $a['periode_analisis'],
                                        'tanggal_tindakan'   => format_tanggal($a['tanggal_tindakan']),
                                        'jenis_tindakan'     => $a['jenis_tindakan'],
                                        'status_tindakan'    => $a['status_tindakan'],
                                        'hasil_komunikasi'   => $a['hasil_komunikasi'] ?? '-',
                                        'catatan'            => $a['catatan'] ?? '',
                                        'nama_admin'         => $a['nama_admin'] ?? 'Admin',
                                        'nama_paket_terkait' => $a['nama_paket_terkait'] ?? '',
                                        'jumlah_tagihan'     => (int)$a['jumlah_tagihan_saat_itu'],
                                        'total_nominal'      => (float)$a['total_nominal_saat_itu'] > 0 ? format_rupiah($a['total_nominal_saat_itu']) : '',
                                    ];
                                }, $actionsList),
                            ];
                            ?>

                            <tr>

                                <td><?= $no++ ?></td>

                                <td>
                                    <div class="student-name">
                                        <?= htmlspecialchars($row['nama_siswa']) ?>
                                    </div>

                                    <div class="student-nis">
                                        ID: <?= htmlspecialchars($row['kode_siswa'] ?: ('S' . str_pad((string)$sid, 3, '0', STR_PAD_LEFT)), ENT_QUOTES, 'UTF-8') ?>
                                        <?php if (!empty($row['jenjang_siswa'])): ?>
                                            &bull; <?= htmlspecialchars($row['jenjang_siswa'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars($row['nama_paket'] ?? '-') ?></div>
                                    <?php if (!empty($row['harga_paket'])): ?>
                                        <small class="text-muted"><?= format_rupiah($row['harga_paket']) ?>/bln</small>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <span class="rfm-score">
                                        <?= (int) $row['r_score'] ?>
                                    </span>

                                    <div class="rfm-score-detail">
                                        <?php if ($row['recency_days'] === null): ?>
                                            <?php if (!empty($row['pernah_bayar_sebelumnya']) && $periode_mode !== 'Semua Waktu'): ?>
                                                <span class="text-warning">
                                                    Belum bayar di periode ini
                                                </span>
                                            <?php else: ?>
                                                <span class="text-danger">
                                                    Belum pernah membayar
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?= (int) $row['recency_days'] ?> hari
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td class="text-center">
                                    <span class="rfm-score">
                                        <?= (int) $row['f_score'] ?>
                                    </span>

                                    <div class="rfm-score-detail">
                                        <?= (int) $row['frequency_count'] ?> transaksi
                                    </div>
                                </td>

                                <td class="text-center">
                                    <span class="rfm-score">
                                        <?= (int) $row['m_score'] ?>
                                    </span>

                                    <div class="rfm-score-detail">
                                        <?= format_rupiah($row['monetary_amount']) ?>
                                    </div>
                                </td>

                                <td class="text-center">
                                    <span class="rfm-score">
                                        <?= (int) $row['total_rfm_score'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="rfm-segment-badge"
                                          style="background: <?= htmlspecialchars($warna_segment) ?>20; color: <?= htmlspecialchars($warna_segment) ?>;">

                                        <?= htmlspecialchars($nama_segment) ?>

                                    </span>
                                </td>

                                <td>
                                    <div class="rfm-eval-stack">
                                        <?php if ($latestAction): ?>
                                            <?php
                                            $stAct = $latestAction['status_tindakan'];
                                            $stBg = '#e8f8f5'; $stColor = '#1d7165';
                                            if ($stAct === 'Belum Selesai' || $stAct === 'Menunda') {
                                                $stBg = '#fff3cd'; $stColor = '#946c00';
                                            } elseif ($stAct === 'Tidak Melanjutkan') {
                                                $stBg = '#fde8ea'; $stColor = '#b02a37';
                                            } elseif ($stAct === 'Selesai' || $stAct === 'Melanjutkan') {
                                                $stBg = '#e3f8ed'; $stColor = '#157347';
                                            }
                                            ?>
                                            <span class="rfm-eval-pill" style="background:<?= $stBg ?>;color:<?= $stColor ?>;">
                                                <i class="bi bi-check2-circle"></i>
                                                <?= htmlspecialchars($stAct, ENT_QUOTES, 'UTF-8') ?> (<?= $totalActions ?>)
                                            </span>
                                            <?php if (!empty($eval['has_paid_after_action'])): ?>
                                                <span class="rfm-eval-pill" style="background:#e3f8ed;color:#157347;">
                                                    <i class="bi bi-cash-coin"></i>
                                                    Bayar Kembali (<?= (int)$eval['bayar_kembali_count'] ?>x)
                                                </span>
                                            <?php else: ?>
                                                <span class="rfm-eval-pill" style="background:#f1f5f4;color:#60736f;">
                                                    <i class="bi bi-clock-history"></i>
                                                    Belum Bayar Pasca Tindakan
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="rfm-eval-pill" style="background:#f4f6f5;color:#718078;">
                                                <i class="bi bi-dash-circle"></i>
                                                Belum Ada Tindakan
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                        $kelStatus = $eval['status_kelanjutan'] ?? 'Belum Konfirmasi';
                                        $kelBadge = $eval['badge_kelanjutan'] ?? 'secondary';
                                        $kelBgMap = [
                                            'success' => ['#e3f8ed', '#157347'],
                                            'info'    => ['#e8f8fb', '#1d6e7c'],
                                            'warning' => ['#fff3cd', '#946c00'],
                                            'danger'  => ['#fde8ea', '#b02a37'],
                                        ];
                                        [$kBg, $kCol] = $kelBgMap[$kelBadge] ?? ['#f1f5f4', '#60736f'];
                                        ?>
                                        <span class="rfm-eval-pill" style="background:<?= $kBg ?>;color:<?= $kCol ?>;">
                                            <i class="bi bi-mortarboard"></i>
                                            <?= htmlspecialchars($kelStatus, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                </td>

                                <td>
                                    <div class="d-flex flex-column align-items-stretch gap-2">

                                        <a href="<?= base_url(
                                            'modules/pembayaran/index.php?tab=riwayat&search='
                                            . urlencode($row['nama_siswa'])
                                            . '&from=rfm&period='
                                            . urlencode($periode)
                                        ) ?>"
                                           class="rfm-btn rfm-btn-secondary rfm-btn-small">

                                            <i class="bi bi-receipt"></i>
                                            Detail Pembayaran

                                        </a>

                                        <?php if ($can_manage_rfm): ?>
                                            <?php if ($isSegRutin): ?>
                                                <button type="button"
                                                        class="rfm-btn rfm-btn-primary rfm-btn-small btn-rfm-penawaran"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalPenawaranPerpanjangan"
                                                        data-id-siswa="<?= $sid ?>">
                                                    <i class="bi bi-gift"></i>
                                                    <?= !empty($eval['sudah_ditawarkan']) ? 'Catat Penawaran Lagi' : 'Tawarkan Perpanjangan' ?>
                                                </button>
                                            <?php elseif ($isSegPengingat): ?>
                                                <?php if ($jumlah_belum_lunas > 0): ?>
                                                    <button type="button"
                                                            class="rfm-btn rfm-btn-primary rfm-btn-small"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#modalKonfirmasiPengingat"
                                                            data-id-siswa="<?= $sid ?>"
                                                            data-nama-siswa="<?= htmlspecialchars($row['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-jumlah-tagihan="<?= $jumlah_belum_lunas ?>"
                                                            data-total-tagihan="<?= htmlspecialchars(format_rupiah($total_belum_lunas), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-periode="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>">

                                                        <i class="bi bi-bell"></i>
                                                        Kirim Pengingat

                                                    </button>
                                                    <small class="text-warning text-center">
                                                        <?= $jumlah_belum_lunas ?> tagihan ·
                                                        <?= format_rupiah($total_belum_lunas) ?>
                                                    </small>
                                                <?php else: ?>
                                                    <small class="text-muted text-center">
                                                        Tidak ada tagihan belum lunas
                                                    </small>
                                                <?php endif; ?>
                                            <?php elseif ($isSegBerisiko): ?>
                                                <button type="button"
                                                        class="rfm-btn rfm-btn-primary rfm-btn-small btn-rfm-berisiko"
                                                        style="background:#d97706;border-color:#d97706;"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalTindakLanjutBerisiko"
                                                        data-id-siswa="<?= $sid ?>">
                                                    <i class="bi bi-telephone-outbound"></i>
                                                    Catat Tindak Lanjut
                                                </button>
                                                <?php if ($jumlah_belum_lunas > 0): ?>
                                                    <small class="text-danger text-center">
                                                        <?= $jumlah_belum_lunas ?> tagihan · <?= format_rupiah($total_belum_lunas) ?>
                                                    </small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <button type="button"
                                                class="rfm-btn rfm-btn-secondary rfm-btn-small btn-rfm-riwayat"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalRiwayatTindakan"
                                                data-id-siswa="<?= $sid ?>">
                                            <i class="bi bi-clock-history"></i>
                                            Riwayat (<?= $totalActions ?>)
                                        </button>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <?php if ($pg_rfm['total_rows'] > 0): ?>
                <div class="p-3 border-top bg-white">
                    <?= render_pagination($pg_rfm['total_rows'], $pg_rfm['per_page'], $pg_rfm['current'], array_filter(['periode' => $periode, 'segmen' => $filter_segmen, 'search' => $search_siswa], fn($v) => $v !== '')); ?>
                </div>
            <?php endif; ?>

        </div>
    </div>

</div>


<!-- =========================================
     MODAL PANDUAN RFM
========================================= -->

<div class="modal fade"
     id="modalPanduanRFM"
     tabindex="-1"
     aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    <i class="bi bi-info-circle me-2"></i>
                    Panduan Analisis RFM
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                </button>

            </div>

            <div class="modal-body">

                <p>
                    Analisis RFM digunakan untuk mengetahui pola pembayaran
                    siswa berdasarkan tiga komponen.
                </p>

                <div class="list-group">

                    <div class="list-group-item">
                        <strong>Recency (R)</strong>
                        <p class="mb-0">
                            Mengukur jarak waktu sejak pembayaran terakhir siswa.
                        </p>
                    </div>

                    <div class="list-group-item">
                        <strong>Frequency (F)</strong>
                        <p class="mb-0">
                            Mengukur jumlah transaksi pembayaran siswa.
                        </p>
                    </div>

                    <div class="list-group-item">
                        <strong>Monetary (M)</strong>
                        <p class="mb-0">
                            Mengukur total nominal pembayaran siswa.
                        </p>
                    </div>

                    <div class="list-group-item">
                        <strong>Segmentasi Siswa</strong>
                        <p class="mb-0">
                            Hasil pengelompokan siswa berdasarkan skor RFM
                            untuk membantu Admin memahami pola pembayaran.
                        </p>
                    </div>

                </div>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="rfm-btn rfm-btn-primary"
                        data-bs-dismiss="modal">

                    Tutup

                </button>

            </div>

        </div>

    </div>

</div>


<!-- =========================================
     MODAL KONFIRMASI PENGINGAT PEMBAYARAN
========================================= -->

<div class="modal fade"
     id="modalKonfirmasiPengingat"
     tabindex="-1"
     aria-labelledby="judulModalPengingat"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content"
             style="border: none; border-radius: 16px; overflow: hidden;">

            <!-- HEADER MODAL -->

            <div class="modal-header"
                 style="background: #e8fdff; border-bottom: 1px solid #dcefeb;">

                <h5 class="modal-title fw-bold"
                    id="judulModalPengingat"
                    style="color: #173d32;">

                    <i class="bi bi-bell me-2"
                       style="color: #287f73;"></i>

                    Konfirmasi Pengingat Pembayaran

                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Tutup">
                </button>

            </div>

            <!-- BODY MODAL -->

            <div class="modal-body p-4">

                <div class="text-center mb-3">

                    <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                         style="width: 65px; height: 65px; background: #e8fdff; border-radius: 50%;">

                        <i class="bi bi-bell-fill"
                           style="font-size: 27px; color: #287f73;">
                        </i>

                    </div>

                    <h5 class="fw-bold mb-2"
                        style="color: #173d32;">

                        Kirim Pengingat Tagihan?

                    </h5>

                    <p class="text-muted mb-0"
                       style="font-size: 13px;">

                        Apakah kamu yakin ingin mengirim pengingat pembayaran kepada:

                    </p>

                    <h6 class="fw-bold mt-2 mb-0"
                        id="namaSiswaPengingat"
                        style="color: #287f73;">

                        Nama Siswa

                    </h6>

                </div>

                <!-- INFORMASI TAGIHAN -->

                <div class="p-3"
                     style="background: #f3faf7; border: 1px solid #e2efea; border-radius: 10px;">

                    <div class="d-flex justify-content-between mb-2">

                        <span class="text-muted small">
                            Jumlah Tagihan
                        </span>

                        <strong id="jumlahTagihanPengingat">
                            0 tagihan
                        </strong>

                    </div>

                    <div class="d-flex justify-content-between">

                        <span class="text-muted small">
                            Total Tagihan
                        </span>

                        <strong id="totalTagihanPengingat"
                                style="color: #287f73;">

                            Rp0

                        </strong>

                    </div>

                </div>

                <div class="mt-3 text-muted"
                     style="font-size: 11px;">

                    <i class="bi bi-info-circle me-1"></i>

                    Pengingat akan disimpan dan dikirim sebagai notifikasi internal
                    pada akun Siswa/Orang Tua di sistem Smart Education
                    dan otomatis tercatat ke riwayat tindakan Admin.

                </div>

            </div>

            <!-- FOOTER MODAL -->

            <div class="modal-footer"
                 style="background: #fafcfb; border-top: 1px solid #edf2ef;">

                <button type="button"
                        class="btn btn-light border"
                        data-bs-dismiss="modal">

                    Batal

                </button>

                <form action="<?= base_url('modules/rfm/kirimpengingat.php') ?>"
                      method="POST"
                      id="formKonfirmasiPengingat">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_rfm'], ENT_QUOTES, 'UTF-8') ?>">

                    <input type="hidden"
                           name="id_siswa"
                           id="idSiswaPengingat">

                    <input type="hidden"
                           name="periode"
                           id="periodePengingat">

                    <button type="submit"
                            class="rfm-btn rfm-btn-primary">

                        <i class="bi bi-bell me-1"></i>

                        Ya, Kirim Pengingat

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>


<!-- =========================================
     MODAL PENAWARAN PERPANJANGAN (PEMBAYAR RUTIN)
========================================= -->

<div class="modal fade" id="modalPenawaranPerpanjangan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form action="<?= base_url('modules/rfm/simpan_tindakan.php') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_rfm'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="aksi" value="simpan_penawaran">
                <input type="hidden" name="id_siswa" id="penawaranIdSiswa" value="">
                <input type="hidden" name="periode" value="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="filter_segmen" value="<?= htmlspecialchars($filter_segmen, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="search_siswa" value="<?= htmlspecialchars($search_siswa, ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-gift me-2 text-success"></i>
                        Penawaran Perpanjangan Paket (Pembayar Rutin)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="p-3 rounded mb-3" style="background:#f3faf7;border:1px solid #d9ebe5;">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted">Siswa</div>
                                <strong id="penawaranNamaSiswa" class="fs-6">-</strong>
                                <div class="small text-muted" id="penawaranKontakSiswa">-</div>
                            </div>
                            <div class="text-md-end">
                                <div class="small text-muted">Paket Belajar Saat Ini</div>
                                <strong id="penawaranPaketSaatIni" style="color:#287f73;">-</strong>
                            </div>
                        </div>
                    </div>

                    <div id="penawaranRiwayatSingkatWrap" class="mb-3 d-none">
                        <label class="form-label small fw-bold text-muted mb-1">Riwayat Penawaran Sebelumnya</label>
                        <div id="penawaranRiwayatSingkatList" class="p-2 rounded border bg-light small" style="max-height:140px;overflow-y:auto;"></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="penawaranTanggal">Tanggal Penawaran *</label>
                            <input type="date" name="tanggal_tindakan" id="penawaranTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="penawaranJenis">Jenis Penawaran *</label>
                            <select name="jenis_tindakan" id="penawaranJenis" class="form-select" required>
                                <option value="Perpanjangan Paket Saat Ini">Perpanjangan Paket Saat Ini</option>
                                <option value="Upgrade Paket Belajar">Upgrade Paket Belajar</option>
                                <option value="Penawaran Paket Tambahan">Penawaran Paket Tambahan</option>
                                <option value="Penawaran Program Privat">Penawaran Program Privat</option>
                                <option value="Apresiasi & Diskon Loyalitas">Apresiasi &amp; Diskon Loyalitas</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="penawaranStatus">Status Penawaran *</label>
                            <select name="status_tindakan" id="penawaranStatus" class="form-select" required>
                                <option value="Ditawarkan">Ditawarkan</option>
                                <option value="Berminat">Berminat</option>
                                <option value="Melanjutkan">Disetujui / Melanjutkan</option>
                                <option value="Menunda">Menunda</option>
                                <option value="Tidak Melanjutkan">Tidak Melanjutkan</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="penawaranPaketId">Paket Belajar yang Ditawarkan</label>
                            <select name="id_paket_terkait" id="penawaranPaketId" class="form-select">
                                <option value="">-- Gunakan Paket Siswa Saat Ini / Umum --</option>
                                <?php foreach ($paketOpsiRfm as $pkR): ?>
                                    <option value="<?= (int)$pkR['id_paket'] ?>">
                                        <?= htmlspecialchars($pkR['nama_paket'] . ' - Jenjang ' . $pkR['jenjang'] . ' (' . format_rupiah($pkR['harga']) . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="penawaranHasil">Hasil Komunikasi *</label>
                            <textarea name="hasil_komunikasi" id="penawaranHasil" class="form-control" rows="3" placeholder="Catat respon orang tua/siswa terkait penawaran perpanjangan paket..." required></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="penawaranCatatan">Catatan Tambahan (Opsional)</label>
                            <input type="text" name="catatan" id="penawaranCatatan" class="form-control" placeholder="Contoh: Jadwalkan follow up awal bulan depan">
                        </div>
                    </div>
                </div>

                <div class="modal-footer" style="background:#fafcfb;border-top:1px solid #edf2ef;">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="rfm-btn rfm-btn-primary">
                        <i class="bi bi-save"></i> Simpan Penawaran
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>


<!-- =========================================
     MODAL TINDAK LANJUT SISWA BERISIKO
========================================= -->

<div class="modal fade" id="modalTindakLanjutBerisiko" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form action="<?= base_url('modules/rfm/simpan_tindakan.php') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_rfm'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="aksi" value="simpan_berisiko">
                <input type="hidden" name="id_siswa" id="berisikoIdSiswa" value="">
                <input type="hidden" name="periode" value="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="filter_segmen" value="<?= htmlspecialchars($filter_segmen, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="search_siswa" value="<?= htmlspecialchars($search_siswa, ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle me-2 text-warning"></i>
                        Tindak Lanjut Siswa Berisiko
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="p-3 rounded mb-3" style="background:#fff9ee;border:1px solid #f5deb3;">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted">Siswa &amp; Kontak Orang Tua</div>
                                <strong id="berisikoNamaSiswa" class="fs-6">-</strong>
                                <div class="small text-muted" id="berisikoKontakOrtu">-</div>
                            </div>
                            <div class="text-md-end">
                                <div class="small text-muted">Paket &amp; Tagihan</div>
                                <strong id="berisikoInfoPaket">-</strong>
                                <div class="small text-danger" id="berisikoInfoTagihan">-</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="berisikoTanggal">Tanggal Tindakan *</label>
                            <input type="date" name="tanggal_tindakan" id="berisikoTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="berisikoStatus">Status Tindak Lanjut *</label>
                            <select name="status_tindakan" id="berisikoStatus" class="form-select" required>
                                <option value="Belum Selesai">Belum Selesai</option>
                                <option value="Selesai">Selesai</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small">Tindakan yang Dilakukan *</label>
                            <div class="row g-2">
                                <?php foreach ([
                                    'Menghubungi Orang Tua',
                                    'Menanyakan Kendala Pembayaran',
                                    'Mengonfirmasi Kelanjutan Belajar',
                                    'Menawarkan Pilihan Paket'
                                ] as $idxAct => $actLabel): ?>
                                    <div class="col-md-6">
                                        <label class="d-flex align-items-center gap-2 p-2 border rounded bg-light small" style="cursor:pointer;">
                                            <input type="checkbox" class="form-check-input mt-0 berisiko-act-check" name="tindakan_dilakukan[]" value="<?= htmlspecialchars($actLabel, ENT_QUOTES, 'UTF-8') ?>" <?= $idxAct === 0 ? 'checked' : '' ?>>
                                            <span><?= htmlspecialchars($actLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="berisikoPaketId">Pilihan Paket Alternatif yang Ditawarkan (Opsional)</label>
                            <select name="id_paket_terkait" id="berisikoPaketId" class="form-select">
                                <option value="">-- Tidak menawarkan perubahan paket --</option>
                                <?php foreach ($paketOpsiRfm as $pkR): ?>
                                    <option value="<?= (int)$pkR['id_paket'] ?>">
                                        <?= htmlspecialchars($pkR['nama_paket'] . ' - Jenjang ' . $pkR['jenjang'] . ' (' . format_rupiah($pkR['harga']) . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="berisikoHasil">Hasil Tindak Lanjut *</label>
                            <textarea name="hasil_komunikasi" id="berisikoHasil" class="form-control" rows="3" placeholder="Jelaskan kendala pembayaran, hasil konfirmasi kelanjutan belajar, dan respon orang tua..." required></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="berisikoCatatan">Catatan Admin (Opsional)</label>
                            <input type="text" name="catatan" id="berisikoCatatan" class="form-control" placeholder="Catatan rencana lanjutan jika masih Belum Selesai">
                        </div>
                    </div>
                </div>

                <div class="modal-footer" style="background:#fafcfb;border-top:1px solid #edf2ef;">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="rfm-btn rfm-btn-primary">
                        <i class="bi bi-save"></i> Simpan Tindak Lanjut
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>


<!-- =========================================
     MODAL RIWAYAT TINDAKAN & EVALUASI SISWA
========================================= -->

<div class="modal fade" id="modalRiwayatTindakan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-clock-history me-2 text-success"></i>
                    Riwayat Tindakan &amp; Evaluasi RFM Siswa
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body p-4">
                <div class="p-3 rounded mb-3" style="background:#f3faf7;border:1px solid #d9ebe5;">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <strong id="riwayatNamaSiswa" class="fs-6">-</strong>
                            <div class="small text-muted" id="riwayatMetaSiswa">-</div>
                        </div>
                        <span class="badge text-bg-light border" id="riwayatSegmenBadge">-</span>
                    </div>
                    <div class="row g-2 pt-2 border-top small">
                        <div class="col-md-6">
                            <span class="text-muted d-block">Evaluasi Pembayaran Pasca Tindakan:</span>
                            <strong id="riwayatEvalBayar">-</strong>
                        </div>
                        <div class="col-md-6">
                            <span class="text-muted d-block">Status Kelanjutan Paket Belajar:</span>
                            <strong id="riwayatEvalPaket">-</strong>
                        </div>
                    </div>
                </div>

                <div id="riwayatTindakanContainer"></div>
            </div>

            <div class="modal-footer" style="background:#fafcfb;border-top:1px solid #edf2ef;">
                <button type="button" class="rfm-btn rfm-btn-primary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>


<!-- =========================================
     JAVASCRIPT MODAL TINDAKAN & RIWAYAT RFM
========================================= -->

<script>
window.RFM_STUDENT_DATA = <?= json_encode($rfmClientPayload ?? [], JSON_UNESCAPED_UNICODE) ?>;
window.RFM_CSRF_TOKEN = <?= json_encode($_SESSION['csrf_rfm']) ?>;
window.RFM_CURRENT_PERIODE = <?= json_encode($periode) ?>;
window.RFM_FILTER_SEGMEN = <?= json_encode($filter_segmen) ?>;
window.RFM_SEARCH_SISWA = <?= json_encode($search_siswa) ?>;
window.RFM_ACTION_URL = <?= json_encode(base_url('modules/rfm/simpan_tindakan.php')) ?>;
window.RFM_CAN_MANAGE = <?= json_encode((bool)$can_manage_rfm) ?>;

document.addEventListener('DOMContentLoaded', function () {
    const selPeriodeRfm = document.getElementById('periode');
    const customDateWraps = document.querySelectorAll('.rfm-custom-date-wrap');
    const inputTglAwal = document.getElementById('rfmTanggalAwal');
    const inputTglAkhir = document.getElementById('rfmTanggalAkhir');
    const formFilterPeriode = document.getElementById('formFilterPeriodeRfm');

    function syncCustomDateInputs() {
        if (!selPeriodeRfm) return;
        const isCustom = selPeriodeRfm.value === 'Rentang Tanggal';
        customDateWraps.forEach(function (el) {
            el.classList.toggle('d-none', !isCustom);
        });
        [inputTglAwal, inputTglAkhir].forEach(function (inp) {
            if (!inp) return;
            inp.disabled = !isCustom;
            inp.required = isCustom;
        });
    }

    if (selPeriodeRfm) {
        selPeriodeRfm.addEventListener('change', syncCustomDateInputs);
        syncCustomDateInputs();
    }

    if (formFilterPeriode) {
        formFilterPeriode.addEventListener('submit', function (e) {
            if (selPeriodeRfm && selPeriodeRfm.value === 'Rentang Tanggal' && inputTglAwal && inputTglAkhir) {
                if (!inputTglAwal.value || !inputTglAkhir.value) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    alert('Tanggal awal dan tanggal akhir periode analisis wajib diisi.');
                    return;
                }
                if (inputTglAwal.value > inputTglAkhir.value) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    alert('Tanggal awal tidak boleh lebih besar dari tanggal akhir.');
                }
            }
        }, true);
    }

    function escapeHtmlRfm(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    const modalPengingat = document.getElementById('modalKonfirmasiPengingat');
    if (modalPengingat) {
        modalPengingat.addEventListener('show.bs.modal', function (event) {
            const tombol = event.relatedTarget;
            if (!tombol) return;

            document.getElementById('idSiswaPengingat').value = tombol.getAttribute('data-id-siswa') || '';
            document.getElementById('periodePengingat').value = tombol.getAttribute('data-periode') || '';
            document.getElementById('namaSiswaPengingat').textContent = tombol.getAttribute('data-nama-siswa') || '-';
            document.getElementById('jumlahTagihanPengingat').textContent = (tombol.getAttribute('data-jumlah-tagihan') || '0') + ' tagihan';
            document.getElementById('totalTagihanPengingat').textContent = tombol.getAttribute('data-total-tagihan') || 'Rp 0';
        });
    }

    const modalPenawaran = document.getElementById('modalPenawaranPerpanjangan');
    if (modalPenawaran) {
        modalPenawaran.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            const sid = btn.getAttribute('data-id-siswa');
            const data = (window.RFM_STUDENT_DATA || {})[sid];
            if (!data) return;

            document.getElementById('penawaranIdSiswa').value = data.id_siswa;
            document.getElementById('penawaranNamaSiswa').textContent = data.nama_siswa + ' (' + data.kode_siswa + ')';
            document.getElementById('penawaranKontakSiswa').textContent = 'HP Siswa: ' + data.no_hp_siswa + ' • Ayah: ' + data.no_hp_ayah + ' • Ibu: ' + data.no_hp_ibu;
            document.getElementById('penawaranPaketSaatIni').textContent = data.nama_paket + ' (' + data.harga_paket + '/bln)';
            document.getElementById('penawaranPaketId').value = data.id_paket_terakhir ? String(data.id_paket_terakhir) : '';
            document.getElementById('penawaranHasil').value = '';
            document.getElementById('penawaranCatatan').value = '';

            const offers = (data.actions || []).filter(function (a) {
                return a.kategori_tindakan === 'penawaran_perpanjangan';
            });
            const wrap = document.getElementById('penawaranRiwayatSingkatWrap');
            const list = document.getElementById('penawaranRiwayatSingkatList');
            if (offers.length > 0) {
                list.innerHTML = offers.map(function (o) {
                    return '<div class="mb-2 pb-2 border-bottom">' +
                        '<strong>' + escapeHtmlRfm(o.tanggal_tindakan) + '</strong> &bull; ' +
                        '<span class="badge text-bg-success">' + escapeHtmlRfm(o.status_tindakan) + '</span> ' +
                        '<span class="fw-semibold">' + escapeHtmlRfm(o.jenis_tindakan) + '</span>' +
                        '<div class="text-muted mt-1">' + escapeHtmlRfm(o.hasil_komunikasi) + ' (Admin: ' + escapeHtmlRfm(o.nama_admin) + ')</div>' +
                    '</div>';
                }).join('');
                wrap.classList.remove('d-none');
            } else {
                list.innerHTML = '';
                wrap.classList.add('d-none');
            }
        });
    }

    const modalBerisiko = document.getElementById('modalTindakLanjutBerisiko');
    if (modalBerisiko) {
        modalBerisiko.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            const sid = btn.getAttribute('data-id-siswa');
            const data = (window.RFM_STUDENT_DATA || {})[sid];
            if (!data) return;

            document.getElementById('berisikoIdSiswa').value = data.id_siswa;
            document.getElementById('berisikoNamaSiswa').textContent = data.nama_siswa + ' (' + data.kode_siswa + ')';
            document.getElementById('berisikoKontakOrtu').textContent = 'Ayah: ' + data.nama_ayah + ' (' + data.no_hp_ayah + ') • Ibu: ' + data.nama_ibu + ' (' + data.no_hp_ibu + ')';
            document.getElementById('berisikoInfoPaket').textContent = data.nama_paket + ' (' + data.jenjang_siswa + ')';
            document.getElementById('berisikoInfoTagihan').textContent = data.jumlah_tagihan > 0
                ? (data.jumlah_tagihan + ' tagihan belum lunas · ' + data.total_tagihan)
                : 'Tidak ada tagihan tertunggak';
            document.getElementById('berisikoHasil').value = '';
            document.getElementById('berisikoCatatan').value = '';
        });

        const formBerisiko = modalBerisiko.querySelector('form');
        if (formBerisiko) {
            formBerisiko.addEventListener('submit', function (e) {
                const checked = formBerisiko.querySelectorAll('.berisiko-act-check:checked');
                if (checked.length === 0) {
                    e.preventDefault();
                    alert('Pilih minimal satu tindakan yang dilakukan.');
                }
            });
        }
    }

    const modalRiwayat = document.getElementById('modalRiwayatTindakan');
    if (modalRiwayat) {
        modalRiwayat.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            const sid = btn.getAttribute('data-id-siswa');
            const data = (window.RFM_STUDENT_DATA || {})[sid];
            if (!data) return;

            document.getElementById('riwayatNamaSiswa').textContent = data.nama_siswa + ' (' + data.kode_siswa + ')';
            document.getElementById('riwayatMetaSiswa').textContent = 'Jenjang ' + data.jenjang_siswa + ' • Paket: ' + data.nama_paket;
            document.getElementById('riwayatSegmenBadge').textContent = data.segmentasi;

            const ev = data.evaluation || {};
            const evalBayarEl = document.getElementById('riwayatEvalBayar');
            if (ev.has_paid_after_action) {
                evalBayarEl.innerHTML = '<span class="text-success">Sudah Bayar Kembali (' + escapeHtmlRfm(ev.bayar_kembali_count) + 'x · ' + escapeHtmlRfm(ev.bayar_kembali_total) + ')</span>' +
                    (ev.bayar_kembali_tanggal ? ' <small class="text-muted d-block">Terakhir: ' + escapeHtmlRfm(ev.bayar_kembali_tanggal) + '</small>' : '');
            } else if ((data.actions || []).length > 0) {
                evalBayarEl.innerHTML = '<span class="text-muted">Belum ada pembayaran terverifikasi setelah tindakan</span>';
            } else {
                evalBayarEl.innerHTML = '<span class="text-muted">- (Belum ada tindakan)</span>';
            }

            const evalPaketEl = document.getElementById('riwayatEvalPaket');
            evalPaketEl.innerHTML = '<span>' + escapeHtmlRfm(ev.status_kelanjutan || '-') + '</span>' +
                '<small class="text-muted d-block">' + escapeHtmlRfm(ev.detail_kelanjutan || '') + '</small>';

            const container = document.getElementById('riwayatTindakanContainer');
            const actions = data.actions || [];
            if (actions.length === 0) {
                container.innerHTML = '<div class="text-center text-muted py-4"><i class="bi bi-inbox fs-3 d-block mb-2"></i>Belum ada riwayat tindakan Admin untuk siswa ini.</div>';
                return;
            }

            const katLabelMap = {
                'penawaran_perpanjangan': 'Penawaran Perpanjangan',
                'pengingat_pembayaran': 'Pengingat Pembayaran',
                'tindak_lanjut_berisiko': 'Tindak Lanjut Berisiko'
            };

            container.innerHTML = actions.map(function (a) {
                let statusUpdateHtml = '';
                if (window.RFM_CAN_MANAGE && (a.kategori_tindakan === 'tindak_lanjut_berisiko' || a.kategori_tindakan === 'penawaran_perpanjangan')) {
                    const opts = a.kategori_tindakan === 'tindak_lanjut_berisiko'
                        ? ['Belum Selesai', 'Selesai']
                        : ['Ditawarkan', 'Berminat', 'Melanjutkan', 'Menunda', 'Tidak Melanjutkan'];
                    const optionsHtml = opts.map(function (stOpt) {
                        return '<option value="' + escapeHtmlRfm(stOpt) + '"' + (stOpt === a.status_tindakan ? ' selected' : '') + '>' + escapeHtmlRfm(stOpt) + '</option>';
                    }).join('');

                    statusUpdateHtml =
                        '<form action="' + escapeHtmlRfm(window.RFM_ACTION_URL) + '" method="POST" class="mt-2 pt-2 border-top d-flex flex-wrap gap-2 align-items-center">' +
                            '<input type="hidden" name="csrf_token" value="' + escapeHtmlRfm(window.RFM_CSRF_TOKEN) + '">' +
                            '<input type="hidden" name="aksi" value="update_status_tindakan">' +
                            '<input type="hidden" name="id_tindak_lanjut" value="' + escapeHtmlRfm(a.id_tindak_lanjut) + '">' +
                            '<input type="hidden" name="periode" value="' + escapeHtmlRfm(window.RFM_CURRENT_PERIODE) + '">' +
                            '<input type="hidden" name="filter_segmen" value="' + escapeHtmlRfm(window.RFM_FILTER_SEGMEN) + '">' +
                            '<input type="hidden" name="search_siswa" value="' + escapeHtmlRfm(window.RFM_SEARCH_SISWA) + '">' +
                            '<select name="status_tindakan" class="form-select form-select-sm" style="width:auto;">' + optionsHtml + '</select>' +
                            '<input type="text" name="hasil_komunikasi" class="form-control form-control-sm" style="flex:1 1 180px;" placeholder="Perbarui hasil tindak lanjut (opsional)...">' +
                            '<button type="submit" class="btn btn-sm btn-outline-success">Perbarui Status</button>' +
                        '</form>';
                }

                return '<div class="rfm-timeline-item">' +
                    '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">' +
                        '<div>' +
                            '<span class="badge text-bg-light border me-1">' + escapeHtmlRfm(katLabelMap[a.kategori_tindakan] || a.kategori_tindakan) + '</span>' +
                            '<strong>' + escapeHtmlRfm(a.jenis_tindakan) + '</strong>' +
                        '</div>' +
                        '<span class="badge ' + (a.status_tindakan === 'Belum Selesai' || a.status_tindakan === 'Menunda' ? 'text-bg-warning' : (a.status_tindakan === 'Tidak Melanjutkan' ? 'text-bg-danger' : 'text-bg-success')) + '">' +
                            escapeHtmlRfm(a.status_tindakan) +
                        '</span>' +
                    '</div>' +
                    '<div class="small text-muted mb-1">' +
                        '<i class="bi bi-calendar-event me-1"></i>' + escapeHtmlRfm(a.tanggal_tindakan) +
                        ' &bull; <i class="bi bi-person-badge me-1"></i>Admin: ' + escapeHtmlRfm(a.nama_admin) +
                        (a.nama_paket_terkait ? ' &bull; Paket: ' + escapeHtmlRfm(a.nama_paket_terkait) : '') +
                        (a.jumlah_tagihan > 0 ? ' &bull; Tagihan: ' + escapeHtmlRfm(a.jumlah_tagihan) + ' (' + escapeHtmlRfm(a.total_nominal) + ')' : '') +
                    '</div>' +
                    '<div class="small"><strong>Hasil / Pesan:</strong> ' + escapeHtmlRfm(a.hasil_komunikasi) + '</div>' +
                    (a.catatan ? '<div class="small text-muted mt-1"><strong>Catatan:</strong> ' + escapeHtmlRfm(a.catatan) + '</div>' : '') +
                    statusUpdateHtml +
                '</div>';
            }).join('');
        });
    }
});
</script>

<?php require_once BASEPATH . '/includes/footer.php'; ?>
