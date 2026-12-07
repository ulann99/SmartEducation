<?php
/**
 * SMART EDUCATION PAREPARE
 * Modul Pengelolaan Pembayaran
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';

require_permission('pembayaran', 'monitor');

$can_manage_pembayaran = has_permission('pembayaran', 'manage');
if (empty($_SESSION['csrf_pembayaran'])) {
    $_SESSION['csrf_pembayaran'] = bin2hex(random_bytes(32));
}
$csrf_pembayaran = $_SESSION['csrf_pembayaran'];

$current_page = 'pembayaran';
$page_title = 'Pengelolaan Pembayaran';

function payment_escape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function payment_status_badge($status)
{
    $classes = [
        'Menunggu' => 'pending',
        'Berhasil' => 'success',
        'Ditolak'  => 'rejected'
    ];

    $icons = [
        'Menunggu' => 'bi-hourglass-split',
        'Berhasil' => 'bi-check-circle-fill',
        'Ditolak'  => 'bi-x-circle-fill'
    ];

    $class = $classes[$status] ?? 'pending';
    $icon = $icons[$status] ?? 'bi-info-circle';

    return '<span class="payment-status ' . $class . '">
        <i class="bi ' . $icon . '"></i>
        ' . payment_escape($status) . '
    </span>';
}

/* =====================================================
   FILTER
===================================================== */

$active_tab = $_GET['tab'] ?? 'kelola';

if (!in_array($active_tab, ['kelola', 'tagihan', 'riwayat'], true)) {
    $active_tab = 'kelola';
}

$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$tanggal_mulai = trim($_GET['tanggal_mulai'] ?? '');
$tanggal_akhir = trim($_GET['tanggal_akhir'] ?? '');

$status_valid = ['Menunggu', 'Berhasil', 'Ditolak'];
$status_tagihan_valid = ['Belum Dibayar', 'Menunggu Verifikasi', 'Dibatalkan'];

if ($active_tab === 'tagihan') {
    if (!in_array($status_filter, $status_tagihan_valid, true)) {
        $status_filter = '';
    }
} else {
    if (!in_array($status_filter, $status_valid, true)) {
        $status_filter = '';
    }
}

$where = " WHERE 1=1 ";
$params = [];

if ($search !== '') {
    $where .= " AND (
        s.nama_lengkap LIKE :search_nama
        OR pd.nomor_registrasi LIKE :search_registrasi
        OR pk.nama_paket LIKE :search_paket
        OR tg.kode_tagihan LIKE :search_tagihan
    ) ";

    $params[':search_nama'] = "%{$search}%";
    $params[':search_registrasi'] = "%{$search}%";
    $params[':search_paket'] = "%{$search}%";
    $params[':search_tagihan'] = "%{$search}%";
}

if ($status_filter !== '' && $active_tab !== 'tagihan') {
    $where .= " AND p.status_pembayaran = :status ";
    $params[':status'] = $status_filter;
}

if ($tanggal_mulai !== '') {
    $where .= " AND p.tanggal_bayar >= :tanggal_mulai ";
    $params[':tanggal_mulai'] = $tanggal_mulai;
}

if ($tanggal_akhir !== '') {
    $where .= " AND p.tanggal_bayar <= :tanggal_akhir ";
    $params[':tanggal_akhir'] = $tanggal_akhir;
}

/* =====================================================
   QUERY PEMBAYARAN
===================================================== */

$base_sql = "
    SELECT
        p.*,
        tg.kode_tagihan,
        tg.periode_tagihan,
        pd.nomor_registrasi,
        pd.id_siswa AS daftar_id_siswa,
        pd.id_paket,
        s.nama_lengkap,
        s.no_hp,
        pk.nama_paket,
        pk.jenjang
    FROM pembayaran p
    LEFT JOIN tagihan tg
        ON p.id_tagihan = tg.id_tagihan
    INNER JOIN pendaftaran pd
        ON p.id_pendaftaran = pd.id_pendaftaran
    INNER JOIN siswa s
        ON pd.id_siswa = s.id_siswa
    LEFT JOIN paket_belajar pk
        ON COALESCE(tg.id_paket, pd.id_paket) = pk.id_paket
";

/* Kelola: transaksi menunggu */

$sql_kelola = $base_sql . $where . "
    AND p.status_pembayaran = 'Menunggu'
    ORDER BY p.id_pembayaran DESC
";

$stmt = $pdo->prepare($sql_kelola);
$stmt->execute($params);
$kelola_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Riwayat: transaksi berhasil dan ditolak */

$sql_riwayat = $base_sql . $where . "
    AND p.status_pembayaran IN ('Berhasil', 'Ditolak')
    ORDER BY p.id_pembayaran DESC
";

$stmt = $pdo->prepare($sql_riwayat);
$stmt->execute($params);
$riwayat_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Tagihan: seluruh tagihan siswa */

// Tab Tagihan hanya menampilkan tagihan yang belum lunas.
// Tagihan Lunas tetap tersimpan di database dan dapat dilihat melalui Riwayat Pembayaran.
$where_tagihan = " WHERE t.status_tagihan <> 'Lunas' ";
$params_tagihan = [];

if ($search !== '') {
    $where_tagihan .= " AND (
        s.nama_lengkap LIKE :search_nama
        OR pd.nomor_registrasi LIKE :search_registrasi
        OR pk.nama_paket LIKE :search_paket
        OR t.kode_tagihan LIKE :search_tagihan
    ) ";
    $params_tagihan[':search_nama'] = "%{$search}%";
    $params_tagihan[':search_registrasi'] = "%{$search}%";
    $params_tagihan[':search_paket'] = "%{$search}%";
    $params_tagihan[':search_tagihan'] = "%{$search}%";
}

if ($active_tab === 'tagihan' && $status_filter !== '') {
    $where_tagihan .= " AND t.status_tagihan = :status_tagihan ";
    $params_tagihan[':status_tagihan'] = $status_filter;
}

$sql_tagihan = "
    SELECT
        t.*,
        pd.nomor_registrasi,
        s.nama_lengkap,
        s.no_hp,
        pk.nama_paket,
        pk.jenjang
    FROM tagihan t
    INNER JOIN pendaftaran pd
        ON t.id_pendaftaran = pd.id_pendaftaran
    INNER JOIN siswa s
        ON t.id_siswa = s.id_siswa
    INNER JOIN paket_belajar pk
        ON t.id_paket = pk.id_paket
    " . $where_tagihan . "
    ORDER BY
        FIELD(t.status_tagihan, 'Belum Dibayar', 'Menunggu Verifikasi', 'Lunas', 'Dibatalkan'),
        t.id_tagihan DESC
