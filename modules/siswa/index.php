<?php
/**
 * Pengelolaan Data Siswa
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/paket_data_helper.php';

require_permission('siswa', 'monitor');

/* AJAX ENDPOINT: Ambil daftar paket belajar sesuai jenjang pendidikan siswa */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'paket_by_jenjang') {
    header('Content-Type: application/json; charset=utf-8');
    $jenjangReq = normalize_jenjang_pendidikan($_GET['jenjang'] ?? '');
    if ($jenjangReq === '') {
        echo json_encode(['success' => false, 'message' => 'Pilih jenjang pendidikan terlebih dahulu.', 'jenjang' => '', 'paket_list' => []]);
        exit;
    }
    try {
        $rows = get_paket_tersedia_by_jenjang($pdo, $jenjangReq);
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'id_paket'      => (int)$r['id_paket'],
                'nama_paket'    => (string)$r['nama_paket'],
                'jenjang'       => (string)$r['jenjang'],
                'harga'         => (float)$r['harga'],
                'harga_format'  => format_rupiah($r['harga']),
                'deskripsi'     => (string)($r['deskripsi'] ?? ''),
                'jenis_program' => derive_program_by_paket($r['nama_paket']),
            ];
        }
        echo json_encode(['success' => true, 'jenjang' => $jenjangReq, 'paket_list' => $items]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal memuat paket belajar dari database.', 'jenjang' => $jenjangReq, 'paket_list' => []]);
    }
    exit;
}

