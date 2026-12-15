
<?php
/**
 * MANAJEMEN DATA TUTOR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('tutor', 'monitor');

$can_manage_tutor = has_permission('tutor', 'manage');

$current_page = 'tutor';
$page_title = 'Data Tutor';

$user = current_user();

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Pencarian dan filter
$keyword = trim($_GET['keyword'] ?? '');
$status_filter = $_GET['status'] ?? '';
$req_page_tutor = (int)($_GET['page'] ?? 1);
$per_page_tutor = 10;

$allowed_status = ['Aktif', 'Cuti', 'Non-Aktif'];

$whereT = " WHERE 1=1 ";
$params = [];

if ($keyword !== '') {
    $whereT .= " AND (
        t.kode_tutor LIKE :keyword_kode
        OR t.nip LIKE :keyword_nip
        OR t.nama_tutor LIKE :keyword_nama
        OR t.keahlian LIKE :keyword_keahlian
        OR t.email LIKE :keyword_email
    )";

    $search = '%' . $keyword . '%';
    $params[':keyword_kode'] = $search;
    $params[':keyword_nip'] = $search;
    $params[':keyword_nama'] = $search;
    $params[':keyword_keahlian'] = $search;
    $params[':keyword_email'] = $search;
}

if (in_array($status_filter, $allowed_status, true)) {
    $whereT .= " AND t.status_tutor = :status";
    $params[':status'] = $status_filter;
}

$stmtCountT = $pdo->prepare("SELECT COUNT(*) FROM tutor t $whereT");
$stmtCountT->execute($params);
$total_tutor_filtered = (int)$stmtCountT->fetchColumn();
$pg_tutor = paginate_params($total_tutor_filtered, $per_page_tutor, $req_page_tutor);

// Query daftar tutor dengan pagination database
$sql = "
    SELECT
        t.id_tutor,
        t.kode_tutor,
        t.nip,
        t.nama_tutor,
        t.no_telepon,
        t.email,
        t.keahlian,
        t.hari_tersedia,
        t.jam_tersedia_mulai,
        t.jam_tersedia_selesai,
        t.status_tutor,
        t.created_at,
        COUNT(DISTINCT k.id_kelas) AS total_kelas
    FROM tutor t
    LEFT JOIN kelas k ON t.id_tutor = k.id_tutor
    $whereT
    GROUP BY t.id_tutor
    ORDER BY t.id_tutor DESC
    LIMIT :lim OFFSET :off
";

$stmt = $pdo->prepare($sql);
foreach ($params as $ktKey => $ktVal) {
    $stmt->bindValue($ktKey, $ktVal);
}
$stmt->bindValue(':lim', $pg_tutor['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg_tutor['offset'], PDO::PARAM_INT);
$stmt->execute();
$tutor_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistik seluruh tutor
$stat = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status_tutor = 'Aktif') AS aktif,
        SUM(status_tutor = 'Cuti') AS cuti,
        SUM(status_tutor = 'Non-Aktif') AS nonaktif
    FROM tutor
")->fetch(PDO::FETCH_ASSOC);

$totalTutor = (int)($stat['total'] ?? 0);
$totalAktif = (int)($stat['aktif'] ?? 0);
$totalCuti = (int)($stat['cuti'] ?? 0);
$totalNonAktif = (int)($stat['nonaktif'] ?? 0);

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<style>
:root {
    --tutor-primary: #258879;
    --tutor-dark: #1d7165;
    --tutor-mint: #98EDE1;
    --tutor-soft: #E8FDFF;
    --tutor-text: #173f3b;
    --tutor-border: #dcece8;
}

.tutor-page {
    padding: 22px 24px 35px;
    color: var(--tutor-text);
}

.tutor-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
}

.tutor-heading h3 {
    margin: 0 0 5px;
    color: var(--tutor-text);
    font-size: 21px;
    font-weight: 750;
}

.tutor-heading p {
    margin: 0;
    color: #718582;
    font-size: 12px;
}

.btn-tutor-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 18px;
    border: 1px solid var(--tutor-primary);
    border-radius: 10px;
    background: var(--tutor-primary);
    color: white !important;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
}

.btn-tutor-primary:hover {
    background: var(--tutor-dark);
    border-color: var(--tutor-dark);
}

.tutor-statistics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.tutor-stat-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 17px;
    background: white;
    border: 1px solid #edf2f0;
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(20, 60, 50, .04);
}

.tutor-stat-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--tutor-soft);
    color: var(--tutor-primary);
    font-size: 19px;
}

.tutor-stat-card span {
    display: block;
    margin-bottom: 4px;
    color: #718582;
    font-size: 11px;
}

.tutor-stat-card strong {
    color: var(--tutor-text);
    font-size: 21px;
    font-weight: 750;
}

.tutor-card {
    overflow: hidden;
    background: white;
    border: 1px solid #edf2f0;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(20, 60, 50, .04);
}

.tutor-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 21px;
    border-bottom: 1px solid var(--tutor-border);
}

.tutor-card-header h5 {
    margin: 0;
    color: var(--tutor-text);
    font-size: 15px;
    font-weight: 700;
}

.tutor-count {
    padding: 5px 10px;
    border-radius: 20px;
    background: var(--tutor-soft);
    color: var(--tutor-dark);
    font-size: 11px;
    font-weight: 700;
}

.tutor-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    padding: 16px 20px;
    border-bottom: 1px solid #edf2f0;
}

.tutor-filter .form-control,
.tutor-filter .form-select {
    min-height: 39px;
    border: 1px solid var(--tutor-border);
    border-radius: 8px;
    font-size: 12px;
    box-shadow: none;
}

.tutor-filter .form-control:focus,
.tutor-filter .form-select:focus {
    border-color: var(--tutor-primary);
    box-shadow: 0 0 0 3px rgba(37, 136, 121, .09);
}

.btn-filter {
    min-height: 39px;
    padding: 8px 15px;
    border: 0;
    border-radius: 8px;
    background: var(--tutor-primary);
    color: white;
    font-size: 12px;
    font-weight: 600;
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    min-height: 39px;
    padding: 8px 13px;
    border: 1px solid #dce7e4;
    border-radius: 8px;
    color: #61736e;
    font-size: 12px;
    text-decoration: none;
}

.tutor-table {
    min-width: 950px;
    margin: 0;
}

.tutor-table thead th {
    padding: 14px 15px;
    background: #effbf8;
    color: #315b54;
    border-bottom: 1px solid var(--tutor-border);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.tutor-table tbody td {
    padding: 14px 15px;
    color: #344b46;
    border-bottom: 1px solid #edf2f0;
    font-size: 12px;
    vertical-align: middle;
}

.tutor-table tbody tr:hover {
    background: #f8fdfb;
}

.tutor-code {
    display: inline-block;
    padding: 5px 9px;
    border: 1px solid var(--tutor-border);
    border-radius: 6px;
    background: #f7faf9;
    color: #315b54;
    font-size: 11px;
    font-weight: 600;
}

.tutor-name {
    color: #183f39;
    font-weight: 700;
}

.tutor-skill {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 7px;
    background: var(--tutor-soft);
    color: #28776b;
    font-size: 11px;
    font-weight: 600;
}

.tutor-status {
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

.status-leave {
    background: #fff3cd;
    color: #946c00;
}

.status-inactive {
    background: #f1f2f3;
    color: #6c757d;
}

.tutor-actions {
    display: flex;
    justify-content: center;
    gap: 7px;
}

.btn-tutor-icon {
    display: inline-flex;
    width: 34px;
    height: 34px;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: white;
    font-size: 13px;
    cursor: pointer;
    transition: .2s;
}

.btn-tutor-edit {
    color: var(--tutor-primary);
    border: 1px solid #b9e4dc;
}

.btn-tutor-edit:hover {
    color: white;
    background: var(--tutor-primary);
}

.btn-tutor-delete {
    color: #dc3545;
    border: 1px solid #f2c5ca;
}

.btn-tutor-delete:hover {
    color: white;
    background: #dc3545;
}

.tutor-empty {
    padding: 50px 20px !important;
    color: #84958f !important;
    text-align: center;
}

/* MODAL */