";

$stmtTag = $pdo->prepare($sql_tagihan);
$stmtTag->execute($params_tagihan);
$tagihan_list = $stmtTag->fetchAll(PDO::FETCH_ASSOC);

$data_tampil = ($active_tab === 'kelola')
    ? $kelola_list
    : (($active_tab === 'riwayat') ? $riwayat_list : []);

/* =====================================================
   RINGKASAN
===================================================== */

$total_transaksi = (int)$pdo->query("
    SELECT COUNT(*) FROM pembayaran
")->fetchColumn();

$total_berhasil = (int)$pdo->query("
    SELECT COUNT(*)
    FROM pembayaran
    WHERE status_pembayaran = 'Berhasil'
")->fetchColumn();

$nominal_berhasil = (float)$pdo->query("
    SELECT COALESCE(SUM(jumlah_bayar), 0)
    FROM pembayaran
    WHERE status_pembayaran = 'Berhasil'
")->fetchColumn();

$total_menunggu = (int)$pdo->query("
    SELECT COUNT(*)
    FROM pembayaran
    WHERE status_pembayaran = 'Menunggu'
")->fetchColumn();

$tagihan_belum_dibayar = $pdo->query("
    SELECT COUNT(*) AS jml, COALESCE(SUM(nominal), 0) AS total
    FROM tagihan
    WHERE status_tagihan IN ('Belum Dibayar', 'Menunggu Verifikasi')
")->fetch(PDO::FETCH_ASSOC);

$total_tagihan_aktif = (int)($tagihan_belum_dibayar['jml'] ?? 0);
$nominal_tagihan_aktif = (float)($tagihan_belum_dibayar['total'] ?? 0);

/* Tagihan Belum Dibayar untuk pilihan form Input Pembayaran */
$tagihan_belum_list = $pdo->query("
    SELECT
        t.id_tagihan,
        t.kode_tagihan,
        t.jenis_tagihan,
        t.periode_tagihan,
        t.nominal,
        t.jatuh_tempo,
        s.nama_lengkap,
        pk.nama_paket,
        pk.jenjang
    FROM tagihan t
    INNER JOIN siswa s ON t.id_siswa = s.id_siswa
    INNER JOIN paket_belajar pk ON t.id_paket = pk.id_paket
    WHERE t.status_tagihan = 'Belum Dibayar'
    ORDER BY t.jatuh_tempo ASC, t.id_tagihan DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA PENDAFTARAN UNTUK INPUT PEMBAYARAN
===================================================== */

$pendaftaran_list = $pdo->query("
    SELECT
        pd.id_pendaftaran,
        pd.nomor_registrasi,
        pd.id_siswa,
        pd.id_paket,
        pd.jenis_program,
        pd.biaya_pendaftaran,
        pd.status_pendaftaran,
        s.nama_lengkap,
        pk.nama_paket,
        pk.jenjang,
        pk.harga
    FROM pendaftaran pd
    INNER JOIN siswa s
        ON pd.id_siswa = s.id_siswa
    LEFT JOIN paket_belajar pk
        ON pd.id_paket = pk.id_paket
    WHERE pd.status_pendaftaran <> 'Ditolak'
    ORDER BY pd.id_pendaftaran DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';

?>

<style>
.payment-page {
    --mint: #98EDE1;
    --mint-light: #E8FDFF;
    --mint-dark: #278477;
    --mint-deep: #1D6E63;
    --ink: #172B29;
    --muted: #71817E;
    --line: #E7EFED;
    --surface: #FFFFFF;
    color: var(--ink);
    padding-bottom: 28px;
}

.payment-page * {
    box-sizing: border-box;
}

.payment-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 22px;
}

.payment-heading h1 {
    margin: 0;
    font-size: 23px;
    font-weight: 750;
    letter-spacing: -.5px;
    color: var(--ink);
}

.payment-heading p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--muted);
}

.payment-btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 15px;
    border: 0;
    border-radius: 9px;
    background: var(--mint-dark);
    color: #fff;
    font-size: 12px;
    font-weight: 650;
    text-decoration: none;
    transition: .2s ease;
    cursor: pointer;
}

.payment-btn-primary:hover {
    background: var(--mint-deep);
    color: #fff;
    transform: translateY(-1px);
}

.payment-btn-light {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 9px 14px;
    border: 1px solid var(--line);
    border-radius: 9px;
    background: #fff;
    color: #52615E;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.payment-btn-light:hover {
    background: #F5FAF9;
    color: var(--ink);
}

.payment-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 13px;
    margin-bottom: 20px;
}

.payment-summary-card {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
    padding: 16px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 12px;
}

.payment-summary-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 42px;
    height: 42px;
    border-radius: 11px;
    background: var(--mint-light);
    color: var(--mint-dark);
    font-size: 18px;
}

.payment-summary-icon.success {
    background: #E9F8EF;
    color: #218653;
}

.payment-summary-icon.pending {
    background: #FFF5DF;
    color: #B47A19;
}

.payment-summary-icon.rejected {
    background: #FFF0F0;
    color: #D14D59;
}

.payment-summary-label {
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 4px;
}

.payment-summary-value {
    font-size: 23px;
    font-weight: 750;
    line-height: 1.2;
    color: var(--ink);
}

.payment-summary-note {
    color: #98A5A2;
    font-size: 10px;
    margin-top: 4px;
}

.payment-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 13px;
    overflow: hidden;
}

.payment-tabs {
    display: flex;
    gap: 5px;
    padding: 12px 17px 0;
    border-bottom: 1px solid var(--line);
}

.payment-tabs a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 13px;
    margin-bottom: -1px;
    border-bottom: 3px solid transparent;
    color: #74827F;
    text-decoration: none;
    font-size: 12px;
    font-weight: 650;
}

.payment-tabs a:hover {
    color: var(--mint-dark);
}

.payment-tabs a.active {
    color: var(--mint-dark);
    border-bottom-color: var(--mint-dark);
}

.payment-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 21px;
    padding: 0 6px;
    border-radius: 20px;
    background: #F0F5F4;
    color: #64736F;
    font-size: 10px;
}

.payment-content {
    padding: 17px;
}

.payment-filter {
    display: grid;
    grid-template-columns: minmax(180px, 2fr) repeat(3, minmax(120px, 1fr)) auto;
    align-items: end;
    gap: 10px;
    margin-bottom: 17px;
}