/* AJAX ENDPOINT: Ambil jadwal tersedia berdasarkan paket belajar */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'jadwal_paket') {
    header('Content-Type: application/json; charset=utf-8');
    $id_paket_req = filter_var($_GET['id_paket'] ?? null, FILTER_VALIDATE_INT);
    if (!$id_paket_req || $id_paket_req <= 0) {
        echo json_encode(['success' => false, 'message' => 'Pilih paket belajar terlebih dahulu.']);
        exit;
    }
    try {
        $res = get_paket_with_schedules($pdo, (int)$id_paket_req);
        if (!$res) {
            echo json_encode(['success' => false, 'message' => 'Paket belajar tidak ditemukan atau tidak aktif.']);
            exit;
        }
        echo json_encode([
            'success'           => true,
            'paket'             => $res['paket'],
            'schedules'         => $res['schedules'],
            'total_kelas_aktif' => $res['total_kelas_aktif'],
            'total_penuh'       => $res['total_penuh'],
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal memuat jadwal paket dari database.']);
    }
    exit;
}

$can_manage_siswa = has_permission('siswa', 'manage');
$current_page = 'siswa';
$page_title = 'Data Siswa';

// ========================================
// FUNGSI BANTU
// ========================================

function siswa_e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


/** Kelas warna jenjang pendidikan, mengikuti palet referensi UI. */
function siswa_jenjang_badge_class($jenjang) {
    $level = strtoupper(trim((string)($jenjang ?? '')));
    switch ($level) {
        case 'TK':
            return 'siswa-jenjang-tk';
        case 'SD':
            return 'siswa-jenjang-sd';
        case 'SMP':
            return 'siswa-jenjang-smp';
        case 'SMA':
            return 'siswa-jenjang-sma';
        case 'SEMUA':
        case 'SEMUA JENJANG':
            return 'siswa-jenjang-all';
        default:
            return 'siswa-jenjang-default';
    }
}

// ========================================
// TOKEN CSRF
// ========================================

if (empty($_SESSION['csrf_siswa'])) {
    $_SESSION['csrf_siswa'] = bin2hex(random_bytes(32));
}

// ========================================
// PENCARIAN DAN FILTER
// ========================================

$search = trim($_GET['search'] ?? '');
$filter_jenjang = strtoupper(trim($_GET['jenjang'] ?? ''));
$filter_paket = trim($_GET['paket'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$req_page = (int)($_GET['page'] ?? 1);
$per_page = 10;

$params = [];
$whereSql = " WHERE 1=1 ";

if ($search !== '') {
    $whereSql .= "
        AND (
            s.nama_lengkap LIKE :nama
            OR s.kode_siswa LIKE :kode_s
            OR s.sekolah_asal LIKE :sekolah
            OR s.no_hp LIKE :hp
            OR s.kelas LIKE :kelas
            OR EXISTS (
                SELECT 1 FROM pendaftaran px
                WHERE px.id_siswa = s.id_siswa
                  AND px.nomor_registrasi LIKE :registrasi
            )
        )
    ";

    $keyword = '%' . $search . '%';
    $params[':nama'] = $keyword;
    $params[':kode_s'] = $keyword;
    $params[':sekolah'] = $keyword;
    $params[':hp'] = $keyword;
    $params[':kelas'] = $keyword;
    $params[':registrasi'] = $keyword;
}

if (in_array($filter_jenjang, ['TK', 'SD', 'SMP', 'SMA'], true)) {
    $whereSql .= " AND s.jenjang = :filter_jenjang";
    $params[':filter_jenjang'] = $filter_jenjang;
}

if ($filter_paket !== '' && ctype_digit($filter_paket)) {
    $whereSql .= " AND EXISTS (
        SELECT 1 FROM pendaftaran pxf
        WHERE pxf.id_siswa = s.id_siswa
          AND pxf.id_paket = :id_paket
          AND pxf.status_pendaftaran <> 'Ditolak'
    )";
    $params[':id_paket'] = (int)$filter_paket;
}

// FILTER STATUS SISWA
if (in_array($filter_status, ['Aktif', 'Nonaktif'], true)) {
    $whereSql .= " AND s.status_siswa = :status_siswa";
    $params[':status_siswa'] = $filter_status;
}

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM siswa s $whereSql");
$stmtCount->execute($params);
$total_siswa = (int)$stmtCount->fetchColumn();
$pg = paginate_params($total_siswa, $per_page, $req_page);

$sql = "
    SELECT
        s.*,
        pd.id_pendaftaran,
        pd.nomor_registrasi,
        pd.periode,
        pd.tanggal_pendaftaran,
        pd.jenis_program,
        pd.pilihan_hari,
        pd.pilihan_jam,
        pd.status_pendaftaran,
        pd.bukti_siswa_aktif,
        pd.status_dokumen,
        pd.alasan_penolakan_dokumen,
        pd.id_paket,
        p.kode_paket,
        p.nama_paket,
        p.jenjang AS jenjang_paket,
        p.harga,
        ot.nama_ayah,
        ot.nama_ibu,
        ot.nama_pemberi_informasi,
        ot.alamat_rumah AS alamat_orang_tua,
        ot.no_hp_ayah,
        ot.no_hp_ibu,
        (
            SELECT GROUP_CONCAT(k2.nama_kelas SEPARATOR ', ')
            FROM anggota_kelas ak2
            INNER JOIN kelas k2 ON k2.id_kelas = ak2.id_kelas AND k2.status_kelas = 'Aktif'
            WHERE ak2.id_siswa = s.id_siswa
              AND (
                  k2.id_paket IS NULL
                  OR EXISTS (
                      SELECT 1 FROM pendaftaran pd_ok
                      WHERE pd_ok.id_siswa = ak2.id_siswa
                        AND pd_ok.id_paket = k2.id_paket
                        AND pd_ok.status_pendaftaran = 'Diterima'
                  )
              )
        ) AS kelas_diikuti

    FROM siswa s

    LEFT JOIN pendaftaran pd
        ON pd.id_pendaftaran = (
            SELECT MAX(p2.id_pendaftaran)
            FROM pendaftaran p2
            WHERE p2.id_siswa = s.id_siswa
        )

    LEFT JOIN paket_belajar p
        ON p.id_paket = pd.id_paket

    LEFT JOIN orang_tua ot
        ON ot.id_siswa = s.id_siswa

    $whereSql
    ORDER BY s.id_siswa DESC
    LIMIT :lim OFFSET :off
";

$stmt = $pdo->prepare($sql);
foreach ($params as $pkKey => $pkVal) {
    $stmt->bindValue($pkKey, $pkVal);
}
$stmt->bindValue(':lim', $pg['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();

$siswa_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Ambil seluruh pendaftaran & paket untuk siswa di halaman aktif (mendukung multi-paket) dengan helper bersama */
$pendaftaran_by_siswa = [];
if (!empty($siswa_list)) {
    $pageIds = array_map(fn($r) => (int)$r['id_siswa'], $siswa_list);
    $pendaftaran_by_siswa = get_student_pendaftaran_details($pdo, $pageIds);
}

$jenjang_options_db = $pdo->query("
    SELECT DISTINCT jenjang
    FROM siswa
    WHERE jenjang IS NOT NULL AND jenjang <> ''
    ORDER BY FIELD(jenjang, 'TK', 'SD', 'SMP', 'SMA')
")->fetchAll(PDO::FETCH_COLUMN);
if (empty($jenjang_options_db)) {
    $jenjang_options_db = ['TK', 'SD', 'SMP', 'SMA'];
}
$schoolOptionsMap = get_school_options_by_jenjang();
if (empty($_SESSION['csrf_pendaftaran'])) {
    $_SESSION['csrf_pendaftaran'] = bin2hex(random_bytes(32));
}

// ========================================
// AMBIL PAKET BELAJAR AKTIF
// ========================================

$paket_list = $pdo->query("
    SELECT id_paket, nama_paket, jenjang, harga
    FROM paket_belajar
    WHERE LOWER(status) = 'aktif'
    ORDER BY FIELD(jenjang, 'TK', 'SD', 'SMP', 'SMA', 'Semua'), nama_paket ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kelas aktif beserta jadwal dan kuota untuk penempatan siswa saat verifikasi
$kelas_penempatan_list = $pdo->query("
    SELECT
        k.id_kelas,
        k.kode_kelas,
        k.nama_kelas,
        k.id_paket,
        k.max_siswa,
        j.hari,
        j.jam_mulai,
        j.jam_selesai,
        t.nama_tutor,
        r.nama_ruangan,
        r.kapasitas AS kapasitas_ruangan,
        (
            SELECT COUNT(*)
            FROM anggota_kelas ak
            WHERE ak.id_kelas = k.id_kelas
        ) AS jumlah_siswa
    FROM kelas k
    LEFT JOIN jadwal j ON j.id_jadwal = (
        SELECT j2.id_jadwal
        FROM jadwal j2
        WHERE j2.id_kelas = k.id_kelas
          AND j2.status_jadwal = 'Aktif'
        ORDER BY (j2.tanggal IS NULL) ASC, j2.tanggal ASC, j2.id_jadwal DESC
        LIMIT 1
    )
    LEFT JOIN tutor t ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
    LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
    WHERE k.status_kelas = 'Aktif'
    ORDER BY k.id_paket ASC, k.nama_kelas ASC
")->fetchAll(PDO::FETCH_ASSOC);

$kelas_by_paket = [];
foreach ($kelas_penempatan_list as $kp) {
    $pid = (int)($kp['id_paket'] ?? 0);
    if ($pid > 0) {
        $kelas_by_paket[$pid][] = $kp;
    }
}

// ========================================
// HEADER
// ========================================

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';

?>



<style>
:root {
    --siswa-primary: #98EDE1;
    --siswa-primary-dark: #27877B;
    --siswa-mint: #E8FDFF;
    --siswa-text: #172B2A;
    --siswa-border: #DCEAE8;
}

/* =====================================
   WARNA DASAR
===================================== */

.text-dark-mint,
.text-mint-deep {
    color: #20483F !important;
}

.text-mint,
.text-mint-dark {
    color: #27877B !important;
}

.badge-mint {
    background: #DDF8F3;
    color: #23776D;
    border: 1px solid #BCE9E1;
    padding: 6px 10px;
    border-radius: 7px;
}

.stat-icon.mint {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--siswa-mint);
    color: var(--siswa-primary-dark);
    border-radius: 10px;
}

/* =====================================
   HEADER HALAMAN
===================================== */

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 16px !important;
}

.btn-siswa-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 16px;
    border: 1px solid #27877B !important;
    border-radius: 9px !important;
    background: #27877B !important;
    color: #fff !important;
    font-weight: 600;
}

.btn-siswa-primary:hover {
    background: #206C63 !important;
    color: #fff !important;
}

.btn-siswa-secondary {
    border: 1px solid #D6DEE3 !important;
    border-radius: 9px !important;
    background: #F1F4F6 !important;
    color: #47545D !important;
    font-weight: 600;
}

.btn-siswa-danger {
    border: 1px solid #C83D4D !important;
    border-radius: 9px !important;
    background: #C83D4D !important;
    color: #fff !important;
    font-weight: 600;
}

/* =====================================
   FILTER DATA SISWA
===================================== */

.card.mb-4 {
    margin-bottom: 18px !important;
    border: 0 !important;
    border-radius: 18px !important;
}

.card.mb-4 > .card-body {
    padding: 12px 14px !important;
}

/* Perbaikan utama: atur ulang Bootstrap Row */
.card.mb-4 > .card-body > form.row {
    display: grid !important;
    grid-template-columns:
        minmax(0, 4fr)
        minmax(0, 1.8fr)
        minmax(0, 2.5fr)
        minmax(0, 1.8fr)
        minmax(0, 2fr);
    gap: 10px !important;
    align-items: center !important;
    margin: 0 !important;
}

/* Matikan ukuran bawaan col-md Bootstrap */
.card.mb-4 > .card-body > form.row > [class*="col-"] {
    width: 100% !important;
    max-width: none !important;
    flex: none !important;
    min-width: 0 !important;
    padding: 0 !important;
    margin: 0 !important;
}

/* Input pencarian */
.card.mb-4 .input-group {
    display: flex !important;
    flex-wrap: nowrap !important;
    width: 100% !important;
    min-width: 0 !important;
}

.card.mb-4 .input-group-text {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 48px !important;
    padding: 10px 14px !important;
    background: #fff !important;
    border-color: #DCEAE8 !important;
    border-radius: 10px 0 0 10px !important;
}

.card.mb-4 .input-group .form-control {
    width: 100% !important;
    min-width: 0 !important;
    height: 48px !important;
    min-height: 48px !important;
    padding: 10px 12px !important;
    font-size: 15px !important;
    border-color: #DCEAE8 !important;
    border-left: 0 !important;
    border-radius: 0 10px 10px 0 !important;
    box-shadow: none !important;
}

/* Dropdown filter */
.card.mb-4 .form-select {
    width: 100% !important;
    min-width: 0 !important;
    height: 48px !important;
    min-height: 48px !important;
    padding: 10px 34px 10px 12px !important;
    font-size: 15px !important;
    white-space: nowrap;
    border: 1px solid #DCEAE8 !important;
    border-radius: 10px !important;
    box-shadow: none !important;
}

/* Fokus input dan dropdown */
.card.mb-4 .form-control:focus,
.card.mb-4 .form-select:focus {
    border-color: #75CFC2 !important;
    box-shadow: 0 0 0 3px rgba(152, 237, 225, .2) !important;
}

/* Tombol filter */
.card.mb-4 form.row > div:last-child {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
}

.card.mb-4 form.row > div:last-child .btn-siswa-primary {
    width: 100% !important;
    height: 48px !important;
    min-height: 48px !important;
    padding: 10px 12px !important;
    font-size: 14px !important;
    white-space: nowrap;
    border-radius: 10px !important;
}

/* Tombol reset jika filter sedang digunakan */
.card.mb-4 form.row > div:last-child .btn-outline-secondary {
    height: 48px;
    min-width: 45px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
}

/* =====================================
   TABEL DATA SISWA
===================================== */

.card.shadow-sm.border-0 > .card-header {
    padding: 11px 16px !important;
}

.card.shadow-sm.border-0 > .card-header .card-title {
    font-size: 17px;
}

.table-responsive {
    width: 100%;
    overflow-x: auto;
}

.table-responsive .table {
    margin-bottom: 0;
    font-size: 14px;
}

.table-responsive .table thead th {
    padding: 12px 10px !important;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    vertical-align: middle;
}

.table-responsive .table tbody td {
    padding: 11px 10px !important;
    font-size: 14px;
    line-height: 1.4;
    vertical-align: middle !important;
}

.table-responsive .table tbody td strong {
    font-size: 14px;
}

.table-responsive .table tbody td .small {
    font-size: 12px !important;
    line-height: 1.3;
}

.table-responsive .stat-icon.mint {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px;
    flex-shrink: 0;
}

/* =====================================
   TOMBOL AKSI
===================================== */

.btn-action-view,
.btn-action-edit,
.btn-action-delete {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 30px;
    margin: 0 1px;
    border-radius: 8px !important;
    background: #fff !important;
}

.btn-action-view {
    border: 1px solid #B7DCD7 !important;
    color: #27877B !important;
}

.btn-action-edit {
    border: 1px solid #BFD3EF !important;
    color: #3975B9 !important;
}

.btn-action-delete {
    border: 1px solid #F0C4C8 !important;
    color: #C44755 !important;
}

.btn-group.btn-group-sm {
    gap: 2px;
}

/* =====================================
   MODAL
===================================== */

.siswa-modal-header {
    padding: 16px 20px;
    border-bottom: 1px solid #D9F0ED;
    background: var(--siswa-mint);
    color: #20483F;
}

.siswa-modal-header .modal-title {
    font-weight: 700;
    font-size: 1.1rem;
}

.siswa-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    padding: 14px 20px;
    border-top: 1px solid #E7EEEA;
}

.modal-content {
    overflow: hidden;
    border: 0;
    border-radius: 15px;
    box-shadow: 0 15px 45px rgba(20,43,34,.15);
}

.modal-body {
    padding: 20px;
}

.modal-body .form-label {
    color: #30443A;
    font-weight: 600;
    font-size: .9rem;
}

.modal-body .form-control,
.modal-body .form-select {
    min-height: 42px;
    border-radius: 8px;
    border-color: #DCEAE8;
}

.modal-body .form-control:focus,
.modal-body .form-select:focus {
    border-color: #75CFC2;
    box-shadow: 0 0 0 3px rgba(152,237,225,.25);
}

/* =====================================
   DETAIL SISWA
===================================== */

.siswa-detail-label {
    color: #71817D;
    min-width: 125px;
}

.siswa-detail-value {
    color: #172B2A;
    font-weight: 600;
    text-align: right;
    overflow-wrap: anywhere;
}

/* =====================================
   RESPONSIVE
===================================== */

@media (max-width: 991px) {
    .card.mb-4 > .card-body > form.row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 575px) {
    .card.mb-4 > .card-body > form.row {
        grid-template-columns: 1fr;
    }

    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .page-header .btn-add-siswa {
        width: 100%;
    }

    .modal-body {
        padding: 16px;
    }
}

/* =====================================
   PERBAIKAN TAMPILAN MODAL DETAIL SISWA
===================================== */

/* Ukuran modal */
.modal[id^="modalDetailSiswa"] .modal-dialog {
    max-width: 780px;
    margin: 20px auto;
}

/* Batasi tinggi modal agar tidak memenuhi halaman */
.modal[id^="modalDetailSiswa"] .modal-content {
    max-height: 90vh;
    max-height: 90dvh;
    display: flex;
    flex-direction: column;
    border-radius: 15px;
}

/* Header lebih ringkas */
.modal[id^="modalDetailSiswa"] .siswa-modal-header {
    padding: 12px 18px;
    flex-shrink: 0;
}

/* Area isi modal */
.modal[id^="modalDetailSiswa"] .modal-body {
    padding: 12px 18px;
    overflow-y: auto;
    overscroll-behavior: contain;
    min-height: 0;
    flex: 1 1 auto;
}

/* Bagian profil siswa */
.modal[id^="modalDetailSiswa"] .modal-body > .text-center {
    margin-bottom: 14px !important;
}

.modal[id^="modalDetailSiswa"] .modal-body > .text-center .stat-icon {
    width: 48px !important;
    height: 48px !important;
    font-size: 1.4rem !important;
    margin-bottom: 6px !important;
}

.modal[id^="modalDetailSiswa"] .modal-body > .text-center h5 {
    font-size: 16px;
    margin-bottom: 3px !important;
}

/* Judul setiap bagian */
.modal[id^="modalDetailSiswa"] .modal-body h6 {
    font-size: 14px;
    margin-top: 12px;
    margin-bottom: 5px !important;
}

/* Daftar informasi */
.modal[id^="modalDetailSiswa"] .modal-body .list-group {
    margin-bottom: 12px !important;
}

/* Baris informasi lebih rapat */
.modal[id^="modalDetailSiswa"] .modal-body .list-group-item {
    padding: 6px 10px !important;
    min-height: 32px;
    font-size: 13px;
    line-height: 1.35;
    border-color: #E5EEEC;
}

/* Label informasi */
.modal[id^="modalDetailSiswa"] .siswa-detail-label {
    min-width: 125px;
    color: #71817D;
    font-size: 13px;
}

/* Nilai informasi */
.modal[id^="modalDetailSiswa"] .siswa-detail-value {
    color: #172B2A;
    font-size: 13px;
    font-weight: 600;
    text-align: right;
    overflow-wrap: anywhere;
}

/* Footer modal */
.modal[id^="modalDetailSiswa"] .siswa-modal-footer {
    padding: 10px 18px;
    flex-shrink: 0;
}

/* Scrollbar */
.modal[id^="modalDetailSiswa"] .modal-body::-webkit-scrollbar {
    width: 6px;
}

.modal[id^="modalDetailSiswa"] .modal-body::-webkit-scrollbar-track {
    background: #F3F8F7;
}

.modal[id^="modalDetailSiswa"] .modal-body::-webkit-scrollbar-thumb {
    background: #B8DED7;
    border-radius: 10px;
}

/* Tampilan HP */
@media (max-width: 575px) {
    .modal[id^="modalDetailSiswa"] .modal-dialog {
        margin: 10px;
    }

    .modal[id^="modalDetailSiswa"] .modal-content {
        max-height: calc(100vh - 20px);
    }

    .modal[id^="modalDetailSiswa"] .modal-body {
        padding: 10px 12px;
    }

    .modal[id^="modalDetailSiswa"] .siswa-detail-label {
        min-width: 95px;
    }
}



/* =====================================================
   DATA SISWA — MODERN MINIMAL UI
   Scoped only to this page. Sidebar/global layout is untouched.
===================================================== */
.siswa-page-header {
    align-items: center;
    padding: 8px 2px 18px;
    margin-bottom: 2px !important;
}
.siswa-page-intro { min-width: 0; }
.siswa-page-eyebrow {
    display: inline-block;
    margin-bottom: 5px;
    color: #66827c;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .13em;
}
.siswa-page-title {
    margin: 0 0 4px;
    color: #173b38;
    font-size: clamp(22px, 2vw, 27px);
    line-height: 1.25;
    font-weight: 700;
}
.siswa-page-intro p { font-size: 13px; color: #718582 !important; }
.siswa-page-header .btn-add-siswa {
    min-height: 42px;
    padding: 10px 16px;
    white-space: nowrap;
    box-shadow: 0 4px 12px rgba(39, 135, 123, .12);
}

.siswa-filter-card,
.siswa-table-card {
    border: 1px solid #e5efed !important;
    border-radius: 14px !important;
    background: #fff;
    box-shadow: 0 4px 18px rgba(23, 59, 56, .035) !important;
}
.siswa-filter-card { margin-bottom: 18px !important; }
.card.mb-4.siswa-filter-card > .card-body { padding: 17px 18px !important; }
.siswa-filter-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
}
.siswa-filter-heading h6 {
    color: #244a45;
    font-size: 13px;
    font-weight: 700;
}
.siswa-filter-heading h6 i { color: #27877b; }
.siswa-filter-heading p { color: #81918d; font-size: 11px; }
.siswa-reset-filter {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #27877b;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}
.siswa-reset-filter:hover { color: #175f56; text-decoration: underline; }
.siswa-filter-form {
    display: grid;
    grid-template-columns: minmax(250px, 1.65fr) minmax(130px, .75fr) minmax(190px, 1.15fr) minmax(135px, .75fr) minmax(112px, .58fr);
    align-items: end;
    gap: 10px;
    margin: 0;
}
.siswa-filter-form > div { min-width: 0; }
.siswa-filter-form .form-label {
    display: block;
    margin-bottom: 6px;
    color: #60736f;
    font-size: 11px;
    font-weight: 600;
}
.siswa-filter-form .input-group { width: 100%; flex-wrap: nowrap; }
.siswa-filter-form .input-group-text,
.siswa-filter-form .form-control,
.siswa-filter-form .form-select {
    height: 42px !important;
    min-height: 42px !important;
    border-color: #dfeae7 !important;
    background-color: #fff !important;
    font-size: 12px !important;
    box-shadow: none !important;
}
.siswa-filter-form .input-group-text {
    padding: 0 12px !important;
    color: #78918b;
    border-radius: 9px 0 0 9px !important;
}
.siswa-filter-form .form-control {
    min-width: 0;
    padding: 9px 11px !important;
    border-left: 0 !important;
    border-radius: 0 9px 9px 0 !important;
}
.siswa-filter-form .form-select {
    width: 100%;
    min-width: 0;
    padding: 8px 30px 8px 11px !important;
    border-radius: 9px !important;
    color: #415b56;
}
.siswa-filter-form .form-control:focus,
.siswa-filter-form .form-select:focus {
    border-color: #8bd9cd !important;
    box-shadow: 0 0 0 3px rgba(152, 237, 225, .2) !important;
}
.siswa-filter-actions .btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    width: 100%;
    height: 42px;
    padding: 8px 12px;
    border-radius: 9px !important;
    font-size: 12px;
}

.siswa-table-card { overflow: visible; }
.card.shadow-sm.border-0.siswa-table-card > .card-header {
    min-height: 68px;
    padding: 14px 18px !important;
    border-bottom: 1px solid #edf2f0;
    border-radius: 14px 14px 0 0 !important;
}
.siswa-table-card .card-title { font-size: 15px; }
.siswa-table-caption { color: #879691; font-size: 11px; }
.siswa-total-badge {
    display: inline-flex;
    align-items: center;
    min-height: 28px;
    padding: 5px 10px;
    border: 1px solid #ccebe5;
    border-radius: 8px;
    background: #effbf8;
    color: #287e72;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}
.siswa-table-card .table-responsive { border-radius: 0 0 14px 14px; }
.siswa-table {
    min-width: 1160px;
    border-collapse: separate;
    border-spacing: 0;
    color: #29413d;
    font-size: 12px !important;
}
.table-responsive .siswa-table thead th {
    padding: 13px 12px !important;
    background: #f4faf8;
    border-top: 0 !important;
    border-bottom: 1px solid #e7f0ed !important;
    color: #5c716c;
    font-size: 10px !important;
    font-weight: 700 !important;
    letter-spacing: .035em;
    text-transform: uppercase;
}
.table-responsive .siswa-table tbody td {
    padding: 13px 12px !important;
    border-bottom: 1px solid #edf2f0 !important;
    color: #465b56;
    font-size: 12px !important;
    line-height: 1.45 !important;
    vertical-align: middle !important;
}
.siswa-table tbody tr:last-child td { border-bottom: 0 !important; }
.siswa-table tbody tr:hover td { background: #fbfefd; }
.table-responsive .siswa-table tbody td strong { color: #203b36 !important; font-size: 12px !important; }
.table-responsive .siswa-table tbody td .small { font-size: 10px !important; }
.siswa-table tbody td:nth-child(1) { color: #879691; font-variant-numeric: tabular-nums; }
.siswa-table tbody td:nth-child(6) { white-space: nowrap; font-variant-numeric: tabular-nums; }
.siswa-table tbody td:nth-child(7) .badge { min-width: 66px; padding: 6px 9px; border-radius: 7px; font-size: 10px; font-weight: 600; }
.siswa-table .stat-icon.mint { width: 34px !important; height: 34px !important; min-width: 34px; border-radius: 10px; }
.siswa-table .badge { font-weight: 600; }
.siswa-table .badge.bg-light { color: #596e68 !important; background: #f7faf9 !important; border-color: #e6efec !important; }
.siswa-action-cell { min-width: 100px; }
.btn-siswa-action-menu {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 84px;
    min-height: 34px;
    padding: 6px 10px;
    border: 1px solid #d9e8e4 !important;
    border-radius: 8px !important;
    background: #fff !important;
    color: #287e72 !important;
    font-size: 11px;
    font-weight: 600;
    box-shadow: none !important;
}
.btn-siswa-action-menu::after { margin-left: 7px; vertical-align: .15em; }
.btn-siswa-action-menu:hover,
.btn-siswa-action-menu:focus { background: #f1faf7 !important; border-color: #a8d9d0 !important; }
.siswa-row-menu {
    min-width: 205px;
    padding: 6px;
    border: 1px solid #e5efec;
    border-radius: 10px;
    box-shadow: 0 10px 28px rgba(23, 59, 56, .12);
    z-index: 1080;
}
.siswa-row-menu .dropdown-item {
    display: flex;
    align-items: center;
    padding: 8px 10px;
    border-radius: 7px;
    color: #405650;
    font-size: 12px;
}
.siswa-row-menu .dropdown-item:hover { background: #f0faf7; color: #216f64; }
.siswa-row-menu .dropdown-item i { width: 16px; color: #398f82; }
.siswa-row-menu .dropdown-item.text-danger i { color: #c44755; }
.siswa-row-menu .dropdown-item.text-success i { color: #23865d; }
.siswa-table-card .card-footer {
    padding: 12px 18px !important;
    border-top: 1px solid #edf2f0;
    border-radius: 0 0 14px 14px;
    background: #fff;
}

@media (max-width: 1250px) {
    .siswa-filter-form {
        grid-template-columns: minmax(220px, 1.5fr) minmax(120px, .75fr) minmax(170px, 1.1fr) minmax(125px, .75fr);
    }
    .siswa-filter-actions { grid-column: 1 / -1; justify-self: end; width: 150px; }
}
@media (max-width: 900px) {
    .siswa-filter-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .siswa-filter-search, .siswa-filter-paket { grid-column: span 2; }
    .siswa-filter-actions { grid-column: 1 / -1; width: 100%; }
}
@media (max-width: 575px) {
    .siswa-page-header { align-items: stretch; gap: 12px; }
    .siswa-page-header .btn-add-siswa { width: 100%; }
    .card.mb-4.siswa-filter-card > .card-body { padding: 14px !important; }
    .siswa-filter-heading { align-items: flex-start; flex-direction: column; }
    .siswa-filter-form { grid-template-columns: 1fr; }
    .siswa-filter-search, .siswa-filter-paket, .siswa-filter-actions { grid-column: auto; }
}


/* =====================================================
   RESPONSIVE TABLE FIX — keep the last columns visible
   Desktop uses the available width; smaller screens scroll
   inside the table container instead of stretching the page.
===================================================== */
.siswa-table-card,
.siswa-table-card > .table-responsive {
    max-width: 100%;
}

.siswa-table {
    width: 100% !important;
    border-collapse: separate;
    table-layout: fixed !important;
}

.siswa-table thead th {
    white-space: normal !important;
    overflow-wrap: anywhere;
}

.siswa-table tbody td {
    overflow-wrap: break-word;
    word-break: normal;
}

.siswa-table tbody td:nth-child(2) .d-flex,
.siswa-table tbody td:nth-child(2) .d-flex > div:last-child {
    min-width: 0;
}

.siswa-table tbody td:nth-child(2) strong,
.siswa-table tbody td:nth-child(3) .fw-medium {
    overflow-wrap: anywhere;
}

.siswa-table tbody td:nth-child(5) {
    overflow-wrap: anywhere;
}

.siswa-action-cell {
    min-width: 0 !important;
    white-space: nowrap;
}

.btn-siswa-action-menu {
    min-width: 76px;
    padding-left: 8px;
    padding-right: 8px;
}

@media (min-width: 1501px) {
    .siswa-table-card > .table-responsive {
        overflow: visible !important;
    }
    .siswa-table {
        min-width: 0 !important;
    }
}

@media (max-width: 1500px) {
    .siswa-table-card > .table-responsive {
        width: 100%;
        overflow-x: auto !important;
        overflow-y: hidden !important;
        -webkit-overflow-scrolling: touch;
    }
    .siswa-table {
        width: 1120px !important;
        min-width: 1120px !important;
    }
}


/* =====================================================
   OVERRIDE HEADER ALIGNMENT FROM GLOBAL admin.css
   Keep the page title aligned to the left edge of content.
===================================================== */
.content-body .page-header.siswa-page-header {
    width: 100% !important;
    justify-content: space-between !important;
}

.content-body .page-header.siswa-page-header .siswa-page-intro {
    margin-right: auto !important;
    text-align: left !important;
}

.content-body .page-header.siswa-page-header .siswa-page-title,
.content-body .page-header.siswa-page-header .siswa-page-eyebrow,
.content-body .page-header.siswa-page-header .siswa-page-intro p {
    text-align: left !important;
}



/* =====================================================
   FILTER DATA SISWA — UKURAN TEKS LEBIH RINGKAS
   Override aturan CSS global yang lebih spesifik.
===================================================== */
.card.mb-4.siswa-filter-card .siswa-filter-form .input-group .form-control,
.card.mb-4.siswa-filter-card .siswa-filter-form .form-select,
.card.mb-4.siswa-filter-card .siswa-filter-form .input-group .input-group-text {
    font-size: 13px !important;
    line-height: 1.25 !important;
}

.card.mb-4.siswa-filter-card .siswa-filter-form .form-control::placeholder {
    font-size: 13px !important;
    opacity: 1;
}

.card.mb-4.siswa-filter-card .siswa-filter-form .form-label {
    font-size: 11px !important;
    line-height: 1.3 !important;
}

.card.mb-4.siswa-filter-card .siswa-filter-form .siswa-filter-actions .btn {
    font-size: 12px !important;
}


/* =====================================================
   FILTER SISWA V5 — PERKECIL TEKS INPUT DAN DROPDOWN
   Hanya berlaku pada area pencarian/filter Data Siswa.
===================================================== */
body .content-body .card.mb-4.siswa-filter-card .siswa-filter-form input.form-control,
body .content-body .card.mb-4.siswa-filter-card .siswa-filter-form input.form-control::placeholder,
body .content-body .card.mb-4.siswa-filter-card .siswa-filter-form select.form-select {
    font-size: 11px !important;
    line-height: 1.25 !important;
}

body .content-body .card.mb-4.siswa-filter-card .siswa-filter-form .form-label {
    font-size: 10px !important;
    line-height: 1.25 !important;
}

body .content-body .card.mb-4.siswa-filter-card .siswa-filter-form .siswa-filter-actions .btn {
    font-size: 11px !important;
    line-height: 1.25 !important;
}



/* =====================================================
   DATA SISWA V6 — COMPACT PACKAGE SUMMARY / CLEAN ROWS
   Keeps one student per row and prevents registration
   history from stretching or overlapping table cells.
===================================================== */
.siswa-table-card > .table-responsive {
    width: 100%;
    max-width: 100%;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    -webkit-overflow-scrolling: touch;
}
.siswa-table {
    width: 100% !important;
    min-width: 1120px !important;
    table-layout: fixed !important;
}
.siswa-table thead th,
.siswa-table tbody td {
    box-sizing: border-box;
}
.siswa-table thead th {
    padding: 12px 10px !important;
    line-height: 1.3 !important;
    white-space: normal !important;
}
.siswa-table tbody td {
    padding: 12px 10px !important;
    line-height: 1.4 !important;
    vertical-align: middle !important;
    overflow-wrap: break-word;
}
.siswa-table tbody td:nth-child(2) .d-flex {
    align-items: flex-start !important;
    gap: 9px !important;
}
.siswa-table tbody td:nth-child(2) strong {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
    overflow-wrap: anywhere;
    line-height: 1.35 !important;
}
.siswa-table tbody td:nth-child(3) .fw-medium {
    overflow-wrap: anywhere;
    line-height: 1.35;
}
.siswa-table tbody td:nth-child(6) {
    white-space: nowrap;
    font-size: 11px !important;
    font-variant-numeric: tabular-nums;
}
.siswa-table tbody td:nth-child(7) {
    text-align: center;
}
.siswa-table .siswa-package-cell {
    min-width: 0;
    overflow-wrap: normal;
}
.siswa-package-summary {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    min-width: 0;
    max-width: 100%;
}
.siswa-package-heading {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px 6px;
    min-width: 0;
    max-width: 100%;
}
.siswa-package-reg,
.siswa-package-level {
    display: inline-flex;
    align-items: center;
    flex: 0 0 auto;
    padding: 2px 6px;
    border: 1px solid #e1ebe8;
    border-radius: 5px;
    background: #f7faf9;
    color: #62736e;
    font-size: 9px;
    font-weight: 700;
    line-height: 1.35;
}
.siswa-package-level {
    color: #287e72;
    border-color: #ccebe5;
    background: #effbf8;
}
.siswa-package-name {
    min-width: 0;
    color: #294b44;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.siswa-package-meta {
    color: #788681;
    font-size: 10px;
    line-height: 1.35;
    overflow-wrap: anywhere;
}
.siswa-package-statuses {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
}
.siswa-package-statuses .badge {
    padding: 4px 6px;
    border-radius: 5px;
    font-size: 9px !important;
    line-height: 1.2;
    font-weight: 600;
    white-space: normal;
}
.siswa-package-more {
    color: #287e72;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.3;
}
.siswa-package-empty {
    color: #879691;
    font-size: 11px;
}
.siswa-action-cell {
    min-width: 0 !important;
    white-space: nowrap;
}
.siswa-action-cell .btn-siswa-action-menu {
    min-width: 78px;
    min-height: 32px;
    padding: 5px 8px;
    font-size: 10px;
}
.siswa-row-menu .dropdown-item {
    white-space: normal;
}
@media (max-width: 575px) {
    .siswa-table {
        min-width: 1120px !important;
    }
}



/* =====================================================
   DATA SISWA V7 — BALANCED COLUMNS & COMPACT ROW CONTENT
   Rebalances column widths on wide screens and aligns
   package price/status into a compact two-line summary.
===================================================== */
.siswa-table-card > .table-responsive {
    width: 100% !important;
    max-width: 100% !important;
    overflow-x: visible !important;
    overflow-y: visible !important;
}

.siswa-table {
    width: 100% !important;
    min-width: 0 !important;
    table-layout: fixed !important;
}

.siswa-table thead th {
    padding: 10px 8px !important;
    font-size: 10px !important;
    line-height: 1.25 !important;
    white-space: normal !important;
    overflow-wrap: normal !important;
}

.siswa-table tbody td {
    padding: 9px 8px !important;
    font-size: 11px !important;
    line-height: 1.3 !important;
    vertical-align: middle !important;
    overflow-wrap: normal;
}

/* Name column: compact icon and readable two-line name. */
.siswa-table tbody td:nth-child(2) .d-flex {
    gap: 8px !important;
    align-items: center !important;
}
.siswa-table tbody td:nth-child(2) .stat-icon.mint {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
    border-radius: 9px !important;
}
.siswa-table tbody td:nth-child(2) strong {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
    overflow-wrap: break-word;
    font-size: 11px !important;
    line-height: 1.3 !important;
}

/* School information wraps naturally, not by breaking each word. */
.siswa-table tbody td:nth-child(3) .fw-medium {
    font-size: 11px !important;
    line-height: 1.3 !important;
    overflow-wrap: break-word;
}
.siswa-table tbody td:nth-child(3) small {
    font-size: 10px !important;
    line-height: 1.25 !important;
}
.siswa-table tbody td:nth-child(4) {
    text-align: center;
    font-size: 11px !important;
}

/* Phone/status/action columns stay visually grouped and centered. */
.siswa-table tbody td:nth-child(6) {
    text-align: center;
    white-space: nowrap;
    font-size: 10px !important;
    font-variant-numeric: tabular-nums;
}
.siswa-table tbody td:nth-child(7),
.siswa-table tbody td:nth-child(8) {
    text-align: center;
}
.siswa-table tbody td:nth-child(7) .badge {
    min-width: 64px;
    padding: 5px 7px !important;
    font-size: 9px !important;
}
.siswa-action-cell {
    min-width: 0 !important;
    white-space: nowrap;
}
.siswa-action-cell .btn-siswa-action-menu {
    min-width: 74px !important;
    min-height: 30px !important;
    padding: 4px 7px !important;
    font-size: 10px !important;
}

/* Package information: title on row one; price and status share row two. */
.siswa-table .siswa-package-cell {
    min-width: 0 !important;
    overflow: hidden;
}
.siswa-package-summary {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    column-gap: 7px;
    row-gap: 3px;
    width: 100%;
    max-width: 100%;
}
.siswa-package-heading {
    grid-column: 1 / -1;
    display: flex !important;
    flex-wrap: wrap;
    align-items: center;
    gap: 3px 5px !important;
    min-width: 0;
}
.siswa-package-reg,
.siswa-package-level {
    padding: 2px 5px !important;
    font-size: 8px !important;
    line-height: 1.2 !important;
    flex: 0 0 auto;
}
.siswa-package-name {
    min-width: 0;
    font-size: 10px !important;
    line-height: 1.25 !important;
    font-weight: 700;
    overflow-wrap: break-word;
}
.siswa-package-meta {
    grid-column: 1;
    min-width: 0;
    color: #788681;
    font-size: 9px !important;
    line-height: 1.25 !important;
    white-space: normal;
    overflow-wrap: break-word;
}
.siswa-package-statuses {
    grid-column: 2;
    display: flex !important;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: 3px !important;
    min-width: 0;
}
.siswa-package-statuses .badge {
    padding: 3px 5px !important;
    font-size: 8px !important;
    line-height: 1.2 !important;
    white-space: nowrap !important;
}
.siswa-package-more {
    grid-column: 1 / -1;
    margin-top: 1px;
    font-size: 9px !important;
    line-height: 1.2 !important;
}
.siswa-package-empty {
    font-size: 10px !important;
}

/* Subtle row separation; avoid excessive vertical whitespace. */
.siswa-table tbody tr td {
    border-bottom: 1px solid #edf2f0 !important;
}
.siswa-table tbody tr:last-child td {
    border-bottom: 0 !important;
}

/* Below standard desktop width, allow horizontal scroll within table only. */
@media (max-width: 1279px) {
    .siswa-table-card > .table-responsive {
        overflow-x: auto !important;
        overflow-y: hidden !important;
        -webkit-overflow-scrolling: touch;
    }
    .siswa-table {
        width: 1120px !important;
        min-width: 1120px !important;
    }
    .siswa-package-summary {
        grid-template-columns: minmax(0, 1fr);
    }
    .siswa-package-heading,
    .siswa-package-meta,
    .siswa-package-statuses,
    .siswa-package-more {
        grid-column: 1 / -1;
        justify-content: flex-start;
    }
}

@media (max-width: 575px) {
    .siswa-table-card > .table-responsive {
        overflow-x: auto !important;
    }
}



/* =====================================================
   DATA SISWA V8 — SUMMARY TABLE + DEDICATED DETAIL ACTION
   Ringkasan ditampilkan di tabel; rincian lengkap berada
   pada modal Detail Siswa yang sudah tersedia.
===================================================== */
.siswa-table-summary {
    width: 100% !important;
    min-width: 1040px !important;
    table-layout: fixed !important;
    border-collapse: separate !important;
    border-spacing: 0 !important;
}
.siswa-table-summary thead th {
    padding: 12px 10px !important;
    color: #60736f !important;
    background: #f4faf8 !important;
    border-bottom: 1px solid #e5efec !important;
    font-size: 10px !important;
    font-weight: 700 !important;
    letter-spacing: .035em;
    line-height: 1.3 !important;
    text-transform: uppercase;
    white-space: normal !important;
}
.siswa-table-summary tbody td {
    padding: 12px 10px !important;
    color: #405650 !important;
    border-bottom: 1px solid #edf2f0 !important;
    font-size: 12px !important;
    line-height: 1.4 !important;
    vertical-align: middle !important;
    overflow-wrap: anywhere;
}
.siswa-table-summary tbody tr:hover td { background: #fbfefd; }
.siswa-number-cell {
    color: #879691 !important;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
.siswa-list-identity {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}
.siswa-list-avatar {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px !important;
    border-radius: 10px !important;
}
.siswa-list-identity-text {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    min-width: 0;
}
.siswa-list-code {
    display: inline-flex;
    padding: 2px 6px;
    border: 1px solid #e4eeeb;
    border-radius: 5px;
    background: #f7faf9;
    color: #647872;
    font-size: 9px;
    font-weight: 700;
    line-height: 1.25;
}
.siswa-list-identity-text strong {
    display: block;
    max-width: 100%;
    color: #203b36 !important;
    font-size: 12px !important;
    font-weight: 700;
    line-height: 1.35 !important;
    overflow-wrap: anywhere;
}
.siswa-list-identity-text small {
    color: #84938e;
    font-size: 10px;
    line-height: 1.25;
    white-space: nowrap;
}
.siswa-academic-summary {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 5px;
    min-width: 0;
}
.siswa-academic-topline {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.siswa-academic-topline .badge {
    padding: 4px 7px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 700;
}
.siswa-academic-class {
    color: #465b56;
    font-size: 11px;
    font-weight: 600;
}
.siswa-academic-school {
    display: -webkit-box;
    max-width: 100%;
    color: #788681;
    font-size: 10px;
    line-height: 1.35;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
    overflow-wrap: anywhere;
}
.siswa-history-summary {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    min-width: 0;
}
.siswa-history-count {
    color: #287e72;
    font-size: 10px;
    font-weight: 700;
    line-height: 1.3;
}
.siswa-history-latest {
    display: block;
    max-width: 100%;
    color: #5f716b;
    font-size: 10px;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.siswa-history-status {
    padding: 3px 6px !important;
    border-radius: 5px;
    font-size: 9px !important;
    line-height: 1.25;
    white-space: nowrap;
}
.siswa-package-empty {
    color: #84938e;
    font-size: 10px;
}
.siswa-status-badge {
    min-width: 66px;
    padding: 6px 8px !important;
    border-radius: 7px;
    font-size: 10px !important;
}
.siswa-row-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
}
.btn-siswa-detail {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    min-width: 68px;
    min-height: 32px;
    padding: 5px 9px !important;
    border: 1px solid #cce5df !important;
    border-radius: 8px !important;
    background: #f5fbf9 !important;
    color: #287e72 !important;
    font-size: 10px !important;
    font-weight: 700 !important;
    box-shadow: none !important;
}
.btn-siswa-detail:hover {
    border-color: #9dcfc4 !important;
    background: #eaf7f3 !important;
    color: #1f6f64 !important;
}
.siswa-table-summary .siswa-action-cell { min-width: 0 !important; }
.siswa-table-summary .btn-siswa-action-menu {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    min-width: 32px !important;
    height: 32px;
    min-height: 32px !important;
    padding: 4px !important;
    border: 1px solid #dce9e5 !important;
    border-radius: 8px !important;
    background: #fff !important;
    color: #647872 !important;
    font-size: 12px !important;
}
.siswa-table-summary .btn-siswa-action-menu::after { display: none; }
.siswa-table-summary .siswa-row-menu { min-width: 205px; }
@media (max-width: 1100px) {
    .siswa-table-summary { min-width: 1040px !important; }
    .siswa-table-card > .table-responsive {
        overflow-x: auto !important;
        overflow-y: hidden !important;
        -webkit-overflow-scrolling: touch;
    }
}
@media (max-width: 575px) {
    .siswa-table-summary { min-width: 1040px !important; }
}



/* =====================================================
   DATA SISWA V9 — COMPACT COLUMN SPACING
   Keep the summary table compact and grouped instead of
   stretching each column across the full content width.
   Detail information remains in the existing Detail modal.
===================================================== */
.siswa-table-card {
    width: 100% !important;
    max-width: 1380px !important;
    margin-left: 0 !important;
    margin-right: auto !important;
}
.siswa-table-card > .table-responsive {
    width: 100% !important;
    max-width: 100% !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    -webkit-overflow-scrolling: touch;
}
.siswa-table-summary {
    width: 1380px !important;
    min-width: 1380px !important;
    max-width: 1380px !important;
    table-layout: fixed !important;
}
.siswa-table-summary col:nth-child(1) { width: 44px !important; }
.siswa-table-summary col:nth-child(2) { width: 360px !important; }
.siswa-table-summary col:nth-child(3) { width: 370px !important; }
.siswa-table-summary col:nth-child(4) { width: 275px !important; }
.siswa-table-summary col:nth-child(5) { width: 125px !important; }
.siswa-table-summary col:nth-child(6) { width: 206px !important; }
.siswa-table-summary thead th,
.siswa-table-summary tbody td {
    padding-left: 8px !important;
    padding-right: 8px !important;
}
.siswa-table-summary thead th {
    padding-top: 10px !important;
    padding-bottom: 10px !important;
}
.siswa-table-summary tbody td {
    padding-top: 9px !important;
    padding-bottom: 9px !important;
    line-height: 1.3 !important;
}
.siswa-list-identity { gap: 8px !important; }
.siswa-list-avatar {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
}
.siswa-history-summary { gap: 3px !important; }
.siswa-row-actions { gap: 4px !important; }
.btn-siswa-detail {
    min-width: 64px !important;
    min-height: 30px !important;
    padding: 4px 7px !important;
}
.siswa-table-summary .btn-siswa-action-menu {
    width: 30px !important;
    min-width: 30px !important;
    height: 30px !important;
    min-height: 30px !important;
}
@media (max-width: 1379px) {
    .siswa-table-card { max-width: 100% !important; }
    .siswa-table-card > .table-responsive { overflow-x: auto !important; }
}



/* =====================================================
   DATA SISWA V11 — COMPACT, BALANCED COLUMN SPACING
   The summary table fills the content area on desktop,
   with tighter column proportions and left-aligned actions.
   Smaller screens scroll inside the table only.
===================================================== */
.siswa-table-card {
    width: 100% !important;
    max-width: 100% !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
    overflow: visible !important;
}

.siswa-table-card > .table-responsive {
    width: 100% !important;
    max-width: 100% !important;
    overflow-x: hidden !important;
    overflow-y: visible !important;
}

.siswa-table-summary {
    width: 100% !important;
    min-width: 0 !important;
    max-width: 100% !important;
    table-layout: fixed !important;
    border-collapse: separate !important;
    border-spacing: 0 !important;
}

/* Total 100%: No, Siswa, Akademik, Riwayat, Status, Aksi. */
.siswa-table-summary col:nth-child(1) { width: 4% !important; }
.siswa-table-summary col:nth-child(2) { width: 23% !important; }
.siswa-table-summary col:nth-child(3) { width: 22% !important; }
.siswa-table-summary col:nth-child(4) { width: 22% !important; }
.siswa-table-summary col:nth-child(5) { width: 13% !important; }
.siswa-table-summary col:nth-child(6) { width: 16% !important; }

.siswa-table-summary thead th,
.siswa-table-summary tbody td {
    box-sizing: border-box;
    padding-left: 8px !important;
    padding-right: 8px !important;
}

.siswa-table-summary thead th {
    padding-top: 11px !important;
    padding-bottom: 11px !important;
    white-space: normal !important;
    line-height: 1.25 !important;
    overflow-wrap: break-word;
}

.siswa-table-summary tbody td {
    padding-top: 10px !important;
    padding-bottom: 10px !important;
    vertical-align: middle !important;
    line-height: 1.35 !important;
    overflow-wrap: break-word;
    word-break: normal;
}

/* Keep the first four information columns naturally left-aligned. */
.siswa-table-summary thead th:nth-child(1),
.siswa-table-summary tbody td:nth-child(1) {
    text-align: center !important;
}
.siswa-table-summary thead th:nth-child(2),
.siswa-table-summary tbody td:nth-child(2),
.siswa-table-summary thead th:nth-child(3),
.siswa-table-summary tbody td:nth-child(3),
.siswa-table-summary thead th:nth-child(4),
.siswa-table-summary tbody td:nth-child(4) {
    text-align: left !important;
}

/* Status and actions align to the left edge of their cells to reduce visual gaps. */
.siswa-table-summary thead th:nth-child(5),
.siswa-table-summary tbody td:nth-child(5),
.siswa-table-summary thead th:nth-child(6),
.siswa-table-summary tbody td:nth-child(6) {
    text-align: left !important;
}
.siswa-table-summary tbody td:nth-child(5) {
    white-space: nowrap;
}
.siswa-status-badge {
    min-width: 64px;
    padding: 5px 8px !important;
    font-size: 10px !important;
}

/* Siswa identity: compact avatar, code and readable name. */
.siswa-list-identity {
    display: flex;
    align-items: center;
    gap: 8px !important;
    min-width: 0;
}
.siswa-list-avatar {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
    flex: 0 0 32px;
    border-radius: 9px !important;
}
.siswa-list-identity-text {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    min-width: 0;
}
.siswa-list-identity-text strong {
    display: block;
    max-width: 100%;
    color: #203b36 !important;
    font-size: 11px !important;
    line-height: 1.35 !important;
    overflow-wrap: anywhere;
}
.siswa-list-identity-text small {
    display: block;
    max-width: 100%;
    color: #84938e;
    font-size: 9px !important;
    line-height: 1.25;
    white-space: normal;
    overflow-wrap: anywhere;
}

/* Academic information and registration history stay compact. */
.siswa-academic-summary,
.siswa-history-summary {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    min-width: 0;
    max-width: 100%;
    gap: 3px !important;
}
.siswa-academic-topline {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 6px !important;
    min-width: 0;
}
.siswa-academic-class {
    font-size: 10px !important;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.siswa-academic-school {
    display: -webkit-box;
    max-width: 100%;
    font-size: 10px !important;
    line-height: 1.3 !important;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
    overflow-wrap: anywhere;
}
.siswa-history-count,
.siswa-history-latest {
    max-width: 100%;
    font-size: 10px !important;
    line-height: 1.3 !important;
    overflow-wrap: anywhere;
}
.siswa-history-latest {
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.siswa-history-status {
    display: inline-block;
    max-width: 100%;
    padding: 3px 6px !important;
    font-size: 9px !important;
    line-height: 1.25;
    white-space: normal !important;
}

/* The Detail and overflow buttons sit next to each other, not centered far apart. */
.siswa-row-actions {
    display: flex;
    align-items: center;
    justify-content: flex-start !important;
    gap: 5px !important;
    white-space: nowrap;
}
.btn-siswa-detail {
    min-width: 64px !important;
    min-height: 30px !important;
    padding: 4px 7px !important;
    font-size: 10px !important;
}
.siswa-table-summary .btn-siswa-action-menu {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px !important;
    min-width: 30px !important;
    height: 30px !important;
    min-height: 30px !important;
    padding: 4px !important;
    font-size: 11px !important;
}
.siswa-table-summary .btn-siswa-action-menu::after { display: none !important; }
.siswa-table-summary .siswa-action-cell { min-width: 0 !important; white-space: nowrap; }
.siswa-table-summary .siswa-row-menu { min-width: 205px; }

/* Tablet and phone: horizontal scroll belongs to the table container only. */
@media (max-width: 1199px) {
    .siswa-table-card > .table-responsive {
        overflow-x: auto !important;
        overflow-y: hidden !important;
        -webkit-overflow-scrolling: touch;
    }
    .siswa-table-summary {
        width: 1120px !important;
        min-width: 1120px !important;
        max-width: none !important;
    }
    .siswa-table-summary col:nth-child(1) { width: 48px !important; }
    .siswa-table-summary col:nth-child(2) { width: 260px !important; }
    .siswa-table-summary col:nth-child(3) { width: 245px !important; }
    .siswa-table-summary col:nth-child(4) { width: 250px !important; }
    .siswa-table-summary col:nth-child(5) { width: 135px !important; }
    .siswa-table-summary col:nth-child(6) { width: 182px !important; }
}



/* =====================================================
   DATA SISWA — WARNA KHUSUS SETIAP JENJANG
   Palet mengikuti referensi: TK-kuning, SD-merah muda,
   SMP-biru, SMA-abu, Semua Jenjang-hijau.
===================================================== */
.content-body .siswa-jenjang-badge {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    width: fit-content;
    padding: 4px 8px !important;
    border: 1px solid transparent !important;
    border-radius: 6px !important;
    font-size: 9px !important;
    font-weight: 700 !important;
    line-height: 1.2 !important;
    letter-spacing: .01em;
    white-space: nowrap;
}
.content-body .siswa-jenjang-tk {
    color: #80672f !important;
    background: #fff7e6 !important;
    border-color: #ead9ad !important;
}
.content-body .siswa-jenjang-sd {
    color: #945d63 !important;
    background: #fff0f1 !important;
    border-color: #eac7cc !important;
}
.content-body .siswa-jenjang-smp {
    color: #4a668b !important;
    background: #eef5ff !important;
    border-color: #cbdcf3 !important;
}
.content-body .siswa-jenjang-sma {
    color: #5d6870 !important;
    background: #f1f3f4 !important;
    border-color: #d4dadd !important;
}
.content-body .siswa-jenjang-all {
    color: #4b785b !important;
    background: #eaf6ee !important;
    border-color: #c8dfcf !important;
}
.content-body .siswa-jenjang-default {
    color: #55736b !important;
    background: #eff7f4 !important;
    border-color: #d5e8e1 !important;
}

</style>


<!-- =====================================
     HEADER HALAMAN
===================================== -->

<div class="page-header siswa-page-header">

    <div class="siswa-page-intro">
        <span class="siswa-page-eyebrow"></span>
        <h1 class="siswa-page-title"></h1>
    </div>

    <?php if ($can_manage_siswa): ?>
    <button
        type="button"
        class="btn btn-siswa-primary btn-add-siswa"
        data-bs-toggle="modal"
        data-bs-target="#modalTambahSiswa"
    >
        <i class="bi bi-plus-lg"></i>
        Tambah Siswa
    </button>
    <?php endif; ?>

</div>

<!-- =====================================
     PENCARIAN DAN FILTER
===================================== -->

<div class="card mb-4 border-0 shadow-sm siswa-filter-card">

    <div class="card-body">
        <div class="siswa-filter-heading">
            <div>
                <h6 class="mb-1"><i class="bi bi-search me-2"></i>Cari dan Filter Siswa</h6>
            </div>
            <?php if ($search !== '' || $filter_jenjang !== '' || $filter_paket !== '' || $filter_status !== ''): ?>
                <a href="<?= base_url('modules/siswa/index.php'); ?>" class="siswa-reset-filter">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset filter
                </a>
            <?php endif; ?>
        </div>

        <form method="GET" action="" class="siswa-filter-form">

            <div class="siswa-filter-search">
                <label class="form-label" for="siswaSearch">Pencarian</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input
                        type="text"
                        id="siswaSearch"
                        name="search"
                        class="form-control"
                        placeholder="Nama, kode siswa, sekolah, atau HP"
                        value="<?= siswa_e($search); ?>"
                    >
                </div>
            </div>

            <div class="siswa-filter-jenjang">
                <label class="form-label" for="filterJenjang">Jenjang</label>
                <select name="jenjang" id="filterJenjang" class="form-select">
                    <option value="">Semua Jenjang</option>
                    <?php foreach (['TK', 'SD', 'SMP', 'SMA'] as $jj): ?>
                        <?php if (in_array($jj, $jenjang_options_db, true) || in_array($jj, ['TK', 'SD', 'SMP', 'SMA'], true)): ?>
                            <option value="<?= $jj; ?>" <?= ($filter_jenjang === $jj) ? 'selected' : ''; ?>>
                                <?= $jj; ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="siswa-filter-paket">
                <label class="form-label" for="filterPaket">Paket Belajar</label>
                <select name="paket" id="filterPaket" class="form-select">
                    <option value="">Semua Paket Belajar</option>
                    <?php foreach ($paket_list as $pk): ?>
                        <option
                            value="<?= (int)$pk['id_paket']; ?>"
                            <?= ($filter_paket == $pk['id_paket']) ? 'selected' : ''; ?>
                        >
                            <?= siswa_e($pk['nama_paket'] . ' - ' . $pk['jenjang']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="siswa-filter-status">
                <label class="form-label" for="filterStatus">Status</label>
                <select name="status" id="filterStatus" class="form-select">
                    <option value="">Semua Status</option>
                    <option value="Aktif" <?= $filter_status === 'Aktif' ? 'selected' : ''; ?>>Aktif</option>
                    <option value="Nonaktif" <?= $filter_status === 'Nonaktif' ? 'selected' : ''; ?>>Nonaktif</option>
                </select>
            </div>

            <div class="siswa-filter-actions">
                <button type="submit" class="btn btn-siswa-primary">
                    <i class="bi bi-funnel"></i>
                    Terapkan
                </button>
            </div>

        </form>
    </div>

</div>

<!-- =====================================
     TABEL DATA SISWA — RINGKAS
     Informasi rinci tersedia melalui tombol Detail.
===================================== -->

<div class="card shadow-sm border-0 siswa-table-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <div>
            <h5 class="card-title mb-1 fw-bold text-mint-deep">
                <i class="bi bi-people me-2 text-mint"></i>Data Siswa
            </h5>
            <p class="siswa-table-caption mb-0">Ringkasan siswa terdaftar. Buka Detail untuk melihat informasi lengkap.</p>
        </div>
        <span class="siswa-total-badge"><?= number_format($total_siswa); ?> siswa</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 siswa-table siswa-table-summary">
            <colgroup>
                <col style="width:4%;">
                <col style="width:23%;">
                <col style="width:22%;">
                <col style="width:22%;">
                <col style="width:13%;">
                <col style="width:16%;">
            </colgroup>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Siswa</th>
                    <th>Informasi Akademik</th>
                    <th>Riwayat Paket</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($siswa_list)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                            Tidak ada data siswa ditemukan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = $pg['start_item']; ?>
                    <?php foreach ($siswa_list as $s): ?>
                        <?php
                        $idSid = (int)$s['id_siswa'];
                        $kodeS = $s['kode_siswa'] ?: ('S' . str_pad((string)$idSid, 3, '0', STR_PAD_LEFT));
                        $regsSiswa = $pendaftaran_by_siswa[$idSid] ?? [];
                        $cntDiterima = count(array_filter($regsSiswa, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Diterima'));
                        $cntMenunggu = count(array_filter($regsSiswa, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Menunggu'));
                        $cntDitolak  = count(array_filter($regsSiswa, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Ditolak'));
                        $latestReg = $regsSiswa[0] ?? null;
                        $latestStatus = $latestReg['status_pendaftaran'] ?? '';
                        $latestStatusClass = $latestStatus === 'Diterima'
                            ? 'bg-success-subtle text-success border border-success-subtle'
                            : ($latestStatus === 'Ditolak'
                                ? 'bg-danger-subtle text-danger border border-danger-subtle'
                                : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle');
                        $ringkasanStatusParts = [];
                        if ($cntDiterima > 0) $ringkasanStatusParts[] = $cntDiterima . ' Diterima';
                        if ($cntMenunggu > 0) $ringkasanStatusParts[] = $cntMenunggu . ' Menunggu';
                        if ($cntDitolak > 0)  $ringkasanStatusParts[] = $cntDitolak . ' Ditolak';
                        ?>
                        <tr>
                            <td class="siswa-number-cell"><?= $no++; ?></td>

                            <td>
                                <div class="siswa-list-identity">
                                    <div class="stat-icon mint siswa-list-avatar"><i class="bi bi-person-fill"></i></div>
                                    <div class="siswa-list-identity-text">
                                        <span class="siswa-list-code"><?= siswa_e($kodeS); ?></span>
                                        <strong title="<?= siswa_e($s['nama_lengkap']); ?>"><?= siswa_e($s['nama_lengkap']); ?></strong>
                                        <?php if (!empty($s['no_hp'])): ?>
                                            <small><i class="bi bi-telephone me-1"></i><?= siswa_e($s['no_hp']); ?></small>
                                        <?php else: ?>
                                            <small class="text-muted">Nomor HP belum diisi</small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <div class="siswa-academic-summary">
                                    <div class="siswa-academic-topline">
                                        <?php if (!empty($s['jenjang'])): ?>
                                            <span class="badge siswa-jenjang-badge <?= siswa_jenjang_badge_class($s['jenjang']); ?>"><?= siswa_e($s['jenjang']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($s['kelas'])): ?>
                                            <span class="siswa-academic-class"><?= siswa_e($s['kelas']); ?></span>
                                        <?php else: ?>
                                            <span class="siswa-academic-class text-muted">Kelas belum diisi</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="siswa-academic-school" title="<?= siswa_e($s['sekolah_asal'] ?? ''); ?>">
                                        <?= siswa_e($s['sekolah_asal'] ?: 'Sekolah belum diisi'); ?>
                                    </span>
                                </div>
                            </td>

                            <td>
                                <?php if (empty($regsSiswa)): ?>
                                    <span class="siswa-package-empty"><i class="bi bi-dash-circle me-1"></i>Belum ada paket</span>
                                <?php else: ?>
                                    <div class="siswa-history-summary">
                                        <span class="siswa-history-count">
                                            <i class="bi bi-journals me-1"></i><?= siswa_e(implode(' • ', $ringkasanStatusParts) ?: (count($regsSiswa) . ' pendaftaran')); ?>
                                        </span>
                                        <?php if (!empty($latestReg['nama_paket'])): ?>
                                            <span class="siswa-history-latest" title="<?= siswa_e($latestReg['nama_paket']); ?>">
                                                <?= ($latestStatus === 'Diterima' ? 'Aktif: ' : 'Terbaru: ') . siswa_e($latestReg['nama_paket']); ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($latestStatus !== ''): ?>
                                            <span class="badge <?= $latestStatusClass; ?> siswa-history-status">Status Paket: <?= siswa_e($latestStatus); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td class="text-center">
                                <?php if (($s['status_siswa'] ?? 'Aktif') === 'Aktif'): ?>
                                    <span class="badge bg-success siswa-status-badge">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary siswa-status-badge">Nonaktif</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-center siswa-action-cell">
                                <div class="siswa-row-actions">
                                    <button
                                        type="button"
                                        class="btn btn-siswa-detail"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalDetailSiswa<?= $idSid; ?>"
                                        aria-label="Lihat detail <?= siswa_e($s['nama_lengkap']); ?>"
                                    >
                                        <i class="bi bi-eye me-1"></i>Detail
                                    </button>

                                    <?php if ($can_manage_siswa): ?>
                                        <div class="dropdown">
                                            <button
                                                type="button"
                                                class="btn btn-siswa-action-menu dropdown-toggle"
                                                data-bs-toggle="dropdown"
                                                data-bs-popper-config='{"strategy":"fixed"}'
                                                aria-expanded="false"
                                                aria-label="Kelola <?= siswa_e($s['nama_lengkap']); ?>"
                                            >
                                                <i class="bi bi-three-dots"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end siswa-row-menu">
                                                <li>
                                                    <button
                                                        type="button"
                                                        class="dropdown-item btn-tambah-paket-row"
                                                        data-id-siswa="<?= $idSid; ?>"
                                                        data-nama-siswa="<?= siswa_e($kodeS . ' - ' . $s['nama_lengkap']); ?>"
                                                        data-jenjang="<?= siswa_e($s['jenjang'] ?? ''); ?>"
                                                    >
                                                        <i class="bi bi-journal-plus me-2"></i>Tambah paket belajar
                                                    </button>
                                                </li>
                                                <?php if (!empty($s['id_pendaftaran'])): ?>
                                                    <li>
                                                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalVerifikasiSiswa<?= $idSid; ?>">
                                                            <i class="bi bi-patch-check me-2"></i>Verifikasi pendaftaran
                                                        </button>
                                                    </li>
                                                <?php endif; ?>
                                                <li>
                                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalEditSiswa<?= $idSid; ?>">
                                                        <i class="bi bi-pencil me-2"></i>Edit data siswa
                                                    </button>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button
                                                        type="button"
                                                        class="dropdown-item <?= (($s['status_siswa'] ?? 'Aktif') === 'Aktif') ? 'text-danger' : 'text-success'; ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalStatusSiswa<?= $idSid; ?>"
                                                    >
                                                        <?php if (($s['status_siswa'] ?? 'Aktif') === 'Aktif'): ?>
                                                            <i class="bi bi-person-x me-2"></i>Nonaktifkan siswa
                                                        <?php else: ?>
                                                            <i class="bi bi-person-check me-2"></i>Aktifkan kembali
                                                        <?php endif; ?>
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pg['total_rows'] > 0): ?>
        <div class="card-footer bg-white">
            <?= render_pagination($pg['total_rows'], $pg['per_page'], $pg['current'], [
                'search'  => $search,
                'jenjang' => $filter_jenjang,
                'paket'   => $filter_paket,
                'status'  => $filter_status,
            ]); ?>
        </div>
    <?php endif; ?>
</div>

<!-- =====================================
     MODAL DETAIL, EDIT, DAN STATUS
===================================== -->

<?php foreach ($siswa_list as $s): ?>

    <?php $id = (int)$s['id_siswa']; ?>

    <!-- MODAL DETAIL -->

    <div
        class="modal fade"
        id="modalDetailSiswa<?= $id; ?>"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered modal-lg">

            <div class="modal-content">

                <div class="modal-header siswa-modal-header">

                    <h5 class="modal-title">
                        <i class="bi bi-person-lines-fill me-2"></i>
                        Detail Siswa
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <div class="modal-body">

                    <div class="text-center mb-4">

                        <div
                            class="stat-icon mint mx-auto mb-2"
                            style="width:60px;height:60px;font-size:1.8rem;"
                        >
                            <i class="bi bi-person"></i>
                        </div>

                        <h5 class="fw-bold mb-1">
                            <?= siswa_e($s['nama_lengkap']); ?>
                        </h5>

                        <?php $kodeSDet = $s['kode_siswa'] ?: ('S' . str_pad((string)$id, 3, '0', STR_PAD_LEFT)); ?>
                        <span class="badge bg-dark-subtle text-dark border me-1">
                            <?= siswa_e($kodeSDet); ?>
                        </span>
                        <span class="badge bg-light text-dark border">
                            <?= siswa_e($s['nomor_registrasi'] ?? 'Belum terdaftar'); ?>
                        </span>

                        <div class="mt-2">
                            <?php if (($s['status_siswa'] ?? 'Aktif') === 'Aktif'): ?>
                                <span class="badge bg-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Nonaktif</span>
                            <?php endif; ?>
                            <?php if (!empty($s['jenjang'])): ?>
                                <span class="badge siswa-jenjang-badge <?= siswa_jenjang_badge_class($s['jenjang']); ?> ms-1"><?= siswa_e($s['jenjang']); ?></span>
                            <?php endif; ?>
                        </div>

                    </div>

                    <h6 class="fw-bold text-mint-deep mb-2">
                        Data Siswa
                    </h6>

                    <ul class="list-group list-group-flush small mb-4">

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">ID Siswa</span>
                            <span class="siswa-detail-value"><?= siswa_e($kodeSDet); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Jenjang Pendidikan</span>
                            <span class="siswa-detail-value">
                                <?php if (!empty($s['jenjang'])): ?>
                                    <span class="badge siswa-jenjang-badge <?= siswa_jenjang_badge_class($s['jenjang']); ?>"><?= siswa_e($s['jenjang']); ?></span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Kategori Sekolah</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['kategori_sekolah'] ?: '-'); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Alamat Rumah</span>
                            <span class="siswa-detail-value"><?= nl2br(siswa_e($s['alamat_rumah'])); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Sekolah Asal</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['sekolah_asal']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Kelas</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['kelas']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Agama</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['agama']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Tempat Lahir</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['tempat_lahir']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Tanggal Lahir</span>
                            <span class="siswa-detail-value"><?= format_tanggal($s['tanggal_lahir']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">No. HP</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['no_hp']); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">No. Rumah</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['no_rumah'] ?: '-'); ?></span>
                        </li>

                        <?php
                            $detJamMasuk = substr((string)($s['jam_sekolah_mulai'] ?? '07:00:00'), 0, 5);
                            $detJamPulang = substr((string)($s['jam_pulang_sekolah'] ?? '12:30:00'), 0, 5);
                            $detJamJumat = substr((string)($s['jam_pulang_jumat'] ?? '11:30:00'), 0, 5);
                            $detSekSabtu = !empty($s['sekolah_sabtu']);
                            $detJamSabtu = substr((string)($s['jam_pulang_sabtu'] ?? '11:30:00'), 0, 5);
                            $detJeda = isset($s['jeda_perjalanan_menit']) ? (int)$s['jeda_perjalanan_menit'] : 30;
                        ?>
                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Jam Sekolah Reguler</span>
                            <span class="siswa-detail-value">
                                <?= siswa_e($detJamMasuk . ' – ' . $detJamPulang); ?> WITA
                                (Jumat <?= siswa_e($detJamJumat); ?>;
                                <?= $detSekSabtu ? 'Sabtu s.d. ' . siswa_e($detJamSabtu) : 'Sabtu Libur'; ?>)
                            </span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Jeda Perjalanan Sekolah &rarr; Les</span>
                            <span class="siswa-detail-value"><?= $detJeda; ?> menit</span>
                        </li>

                    </ul>

                    <h6 class="fw-bold text-mint-deep mb-2">
                        Data Orang Tua
                    </h6>

                    <ul class="list-group list-group-flush small mb-4">

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Nama Ayah</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['nama_ayah'] ?? '-'); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Nama Ibu</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['nama_ibu'] ?? '-'); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">No. HP Ayah</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['no_hp_ayah'] ?? '-'); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">No. HP Ibu</span>
                            <span class="siswa-detail-value"><?= siswa_e($s['no_hp_ibu'] ?? '-'); ?></span>
                        </li>

                        <li class="list-group-item d-flex justify-content-between gap-3">
                            <span class="siswa-detail-label">Alamat Orang Tua</span>
                            <span class="siswa-detail-value"><?= nl2br(siswa_e($s['alamat_orang_tua'] ?? '-')); ?></span>
                        </li>

                    </ul>

                    <?php
                    $regsDet = $pendaftaran_by_siswa[$id] ?? [];
                    $regsDetDiterima = array_values(array_filter($regsDet, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Diterima'));
                    $regsDetMenunggu = array_values(array_filter($regsDet, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Menunggu'));
                    ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mt-2">
                        <h6 class="fw-bold text-mint-deep mb-0">
                            Riwayat Pendaftaran &amp; Paket Belajar (<?= count($regsDet); ?> Pendaftaran)
                        </h6>
                        <div class="d-flex flex-wrap gap-1">
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <?= count($regsDetDiterima); ?> Paket Sedang Diikuti (Diterima)
                            </span>
                            <?php if (count($regsDetMenunggu) > 0): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                    <?= count($regsDetMenunggu); ?> Menunggu
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (empty($regsDet)): ?>
                        <div class="alert alert-light border small mb-0">Belum ada data pendaftaran paket.</div>
                    <?php else: ?>
                        <?php foreach ($regsDet as $rd): ?>
                            <?php
                            $stRd = $rd['status_pendaftaran'] ?? 'Menunggu';
                            $clsRd = $stRd === 'Diterima'
                                ? 'bg-success'
                                : ($stRd === 'Menunggu' ? 'bg-warning text-dark' : 'bg-danger');
                            ?>
                            <ul class="list-group list-group-flush small border rounded mb-2">
                                <li class="list-group-item d-flex justify-content-between align-items-center gap-3 bg-light">
                                    <span class="siswa-detail-label fw-bold">
                                        <?= siswa_e($rd['nomor_registrasi']); ?>
                                        <span class="badge <?= $clsRd; ?> ms-1"><?= siswa_e($stRd); ?></span>
                                    </span>
                                    <span class="siswa-detail-value">
                                        <?= siswa_e($rd['nama_paket'] ?? '-'); ?>
                                        <?php if (!empty($rd['jenjang_paket'])): ?>
                                            <span class="badge siswa-jenjang-badge <?= siswa_jenjang_badge_class($rd['jenjang_paket']); ?>"><?= siswa_e($rd['jenjang_paket']); ?></span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span class="siswa-detail-label">Tanggal / Periode</span>
                                    <span class="siswa-detail-value">
                                        <?= !empty($rd['tanggal_pendaftaran']) ? format_tanggal($rd['tanggal_pendaftaran']) : '-'; ?>
                                        <?= !empty($rd['periode']) ? '(' . siswa_e($rd['periode']) . ')' : ''; ?>
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span class="siswa-detail-label">Harga &amp; Program</span>
                                    <span class="siswa-detail-value">
                                        <?= format_rupiah($rd['harga'] ?? 0); ?> &bull; <?= siswa_e($rd['jenis_program'] ?? '-'); ?>
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span class="siswa-detail-label">Status Pendaftaran</span>
                                    <span class="siswa-detail-value">
                                        <span class="badge <?= $clsRd; ?>"><?= siswa_e($stRd); ?></span>
                                        <?php if ($stRd === 'Diterima'): ?>
                                            <span class="text-success small ms-1">(Aktif Diikuti)</span>
                                        <?php elseif ($stRd === 'Menunggu'): ?>
                                            <span class="text-muted small ms-1">(Belum Resmi Diikuti)</span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span class="siswa-detail-label">Kelas &amp; Jadwal Resmi</span>
                                    <span class="siswa-detail-value">
                                        <?php if ($stRd === 'Diterima' && !empty($rd['is_penempatan_sah']) && !empty($rd['nama_kelas'])): ?>
                                            <?= siswa_e($rd['nama_kelas']); ?>
                                            <?php if (!empty($rd['jadwal_hari'])): ?>
                                                &bull; <?= siswa_e($rd['jadwal_hari'] . ' ' . substr((string)$rd['jam_mulai'], 0, 5) . '-' . substr((string)$rd['jam_selesai'], 0, 5)); ?> WITA
                                                <?= !empty($rd['nama_tutor']) ? ' &bull; ' . siswa_e($rd['nama_tutor']) : ''; ?>
                                                <?= !empty($rd['nama_ruangan']) ? ' &bull; ' . siswa_e($rd['nama_ruangan']) : ''; ?>
                                            <?php else: ?>
                                                &bull; <span class="text-warning-emphasis">Belum dijadwalkan</span>
                                            <?php endif; ?>
                                        <?php elseif ($stRd === 'Diterima'): ?>
                                            <span class="text-muted">Menunggu penempatan kelas oleh Admin</span>
                                        <?php elseif ($stRd === 'Menunggu'): ?>
                                            <span class="text-muted">Belum ditempatkan (menunggu verifikasi)</span>
                                        <?php else: ?>
                                            <span class="text-muted">Tidak ditempatkan</span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-center gap-3">
                                    <span class="siswa-detail-label">Bukti Siswa Aktif (PNG)</span>
                                    <span class="siswa-detail-value">
                                        <?= siswa_e($rd['status_dokumen'] ?? 'Belum Diunggah'); ?>
                                        <?php if (!empty($rd['bukti_siswa_aktif'])): ?>
                                            <a href="<?= base_url('modules/pendaftaran/lihat_bukti.php?id=' . (int)$rd['id_pendaftaran']); ?>" target="_blank" class="ms-2 badge bg-primary text-decoration-none">Lihat PNG</a>
                                        <?php endif; ?>
                                        <?php if ($can_manage_siswa): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-success ms-2 py-0 px-2 btn-open-verify-reg"
                                                    style="font-size:11px;"
                                                    data-id-siswa="<?= $id; ?>"
                                                    data-id-pendaftaran="<?= (int)$rd['id_pendaftaran']; ?>">
                                                <i class="bi bi-patch-check me-1"></i>Verifikasi
                                            </button>
                                        <?php endif; ?>
                                    </span>
                                </li>
                            </ul>
                        <?php endforeach; ?>
                    <?php endif; ?>

                </div>

                <div class="modal-footer siswa-modal-footer">

                    <button
                        type="button"
                        class="btn btn-siswa-secondary"
                        data-bs-dismiss="modal"
                    >
                        Tutup
                    </button>

                </div>

            </div>

        </div>

    </div>

    <!-- MODAL EDIT -->
    <?php if ($can_manage_siswa): ?>

    <div
        class="modal fade"
        id="modalEditSiswa<?= $id; ?>"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-lg modal-dialog-centered">

            <div class="modal-content">

                <form
                    action="<?= base_url('modules/siswa/edit.php'); ?>"
                    method="POST"
                >

                    <input type="hidden" name="id_siswa" value="<?= $id; ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= siswa_e($_SESSION['csrf_siswa']); ?>"
                    >

                    <div class="modal-header siswa-modal-header">

                        <h5 class="modal-title">
                            <i class="bi bi-pencil-square me-2"></i>
                            Edit Data Siswa
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>

                    </div>

                    <div class="modal-body">

                        <h6 class="fw-bold text-mint-deep mb-3">
                            Data Siswa
                        </h6>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">Nama Lengkap</label>
                                <input
                                    type="text"
                                    name="nama_lengkap"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= siswa_e($s['nama_lengkap']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Jenjang Pendidikan</label>
                                <select name="jenjang" class="form-select siswa-jenjang-select" data-target-kat="edit_kat_<?= $id; ?>" data-target-lain="edit_lain_wrap_<?= $id; ?>" data-target-paket="edit_<?= $id; ?>_id_paket" required>
                                    <option value="">Pilih Jenjang</option>
                                    <?php foreach (['SD', 'SMP', 'SMA', 'TK'] as $jEdit): ?>
                                        <option value="<?= $jEdit; ?>" <?= (($s['jenjang'] ?? '') === $jEdit) ? 'selected' : ''; ?>><?= $jEdit; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Kategori Sekolah</label>
                                <?php $curKat = $s['kategori_sekolah'] ?? ''; $curJen = $s['jenjang'] ?? ''; ?>
                                <select name="kategori_sekolah" id="edit_kat_<?= $id; ?>" class="form-select siswa-kat-select" data-target-lain="edit_lain_wrap_<?= $id; ?>" data-target-sek="edit_sek_<?= $id; ?>">
                                    <option value="">Pilih Kategori / Sekolah</option>
                                    <?php foreach (($schoolOptionsMap[$curJen] ?? []) as $optK): ?>
                                        <option value="<?= siswa_e($optK); ?>" <?= ($curKat === $optK) ? 'selected' : ''; ?>><?= siswa_e($optK); ?></option>
                                    <?php endforeach; ?>
                                    <?php if ($curKat !== '' && !in_array($curKat, ($schoolOptionsMap[$curJen] ?? []), true)): ?>
                                        <option value="<?= siswa_e($curKat); ?>" selected><?= siswa_e($curKat); ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Sekolah Asal</label>
                                <input
                                    type="text"
                                    name="sekolah_asal"
                                    id="edit_sek_<?= $id; ?>"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= siswa_e($s['sekolah_asal']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-12 <?= ($curKat === 'Lainnya') ? '' : 'd-none'; ?>" id="edit_lain_wrap_<?= $id; ?>">
                                <label class="form-label">Nama Sekolah / Kategori Lainnya</label>
                                <input
                                    type="text"
                                    name="asal_sekolah_lainnya"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= ($curKat === 'Lainnya') ? siswa_e($s['sekolah_asal']) : ''; ?>"
                                    placeholder="Isi nama sekolah atau kategori lainnya"
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Kelas</label>
                                <input
                                    type="text"
                                    name="kelas"
                                    class="form-control"
                                    maxlength="30"
                                    value="<?= siswa_e($s['kelas']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Agama</label>
                                <input
                                    type="text"
                                    name="agama"
                                    class="form-control"
                                    maxlength="30"
                                    value="<?= siswa_e($s['agama']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Tempat Lahir</label>
                                <input
                                    type="text"
                                    name="tempat_lahir"
                                    class="form-control"
                                    maxlength="100"
                                    value="<?= siswa_e($s['tempat_lahir']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Tanggal Lahir</label>
                                <input
                                    type="date"
                                    name="tanggal_lahir"
                                    class="form-control"
                                    value="<?= siswa_e($s['tanggal_lahir']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">No. HP</label>
                                <input
                                    type="text"
                                    name="no_hp"
                                    class="form-control"
                                    maxlength="20"
                                    value="<?= siswa_e($s['no_hp']); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">No. Rumah</label>
                                <input
                                    type="text"
                                    name="no_rumah"
                                    class="form-control"
                                    maxlength="20"
                                    value="<?= siswa_e($s['no_rumah'] ?? ''); ?>"
                                >
                            </div>

                            <div class="col-12">
                                <label class="form-label">Alamat Rumah</label>
                                <textarea
                                    name="alamat_rumah"
                                    class="form-control"
                                    rows="2"
                                    required
                                ><?= siswa_e($s['alamat_rumah']); ?></textarea>
                            </div>

                        </div>

                        <hr>

                        <h6 class="fw-bold text-mint-deep mb-2">
                            Jadwal Sekolah Reguler &amp; Jeda Perjalanan
                        </h6>
                        <p class="small text-muted mb-3">
                            Digunakan algoritma CSP + Backtracking untuk memastikan jadwal les tidak bentrok dengan jam pulang sekolah dan waktu perjalanan siswa.
                        </p>
                        <?php
                            $edMasuk = substr((string)($s['jam_sekolah_mulai'] ?? '07:00:00'), 0, 5);
                            $edPulang = substr((string)($s['jam_pulang_sekolah'] ?? '12:30:00'), 0, 5);
                            $edJumat = substr((string)($s['jam_pulang_jumat'] ?? '11:30:00'), 0, 5);
                            $edSabtuOn = !empty($s['sekolah_sabtu']);
                            $edSabtuJam = substr((string)($s['jam_pulang_sabtu'] ?? '11:30:00'), 0, 5);
                            $edJeda = isset($s['jeda_perjalanan_menit']) ? (int)$s['jeda_perjalanan_menit'] : 30;
                        ?>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Jam Masuk Sekolah</label>
                                <input type="time" name="jam_sekolah_mulai" class="form-control" value="<?= siswa_e($edMasuk ?: '07:00'); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pulang (Senin–Kamis)</label>
                                <input type="time" name="jam_pulang_sekolah" class="form-control" value="<?= siswa_e($edPulang ?: '12:30'); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pulang Hari Jumat</label>
                                <input type="time" name="jam_pulang_jumat" class="form-control" value="<?= siswa_e($edJumat ?: '11:30'); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Sekolah Hari Sabtu</label>
                                <select name="sekolah_sabtu" class="form-select">
                                    <option value="0" <?= !$edSabtuOn ? 'selected' : ''; ?>>Tidak (Libur Sabtu)</option>
                                    <option value="1" <?= $edSabtuOn ? 'selected' : ''; ?>>Ya, Masuk Sabtu</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pulang Hari Sabtu</label>
                                <input type="time" name="jam_pulang_sabtu" class="form-control" value="<?= siswa_e($edSabtuJam ?: '11:30'); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Jeda Perjalanan (Menit)</label>
                                <input type="number" name="jeda_perjalanan_menit" class="form-control" min="0" max="180" step="5" value="<?= $edJeda; ?>" required>
                            </div>
                        </div>

                        <hr>

                        <h6 class="fw-bold text-mint-deep mb-3">
                            Data Orang Tua
                        </h6>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">Nama Ayah</label>
                                <input
                                    type="text"
                                    name="nama_ayah"
                                    class="form-control"
                                    value="<?= siswa_e($s['nama_ayah'] ?? ''); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Nama Ibu</label>
                                <input
                                    type="text"
                                    name="nama_ibu"
                                    class="form-control"
                                    value="<?= siswa_e($s['nama_ibu'] ?? ''); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">No. HP Ayah</label>
                                <input
                                    type="text"
                                    name="no_hp_ayah"
                                    class="form-control"
                                    maxlength="20"
                                    value="<?= siswa_e($s['no_hp_ayah'] ?? ''); ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">No. HP Ibu</label>
                                <input
                                    type="text"
                                    name="no_hp_ibu"
                                    class="form-control"
                                    maxlength="20"
                                    value="<?= siswa_e($s['no_hp_ibu'] ?? ''); ?>"
                                    required
                                >
                            </div>

                            <div class="col-12">
                                <label class="form-label">Alamat Rumah Orang Tua</label>
                                <textarea
                                    name="alamat_orang_tua"
                                    class="form-control"
                                    rows="2"
                                    required
                                ><?= siswa_e($s['alamat_orang_tua'] ?? ''); ?></textarea>
                            </div>

                        </div>

                        <hr>

                        <h6 class="fw-bold text-mint-deep mb-3">
                            Data Pendaftaran
                        </h6>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">Tanggal Pendaftaran</label>
                                <input
                                    type="date"
                                    name="tanggal_pendaftaran"
                                    class="form-control"
                                    value="<?= siswa_e($s['tanggal_pendaftaran'] ?? date('Y-m-d')); ?>"
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Paket Belajar</label>
                                <?php $editJenjangNorm = normalize_jenjang_pendidikan($s['jenjang'] ?? ''); ?>
                                <select name="id_paket"
                                        id="edit_<?= $id; ?>_id_paket"
                                        class="form-select siswa-paket-select"
                                        data-mode="edit"
                                        data-initial-paket="<?= (int)($s['id_paket'] ?? 0); ?>"
                                        data-target-prefix="edit_<?= $id; ?>">
                                    <option value=""><?= $editJenjangNorm !== '' ? 'Pilih Paket (' . $editJenjangNorm . ')' : 'Pilih Jenjang Terlebih Dahulu' ?></option>

                                    <?php foreach ($paket_list as $pk): ?>
                                        <?php if ($editJenjangNorm !== '' && is_paket_allowed_for_student_jenjang($editJenjangNorm, (string)($pk['jenjang'] ?? ''))): ?>
                                            <option
                                                value="<?= (int)$pk['id_paket']; ?>"
                                                <?= ((string)($s['id_paket'] ?? '') === (string)$pk['id_paket']) ? 'selected' : ''; ?>
                                            >
                                                <?= siswa_e($pk['nama_paket'] . ' - ' . $pk['jenjang']); ?>
                                                (<?= format_rupiah($pk['harga']); ?>)
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Jenis Program</label>
                                <select name="jenis_program" id="edit_<?= $id; ?>_jenis_program" class="form-select">
                                    <option value="Reguler" <?= ($s['jenis_program'] ?? '') === 'Reguler' ? 'selected' : ''; ?>>
                                        Reguler
                                    </option>
                                    <option value="Privat" <?= ($s['jenis_program'] ?? '') === 'Privat' ? 'selected' : ''; ?>>
                                        Privat
                                    </option>
                                </select>
                            </div>

                            <div class="col-12 d-none" id="edit_<?= $id; ?>_jadwal_wrap">
                                <label class="form-label">Jadwal Tersedia dari Paket (Otomatis)</label>
                                <select name="id_jadwal" id="edit_<?= $id; ?>_id_jadwal" class="form-select siswa-jadwal-select" data-target-prefix="edit_<?= $id; ?>"></select>
                                <small class="text-muted" id="edit_<?= $id; ?>_jadwal_note"></small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Pilihan Hari Belajar</label>
                                <input
                                    type="text"
                                    name="pilihan_hari"
                                    id="edit_<?= $id; ?>_pilihan_hari"
                                    class="form-control"
                                    placeholder="Contoh: Senin, Rabu, Jumat"
                                    value="<?= siswa_e($s['pilihan_hari'] ?? ''); ?>"
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Pilihan Jam Belajar</label>
                                <input
                                    type="time"
                                    name="pilihan_jam"
                                    id="edit_<?= $id; ?>_pilihan_jam"
                                    class="form-control"
                                    value="<?= siswa_e(substr((string)($s['pilihan_jam'] ?? ''), 0, 5)); ?>"
                                >
                            </div>

                        </div>

                    </div>

                    <div class="modal-footer siswa-modal-footer">

                        <button
                            type="button"
                            class="btn btn-siswa-secondary"
                            data-bs-dismiss="modal"
                        >
                            Batal
                        </button>

                        <button type="submit" class="btn btn-siswa-primary">
                            <i class="bi bi-save"></i>
                            Simpan Perubahan
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    <!-- MODAL UBAH STATUS SISWA -->

    <?php $isAktif = (($s['status_siswa'] ?? 'Aktif') === 'Aktif'); ?>

    <div
        class="modal fade"
        id="modalStatusSiswa<?= $id; ?>"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form
                    action="<?= base_url('modules/siswa/status.php'); ?>"
                    method="POST"
                >

                    <input type="hidden" name="id_siswa" value="<?= $id; ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= siswa_e($_SESSION['csrf_siswa']); ?>"
                    >

                    <input
                        type="hidden"
                        name="aksi"
                        value="<?= $isAktif ? 'nonaktifkan' : 'aktifkan'; ?>"
                    >

                    <div class="modal-header siswa-modal-header">

                        <h5 class="modal-title">

                            <?php if ($isAktif): ?>
                                <i class="bi bi-person-x me-2 text-danger"></i>
                                Nonaktifkan Siswa
                            <?php else: ?>
                                <i class="bi bi-person-check me-2 text-success"></i>
                                Aktifkan Kembali Siswa
                            <?php endif; ?>

                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>

                    </div>

                    <div class="modal-body">

                        <?php if ($isAktif): ?>
                            Apakah kamu yakin ingin menonaktifkan siswa ini?
                        <?php else: ?>
                            Apakah kamu yakin ingin mengaktifkan kembali siswa ini?
                        <?php endif; ?>

                        <div class="mt-3 p-3 rounded bg-light">

                            <strong>
                                <?= siswa_e($s['nama_lengkap']); ?>
                            </strong>

                            <div class="small text-muted">
                                <?= siswa_e($s['sekolah_asal']); ?>
                            </div>

                            <div class="mt-2">

                                Status saat ini:

                                <?php if ($isAktif): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Nonaktif</span>
                                <?php endif; ?>

                            </div>

                        </div>

                        <p class="small text-muted mt-3 mb-0">

                            <?php if ($isAktif): ?>
                                Data siswa, riwayat pendaftaran, dan pembayaran
                                tetap tersimpan. Siswa hanya akan diubah
                                statusnya menjadi Nonaktif.
                            <?php else: ?>
                                Status siswa akan dikembalikan menjadi Aktif.
                                Data dan riwayat sebelumnya tetap tersimpan.
                            <?php endif; ?>

                        </p>

                    </div>

                    <div class="modal-footer siswa-modal-footer">

                        <button
                            type="button"
                            class="btn btn-siswa-secondary"
                            data-bs-dismiss="modal"
                        >
                            Batal
                        </button>

                        <?php if ($isAktif): ?>

                            <button type="submit" class="btn btn-siswa-danger">
                                <i class="bi bi-person-x me-1"></i>
                                Ya, Nonaktifkan
                            </button>

                        <?php else: ?>

                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-person-check me-1"></i>
                                Ya, Aktifkan
                            </button>

                        <?php endif; ?>

                    </div>

                </form>

            </div>

        </div>

    </div>

    <?php if (!empty($regsDet)): ?>
    <!-- MODAL VERIFIKASI PENDAFTARAN & PENEMPATAN KELAS -->
    <?php
    // Prioritaskan pendaftaran Menunggu sebagai pilihan awal saat membuka modal verifikasi
    $defaultRegVerif = $regsDet[0];
    foreach ($regsDet as $rCand) {
        if (($rCand['status_pendaftaran'] ?? '') === 'Menunggu') {
            $defaultRegVerif = $rCand;
            break;
        }
    }
    $id_paket_siswa = (int)($defaultRegVerif['id_paket'] ?? 0);
    $opsi_kelas_siswa = $kelas_by_paket[$id_paket_siswa] ?? [];
    $regsVerifPayload = [];
    foreach ($regsDet as $rVer) {
        $regsVerifPayload[(int)$rVer['id_pendaftaran']] = [
            'id_pendaftaran'           => (int)$rVer['id_pendaftaran'],
            'nomor_registrasi'         => $rVer['nomor_registrasi'],
            'id_paket'                 => (int)$rVer['id_paket'],
            'nama_paket'               => $rVer['nama_paket'] ?? '-',
            'jenjang'                  => $rVer['jenjang_paket'] ?? ($s['jenjang'] ?? '-'),
            'jenis_program'            => $rVer['jenis_program'] ?? '-',
            'pilihan_hari'             => $rVer['pilihan_hari'] ?? '-',
            'pilihan_jam'              => !empty($rVer['pilihan_jam']) ? date('H:i', strtotime($rVer['pilihan_jam'])) . ' WITA' : '',
            'status_pendaftaran'       => $rVer['status_pendaftaran'] ?? 'Menunggu',
            'status_dokumen'           => $rVer['status_dokumen'] ?? 'Belum Diunggah',
            'alasan_penolakan_dokumen' => $rVer['alasan_penolakan_dokumen'] ?? '',
            'bukti_url'                => !empty($rVer['bukti_siswa_aktif']) ? base_url('modules/pendaftaran/lihat_bukti.php?id=' . (int)$rVer['id_pendaftaran']) : '',
            'id_kelas'                 => !empty($rVer['id_kelas']) ? (int)$rVer['id_kelas'] : '',
            'nama_kelas'               => !empty($rVer['nama_kelas']) ? $rVer['nama_kelas'] : 'Belum ditempatkan',
        ];
    }
    ?>
    <div class="modal fade" id="modalVerifikasiSiswa<?= $id; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="<?= base_url('modules/siswa/status.php'); ?>"
                      method="POST"
                      data-confirm="Simpan verifikasi pendaftaran dan penempatan kelas untuk <?= siswa_e($s['nama_lengkap']); ?>?"
                      data-confirm-title="Konfirmasi Verifikasi Pendaftaran"
                      data-confirm-ok="Ya, Simpan"
                      data-confirm-icon="question">
                    <input type="hidden" name="csrf_token" value="<?= siswa_e($_SESSION['csrf_siswa']); ?>">
                    <input type="hidden" name="aksi" value="verifikasi_pendaftaran">
                    <input type="hidden" name="id_siswa" value="<?= $id; ?>">

                    <div class="modal-header siswa-modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-patch-check me-2"></i>
                            Verifikasi Pendaftaran &amp; Penempatan
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Pilih Pendaftaran / Paket</label>
                            <select name="id_pendaftaran"
                                    id="verif_reg_select_<?= $id; ?>"
                                    class="form-select select-verifikasi-reg"
                                    data-id-siswa="<?= $id; ?>"
                                    data-regs="<?= siswa_e(json_encode($regsVerifPayload, JSON_UNESCAPED_UNICODE)); ?>"
                                    required>
                                <?php foreach ($regsDet as $rOpt): ?>
                                    <option value="<?= (int)$rOpt['id_pendaftaran']; ?>" <?= ((int)$rOpt['id_pendaftaran'] === (int)$defaultRegVerif['id_pendaftaran']) ? 'selected' : ''; ?>>
                                        <?= siswa_e($rOpt['nomor_registrasi'] . ' - ' . ($rOpt['nama_paket'] ?? '-') . ' (' . ($rOpt['status_pendaftaran'] ?? 'Menunggu') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="p-3 rounded mb-3" style="background:#E8FDFF;border:1px solid #bcece4;">
                            <div class="fw-bold text-dark"><?= siswa_e($s['nama_lengkap']); ?></div>
                            <div class="small text-muted" id="verif_info_paket_<?= $id; ?>">
                                Paket: <strong><?= siswa_e($defaultRegVerif['nama_paket'] ?? '-'); ?></strong> (<?= siswa_e($defaultRegVerif['jenjang_paket'] ?? ($s['jenjang'] ?? '-')); ?> &bull; <?= siswa_e($defaultRegVerif['jenis_program'] ?? '-'); ?>)
                            </div>
                            <div class="small text-muted" id="verif_info_jadwal_<?= $id; ?>">
                                Preferensi Jadwal: <strong><?= siswa_e($defaultRegVerif['pilihan_hari'] ?? '-'); ?></strong>
                                <?= !empty($defaultRegVerif['pilihan_jam']) ? date('H:i', strtotime($defaultRegVerif['pilihan_jam'])) . ' WITA' : ''; ?>
                            </div>
                            <div class="small text-muted" id="verif_info_kelas_<?= $id; ?>">
                                Kelas Resmi Saat Ini: <strong><?= siswa_e(!empty($defaultRegVerif['nama_kelas']) ? $defaultRegVerif['nama_kelas'] : 'Belum ditempatkan'); ?></strong>
                            </div>
                        </div>

                        <div class="mb-3 text-center <?= !empty($defaultRegVerif['bukti_siswa_aktif']) ? '' : 'd-none'; ?>" id="verif_bukti_wrap_<?= $id; ?>">
                            <label class="form-label d-block text-start">Bukti Status Siswa Aktif (PNG)</label>
                            <img id="verif_bukti_img_<?= $id; ?>"
                                 src="<?= !empty($defaultRegVerif['bukti_siswa_aktif']) ? base_url('modules/pendaftaran/lihat_bukti.php?id=' . (int)$defaultRegVerif['id_pendaftaran']) : ''; ?>"
                                 alt="Bukti Siswa Aktif" class="img-thumbnail" style="max-height:170px;">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Status Dokumen Siswa Aktif</label>
                            <select name="status_dokumen" id="verif_status_dok_<?= $id; ?>" class="form-select select-status-dok-siswa" data-target="alasanDokSiswa<?= $id; ?>">
                                <?php foreach (['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'] as $sdS): ?>
                                    <option value="<?= $sdS; ?>" <?= (($defaultRegVerif['status_dokumen'] ?? 'Belum Diunggah') === $sdS) ? 'selected' : ''; ?>><?= $sdS; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3 <?= (($defaultRegVerif['status_dokumen'] ?? '') === 'Ditolak') ? '' : 'd-none'; ?>" id="alasanDokSiswa<?= $id; ?>">
                            <label class="form-label text-danger">Alasan Penolakan Dokumen</label>
                            <textarea name="alasan_penolakan_dokumen" id="verif_alasan_dok_<?= $id; ?>" class="form-control" rows="2" placeholder="Alasan penolakan jika dokumen ditolak..."><?= siswa_e($defaultRegVerif['alasan_penolakan_dokumen'] ?? ''); ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Status Pendaftaran</label>
                            <select name="status_pendaftaran" id="verif_status_reg_<?= $id; ?>" class="form-select select-verif-status" data-id-siswa="<?= $id; ?>" required>
                                <option value="Menunggu" <?= ($defaultRegVerif['status_pendaftaran'] ?? '') === 'Menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                <option value="Diterima" <?= ($defaultRegVerif['status_pendaftaran'] ?? '') === 'Diterima' ? 'selected' : ''; ?>>Diterima</option>
                                <option value="Ditolak" <?= ($defaultRegVerif['status_pendaftaran'] ?? '') === 'Ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                            </select>
                        </div>

                        <div class="mb-2" id="verif_kelas_wrap_<?= $id; ?>">
                            <label class="form-label">Tempatkan ke Kelas (Sesuai Paket)</label>
                            <select name="id_kelas" id="verif_kelas_select_<?= $id; ?>" class="form-select" <?= (($defaultRegVerif['status_pendaftaran'] ?? '') !== 'Diterima') ? 'disabled' : ''; ?>>
                                <option value="">Tidak mengubah / tempatkan nanti</option>
                                <?php foreach ($opsi_kelas_siswa as $ok): ?>
                                    <?php
                                    $kap = (int)$ok['kapasitas_ruangan'];
                                    $maxK = (int)$ok['max_siswa'];
                                    if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) $kap = $maxK;
                                    $terisi = (int)$ok['jumlah_siswa'];
                                    $sisa = max(0, $kap - $terisi);
                                    $jadwalStr = !empty($ok['hari'])
                                        ? $ok['hari'] . ' ' . substr((string)$ok['jam_mulai'], 0, 5) . '-' . substr((string)$ok['jam_selesai'], 0, 5)
                                        : 'Belum dijadwalkan';
                                    ?>
                                    <option value="<?= (int)$ok['id_kelas']; ?>" <?= ($sisa <= 0) ? 'disabled' : ''; ?> <?= ((int)($defaultRegVerif['id_kelas'] ?? 0) === (int)$ok['id_kelas']) ? 'selected' : ''; ?>>
                                        <?= siswa_e($ok['nama_kelas']); ?> &bull; <?= siswa_e($jadwalStr); ?> &bull; <?= siswa_e($ok['nama_tutor'] ?? '-'); ?> (<?= $terisi; ?>/<?= $kap; ?> siswa<?= $sisa <= 0 ? ' - PENUH' : ''; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted d-block mt-1" id="verif_kelas_help_<?= $id; ?>">
                                Penempatan hanya diproses jika status pendaftaran dipilih <strong>Diterima</strong> dan kuota kelas masih tersedia.
                            </small>
                        </div>
                    </div>

                    <div class="modal-footer siswa-modal-footer">
                        <button type="button" class="btn btn-siswa-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-siswa-primary">
                            <i class="bi bi-check-circle me-1"></i> Simpan Verifikasi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>

<?php endforeach; ?>

<?php if ($can_manage_siswa): ?>
<!-- =====================================
     MODAL TAMBAH SISWA
===================================== -->

<div
    class="modal fade"
    id="modalTambahSiswa"
    tabindex="-1"
    aria-hidden="true"
>

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form
                action="<?= base_url('modules/siswa/create.php'); ?>"
                method="POST"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= siswa_e($_SESSION['csrf_siswa']); ?>"
                >

                <div class="modal-header siswa-modal-header">

                    <h5 class="modal-title">
                        <i class="bi bi-person-plus-fill me-2"></i>
                        Tambah Siswa Baru
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <div class="modal-body">

                    <h6 class="fw-bold text-mint-deep mb-3">
                        Data Siswa
                    </h6>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap</label>
                            <input
                                type="text"
                                name="nama_lengkap"
                                class="form-control"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jenjang Pendidikan</label>
                            <select name="jenjang" class="form-select siswa-jenjang-select" data-target-kat="tambah_kat_sek" data-target-lain="tambah_lain_wrap" data-target-paket="tambah_id_paket" required>
                                <option value=""> Pilih Jenjang </option>
                                <?php foreach (['SD', 'SMP', 'SMA', 'TK'] as $jTmb): ?>
                                    <option value="<?= $jTmb; ?>"><?= $jTmb; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kategori / Asal Sekolah</label>
                            <select name="kategori_sekolah" id="tambah_kat_sek" class="form-select siswa-kat-select" data-target-lain="tambah_lain_wrap" data-target-sek="tambah_sek_asal">
                                <option value=""> Pilih Jenjang Terlebih Dahulu </option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Sekolah Asal</label>
                            <input
                                type="text"
                                name="sekolah_asal"
                                id="tambah_sek_asal"
                                class="form-control"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="col-12 d-none" id="tambah_lain_wrap">
                            <label class="form-label">Nama Sekolah / Kategori Lainnya</label>
                            <input
                                type="text"
                                name="asal_sekolah_lainnya"
                                class="form-control"
                                maxlength="150"
                                placeholder="Isi nama sekolah atau kategori lainnya"
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Kelas</label>
                            <input
                                type="text"
                                name="kelas"
                                class="form-control"
                                maxlength="30"
                                placeholder="Contoh: Kelas 5 SD"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Agama</label>
                            <input
                                type="text"
                                name="agama"
                                class="form-control"
                                maxlength="30"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tempat Lahir</label>
                            <input
                                type="text"
                                name="tempat_lahir"
                                class="form-control"
                                maxlength="100"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Tanggal Lahir</label>
                            <input
                                type="date"
                                name="tanggal_lahir"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. HP</label>
                            <input
                                type="text"
                                name="no_hp"
                                class="form-control"
                                maxlength="20"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. Rumah</label>
                            <input
                                type="text"
                                name="no_rumah"
                                class="form-control"
                                maxlength="20"
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Rumah</label>
                            <textarea
                                name="alamat_rumah"
                                class="form-control"
                                rows="2"
                                required
                            ></textarea>
                        </div>

                    </div>

                    <hr>

                    <h6 class="fw-bold text-mint-deep mb-2">
                        Jadwal Sekolah Reguler &amp; Jeda Perjalanan
                    </h6>
                    <p class="small text-muted mb-3">
                        Terisi otomatis sesuai jenjang (dapat disesuaikan per siswa). Digunakan agar jam les tidak bentrok dengan jam sekolah dan perjalanan.
                    </p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Jam Masuk Sekolah</label>
                            <input type="time" name="jam_sekolah_mulai" id="tambah_jam_masuk" class="form-control" value="07:00" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Pulang (Senin–Kamis)</label>
                            <input type="time" name="jam_pulang_sekolah" id="tambah_jam_pulang" class="form-control" value="12:30" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Pulang Hari Jumat</label>
                            <input type="time" name="jam_pulang_jumat" id="tambah_jam_jumat" class="form-control" value="11:30" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sekolah Hari Sabtu</label>
                            <select name="sekolah_sabtu" id="tambah_sekolah_sabtu" class="form-select">
                                <option value="0" selected>Tidak (Libur Sabtu)</option>
                                <option value="1">Ya, Masuk Sabtu</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Pulang Hari Sabtu</label>
                            <input type="time" name="jam_pulang_sabtu" id="tambah_jam_sabtu" class="form-control" value="11:30">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Jeda Perjalanan (Menit)</label>
                            <input type="number" name="jeda_perjalanan_menit" id="tambah_jeda_perjalanan" class="form-control" min="0" max="180" step="5" value="30" required>
                        </div>
                    </div>

                    <hr>

                    <h6 class="fw-bold text-mint-deep mb-3">
                        Data Orang Tua
                    </h6>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Nama Ayah</label>
                            <input
                                type="text"
                                name="nama_ayah"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nama Ibu</label>
                            <input
                                type="text"
                                name="nama_ibu"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. HP Ayah</label>
                            <input
                                type="text"
                                name="no_hp_ayah"
                                class="form-control"
                                maxlength="20"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">No. HP Ibu</label>
                            <input
                                type="text"
                                name="no_hp_ibu"
                                class="form-control"
                                maxlength="20"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Rumah Orang Tua</label>
                            <textarea
                                name="alamat_orang_tua"
                                class="form-control"
                                rows="2"
                                required
                            ></textarea>
                        </div>

                    </div>

                    <hr>

                    <h6 class="fw-bold text-mint-deep mb-3">
                        Data Pendaftaran
                    </h6>

                    <div class="row g-3">
                                                <div class="col-md-6">
                            <label class="form-label">Tanggal Pendaftaran</label>
                            <input
                                type="date"
                                name="tanggal_pendaftaran"
                                class="form-control"
                                value="<?= date('Y-m-d'); ?>"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Paket Belajar</label>
                            <select name="id_paket"
                                    id="tambah_id_paket"
                                    class="form-select siswa-paket-select"
                                    data-mode="create"
                                    data-initial-paket=""
                                    data-target-prefix="tambah"
                                    disabled
                                    required>

                                <option value="">-- Pilih Jenjang Pendidikan Terlebih Dahulu --</option>

                            </select>
                            <small class="text-muted" id="tambah_paket_note">Paket belajar otomatis menyesuaikan jenjang pendidikan siswa.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Jenis Program</label>
                            <select name="jenis_program" id="tambah_jenis_program" class="form-select" required>
                                <option value=""> Pilih Program </option>
                                <option value="Reguler">Reguler</option>
                                <option value="Privat">Privat</option>
                            </select>
                        </div>

                        <div class="col-12 d-none" id="tambah_jadwal_wrap">
                            <label class="form-label">Jadwal Tersedia dari Paket (Otomatis)</label>
                            <select name="id_jadwal" id="tambah_id_jadwal" class="form-select siswa-jadwal-select" data-target-prefix="tambah"></select>
                            <small class="text-muted" id="tambah_jadwal_note"></small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Pilihan Hari Belajar</label>
                            <input
                                type="text"
                                name="pilihan_hari"
                                id="tambah_pilihan_hari"
                                class="form-control"
                                placeholder="Otomatis terisi sesuai paket"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Pilihan Jam Belajar</label>
                            <input
                                type="time"
                                name="pilihan_jam"
                                id="tambah_pilihan_jam"
                                class="form-control"
                                required
                            >
                        </div

                    </div>

                </div>

                <div class="modal-footer siswa-modal-footer">

                    <button
                        type="button"
                        class="btn btn-siswa-secondary"
                        data-bs-dismiss="modal"
                    >
                        Batal
                    </button>

                    <button type="submit" class="btn btn-siswa-primary">
                        <i class="bi bi-save"></i>
                        Simpan Data Siswa
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const scheduleCacheByPrefix = {};

    function applyJadwalToFields(prefix, schedule) {
        const hariInput = document.getElementById(prefix + '_pilihan_hari');
        const jamInput = document.getElementById(prefix + '_pilihan_jam');
        if (!schedule) return;
        if (hariInput) hariInput.value = schedule.hari || '';
        if (jamInput) jamInput.value = schedule.jam_mulai || '';
    }

    function loadAdminPaketSchedule(selectEl, prefix) {
        const paketId = selectEl.value;
        const progSelect = document.getElementById(prefix + '_jenis_program');
        const wrap = document.getElementById(prefix + '_jadwal_wrap');
        const jadwalSelect = document.getElementById(prefix + '_id_jadwal');
        const note = document.getElementById(prefix + '_jadwal_note');

        if (!paketId) {
            if (wrap) wrap.classList.add('d-none');
            if (jadwalSelect) jadwalSelect.innerHTML = '';
            return;
        }

        if (note) note.textContent = 'Memuat jadwal dari database...';
        if (wrap) wrap.classList.remove('d-none');

        fetch('index.php?ajax=jadwal_paket&id_paket=' + encodeURIComponent(paketId), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (resp) { return resp.json(); })
        .then(function (data) {
            if (!data || !data.success) {
                if (note) note.textContent = (data && data.message) ? data.message : 'Gagal memuat jadwal.';
                return;
            }
            if (progSelect && data.paket && data.paket.jenis_program) {
                progSelect.value = data.paket.jenis_program;
            }
            const schedules = Array.isArray(data.schedules) ? data.schedules : [];
            scheduleCacheByPrefix[prefix] = schedules;
            if (jadwalSelect) {
                jadwalSelect.innerHTML = '';
                if (schedules.length === 0) {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = 'Tidak ada jadwal kelas tersedia / penuh';
                    jadwalSelect.appendChild(opt);
                    if (note) {
                        note.textContent = 'Jadwal kelas untuk paket ini belum tersedia atau sudah penuh.';
                    }
                } else {
                    schedules.forEach(function (sch) {
                        const opt = document.createElement('option');
                        opt.value = String(sch.id_jadwal);
                        opt.textContent = sch.hari + ' ' + sch.jam_mulai + '-' + sch.jam_selesai + ' (' + sch.nama_kelas + ' • ' + sch.nama_tutor + ' • sisa ' + sch.sisa_kuota + ')';
                        jadwalSelect.appendChild(opt);
                    });
                    applyJadwalToFields(prefix, schedules[0]);
                    if (note) {
                        note.textContent = 'Hari dan jam terisi otomatis sesuai jadwal aktif paket (' + data.paket.jenjang + ').';
                    }
                }
            }
        })
        .catch(function () {
            if (note) note.textContent = 'Gagal mengambil jadwal dari database.';
        });
    }

    document.querySelectorAll('.siswa-paket-select').forEach(function (sel) {
        let prevVal = sel.value || '';
        sel.addEventListener('change', function () {
            const prefix = sel.dataset.targetPrefix;
            const newVal = sel.value;
            if (sel.dataset.mode === 'edit' && prevVal !== '' && prevVal !== newVal && typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'question',
                    title: 'Ubah Paket Belajar Siswa?',
                    text: 'Mengubah paket belajar akan menyesuaikan jenis program, jadwal, kelas yang diikuti, dan tagihan bulanan yang belum dibayar.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Ubah Paket',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#27877B',
                    reverseButtons: true
                }).then(function (result) {
                    if (result.isConfirmed) {
                        prevVal = newVal;
                        loadAdminPaketSchedule(sel, prefix);
                    } else {
                        sel.value = prevVal;
                    }
                });
            } else {
                prevVal = newVal;
                loadAdminPaketSchedule(sel, prefix);
            }
        });
    });

    document.querySelectorAll('.siswa-jadwal-select').forEach(function (jsel) {
        jsel.addEventListener('change', function () {
            const prefix = jsel.dataset.targetPrefix;
            const list = scheduleCacheByPrefix[prefix] || [];
            const chosen = list.find(function (item) {
                return String(item.id_jadwal) === String(jsel.value);
            });
            if (chosen) {
                applyJadwalToFields(prefix, chosen);
            }
        });
    });

    /* Dropdown Jenjang & Kategori Sekolah (+ Opsi Lainnya) di Modal Tambah/Edit */
    const schoolOptionsMap = <?= json_encode($schoolOptionsMap, JSON_UNESCAPED_UNICODE); ?>;
    const schoolHoursDefaults = {
        TK:  { masuk: '08:00', pulang: '10:30', jumat: '10:30', sabtu: '0', pulangSabtu: '10:30' },
        SD:  { masuk: '07:00', pulang: '12:30', jumat: '11:30', sabtu: '0', pulangSabtu: '11:30' },
        SMP: { masuk: '07:00', pulang: '13:30', jumat: '11:30', sabtu: '0', pulangSabtu: '11:30' },
        SMA: { masuk: '07:00', pulang: '15:00', jumat: '11:30', sabtu: '0', pulangSabtu: '11:30' }
    };
    function populatePaketSelectByJenjang(selectEl, jenjangVal, selectedPaketId) {
        if (!selectEl) return;
        const prefix = selectEl.dataset ? selectEl.dataset.targetPrefix : '';
        const wrap = prefix ? document.getElementById(prefix + '_jadwal_wrap') : null;
        const jadwalSelect = prefix ? document.getElementById(prefix + '_id_jadwal') : null;
        const noteEl = document.getElementById(selectEl.id === 'tambah_id_paket' ? 'tambah_paket_note' : '');

        if (!jenjangVal) {
            selectEl.innerHTML = '<option value="">-- Pilih Jenjang Pendidikan Terlebih Dahulu --</option>';
            selectEl.disabled = true;
            if (wrap) wrap.classList.add('d-none');
            if (jadwalSelect) jadwalSelect.innerHTML = '';
            if (noteEl) noteEl.textContent = 'Paket belajar otomatis menyesuaikan jenjang pendidikan siswa.';
            return;
        }

        selectEl.disabled = true;
        selectEl.innerHTML = '<option value="">Memuat paket jenjang ' + jenjangVal + '...</option>';

        fetch('index.php?ajax=paket_by_jenjang&jenjang=' + encodeURIComponent(jenjangVal), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            const items = (d && d.success && Array.isArray(d.paket_list)) ? d.paket_list : [];
            selectEl.innerHTML = '';
            if (items.length === 0) {
                const emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = '-- Paket untuk Jenjang ' + jenjangVal + ' Belum Tersedia --';
                selectEl.appendChild(emptyOpt);
                selectEl.disabled = true;
                if (noteEl) noteEl.textContent = 'Paket belajar untuk jenjang ' + jenjangVal + ' belum tersedia.';
            } else {
                const defOpt = document.createElement('option');
                defOpt.value = '';
                defOpt.textContent = '-- Pilih Paket Belajar (' + jenjangVal + ') --';
                selectEl.appendChild(defOpt);
                items.forEach(function (pk) {
                    const o = document.createElement('option');
                    o.value = String(pk.id_paket);
                    o.textContent = pk.nama_paket + ' - ' + pk.jenjang + ' (' + pk.harga_format + ')';
                    if (selectedPaketId && String(selectedPaketId) === String(pk.id_paket)) {
                        o.selected = true;
                    }
                    selectEl.appendChild(o);
                });
                selectEl.disabled = false;
                if (noteEl) noteEl.textContent = 'Menampilkan paket khusus jenjang ' + jenjangVal + '.';
            }
            if (wrap) wrap.classList.add('d-none');
            if (jadwalSelect) jadwalSelect.innerHTML = '';
        })
        .catch(function () {
            selectEl.innerHTML = '<option value="">Gagal memuat paket</option>';
            selectEl.disabled = true;
        });
    }

    document.querySelectorAll('.siswa-jenjang-select').forEach(function (selJ) {
        selJ.addEventListener('change', function () {
            const targetKat = document.getElementById(this.dataset.targetKat);
            const targetLain = document.getElementById(this.dataset.targetLain);
            const targetPaket = this.dataset.targetPaket ? document.getElementById(this.dataset.targetPaket) : null;
            if (targetPaket) {
                populatePaketSelectByJenjang(targetPaket, this.value, null);
            }
            if (this.dataset.targetKat === 'tambah_kat_sek' && schoolHoursDefaults[this.value]) {
                const def = schoolHoursDefaults[this.value];
                const mEl = document.getElementById('tambah_jam_masuk');
                const pEl = document.getElementById('tambah_jam_pulang');
                const jEl = document.getElementById('tambah_jam_jumat');
                const sEl = document.getElementById('tambah_sekolah_sabtu');
                const sbEl = document.getElementById('tambah_jam_sabtu');
                if (mEl) mEl.value = def.masuk;
                if (pEl) pEl.value = def.pulang;
                if (jEl) jEl.value = def.jumat;
                if (sEl) sEl.value = def.sabtu;
                if (sbEl) sbEl.value = def.pulangSabtu;
            }
            if (!targetKat) return;
            const opts = schoolOptionsMap[this.value] || [];
            targetKat.innerHTML = '<option value="">Pilih Kategori / Sekolah</option>';
            opts.forEach(function (item) {
                const o = document.createElement('option');
                o.value = item;
                o.textContent = item;
                targetKat.appendChild(o);
            });
            if (targetLain) targetLain.classList.add('d-none');
        });
    });

    document.querySelectorAll('.siswa-kat-select').forEach(function (selK) {
        selK.addEventListener('change', function () {
            const wrapL = document.getElementById(this.dataset.targetLain);
            const inpS = document.getElementById(this.dataset.targetSek);
            if (this.value === 'Lainnya') {
                if (wrapL) wrapL.classList.remove('d-none');
            } else {
                if (wrapL) wrapL.classList.add('d-none');
                if (inpS && this.value && this.value.indexOf('Lainnya') === -1) {
                    inpS.value = this.value;
                }
            }
        });
    });

    /* Toggle Alasan Penolakan Dokumen */
    document.querySelectorAll('.select-status-dok-siswa').forEach(function (selD) {
        selD.addEventListener('change', function () {
            const w = document.getElementById(this.dataset.target);
            if (!w) return;
            const ta = w.querySelector('textarea');
            if (this.value === 'Ditolak') {
                w.classList.remove('d-none');
                if (ta) ta.required = true;
            } else {
                w.classList.add('d-none');
                if (ta) ta.required = false;
            }
        });
    });

    /* Sinkronisasi Modal Verifikasi Multi-Pendaftaran & Penempatan Kelas */
    const kelasByPaketMap = <?= json_encode($kelas_by_paket, JSON_UNESCAPED_UNICODE); ?>;
    function syncVerifKelasState(idSiswa) {
        const stEl = document.getElementById('verif_status_reg_' + idSiswa);
        const klEl = document.getElementById('verif_kelas_select_' + idSiswa);
        const helpEl = document.getElementById('verif_kelas_help_' + idSiswa);
        if (!stEl || !klEl) return;
        const isDiterima = (stEl.value === 'Diterima');
        klEl.disabled = !isDiterima;
        if (!isDiterima) {
            klEl.value = '';
            if (helpEl) {
                helpEl.innerHTML = 'Status bukan <strong>Diterima</strong>: siswa tidak akan ditempatkan ke kelas dan keanggotaan kelas terkait paket ini akan dilepas.';
            }
        } else if (helpEl) {
            helpEl.innerHTML = 'Penempatan hanya diproses jika status pendaftaran dipilih <strong>Diterima</strong> dan kuota kelas masih tersedia.';
        }
    }

    function applyVerifRegSelection(idSiswa, regId) {
        const regSel = document.getElementById('verif_reg_select_' + idSiswa);
        if (!regSel) return;
        let regsMap = {};
        try { regsMap = JSON.parse(regSel.dataset.regs || '{}'); } catch (e) {}
        const reg = regsMap[String(regId)];
        if (!reg) return;

        const infoPaket = document.getElementById('verif_info_paket_' + idSiswa);
        const infoJadwal = document.getElementById('verif_info_jadwal_' + idSiswa);
        const infoKelas = document.getElementById('verif_info_kelas_' + idSiswa);
        if (infoPaket) infoPaket.innerHTML = 'Paket: <strong>' + (reg.nama_paket || '-') + '</strong> (' + (reg.jenjang || '-') + ' &bull; ' + (reg.jenis_program || '-') + ')';
        if (infoJadwal) infoJadwal.innerHTML = 'Preferensi Jadwal: <strong>' + (reg.pilihan_hari || '-') + '</strong> ' + (reg.pilihan_jam || '');
        if (infoKelas) infoKelas.innerHTML = 'Kelas Resmi Saat Ini: <strong>' + (reg.nama_kelas || 'Belum ditempatkan') + '</strong>';

        const buktiWrap = document.getElementById('verif_bukti_wrap_' + idSiswa);
        const buktiImg = document.getElementById('verif_bukti_img_' + idSiswa);
        if (buktiWrap && buktiImg) {
            if (reg.bukti_url) {
                buktiImg.src = reg.bukti_url;
                buktiWrap.classList.remove('d-none');
            } else {
                buktiImg.src = '';
                buktiWrap.classList.add('d-none');
            }
        }

        const sdEl = document.getElementById('verif_status_dok_' + idSiswa);
        const alEl = document.getElementById('verif_alasan_dok_' + idSiswa);
        const alWrap = document.getElementById('alasanDokSiswa' + idSiswa);
        if (sdEl) sdEl.value = reg.status_dokumen || 'Belum Diunggah';
        if (alEl) alEl.value = reg.alasan_penolakan_dokumen || '';
        if (alWrap) alWrap.classList.toggle('d-none', (reg.status_dokumen || '') !== 'Ditolak');

        const stEl = document.getElementById('verif_status_reg_' + idSiswa);
        if (stEl) stEl.value = reg.status_pendaftaran || 'Menunggu';

        const klEl = document.getElementById('verif_kelas_select_' + idSiswa);
        if (klEl) {
            klEl.innerHTML = '<option value="">Tidak mengubah / tempatkan nanti</option>';
            const listK = kelasByPaketMap[String(reg.id_paket)] || [];
            listK.forEach(function (ok) {
                let kap = parseInt(ok.kapasitas_ruangan || 0, 10);
                const maxK = parseInt(ok.max_siswa || 0, 10);
                if (maxK > 0 && (kap <= 0 || maxK < kap)) kap = maxK;
                const terisi = parseInt(ok.jumlah_siswa || 0, 10);
                const sisa = Math.max(0, kap - terisi);
                const jadwalStr = ok.hari
                    ? ok.hari + ' ' + String(ok.jam_mulai || '').slice(0, 5) + '-' + String(ok.jam_selesai || '').slice(0, 5)
                    : 'Belum dijadwalkan';
                const opt = document.createElement('option');
                opt.value = String(ok.id_kelas);
                opt.textContent = ok.nama_kelas + ' • ' + jadwalStr + ' • ' + (ok.nama_tutor || '-') + ' (' + terisi + '/' + kap + ' siswa' + (sisa <= 0 ? ' - PENUH' : '') + ')';
                if (sisa <= 0 && String(reg.id_kelas) !== String(ok.id_kelas)) opt.disabled = true;
                if (String(reg.id_kelas) === String(ok.id_kelas)) opt.selected = true;
                klEl.appendChild(opt);
            });
        }
        syncVerifKelasState(idSiswa);
    }

    document.querySelectorAll('.select-verifikasi-reg').forEach(function (selR) {
        selR.addEventListener('change', function () {
            applyVerifRegSelection(this.dataset.idSiswa, this.value);
        });
    });

    document.querySelectorAll('.select-verif-status').forEach(function (selS) {
        selS.addEventListener('change', function () {
            syncVerifKelasState(this.dataset.idSiswa);
        });
    });

    document.querySelectorAll('.btn-open-verify-reg').forEach(function (btnV) {
        btnV.addEventListener('click', function () {
            const idS = this.dataset.idSiswa;
            const idP = this.dataset.idPendaftaran;
            const detailEl = document.getElementById('modalDetailSiswa' + idS);
            const verifEl = document.getElementById('modalVerifikasiSiswa' + idS);
            const regSel = document.getElementById('verif_reg_select_' + idS);
            if (regSel && idP) {
                regSel.value = idP;
                applyVerifRegSelection(idS, idP);
            }
            const showVerifModal = function () {
                if (verifEl) {
                    bootstrap.Modal.getOrCreateInstance(verifEl).show();
                }
            };
            if (detailEl && detailEl.classList.contains('show')) {
                const inst = bootstrap.Modal.getInstance(detailEl);
                if (inst) {
                    detailEl.addEventListener('hidden.bs.modal', showVerifModal, { once: true });
                    inst.hide();
                    return;
                }
            }
            showVerifModal();
        });
    });

    /* Modal Tambah Paket untuk Siswa Eksisting */
    const modalTpEl = document.getElementById('modalTambahPaketSiswaModal');
    const tpIdSiswa = document.getElementById('tp_id_siswa');
    const tpNamaSiswa = document.getElementById('tp_nama_siswa_label');
    const tpPaket = document.getElementById('tp_id_paket');
    const tpJadwal = document.getElementById('tp_id_jadwal');
    document.querySelectorAll('.btn-tambah-paket-row').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!modalTpEl) return;
            const jenjangSiswa = (this.dataset.jenjang || '').trim();
            if (tpIdSiswa) tpIdSiswa.value = this.dataset.idSiswa || '';
            if (tpNamaSiswa) tpNamaSiswa.textContent = (this.dataset.namaSiswa || '-') + (jenjangSiswa ? ' (' + jenjangSiswa + ')' : '');
            if (tpJadwal) tpJadwal.innerHTML = '<option value="">Pilih Paket Terlebih Dahulu</option>';
            if (tpPaket) {
                populatePaketSelectByJenjang(tpPaket, jenjangSiswa, null);
            }
            bootstrap.Modal.getOrCreateInstance(modalTpEl).show();
        });
    });
    if (tpPaket && tpJadwal) {
        tpPaket.addEventListener('change', function () {
            const val = this.value;
            tpJadwal.innerHTML = '<option value="">Memuat jadwal...</option>';
            if (!val) {
                tpJadwal.innerHTML = '<option value="">Pilih Paket Terlebih Dahulu</option>';
                return;
            }
            fetch('index.php?ajax=jadwal_paket&id_paket=' + encodeURIComponent(val))
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    tpJadwal.innerHTML = '<option value=""> Pilih Jadwal / Tempatkan Nanti </option>';
                    if (d && d.success && Array.isArray(d.schedules)) {
                        d.schedules.forEach(function (sch) {
                            const o = document.createElement('option');
                            o.value = sch.id_jadwal;
                            o.textContent = sch.hari + ' ' + sch.jam_mulai + '-' + sch.jam_selesai + ' (' + sch.nama_kelas + ' • sisa ' + sch.sisa_kuota + ')';
                            tpJadwal.appendChild(o);
                        });
                    }
                })
                .catch(function () {
                    tpJadwal.innerHTML = '<option value="">Gagal memuat jadwal</option>';
                });
        });
    }
});
</script>

<?php if ($can_manage_siswa): ?>
<!-- MODAL TAMBAH PAKET BELAJAR UNTUK SISWA EKSISTING -->
<div class="modal fade" id="modalTambahPaketSiswaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= base_url('modules/pendaftaran/aksi.php'); ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= siswa_e($_SESSION['csrf_pendaftaran']); ?>">
                <input type="hidden" name="aksi" value="tambah_pendaftaran">
                <input type="hidden" name="id_siswa" id="tp_id_siswa" value="">
                <input type="hidden" name="return_url" value="<?= siswa_e($_SERVER['REQUEST_URI'] ?? ''); ?>">
                <div class="modal-header siswa-modal-header">
                    <h5 class="modal-title"><i class="bi bi-journal-plus me-2"></i>Tambah Paket Belajar Siswa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-2 rounded bg-light border mb-3 small">
                        Siswa: <strong id="tp_nama_siswa_label">-</strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pilih Paket Belajar *</label>
                        <select name="id_paket" id="tp_id_paket" class="form-select" required>
                            <option value="">-- Memuat Paket Sesuai Jenjang --</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Jadwal Kelas (Opsional)</label>
                        <select name="id_jadwal" id="tp_id_jadwal" class="form-select">
                            <option value="">-- Pilih Paket Terlebih Dahulu --</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Periode</label>
                            <input type="month" name="periode" class="form-control" value="<?= date('Y-m'); ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Status Awal</label>
                            <select name="status_pendaftaran" class="form-select">
                                <option value="Diterima">Diterima &amp; Masuk Kelas</option>
                                <option value="Menunggu">Menunggu</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label">Bukti Status Siswa Aktif (PNG, Opsional)</label>
                        <input type="file" name="bukti_siswa_aktif" class="form-control" accept="image/png,.png">
                    </div>
                </div>
                <div class="modal-footer siswa-modal-footer">
                    <button type="button" class="btn btn-siswa-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-siswa-primary"><i class="bi bi-save me-1"></i>Daftarkan Paket</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once BASEPATH . '/includes/footer.php'; ?>