.tutor-modal .modal-dialog {
    max-width: 600px;
}

.tutor-modal .modal-content {
    max-height: 90vh;
    max-height: 90dvh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: none;
    border-radius: 16px;
}

.tutor-modal .modal-content > form {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    max-height: 100%;
    overflow: hidden;
}

.tutor-modal .modal-header {
    flex: 0 0 auto;
    padding: 18px 22px;
    background: var(--tutor-soft);
    border-bottom: 1px solid var(--tutor-border);
}

.tutor-modal .modal-title {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #194b44;
    font-size: 17px;
    font-weight: 700;
}

.tutor-modal .modal-title i {
    color: var(--tutor-primary);
}

.tutor-modal .modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto !important;
    overscroll-behavior: contain;
    padding: 22px;
}

.tutor-modal .modal-body::-webkit-scrollbar {
    width: 7px;
}

.tutor-modal .modal-body::-webkit-scrollbar-thumb {
    background: #a8dcd2;
    border-radius: 10px;
}

.tutor-modal .modal-footer {
    flex: 0 0 auto;
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    padding: 14px 22px;
    border-top: 1px solid var(--tutor-border);
    background: white;
}

.tutor-modal .form-label {
    display: block;
    margin-bottom: 7px;
    color: #254b45;
    font-size: 12px;
    font-weight: 600;
}

.tutor-modal .form-control,
.tutor-modal .form-select {
    min-height: 41px;
    padding: 10px 12px;
    border: 1px solid #d5e7e2;
    border-radius: 9px;
    color: #344b46;
    font-size: 12px;
    box-shadow: none;
}

.tutor-modal .form-control:focus,
.tutor-modal .form-select:focus {
    border-color: var(--tutor-primary);
    box-shadow: 0 0 0 3px rgba(37, 136, 121, .10);
}