.payment-field label {
    display: block;
    margin-bottom: 6px;
    font-size: 11px;
    font-weight: 650;
    color: #465A55;
}

.payment-field .form-control,
.payment-field .form-select {
    min-height: 37px;
    height: 37px;
    padding: 7px 10px;
    border: 1px solid #DFEAE7;
    border-radius: 8px;
    color: #354641;
    font-size: 11px;
    box-shadow: none;
}

.payment-field .form-control:focus,
.payment-field .form-select:focus {
    border-color: var(--mint-dark);
    box-shadow: 0 0 0 3px rgba(39,132,119,.09);
}

.payment-filter-actions {
    display: flex;
    gap: 6px;
}

.payment-filter-submit {
    height: 37px;
    padding: 0 13px;
    border: 0;
    border-radius: 8px;
    background: var(--mint-dark);
    color: white;
    font-size: 11px;
    font-weight: 650;
}

.payment-filter-reset {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    border: 1px solid var(--line);
    border-radius: 8px;
    color: #687975;
    text-decoration: none;
}

.payment-table-container {
    width: 100%;
    overflow-x: auto;
}

.payment-table {
    width: 100%;
    min-width: 1050px;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 11px;
}

.payment-table thead th {
    padding: 12px 8px;
    background: #F0FBF9;
    color: #42615A;
    font-size: 10px;
    font-weight: 750;
    text-align: left;
    white-space: nowrap;
    border-top: 1px solid #E7F2EF;
    border-bottom: 1px solid #E2EEEA;
}

.payment-table thead th:first-child {
    border-radius: 8px 0 0 0;
}

.payment-table thead th:last-child {
    border-radius: 0 8px 0 0;
}

.payment-table tbody td {
    padding: 12px 8px;
    border-bottom: 1px solid #EDF2F0;
    color: #50615C;
    vertical-align: middle;
    line-height: 1.5;
}

.payment-table tbody tr:hover {
    background: #FAFDFC;
}

.payment-table tbody tr:last-child td {
    border-bottom: 0;
}

.payment-table th:nth-child(1),
.payment-table td:nth-child(1) {
    width: 4%;
}

.payment-table th:nth-child(2),
.payment-table td:nth-child(2) {
    width: 12%;
}

.payment-table th:nth-child(3),
.payment-table td:nth-child(3) {
    width: 18%;
}

.payment-table th:nth-child(4),
.payment-table td:nth-child(4) {
    width: 10%;
}

.payment-table th:nth-child(5),
.payment-table td:nth-child(5) {
    width: 12%;
}

.payment-table th:nth-child(6),
.payment-table td:nth-child(6) {
    width: 9%;
}

.payment-table th:nth-child(7),
.payment-table td:nth-child(7) {
    width: 9%;
}

.payment-table th:nth-child(8),
.payment-table td:nth-child(8) {
    width: 7%;
}

.payment-table th:nth-child(9),
.payment-table td:nth-child(9) {
    width: 10%;
}

.payment-table th:nth-child(10),
.payment-table td:nth-child(10) {
    width: 9%;
}

.payment-table td:nth-child(3) {
    overflow-wrap: break-word;
    word-break: normal;
}

.payment-number {
    display: block;
    color: #315F56;
    font-family: monospace;
    font-weight: 750;
    font-size: 11px;
}

.payment-subtext {
    display: block;
    margin-top: 4px;
    color: #98A5A2;
    font-size: 10px;
    line-height: 1.5;
}

.payment-student {
    color: #253E38;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.5;
}

.payment-amount {
    color: #247D70;
    font-weight: 750;
    white-space: nowrap;
}

.payment-method {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 8px;
    border-radius: 6px;
    background: #F3F8F7;
    color: #5A6C67;
    font-size: 10px;
}

.payment-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.payment-status.success {
    background: #E8F7ED;
    color: #218653;
}

.payment-status.pending {
    background: #FFF4DC;
    color: #A87519;
}

.payment-status.rejected {
    background: #FDEBEC;
    color: #C44954;
}

.payment-actions {
    display: flex;
    align-items: center;
    gap: 4px;
}

.payment-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 27px;
    height: 27px;
    flex-shrink: 0;
    padding: 0;
    border: 1px solid;
    border-radius: 8px;
    background: #fff;
    font-size: 12px;
    text-decoration: none;
    cursor: pointer;
}

.payment-action.view {
    color: #328477;
    border-color: #D4ECE6;
}

.payment-action.edit {
    color: #3478C5;
    border-color: #D7E5F7;
}

.payment-action.verify {
    color: #218653;
    border-color: #D0EBDD;
}

.payment-action.delete {
    color: #D14D59;
    border-color: #F4D9DC;
}

.payment-action.print {
    color: #5D6D68;
    border-color: #DFE8E5;
}

.payment-action:hover {
    background: #F6FAF9;
}

.payment-empty {
    padding: 48px 15px !important;
    text-align: center;
    color: #879591 !important;
}

.payment-empty i {
    display: block;
    margin-bottom: 10px;
    color: #A8C9C1;
    font-size: 30px;
}

.payment-empty strong {
    display: block;
    margin-bottom: 5px;
    color: #53635E;
    font-size: 12px;
}

.payment-modal .modal-content {
    overflow: hidden;
    border: 0;
    border-radius: 14px;
    box-shadow: 0 15px 45px rgba(23,55,48,.15);
}

.payment-modal .modal-header {
    padding: 16px 20px;
    background: #EFFBF9;
    border-bottom: 1px solid #E1F0EC;
}

.payment-modal .modal-title {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #234B43;
    font-size: 15px;
    font-weight: 750;
}

.payment-modal .modal-body {
    padding: 20px;
}

.payment-modal .modal-footer {
    padding: 13px 20px;
    border-top: 1px solid var(--line);
}

.payment-modal .form-label {
    margin-bottom: 6px;
    color: #43564F;
    font-size: 11px;
    font-weight: 650;
}

.payment-modal .form-control,
.payment-modal .form-select {
    min-height: 39px;
    border: 1px solid #DFEAE7;
    border-radius: 8px;
    font-size: 12px;
    box-shadow: none;
}

.payment-modal .form-control:focus,
.payment-modal .form-select:focus {
    border-color: var(--mint-dark);
    box-shadow: 0 0 0 3px rgba(39,132,119,.09);
}

.payment-modal textarea.form-control {
    min-height: 80px;
}

.payment-modal .form-text {
    color: #899894;
    font-size: 10px;
}