.btn-tutor-cancel {
    padding: 10px 16px;
    border: 1px solid #737e85;
    border-radius: 9px;
    background: #737e85;
    color: white;
    font-size: 12px;
    font-weight: 600;
}

.btn-tutor-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 17px;
    border: 1px solid var(--tutor-primary);
    border-radius: 9px;
    background: var(--tutor-primary);
    color: white;
    font-size: 12px;
    font-weight: 600;
}

.btn-tutor-save:hover {
    background: var(--tutor-dark);
    color: white;
}

@media (max-width: 900px) {
    .tutor-statistics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 576px) {
    .tutor-page {
        padding: 15px 12px;
    }

    .tutor-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .tutor-statistics {
        grid-template-columns: 1fr;
    }

    .tutor-heading .btn-tutor-primary {
        width: 100%;
    }

    .tutor-modal .modal-dialog {
        margin: 10px;
    }

    .tutor-modal .modal-body {
        padding: 16px;
    }
}
/* =====================================
   PERBAIKAN UKURAN DATA TUTOR
===================================== */

/* Jarak halaman */
.tutor-page {
    padding: 12px 16px 24px;
}

/* Judul dan tombol */
.tutor-heading {
    margin-bottom: 16px;
}

/* Tombol Tambah Tutor - ukuran ringkas */
.tutor-heading .btn-tutor-primary {
    width: auto !important;
    height: 46px !important;
    min-height: 46px !important;
    padding: 0 18px !important;

    gap: 8px !important;
    border-radius: 9px !important;

    font-size: 13px !important;
    font-weight: 600 !important;
}

.tutor-heading .btn-tutor-primary i {
    font-size: 15px !important;
}

/* Statistik */
.tutor-statistics {
    gap: 12px;
    margin-bottom: 16px;
}

.tutor-stat-card {
    padding: 12px;
    gap: 10px;
}

.tutor-stat-icon {
    width: 36px;
    height: 36px;
    font-size: 16px;
}

.tutor-stat-card strong {
    font-size: 18px;
}

/* Kartu daftar tutor */
.tutor-card-header {
    padding: 12px 15px;
}

.tutor-card-header h5 {
    font-size: 13px;
}

.tutor-filter {
    padding: 12px 15px;
}

/* =====================================
   TABEL TANPA GESER HORIZONTAL
===================================== */

.tutor-card .table-responsive {
    overflow-x: hidden !important;
}

.tutor-table {
    width: 100% !important;
    min-width: 0 !important;
    table-layout: fixed;
    margin: 0;
}

.tutor-table thead th {
    padding: 10px 7px !important;
    font-size: 10px !important;
    white-space: normal !important;
}

.tutor-table tbody td {
    padding: 9px 7px !important;
    font-size: 11px !important;
    overflow-wrap: anywhere;
    word-break: normal;
}

/* Lebar masing-masing kolom */
.tutor-table th:nth-child(1) {
    width: 4%;
}

.tutor-table th:nth-child(2) {
    width: 12%;
}

.tutor-table th:nth-child(3) {
    width: 16%;
}

.tutor-table th:nth-child(4) {
    width: 14%;
}

.tutor-table th:nth-child(5) {
    width: 19%;
}

.tutor-table th:nth-child(6) {
    width: 12%;
}

.tutor-table th:nth-child(7) {
    width: 12%;
}

.tutor-table th:nth-child(8) {
    width: 11%;
}

/* Kontak agar tidak memaksa tabel melebar */
.tutor-table td small {
    display: block;
    overflow-wrap: anywhere;
}

/* Nama tutor */
.tutor-name {
    overflow-wrap: anywhere;
}

/* Keahlian */
.tutor-skill {
    white-space: normal;
    overflow-wrap: anywhere;
}

/* Kode tutor */
.tutor-code {
    overflow-wrap: anywhere;
}

/* Tombol aksi */
.btn-tutor-icon {
    width: 29px;
    height: 29px;
    font-size: 11px;
}

.tutor-actions {
    gap: 4px;
}

/* Responsif */
@media (max-width: 576px) {
    .tutor-page {
        padding: 12px 8px;
    }

    .tutor-heading .btn-tutor-primary {
        width: auto !important;
        height: 42px !important;
        min-height: 42px !important;
        font-size: 12px !important;
    }

    .tutor-statistics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .tutor-table thead th,
    .tutor-table tbody td {
        padding: 7px 4px !important;
        font-size: 9px !important;
    }
}