.payment-info {
    padding: 12px 14px;
    margin-bottom: 17px;
    border: 1px solid #E1F0EC;
    border-radius: 9px;
    background: #F5FBF9;
    color: #526760;
    font-size: 11px;
    line-height: 1.8;
}

.payment-info strong {
    color: #294B42;
}

.payment-required {
    color: #D94A55;
}

.payment-proof-image {
    display: block;
    max-width: 100%;
    max-height: 450px;
    margin: auto;
    border: 1px solid var(--line);
    border-radius: 10px;
}

@media (max-width: 1100px) {
    .payment-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .payment-filter {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .payment-filter-actions {
        grid-column: span 2;
    }
}

@media (max-width: 767px) {
    .payment-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .payment-heading h1 {
        font-size: 20px;
    }

    .payment-content {
        padding: 12px;
    }

    .payment-tabs {
        padding-left: 10px;
        padding-right: 10px;
    }

    .payment-tabs a {
        padding: 10px 8px;
        font-size: 10px;
    }

    .payment-filter {
        grid-template-columns: 1fr;
    }

    .payment-filter-actions {
        grid-column: auto;
    }

    .payment-table {
        min-width: 1050px;
    }
}

@media (max-width: 480px) {
    .payment-summary {
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .payment-summary-card {
        gap: 8px;
        padding: 11px 9px;
    }

    .payment-summary-icon {
        width: 34px;
        height: 34px;
        font-size: 15px;
    }

    .payment-summary-value {
        font-size: 19px;
    }

    .payment-summary-label {
        font-size: 10px;
    }

    .payment-summary-note {
        font-size: 9px;
    }
}
/* Perbaikan warna tombol pada modal */
.payment-modal {
    --mint: #98EDE1;
    --mint-light: #E8FDFF;
    --mint-dark: #278477;
    --mint-deep: #1D6E63;
    --line: #E7EFED;
}

/* Pastikan tombol simpan terlihat */
.payment-modal .payment-btn-primary {
    background: #278477;
    color: #FFFFFF;
    border: none;
}

.payment-modal .payment-btn-primary:hover {
    background: #1D6E63;
    color: #FFFFFF;
}

.payment-modal .payment-btn-primary:disabled {
    opacity: .7;
    cursor: not-allowed;
}
</style>

<div class="payment-page">

    <div class="payment-heading">
        <div>
            <h1></h1>
            <p></p>
        </div>

        <?php if ($can_manage_pembayaran): ?>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button"
                        class="payment-btn-light"
                        data-bs-toggle="modal"
                        data-bs-target="#modalBuatTagihan">
                    <i class="bi bi-file-earmark-plus"></i>
                    Buat Tagihan
                </button>
                <button type="button"
                        class="payment-btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#modalTambahPembayaran">
                    <i class="bi bi-plus-lg"></i>
                    Pembayaran Baru
                </button>
            </div>
        <?php endif; ?>
    </div>

    <div class="payment-summary">

        <div class="payment-summary-card">
            <div class="payment-summary-icon">
                <i class="bi bi-receipt"></i>
            </div>
            <div>
                <div class="payment-summary-label">Total Transaksi</div>
                <div class="payment-summary-value">
                    <?= $total_transaksi ?>
                </div>
                <div class="payment-summary-note">Seluruh transaksi pembayaran</div>
            </div>
        </div>

        <div class="payment-summary-card">
            <div class="payment-summary-icon success">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <div class="payment-summary-label">Pembayaran Berhasil</div>
                <div class="payment-summary-value">
                    <?= $total_berhasil ?>
                </div>
                <div class="payment-summary-note"><?= format_rupiah($nominal_berhasil) ?></div>
            </div>
        </div>

        <div class="payment-summary-card">
            <div class="payment-summary-icon pending">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div>
                <div class="payment-summary-label">Menunggu Verifikasi</div>
                <div class="payment-summary-value">
                    <?= $total_menunggu ?>
                </div>
                <div class="payment-summary-note">Perlu dikonfirmasi Admin</div>
            </div>
        </div>

        <div class="payment-summary-card">
            <div class="payment-summary-icon rejected">
                <i class="bi bi-exclamation-circle"></i>
            </div>
            <div>
                <div class="payment-summary-label">Tagihan Belum Lunas</div>
                <div class="payment-summary-value">
                    <?= $total_tagihan_aktif ?>
                </div>
                <div class="payment-summary-note"><?= format_rupiah($nominal_tagihan_aktif) ?></div>
            </div>
        </div>

    </div>

    <div class="payment-card">

        <div class="payment-tabs">

            <a href="<?= base_url('modules/pembayaran/index.php?tab=kelola') ?>"
               class="<?= $active_tab === 'kelola' ? 'active' : '' ?>">
                <i class="bi bi-wallet2"></i>
                Kelola Pembayaran
                <span class="payment-tab-count">
                    <?= count($kelola_list) ?>
                </span>
            </a>

            <a href="<?= base_url('modules/pembayaran/index.php?tab=tagihan') ?>"
               class="<?= $active_tab === 'tagihan' ? 'active' : '' ?>">
                <i class="bi bi-file-earmark-text"></i>
                Tagihan Siswa
                <span class="payment-tab-count">
                    <?= count($tagihan_list) ?>
                </span>
            </a>

            <a href="<?= base_url('modules/pembayaran/index.php?tab=riwayat') ?>"
               class="<?= $active_tab === 'riwayat' ? 'active' : '' ?>">
                <i class="bi bi-clock-history"></i>
                Riwayat Pembayaran
                <span class="payment-tab-count">
                    <?= count($riwayat_list) ?>
                </span>
            </a>

        </div>

        <div class="payment-content">

            <form method="GET" class="payment-filter">

                <input type="hidden"
                       name="tab"
                       value="<?= payment_escape($active_tab) ?>">

                <div class="payment-field">
                    <label for="paymentSearch"><?= $active_tab === 'tagihan' ? 'Cari Tagihan' : 'Cari Transaksi' ?></label>
                    <input type="text"
                           id="paymentSearch"
                           name="search"
                           class="form-control"
                           placeholder="Nama siswa, registrasi, paket, kode tagihan..."
                           value="<?= payment_escape($search) ?>">
                </div>

                <div class="payment-field">
                    <label for="paymentStatus">Status</label>
                    <select name="status"
                            id="paymentStatus"
                            class="form-select">
                        <option value="">Semua Status</option>
                        <?php if ($active_tab === 'tagihan'): ?>
                            <option value="Belum Dibayar" <?= $status_filter === 'Belum Dibayar' ? 'selected' : '' ?>>Belum Dibayar</option>
                            <option value="Menunggu Verifikasi" <?= $status_filter === 'Menunggu Verifikasi' ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                            <option value="Dibatalkan" <?= $status_filter === 'Dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                        <?php else: ?>
                            <option value="Menunggu" <?= $status_filter === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                            <option value="Berhasil" <?= $status_filter === 'Berhasil' ? 'selected' : '' ?>>Berhasil</option>
                            <option value="Ditolak" <?= $status_filter === 'Ditolak' ? 'selected' : '' ?>>Ditolak</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="payment-field">
                    <label for="paymentStart">Dari Tanggal</label>
                    <input type="date"
                           id="paymentStart"
                           name="tanggal_mulai"
                           class="form-control"
                           value="<?= payment_escape($tanggal_mulai) ?>">
                </div>

                <div class="payment-field">
                    <label for="paymentEnd">Sampai Tanggal</label>
                    <input type="date"
                           id="paymentEnd"
                           name="tanggal_akhir"
                           class="form-control"
                           value="<?= payment_escape($tanggal_akhir) ?>">
                </div>

                <div class="payment-filter-actions">
                    <button type="submit" class="payment-filter-submit">
                        <i class="bi bi-funnel"></i>
                        Filter
                    </button>

                    <a href="<?= base_url('modules/pembayaran/index.php?tab=' . $active_tab) ?>"
                       class="payment-filter-reset"
                       title="Reset filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>

            </form>

            <?php if ($active_tab === 'tagihan'): ?>

            <div class="payment-table-container">
                <table class="payment-table">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Kode Tagihan</th>
                            <th>Nama Siswa</th>
                            <th>Jenis / Periode</th>
                            <th>Nominal</th>
                            <th>Jatuh Tempo</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($tagihan_list)): ?>
                        <tr>
                            <td colspan="8" class="payment-empty">
                                <i class="bi bi-inbox"></i>
                                <strong>Tidak ada data tagihan.</strong>
                                <span>Data tagihan siswa akan tampil di sini.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tagihan_list as $idx => $tg): ?>
                            <?php
                            $stTag = $tg['status_tagihan'];
                            $badgeTag = 'pending';
                            if ($stTag === 'Lunas') {
                                $badgeTag = 'success';
                            } elseif ($stTag === 'Belum Dibayar' || $stTag === 'Dibatalkan') {
                                $badgeTag = 'rejected';
                            }
                            ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td>
                                    <span class="payment-number"><?= payment_escape($tg['kode_tagihan']) ?></span>
                                    <span class="payment-subtext"><?= payment_escape($tg['nomor_registrasi']) ?></span>
                                </td>
                                <td>
                                    <div class="payment-student"><?= payment_escape($tg['nama_lengkap']) ?></div>
                                    <span class="payment-subtext"><?= payment_escape($tg['nama_paket']) ?> · <?= payment_escape($tg['jenjang']) ?></span>
                                </td>
                                <td>
                                    <strong><?= payment_escape($tg['jenis_tagihan']) ?></strong>
                                    <span class="payment-subtext">Periode: <?= payment_escape($tg['periode_tagihan']) ?></span>
                                </td>
                                <td>
                                    <span class="payment-amount"><?= format_rupiah($tg['nominal']) ?></span>
                                </td>
                                <td><?= date('d/m/Y', strtotime($tg['jatuh_tempo'])) ?></td>
                                <td>
                                    <span class="payment-status <?= $badgeTag ?>">
                                        <?= payment_escape($stTag) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($can_manage_pembayaran && $stTag === 'Belum Dibayar'): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-success btn-bayar-tagihan"
                                                data-id-tagihan="<?= (int)$tg['id_tagihan'] ?>"
                                                title="Catat Pembayaran Tagihan">
                                            <i class="bi bi-cash-coin me-1"></i> Bayar
                                        </button>
                                    <?php else: ?>
                                        <span class="payment-subtext">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php else: ?>

            <div class="payment-table-container">
                <table class="payment-table">

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>No. Pembayaran</th>
                            <th>Nama Siswa</th>
                            <th>Jenis / Tagihan</th>
                            <th>Jumlah</th>
                            <th>Tanggal</th>
                            <th>Metode</th>
                            <th>Bukti</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($data_tampil)): ?>

                        <tr>
                            <td colspan="10" class="payment-empty">
                                <i class="bi bi-inbox"></i>
                                <strong>
                                    <?= $active_tab === 'kelola'
                                        ? 'Tidak ada pembayaran yang menunggu.'
                                        : 'Belum ada riwayat pembayaran.' ?>
                                </strong>
                                <span>
                                    Data pembayaran yang sesuai akan tampil di sini.
                                </span>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($data_tampil as $index => $p): ?>

                            <?php
                            $id = (int)$p['id_pembayaran'];

                            $nomor_pembayaran = !empty($p['kode_pembayaran'])
                                ? $p['kode_pembayaran']
                                : ('PAY-' . str_pad(
                                    $id,
                                    5,
                                    '0',
                                    STR_PAD_LEFT
                                ));

                            $file_bukti = !empty($p['bukti_pembayaran'])
                                ? base_url(
                                    'assets/images/uploads/' .
                                    rawurlencode(basename($p['bukti_pembayaran']))
                                )
                                : '';
                            ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td>
                                    <span class="payment-number">
                                        <?= payment_escape($nomor_pembayaran) ?>
                                    </span>
                                    <span class="payment-subtext">
                                        <?= payment_escape($p['nomor_registrasi']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="payment-student">
                                        <?= payment_escape($p['nama_lengkap']) ?>
                                    </div>
                                    <span class="payment-subtext">
                                        <?= payment_escape($p['nama_paket']) ?>
                                        ·
                                        <?= payment_escape($p['jenjang']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= payment_escape($p['jenis_pembayaran']) ?>
                                    <?php if (!empty($p['kode_tagihan'])): ?>
                                        <span class="payment-subtext">
                                            <?= payment_escape($p['kode_tagihan']) ?> (<?= payment_escape($p['periode_tagihan']) ?>)
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="payment-amount">
                                        <?= format_rupiah($p['jumlah_bayar']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= date('d/m/Y', strtotime($p['tanggal_bayar'])) ?>
                                </td>

                                <td>
                                    <span class="payment-method">
                                        <i class="bi bi-credit-card"></i>
                                        <?= payment_escape($p['metode_pembayaran']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($file_bukti): ?>
                                        <button type="button"
                                                class="payment-action view"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalBukti<?= $id ?>"
                                                title="Lihat bukti">
                                            <i class="bi bi-image"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="payment-subtext">Tidak ada</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= payment_status_badge($p['status_pembayaran']) ?>
                                </td>

                                <td>
                                    <div class="payment-actions">

                                        <?php if ($active_tab === 'kelola' && $can_manage_pembayaran): ?>

                                            <button type="button"
                                                    class="payment-action edit"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEdit<?= $id ?>"
                                                    title="Edit pembayaran">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>

                                            <button type="button"
                                                    class="payment-action verify"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalVerifikasi<?= $id ?>"
                                                    title="Verifikasi pembayaran">
                                                <i class="bi bi-check-lg"></i>
                                            </button>

                                            <button type="button"
                                                    class="payment-action delete btn-confirm-delete"
                                                    data-id="<?= $id ?>"
                                                    data-item-name="<?= payment_escape($nomor_pembayaran) ?>"
                                                    title="Hapus pembayaran">
                                                <i class="bi bi-trash"></i>
                                            </button>

                                        <?php elseif ($p['status_pembayaran'] === 'Berhasil'): ?>

                                            <a href="<?= base_url('modules/pembayaran/cetak.php?id=' . $id) ?>"
                                               target="_blank"
                                               class="payment-action print"
                                               title="Cetak kuitansi">
                                                <i class="bi bi-printer"></i>
                                            </a>

                                        <?php endif; ?>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>
                </table>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php if ($can_manage_pembayaran): ?>
<!-- MODAL BUAT TAGIHAN BARU -->

<div class="modal fade payment-modal"
     id="modalBuatTagihan"
     tabindex="-1"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/pembayaran/tagihan_create.php') ?>"
                  method="POST">

                <input type="hidden" name="csrf_token" value="<?= payment_escape($csrf_pembayaran) ?>">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-file-earmark-plus"></i>
                        Buat Tagihan Siswa Baru
                    </h5>
                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">
                                Pilih Siswa / Pendaftaran
                                <span class="payment-required">*</span>
                            </label>
                            <select name="id_pendaftaran"
                                    id="selectPendaftaranTagihan"
                                    class="form-select"
                                    required>
                                <option value="">-- Pilih Siswa --</option>
                                <?php foreach ($pendaftaran_list as $pd): ?>
                                    <option value="<?= (int)$pd['id_pendaftaran'] ?>"
                                            data-harga="<?= payment_escape($pd['harga']) ?>"
                                            data-biaya="<?= payment_escape($pd['biaya_pendaftaran']) ?>">
                                        <?= payment_escape($pd['nama_lengkap']) ?>
                                        - <?= payment_escape($pd['nama_paket']) ?>
                                        (<?= payment_escape($pd['nomor_registrasi']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Jenis Tagihan
                                <span class="payment-required">*</span>
                            </label>
                            <select name="jenis_tagihan"
                                    id="jenisTagihanSelect"
                                    class="form-select"
                                    required>
                                <option value="Bulanan">Bulanan (Sesuai Harga Paket)</option>
                                <option value="Pendaftaran">Pendaftaran (Sesuai Biaya Daftar)</option>
                            </select>
                        </div>

                        <div class="col-md-6" id="wrapPeriodeTagihan">
                            <label class="form-label">
                                Periode (YYYY-MM)
                                <span class="payment-required">*</span>
                            </label>
                            <input type="month"
                                   name="periode_tagihan"
                                   id="inputPeriodeTagihan"
                                   class="form-control"
                                   value="<?= date('Y-m') ?>"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Jatuh Tempo
                                <span class="payment-required">*</span>
                            </label>
                            <input type="date"
                                   name="jatuh_tempo"
                                   class="form-control"
                                   value="<?= date('Y-m-d', strtotime('+14 days')) ?>"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Estimasi Nominal</label>
                            <input type="text"
                                   id="previewNominalTagihan"
                                   class="form-control bg-light"
                                   value="-"
                                   readonly>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="payment-btn-light"
                            data-bs-dismiss="modal">
                        Batal
                    </button>
                    <button type="submit" class="payment-btn-primary">
                        <i class="bi bi-check-circle"></i>
                        Terbitkan Tagihan
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<!-- MODAL TAMBAH PEMBAYARAN -->

<div class="modal fade payment-modal"
     id="modalTambahPembayaran"
     tabindex="-1"
     aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/pembayaran/create.php') ?>"
                  method="POST"
                  enctype="multipart/form-data">

                <input type="hidden" name="csrf_token" value="<?= payment_escape($csrf_pembayaran) ?>">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-wallet2"></i>
                        Input Pembayaran Baru
                    </h5>
                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <div class="row g-3">

                        <div class="col-12">
                            <label class="form-label">
                                Pilih Tagihan Belum Dibayar
                                <span class="payment-required">*</span>
                            </label>

                            <select name="id_tagihan"
                                    id="selectTagihanBayar"
                                    class="form-select"
                                    required>

                                <option value="">-- Pilih Tagihan Siswa --</option>

                                <?php foreach ($tagihan_belum_list as $tb): ?>
                                    <option value="<?= (int)$tb['id_tagihan'] ?>"
                                            data-nominal="<?= payment_escape($tb['nominal']) ?>"
                                            data-jenis="<?= payment_escape($tb['jenis_tagihan']) ?>">
                                        <?= payment_escape($tb['kode_tagihan']) ?> |
                                        <?= payment_escape($tb['nama_lengkap']) ?> -
                                        <?= payment_escape($tb['jenis_tagihan']) ?>
                                        (<?= payment_escape($tb['periode_tagihan']) ?>) -
                                        <?= format_rupiah($tb['nominal']) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                            <div class="form-text">
                                Pembayaran terhubung langsung ke tagihan resmi siswa. Jika belum ada tagihan, gunakan tombol Buat Tagihan.
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Jenis Pembayaran
                            </label>

                            <input type="text"
                                   id="jenisPembayaranDisplay"
                                   class="form-control bg-light"
                                   value="-"
                                   readonly>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Jumlah Pembayaran (Rp)
                                <span class="payment-required">*</span>
                            </label>

                            <input type="number"
                                   name="jumlah_bayar"
                                   id="inputJumlahBayar"
                                   class="form-control bg-light"
                                   min="1"
                                   step="1"
                                   readonly
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Tanggal Pembayaran
                                <span class="payment-required">*</span>
                            </label>

                            <input type="date"
                                   name="tanggal_bayar"
                                   class="form-control"
                                   value="<?= date('Y-m-d') ?>"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Metode Pembayaran
                                <span class="payment-required">*</span>
                            </label>

                            <select name="metode_pembayaran"
                                    class="form-select"
                                    required>
                                <option value="Tunai">Tunai</option>
                                <option value="Transfer Bank">Transfer Bank</option>
                                <option value="QRIS">QRIS</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Status Pembayaran
                                <span class="payment-required">*</span>
                            </label>

                            <select name="status_pembayaran"
                                    class="form-select"
                                    required>
                                <option value="Berhasil">Berhasil</option>
                                <option value="Menunggu">Menunggu</option>
                                <option value="Ditolak">Ditolak</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Bukti Pembayaran
                            </label>

                            <input type="file"
                                   name="bukti_pembayaran"
                                   class="form-control"
                                   accept="image/jpeg,image/png,image/webp">

                            <div class="form-text">
                                Format JPG, PNG, atau WEBP.
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Keterangan</label>
                            <textarea name="keterangan"
                                      class="form-control"
                                      rows="3"
                                      placeholder="Tambahkan catatan jika diperlukan..."></textarea>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="payment-btn-light"
                            data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit" class="payment-btn-primary">
                        <i class="bi bi-check-circle"></i>
                        Simpan Pembayaran
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL EDIT, VERIFIKASI, DAN BUKTI -->

<?php foreach ($data_tampil as $p): ?>

    <?php
    $id = (int)$p['id_pembayaran'];

    $nomor_pembayaran = 'PAY-' . str_pad(
        $id,
        5,
        '0',
        STR_PAD_LEFT
    );

    $file_bukti = !empty($p['bukti_pembayaran'])
        ? base_url(
            'assets/images/uploads/' .
            rawurlencode(basename($p['bukti_pembayaran']))
        )
        : '';
    ?>

    <?php if ($file_bukti): ?>
        <div class="modal fade payment-modal"
             id="modalBukti<?= $id ?>"
             tabindex="-1"
             aria-hidden="true">

            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">

                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-image"></i>
                            Bukti Pembayaran
                        </h5>
                        <button type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body text-center">
                        <img src="<?= payment_escape($file_bukti) ?>"
                             alt="Bukti pembayaran"
                             class="payment-proof-image">

                        <div class="mt-3 small text-muted">
                            <?= payment_escape($p['nama_lengkap']) ?>
                            ·
                            <?= format_rupiah($p['jumlah_bayar']) ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($active_tab === 'kelola' && $can_manage_pembayaran): ?>

        <div class="modal fade payment-modal"
             id="modalEdit<?= $id ?>"
             tabindex="-1"
             aria-hidden="true">

            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">

                    <form action="<?= base_url('modules/pembayaran/edit.php') ?>"
                          method="POST">

                        <input type="hidden" name="csrf_token" value="<?= payment_escape($csrf_pembayaran) ?>">

                        <input type="hidden"
                               name="id_pembayaran"
                               value="<?= $id ?>">

                        <input type="hidden"
                               name="id_pendaftaran"
                               value="<?= (int)$p['id_pendaftaran'] ?>">

                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="bi bi-pencil-square"></i>
                                Edit Pembayaran
                            </h5>
                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">

                            <div class="payment-info">
                                <strong>Nomor:</strong>
                                <?= payment_escape($nomor_pembayaran) ?><br>

                                <strong>Nama Siswa:</strong>
                                <?= payment_escape($p['nama_lengkap']) ?><br>

                                <strong>Paket:</strong>
                                <?= payment_escape($p['nama_paket']) ?>
                            </div>

                            <div class="row g-3">

                                <div class="col-md-6">
                                    <label class="form-label">
                                        Jenis Pembayaran
                                    </label>

                                    <input type="text"
                                           class="form-control bg-light"
                                           value="<?= payment_escape($p['jenis_pembayaran']) ?>"
                                           readonly>
                                    <input type="hidden"
                                           name="jenis_pembayaran"
                                           value="<?= payment_escape($p['jenis_pembayaran']) ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">
                                        Jumlah Pembayaran
                                    </label>

                                    <input type="number"
                                           name="jumlah_bayar"
                                           class="form-control <?= !empty($p['id_tagihan']) ? 'bg-light' : '' ?>"
                                           min="1"
                                           step="1"
                                           value="<?= payment_escape($p['jumlah_bayar']) ?>"
                                           <?= !empty($p['id_tagihan']) ? 'readonly' : '' ?>
                                           required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">
                                        Tanggal Pembayaran
                                    </label>

                                    <input type="date"
                                           name="tanggal_bayar"
                                           class="form-control"
                                           value="<?= payment_escape($p['tanggal_bayar']) ?>"
                                           required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">
                                        Metode Pembayaran
                                    </label>

                                    <select name="metode_pembayaran"
                                            class="form-select"
                                            required>
                                        <option value="Tunai"
                                            <?= $p['metode_pembayaran'] === 'Tunai' ? 'selected' : '' ?>>
                                            Tunai
                                        </option>
                                        <option value="Transfer Bank"
                                            <?= $p['metode_pembayaran'] === 'Transfer Bank' ? 'selected' : '' ?>>
                                            Transfer Bank
                                        </option>
                                        <option value="QRIS"
                                            <?= $p['metode_pembayaran'] === 'QRIS' ? 'selected' : '' ?>>
                                            QRIS
                                        </option>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">
                                        Status Pembayaran
                                    </label>

                                    <select name="status_pembayaran"
                                            class="form-select"
                                            required>
                                        <option value="Menunggu"
                                            <?= $p['status_pembayaran'] === 'Menunggu' ? 'selected' : '' ?>>
                                            Menunggu
                                        </option>
                                        <option value="Berhasil"
                                            <?= $p['status_pembayaran'] === 'Berhasil' ? 'selected' : '' ?>>
                                            Berhasil
                                        </option>
                                        <option value="Ditolak"
                                            <?= $p['status_pembayaran'] === 'Ditolak' ? 'selected' : '' ?>>
                                            Ditolak
                                        </option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">
                                        Keterangan
                                    </label>

                                    <textarea name="keterangan"
                                              class="form-control"
                                              rows="3"><?= payment_escape($p['keterangan'] ?? '') ?></textarea>
                                </div>

                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button"
                                    class="payment-btn-light"
                                    data-bs-dismiss="modal">
                                Batal
                            </button>

                            <button type="submit" class="payment-btn-primary">
                                <i class="bi bi-check-circle"></i>
                                Simpan Perubahan
                            </button>
                        </div>

                    </form>

                </div>
            </div>
        </div>

        <div class="modal fade payment-modal"
             id="modalVerifikasi<?= $id ?>"
             tabindex="-1"
             aria-hidden="true">

            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">

                    <form action="<?= base_url('modules/pembayaran/verify.php') ?>"
                          method="POST">

                        <input type="hidden" name="csrf_token" value="<?= payment_escape($csrf_pembayaran) ?>">

                        <input type="hidden"
                               name="id_pembayaran"
                               value="<?= $id ?>">

                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="bi bi-shield-check"></i>
                                Verifikasi Pembayaran
                            </h5>
                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">

                            <div class="payment-info">
                                <strong>Nomor:</strong>
                                <?= payment_escape($nomor_pembayaran) ?><br>

                                <strong>Siswa:</strong>
                                <?= payment_escape($p['nama_lengkap']) ?><br>

                                <strong>Jumlah:</strong>
                                <?= format_rupiah($p['jumlah_bayar']) ?><br>

                                <strong>Metode:</strong>
                                <?= payment_escape($p['metode_pembayaran']) ?>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">
                                    Hasil Verifikasi
                                    <span class="payment-required">*</span>
                                </label>

                                <select name="status_pembayaran"
                                        class="form-select"
                                        required>
                                    <option value="Berhasil">
                                        Setujui Pembayaran
                                    </option>
                                    <option value="Ditolak">
                                        Tolak Pembayaran
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">
                                    Catatan Verifikasi
                                </label>

                                <textarea name="keterangan"
                                          class="form-control"
                                          rows="3"><?= payment_escape($p['keterangan'] ?? '') ?></textarea>
                            </div>

                        </div>

                        <div class="modal-footer">
                            <button type="button"
                                    class="payment-btn-light"
                                    data-bs-dismiss="modal">
                                Batal
                            </button>

                            <button type="submit" class="payment-btn-primary">
                                <i class="bi bi-check-circle"></i>
                                Simpan Verifikasi
                            </button>
                        </div>

                    </form>

                </div>
            </div>
        </div>

    <?php endif; ?>

<?php endforeach; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Auto-fill nominal & jenis pembayaran pada modal Pembayaran Baru
    const selectTagihanBayar = document.getElementById('selectTagihanBayar');
    const jenisDisplay = document.getElementById('jenisPembayaranDisplay');
    const inputJumlahBayar = document.getElementById('inputJumlahBayar');

    function isiNominalDariTagihan() {
        if (!selectTagihanBayar || !inputJumlahBayar || !jenisDisplay) {
            return;
        }
        const opt = selectTagihanBayar.options[selectTagihanBayar.selectedIndex];
        if (!opt || !opt.value) {
            inputJumlahBayar.value = '';
            jenisDisplay.value = '-';
            return;
        }
        inputJumlahBayar.value = opt.dataset.nominal || '';
        jenisDisplay.value = opt.dataset.jenis || '-';
    }

    selectTagihanBayar?.addEventListener('change', isiNominalDariTagihan);

    // Tombol "Bayar" langsung dari baris Tab Tagihan
    document.querySelectorAll('.btn-bayar-tagihan').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const idTagihan = this.dataset.idTagihan;
            if (selectTagihanBayar && idTagihan) {
                selectTagihanBayar.value = idTagihan;
                isiNominalDariTagihan();
                const modalEl = document.getElementById('modalTambahPembayaran');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }
        });
    });

    // Preview nominal & toggle periode pada modal Buat Tagihan
    const selectPendaftaranTagihan = document.getElementById('selectPendaftaranTagihan');
    const jenisTagihanSelect = document.getElementById('jenisTagihanSelect');
    const wrapPeriodeTagihan = document.getElementById('wrapPeriodeTagihan');
    const inputPeriodeTagihan = document.getElementById('inputPeriodeTagihan');
    const previewNominalTagihan = document.getElementById('previewNominalTagihan');

    function updatePreviewTagihan() {
        if (!jenisTagihanSelect || !previewNominalTagihan) {
            return;
        }
        const jenis = jenisTagihanSelect.value;
        if (wrapPeriodeTagihan && inputPeriodeTagihan) {
            if (jenis === 'Pendaftaran') {
                wrapPeriodeTagihan.style.display = 'none';
                inputPeriodeTagihan.required = false;
            } else {
                wrapPeriodeTagihan.style.display = '';
                inputPeriodeTagihan.required = true;
            }
        }
        if (!selectPendaftaranTagihan) {
            return;
        }
        const opt = selectPendaftaranTagihan.options[selectPendaftaranTagihan.selectedIndex];
        if (!opt || !opt.value) {
            previewNominalTagihan.value = '-';
            return;
        }
        const nominal = jenis === 'Pendaftaran'
            ? Number(opt.dataset.biaya || 0)
            : Number(opt.dataset.harga || 0);
        previewNominalTagihan.value = 'Rp ' + new Intl.NumberFormat('id-ID').format(nominal);
    }

    selectPendaftaranTagihan?.addEventListener('change', updatePreviewTagihan);
    jenisTagihanSelect?.addEventListener('change', updatePreviewTagihan);
    updatePreviewTagihan();
});
</script>

<script>
// KONFIRMASI SEBELUM MENGHAPUS PEMBAYARAN (POST + CSRF)

document.addEventListener('click', function (event) {
    const tombolHapus = event.target.closest('.btn-confirm-delete');

    if (!tombolHapus) {
        return;
    }

    event.preventDefault();

    const idPembayaran = tombolHapus.dataset.id;
    const namaTransaksi = tombolHapus.dataset.itemName || 'transaksi pembayaran';

    Swal.fire({
        icon: 'warning',
        title: 'Konfirmasi Hapus Pembayaran',
        text: 'Apakah Anda yakin ingin menghapus ' + namaTransaksi + '? Data yang sudah dihapus tidak dapat dikembalikan.',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        reverseButtons: true
    }).then(function (result) {
        if (result.isConfirmed && idPembayaran) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = <?= json_encode(base_url('modules/pembayaran/delete.php')) ?>;

            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = <?= json_encode($csrf_pembayaran) ?>;

            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'id_pembayaran';
            idInput.value = idPembayaran;

            form.appendChild(csrfInput);
            form.appendChild(idInput);
            document.body.appendChild(form);
            form.submit();
        }
    });
});
</script>

<?php require_once BASEPATH . '/includes/footer.php'; ?>