/* =====================================================
   DATA TUTOR — CLEAN, COMPACT & CONSISTENT TABLE
   Only affects the tutor page; sidebar and shared layout remain unchanged.
===================================================== */
.tutor-page {
    width: 100%;
    max-width: 100%;
    padding: 10px 18px 26px !important;
    color: #173f3b;
}
.tutor-heading {
    margin-bottom: 16px !important;
    align-items: center;
}
.tutor-page-intro { min-width: 0; }
.tutor-eyebrow {
    display: block;
    margin-bottom: 4px;
    color: #66827c;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .12em;
}
.tutor-heading h3 {
    margin: 0 0 4px !important;
    color: #173f3b !important;
    font-size: 23px !important;
    line-height: 1.25;
    font-weight: 750 !important;
}
.tutor-heading p {
    margin: 0 !important;
    color: #718582 !important;
    font-size: 12px !important;
}
.tutor-heading .btn-tutor-primary {
    min-height: 40px !important;
    height: 40px !important;
    padding: 0 15px !important;
    border-radius: 9px !important;
    font-size: 12px !important;
}
.tutor-statistics {
    gap: 11px !important;
    margin-bottom: 16px !important;
}
.tutor-stat-card {
    min-width: 0;
    padding: 12px 14px !important;
    border: 1px solid #e5efec !important;
    border-radius: 12px !important;
    box-shadow: 0 3px 12px rgba(20,60,50,.035) !important;
}
.tutor-stat-icon {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px;
    border-radius: 9px !important;
    font-size: 16px !important;
}
.tutor-stat-card span { font-size: 10px !important; }
.tutor-stat-card strong { font-size: 18px !important; }
.tutor-card {
    max-width: 100%;
    border: 1px solid #e5efec !important;
    border-radius: 13px !important;
    box-shadow: 0 3px 14px rgba(23,59,56,.035) !important;
}
.tutor-card-header {
    min-height: 54px;
    padding: 12px 16px !important;
}
.tutor-card-header h5 {
    font-size: 14px !important;
    font-weight: 700;
}
.tutor-count {
    padding: 5px 9px !important;
    border: 1px solid #ccebe5;
    border-radius: 8px !important;
    background: #effbf8 !important;
    font-size: 10px !important;
}
.tutor-filter {
    display: flex !important;
    flex-wrap: wrap;
    gap: 8px !important;
    padding: 12px 16px !important;
}
.tutor-filter input[name="keyword"] {
    flex: 1 1 280px;
    width: auto !important;
    max-width: none !important;
    min-width: 220px;
    height: 38px;
    padding: 8px 11px;
    border-radius: 8px !important;
    font-size: 12px !important;
}
.tutor-filter input[name="keyword"]::placeholder { color: #93a19d; }
.tutor-filter select[name="status"] {
    flex: 0 1 175px;
    width: auto !important;
    max-width: none !important;
    min-width: 150px;
    height: 38px;
    padding: 7px 30px 7px 10px;
    border-radius: 8px !important;
    font-size: 12px !important;
}
.btn-filter, .btn-reset {
    min-height: 38px !important;
    height: 38px;
    padding: 7px 13px !important;
    border-radius: 8px !important;
    font-size: 11px !important;
}
.tutor-card .table-responsive {
    width: 100%;
    max-width: 100%;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    -webkit-overflow-scrolling: touch;
}
.tutor-table {
    width: 100% !important;
    min-width: 1040px;
    table-layout: fixed !important;
    margin: 0 !important;
    border-collapse: separate;
    border-spacing: 0;
}
.tutor-table thead th {
    padding: 11px 9px !important;
    background: #f4faf8 !important;
    color: #60736f !important;
    border-bottom: 1px solid #e5efec !important;
    font-size: 10px !important;
    line-height: 1.3;
    font-weight: 700 !important;
    letter-spacing: .025em;
    white-space: nowrap;
    vertical-align: middle;
}
.tutor-table tbody td {
    padding: 11px 9px !important;
    color: #405650 !important;
    border-bottom: 1px solid #edf2f0 !important;
    font-size: 11px !important;
    line-height: 1.4 !important;
    vertical-align: middle !important;
    overflow-wrap: break-word;
}
.tutor-table tbody tr:last-child td { border-bottom: 0 !important; }
.tutor-table tbody tr:hover td { background: #fbfefd; }
.tutor-no-cell {
    color: #879691 !important;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
.tutor-identity {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
}
.tutor-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #e8fdff;
    color: #27877b;
    font-size: 15px;
}
.tutor-identity-content {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    min-width: 0;
}
.tutor-table .tutor-name {
    display: block;
    max-width: 100%;
    color: #203b36 !important;
    font-size: 11px !important;
    font-weight: 700;
    line-height: 1.35;
    overflow-wrap: anywhere;
}
.tutor-nip {
    display: block;
    color: #879691;
    font-size: 10px;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.tutor-table .tutor-skill {
    display: inline-block;
    max-width: 100%;
    padding: 5px 8px;
    border: 1px solid #def4f1;
    border-radius: 7px;
    background: #f0fbfa;
    color: #28776b;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.4;
    white-space: normal;
    overflow-wrap: anywhere;
}
.tutor-contact-cell { min-width: 0; }
.tutor-phone {
    display: flex;
    align-items: center;
    gap: 5px;
    color: #405650;
    font-size: 11px;
    line-height: 1.35;
    white-space: nowrap;
}
.tutor-phone i { color: #398f82; }
.tutor-email {
    display: block;
    max-width: 100%;
    margin-top: 3px;
    color: #879691;
    font-size: 10px;
    line-height: 1.35;
    overflow-wrap: anywhere;
    word-break: normal;
}
.tutor-class-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 52px;
    padding: 5px 7px;
    border-radius: 7px;
    background: #e8f8fb;
    color: #287b89;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}
.tutor-status {
    min-width: 62px;
    padding: 5px 8px !important;
    border-radius: 7px !important;
    font-size: 10px !important;
    line-height: 1.2;
    text-align: center;
    white-space: nowrap;
}
.tutor-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px !important;
}
.btn-tutor-icon {
    width: 30px !important;
    height: 30px !important;
    border-radius: 8px !important;
    font-size: 11px !important;
}
.tutor-empty {
    padding: 38px 16px !important;
    color: #879691 !important;
    text-align: center;
}
@media (max-width: 900px) {
    .tutor-page { padding: 10px 12px 22px !important; }
    .tutor-statistics { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
    .tutor-table { min-width: 1040px !important; }
}
@media (max-width: 576px) {
    .tutor-heading { align-items: flex-start !important; }
    .tutor-heading .btn-tutor-primary { width: 100% !important; }
    .tutor-filter { align-items: stretch; }
    .tutor-filter input[name="keyword"],
    .tutor-filter select[name="status"] { flex: 1 1 100%; min-width: 0; }
    .tutor-filter .btn-filter, .tutor-filter .btn-reset { flex: 1 1 auto; justify-content: center; }
}


/* PILIHAN HARI MENGAJAR — RAPI DAN SEJAJAR */
.tutor-days {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px;
    margin-top: 2px;
}

.tutor-day-option {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    margin: 0;
    padding: 7px 12px;
    border: 1px solid #dcece8;
    border-radius: 9px;
    background: #f8fcfb;
    color: #254b45;
    font-size: 13px;
    font-weight: 600;
    line-height: 1;
    cursor: pointer;
    transition: background .2s, border-color .2s;
}

.tutor-day-option:hover {
    border-color: #98dcd1;
    background: #effbf8;
}

.tutor-day-option .form-check-input {
    float: none;
    flex: 0 0 17px;
    width: 17px;
    height: 17px;
    margin: 0 !important;
    cursor: pointer;
}

.tutor-day-option .form-check-input:checked {
    background-color: #258879;
    border-color: #258879;
}

@media (max-width: 576px) {
    .tutor-days {
        gap: 7px;
    }

    .tutor-day-option {
        min-height: 38px;
        padding: 7px 10px;
        font-size: 12px;
    }
}

</style>

<div class="tutor-page">

    <!-- HEADER -->
    <div class="tutor-heading">
        <div class="tutor-page-intro">
            <span class="tutor-eyebrow"></span>
            <h3></h3>
            <p></p>
        </div>

        <?php if ($can_manage_tutor): ?>
        <button
            type="button"
            class="btn-tutor-primary"
            data-bs-toggle="modal"
            data-bs-target="#modalTambahTutor"
        >
            <i class="bi bi-plus-lg"></i>
            Tambah Tutor Baru
        </button>
        <?php endif; ?>
    </div>

    <!-- STATISTIK -->
    <div class="tutor-statistics">

        <div class="tutor-stat-card">
            <div class="tutor-stat-icon">
                <i class="bi bi-people"></i>
            </div>
            <div>
                <span>Total Tutor</span>
                <strong><?= $totalTutor; ?></strong>
            </div>
        </div>

        <div class="tutor-stat-card">
            <div class="tutor-stat-icon">
                <i class="bi bi-check-circle"></i>
            </div>
            <div>
                <span>Tutor Aktif</span>
                <strong><?= $totalAktif; ?></strong>
            </div>
        </div>

        <div class="tutor-stat-card">
            <div class="tutor-stat-icon">
                <i class="bi bi-calendar-minus"></i>
            </div>
            <div>
                <span>Tutor Cuti</span>
                <strong><?= $totalCuti; ?></strong>
            </div>
        </div>

        <div class="tutor-stat-card">
            <div class="tutor-stat-icon">
                <i class="bi bi-person-x"></i>
            </div>
            <div>
                <span>Tutor Non-Aktif</span>
                <strong><?= $totalNonAktif; ?></strong>
            </div>
        </div>

    </div>

    <!-- DAFTAR TUTOR -->
    <div class="tutor-card">

        <div class="tutor-card-header">
            <h5>
                <i class="bi bi-person-badge me-2"></i>
                Daftar Tutor Pengajar
            </h5>

            <span class="tutor-count">
                <?= $total_tutor_filtered; ?> Tutor Ditemukan
            </span>
        </div>

        <!-- PENCARIAN DAN FILTER -->
        <form method="GET" class="tutor-filter">

            <input
                type="text"
                name="keyword"
                class="form-control"
                placeholder="Cari nama, kode, NIP, atau bidang keahlian"
                aria-label="Cari data tutor"
                value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <select name="status" class="form-select" style="max-width:180px;">
                <option value="">Semua Status</option>
                <option value="Aktif" <?= $status_filter === 'Aktif' ? 'selected' : ''; ?>>
                    Aktif
                </option>
                <option value="Cuti" <?= $status_filter === 'Cuti' ? 'selected' : ''; ?>>
                    Cuti
                </option>
                <option value="Non-Aktif" <?= $status_filter === 'Non-Aktif' ? 'selected' : ''; ?>>
                    Non-Aktif
                </option>
            </select>

            <button type="submit" class="btn-filter">
                <i class="bi bi-search me-1"></i>
                Cari
            </button>

            <a href="<?= base_url('modules/tutor/index.php'); ?>" class="btn-reset">
                <i class="bi bi-arrow-counterclockwise me-1"></i>
                Reset
            </a>

        </form>

        <div class="table-responsive">

            <table class="table tutor-table align-middle">
                <?php if ($can_manage_tutor): ?>
                <colgroup>
                    <col style="width:4%;">
                    <col style="width:23%;">
                    <col style="width:18%;">
                    <col style="width:24%;">
                    <col style="width:10%;">
                    <col style="width:10%;">
                    <col style="width:11%;">
                </colgroup>
                <?php else: ?>
                <colgroup>
                    <col style="width:4%;">
                    <col style="width:25%;">
                    <col style="width:20%;">
                    <col style="width:27%;">
                    <col style="width:12%;">
                    <col style="width:12%;">
                </colgroup>
                <?php endif; ?>
                <thead>
                    <tr>
                        <th class="text-center">No</th>
                        <th>Tutor</th>
                        <th>Bidang Keahlian</th>
                        <th>Kontak</th>
                        <th class="text-center">Kelas</th>
                        <th class="text-center">Status</th>
                        <?php if ($can_manage_tutor): ?>
                            <th class="text-center">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($tutor_list)): ?>
                    <tr>
                        <td colspan="<?= $can_manage_tutor ? 7 : 6; ?>" class="tutor-empty">
                            <i class="bi bi-person-badge fs-2 d-block mb-2"></i>
                            Tidak ada data tutor yang ditemukan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $noUrutTutor = $pg_tutor['start_item']; ?>
                    <?php foreach ($tutor_list as $t): ?>
                    <?php
                        $kodeTutorDisplay = $t['kode_tutor'] ?: ('T' . str_pad((string)$t['id_tutor'], 3, '0', STR_PAD_LEFT));
                        $statusTutorDisplay = (string)($t['status_tutor'] ?? 'Non-Aktif');
                    ?>
                    <tr>
                        <td class="tutor-no-cell"><?= $noUrutTutor++; ?></td>
                        <td>
                            <div class="tutor-identity">
                                <div class="tutor-avatar" aria-hidden="true">
                                    <i class="bi bi-person-badge-fill"></i>
                                </div>
                                <div class="tutor-identity-content">
                                    <span class="tutor-code-badge"><?= htmlspecialchars($kodeTutorDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <strong class="tutor-name"><?= htmlspecialchars($t['nama_tutor'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="tutor-skill"><?= htmlspecialchars($t['keahlian'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                        </td>
                        <td class="tutor-contact-cell">
                            <div class="tutor-phone">
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                                <span><?= htmlspecialchars($t['no_telepon'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="tutor-email" title="<?= htmlspecialchars($t['email'] ?: '-', ENT_QUOTES, 'UTF-8'); ?>">
                                <?= htmlspecialchars($t['email'] ?: '-', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="tutor-class-badge">
                                <?= (int)$t['total_kelas']; ?> <?= (int)$t['total_kelas'] === 1 ? 'Kelas' : 'Kelas'; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <?php if ($statusTutorDisplay === 'Aktif'): ?>
                                <span class="tutor-status status-active">Aktif</span>
                            <?php elseif ($statusTutorDisplay === 'Cuti'): ?>
                                <span class="tutor-status status-leave">Cuti</span>
                            <?php else: ?>
                                <span class="tutor-status status-inactive">Non-Aktif</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($can_manage_tutor): ?>
                        <td>
                            <div class="tutor-actions">
                                <button
                                    type="button"
                                    class="btn-tutor-icon btn-tutor-edit"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditTutor<?= (int)$t['id_tutor']; ?>"
                                    title="Edit Tutor"
                                    aria-label="Edit <?= htmlspecialchars($t['nama_tutor'], ENT_QUOTES, 'UTF-8'); ?>"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <button
                                    type="button"
                                    class="btn-tutor-icon btn-tutor-delete"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalHapusTutor<?= (int)$t['id_tutor']; ?>"
                                    title="Hapus Tutor"
                                    aria-label="Hapus <?= htmlspecialchars($t['nama_tutor'], ENT_QUOTES, 'UTF-8'); ?>"
                                >
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pg_tutor['total_rows'] > 0): ?>
            <div class="p-3 border-top bg-white">
                <?= render_pagination($pg_tutor['total_rows'], $pg_tutor['per_page'], $pg_tutor['current'], ['keyword' => $keyword, 'status' => $status_filter]); ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($can_manage_tutor): ?>
<!-- MODAL TAMBAH TUTOR -->
<div
    class="modal fade tutor-modal"
    id="modalTambahTutor"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/tutor/create.php'); ?>" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-plus-fill"></i>
                        Tambah Tutor Baru
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label" for="tambah_nip_tutor">
                                NIP Tutor <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="tambah_nip_tutor"
                                name="nip"
                                class="form-control tutor-nip-input"
                                inputmode="numeric"
                                pattern="[0-9]{4,20}"
                                minlength="4"
                                maxlength="20"
                                placeholder="Contoh: 00012345 (4–20 angka)"
                                autocomplete="off"
                                required
                            >
                            <div class="invalid-feedback">NIP Tutor wajib berupa angka (0–9) sepanjang 4–20 digit.</div>
                            
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">
                                Nama Lengkap <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                name="nama_tutor"
                                class="form-control"
                                maxlength="100"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">
                                Bidang Keahlian <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                name="keahlian"
                                class="form-control"
                                maxlength="100"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. Telepon</label>
                            <input
                                type="text"
                                name="no_telepon"
                                class="form-control"
                                maxlength="20"
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Tutor</label>
                            <select name="status_tutor" class="form-select">
                                <option value="Aktif" selected>Aktif</option>
                                <option value="Cuti">Cuti</option>
                                <option value="Non-Aktif">Non-Aktif</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Email</label>
                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                maxlength="100"
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Hari Tersedia Mengajar <span class="text-danger">*</span></label>
                            <div class="tutor-days">
                                <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $hOp): ?>
                                    <label class="tutor-day-option">
                                        <input class="form-check-input" type="checkbox" name="hari_tersedia[]" value="<?= $hOp; ?>" checked>
                                        <span><?= $hOp; ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Tersedia Mulai</label>
                            <input
                                type="time"
                                name="jam_tersedia_mulai"
                                class="form-control"
                                value="10:00"
                                min="08:00"
                                max="17:00"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Tersedia Selesai</label>
                            <input
                                type="time"
                                name="jam_tersedia_selesai"
                                class="form-control"
                                value="17:00"
                                min="10:00"
                                max="18:00"
                                required
                            >
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn-tutor-cancel"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn-tutor-save">
                        <i class="bi bi-check-circle"></i>
                        Simpan Tutor
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT TUTOR -->
<?php foreach ($tutor_list as $t): ?>

<div
    class="modal fade tutor-modal"
    id="modalEditTutor<?= (int)$t['id_tutor']; ?>"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/tutor/edit.php'); ?>" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <input
                    type="hidden"
                    name="id_tutor"
                    value="<?= (int)$t['id_tutor']; ?>"
                >

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square"></i>
                        Edit Data Tutor
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label" for="edit_nip_tutor_<?= (int)$t['id_tutor']; ?>">NIP Tutor *</label>
                            <input
                                type="text"
                                id="edit_nip_tutor_<?= (int)$t['id_tutor']; ?>"
                                name="nip"
                                class="form-control tutor-nip-input"
                                inputmode="numeric"
                                pattern="[0-9]{4,20}"
                                minlength="4"
                                maxlength="20"
                                placeholder="Contoh: 00012345 (4–20 angka)"
                                autocomplete="off"
                                value="<?= htmlspecialchars($t['nip']); ?>"
                                required
                            >
                            <div class="invalid-feedback">NIP Tutor wajib berupa angka (0–9) sepanjang 4–20 digit.</div>
                            
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap *</label>
                            <input
                                type="text"
                                name="nama_tutor"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($t['nama_tutor']); ?>"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Bidang Keahlian *</label>
                            <input
                                type="text"
                                name="keahlian"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($t['keahlian']); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. Telepon</label>
                            <input
                                type="text"
                                name="no_telepon"
                                class="form-control"
                                maxlength="20"
                                value="<?= htmlspecialchars($t['no_telepon'] ?? ''); ?>"
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Status Tutor</label>
                            <select name="status_tutor" class="form-select">
                                <option value="Aktif"
                                    <?= $t['status_tutor'] === 'Aktif' ? 'selected' : ''; ?>>
                                    Aktif
                                </option>
                                <option value="Cuti"
                                    <?= $t['status_tutor'] === 'Cuti' ? 'selected' : ''; ?>>
                                    Cuti
                                </option>
                                <option value="Non-Aktif"
                                    <?= $t['status_tutor'] === 'Non-Aktif' ? 'selected' : ''; ?>>
                                    Non-Aktif
                                </option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Email</label>
                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                maxlength="100"
                                value="<?= htmlspecialchars($t['email'] ?? ''); ?>"
                            >
                        </div>

                        <?php
                            $tHariArr = array_values(array_filter(array_map('trim', explode(',', (string)($t['hari_tersedia'] ?? 'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu')))));
                            if (empty($tHariArr)) {
                                $tHariArr = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                            }
                            $tJamM = substr((string)($t['jam_tersedia_mulai'] ?? '10:00:00'), 0, 5);
                            $tJamS = substr((string)($t['jam_tersedia_selesai'] ?? '17:00:00'), 0, 5);
                        ?>
                        <div class="col-12">
                            <label class="form-label">Hari Tersedia Mengajar *</label>
                            <div class="tutor-days">
                                <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $hOp): ?>
                                    <label class="tutor-day-option">
                                        <input class="form-check-input" type="checkbox" name="hari_tersedia[]" value="<?= $hOp; ?>" <?= in_array($hOp, $tHariArr, true) ? 'checked' : ''; ?>>
                                        <span><?= $hOp; ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Tersedia Mulai</label>
                            <input
                                type="time"
                                name="jam_tersedia_mulai"
                                class="form-control"
                                value="<?= htmlspecialchars($tJamM ?: '10:00', ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jam Tersedia Selesai</label>
                            <input
                                type="time"
                                name="jam_tersedia_selesai"
                                class="form-control"
                                value="<?= htmlspecialchars($tJamS ?: '17:00', ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn-tutor-cancel"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn-tutor-save">
                        <i class="bi bi-save"></i>
                        Simpan Perubahan
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<?php endforeach; ?>

<!-- MODAL KONFIRMASI HAPUS -->
<?php foreach ($tutor_list as $t): ?>

<div
    class="modal fade tutor-modal"
    id="modalHapusTutor<?= (int)$t['id_tutor']; ?>"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form action="<?= base_url('modules/tutor/delete.php'); ?>" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <input
                    type="hidden"
                    name="id_tutor"
                    value="<?= (int)$t['id_tutor']; ?>"
                >

                <input type="hidden" name="keyword"
                       value="<?= htmlspecialchars($keyword); ?>">

                <input type="hidden" name="status"
                       value="<?= htmlspecialchars($status_filter); ?>">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-trash text-danger"></i>
                        Konfirmasi Hapus Tutor
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">
                    <p class="mb-2">Apakah Anda yakin ingin menghapus data tutor ini?</p>
                    <strong><?= htmlspecialchars($t['nama_tutor']); ?></strong>
                    <p class="text-muted small mt-2 mb-0">
                        Data tutor akan dihapus dari sistem jika tidak sedang digunakan oleh kelas.
                    </p>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn-tutor-cancel"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button
                        type="submit"
                        class="btn btn-danger"
                        style="border-radius:9px; padding:10px 17px; font-size:12px; font-weight:600;"
                    >
                        <i class="bi bi-trash me-1"></i>
                        Ya, Hapus
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<?php endforeach; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const nipRegex = /^[0-9]{4,20}$/;

    function updateNipValidationState(input, showHintMsg) {
        const container = input.parentElement;
        const feedback = container ? container.querySelector('.invalid-feedback') : null;
        const val = input.value.trim();

        if (showHintMsg) {
            input.classList.add('is-invalid');
            if (feedback) {
                feedback.textContent = showHintMsg;
                feedback.style.display = 'block';
            }
            return false;
        }

        if (val === '' || !nipRegex.test(val)) {
            input.classList.add('is-invalid');
            if (feedback) {
                feedback.textContent = 'NIP Tutor wajib berupa angka (0–9) sepanjang 4–20 digit.';
                feedback.style.display = 'block';
            }
            return false;
        }

        input.classList.remove('is-invalid');
        if (feedback) {
            feedback.style.display = '';
        }
        return true;
    }

    document.querySelectorAll('.tutor-nip-input').forEach(function (input) {
        input.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }
            const allowedKeys = [
                'Backspace', 'Delete', 'Tab', 'Escape', 'Enter',
                'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown',
                'Home', 'End'
            ];
            if (allowedKeys.includes(e.key)) {
                return;
            }
            if (!/^[0-9]$/.test(e.key)) {
                e.preventDefault();
                updateNipValidationState(input, 'NIP hanya menerima angka (0–9). Huruf, spasi, dan simbol tidak diperbolehkan.');
            }
        });

        input.addEventListener('input', function () {
            const raw = this.value;
            const cleaned = raw.replace(/[^0-9]/g, '').slice(0, 20);
            if (raw !== cleaned) {
                this.value = cleaned;
                updateNipValidationState(this, 'Karakter selain angka (0–9) dihapus otomatis.');
                return;
            }
            if (cleaned.length > 0 && cleaned.length < 4) {
                updateNipValidationState(this, 'NIP Tutor minimal 4 digit angka (saat ini ' + cleaned.length + ' digit).');
            } else if (cleaned.length >= 4) {
                updateNipValidationState(this, '');
            } else {
                this.classList.remove('is-invalid');
                const fb = this.parentElement ? this.parentElement.querySelector('.invalid-feedback') : null;
                if (fb) fb.style.display = '';
            }
        });

        const form = input.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                input.value = input.value.replace(/[^0-9]/g, '').slice(0, 20);
                if (!updateNipValidationState(input, '')) {
                    e.preventDefault();
                    input.focus();
                }
            });
        }
    });
});
</script>

<?php require_once $root . '/includes/footer.php'; ?>
