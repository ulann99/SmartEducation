<?php
/**
 * PORTAL SISWA
 * SMART EDUCATION PAREPARE
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('BASEPATH', dirname(__DIR__));
require_once BASEPATH . '/config/helper.php';

require_login();

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));

if (!in_array($role, ['siswa', 'siswa_orang_tua'], true)) {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini khusus siswa/orang tua.');
}

// DATA PENGGUNA
$nama_pengguna = $_SESSION['nama_lengkap'] ?? 'Pengguna';
$username      = $_SESSION['username'] ?? '-';
$email         = $_SESSION['email'] ?? '-';
$id_siswa      = (int)($_SESSION['id_siswa'] ?? 0);

if (empty($_SESSION['csrf_portal_siswa'])) {
    $_SESSION['csrf_portal_siswa'] = bin2hex(random_bytes(32));
}

// =====================================================
// PROSES KONFIRMASI PEMBAYARAN OLEH SISWA / ORANG TUA
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'konfirmasi_pembayaran') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($_SESSION['csrf_portal_siswa'], $csrf_post)) {
        set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
        header('Location: dashboard_siswa.php?menu=tagihan');
        exit;
    }

    if ($id_siswa <= 0) {
        set_flash('danger', 'Akun Anda belum terhubung dengan data siswa.');
        header('Location: dashboard_siswa.php?menu=tagihan');
        exit;
    }

    $id_tagihan_post = filter_var($_POST['id_tagihan'] ?? null, FILTER_VALIDATE_INT);
    $metode_post     = trim((string)($_POST['metode_pembayaran'] ?? 'QRIS'));
    $ket_post        = trim((string)($_POST['keterangan'] ?? ''));

    if (!$id_tagihan_post || $id_tagihan_post <= 0 || !in_array($metode_post, ['Tunai', 'QRIS'], true)) {
        set_flash('danger', 'Data konfirmasi pembayaran tidak valid.');
        header('Location: dashboard_siswa.php?menu=tagihan');
        exit;
    }

    $bukti_filename = null;
    if (isset($_FILES['bukti_pembayaran']) && $_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'Upload bukti pembayaran gagal.');
            header('Location: dashboard_siswa.php?menu=tagihan');
            exit;
        }
        $upload = upload_image($_FILES['bukti_pembayaran'], 'uploads');
        if (!$upload['success']) {
            set_flash('danger', $upload['message']);
            header('Location: dashboard_siswa.php?menu=tagihan');
            exit;
        }
        $bukti_filename = $upload['filename'];
    }

    try {
        $pdo->beginTransaction();

        // Kunci baris tagihan & pastikan milik siswa yang login (anti lintas siswa)
        $stmtTagLock = $pdo->prepare("
            SELECT t.*
            FROM tagihan t
            WHERE t.id_tagihan = :id_tagihan
              AND t.id_siswa = :id_siswa
            LIMIT 1
            FOR UPDATE
        ");
        $stmtTagLock->execute([
            ':id_tagihan' => $id_tagihan_post,
            ':id_siswa'   => $id_siswa,
        ]);
        $tagihanRow = $stmtTagLock->fetch(PDO::FETCH_ASSOC);

        if (!$tagihanRow) {
            throw new Exception('Tagihan tidak ditemukan atau bukan milik akun Anda.');
        }

        if ($tagihanRow['status_tagihan'] !== 'Belum Dibayar') {
            throw new Exception('Tagihan ' . $tagihanRow['kode_tagihan'] . ' berstatus "' . $tagihanRow['status_tagihan'] . '" sehingga tidak dapat dibayar ulang.');
        }

        // Cegah pembayaran ganda pada tagihan yang sama
        $stmtDup = $pdo->prepare("
            SELECT id_pembayaran
            FROM pembayaran
            WHERE id_tagihan = :id_tagihan
              AND status_pembayaran IN ('Menunggu', 'Berhasil')
            LIMIT 1
        ");
        $stmtDup->execute([':id_tagihan' => $id_tagihan_post]);
        if ($stmtDup->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception('Tagihan ' . $tagihanRow['kode_tagihan'] . ' sudah memiliki transaksi pembayaran yang aktif atau lunas.');
        }

        $ket_final = $ket_post !== ''
            ? $ket_post
            : ('Konfirmasi pembayaran siswa untuk ' . $tagihanRow['kode_tagihan'] . ' (' . $tagihanRow['periode_tagihan'] . ')');

        $stmtIns = $pdo->prepare("
            INSERT INTO pembayaran
                (id_pendaftaran, id_tagihan, id_siswa, jenis_pembayaran, jumlah_bayar, tanggal_bayar, metode_pembayaran, status_pembayaran, bukti_pembayaran, keterangan)
            VALUES
                (:id_pendaftaran, :id_tagihan, :id_siswa, :jenis_pembayaran, :jumlah_bayar, CURDATE(), :metode_pembayaran, 'Menunggu', :bukti_pembayaran, :keterangan)
        ");
        $stmtIns->execute([
            ':id_pendaftaran'    => (int)$tagihanRow['id_pendaftaran'],
            ':id_tagihan'        => (int)$tagihanRow['id_tagihan'],
            ':id_siswa'          => $id_siswa,
            ':jenis_pembayaran'  => $tagihanRow['jenis_tagihan'],
            ':jumlah_bayar'      => (float)$tagihanRow['nominal'],
            ':metode_pembayaran' => $metode_post,
            ':bukti_pembayaran'  => $bukti_filename,
            ':keterangan'        => $ket_final,
        ]);

        $stmtUpdTag = $pdo->prepare("
            UPDATE tagihan
            SET status_tagihan = 'Menunggu Verifikasi'
            WHERE id_tagihan = :id_tagihan
        ");
        $stmtUpdTag->execute([':id_tagihan' => (int)$tagihanRow['id_tagihan']]);

        $pdo->commit();
        set_flash('success', 'Konfirmasi pembayaran untuk tagihan ' . $tagihanRow['kode_tagihan'] . ' berhasil dikirim dan menunggu verifikasi Admin.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }

    header('Location: dashboard_siswa.php?menu=tagihan');
    exit;
}

// MENU
$page = $_GET['menu'] ?? 'dashboard';

$allowed_pages = [
    'dashboard',
    'jadwal',
    'tagihan',
    'pembayaran',
    'profil'
];

if (!in_array($page, $allowed_pages, true)) {
    $page = 'dashboard';
}

// URL PROJECT
$project_url = rtrim(
    dirname(dirname($_SERVER['SCRIPT_NAME'])),
    '/\\'
);

if ($project_url === '' || $project_url === '.') {
    $project_url = '';
}

function siswa_url($menu = 'dashboard')
{
    global $project_url;

    return $project_url .
        '/portal_siswa/dashboard_siswa.php?menu=' .
        urlencode($menu);
}

function e_siswa($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$logout_url = $project_url . '/modules/auth/logout.php';

$menu_titles = [
    'dashboard'  => 'Dashboard',
    'jadwal'     => 'Informasi Jadwal',
    'tagihan'    => 'Tagihan & Pembayaran',
    'pembayaran' => 'Riwayat Pembayaran',
    'profil'     => 'Profil Siswa'
];

$page_title = $menu_titles[$page];

// =====================================================
// DATA PENDAFTARAN DAN KELAS SISWA
// =====================================================

global $pdo;

$pendaftaran_siswa = null;
$kelas_siswa = null;
$daftar_kelas_siswa = [];
$daftar_jadwal_siswa = [];
$error_jadwal = '';

if ($id_siswa > 0) {
    try {
        // Ambil pendaftaran terbaru siswa
        $stmt = $pdo->prepare("
            SELECT
                p.id_pendaftaran,
                p.nomor_registrasi,
                p.id_siswa,
                p.id_paket,
                p.tanggal_pendaftaran,
                p.jenis_program,
                p.pilihan_hari,
                p.pilihan_jam,
                p.status_pendaftaran,
                pb.nama_paket,
                pb.jenjang,
                pb.harga
            FROM pendaftaran p
            LEFT JOIN paket_belajar pb
                ON pb.id_paket = p.id_paket
            WHERE p.id_siswa = :id_siswa
            ORDER BY p.id_pendaftaran DESC
            LIMIT 1
        ");

        $stmt->execute([
            'id_siswa' => $id_siswa
        ]);

        $pendaftaran_siswa =
            $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $id_paket_daftar = !empty($pendaftaran_siswa['id_paket']) ? (int)$pendaftaran_siswa['id_paket'] : 0;

        // Ambil semua kelas aktif yang diikuti siswa sesuai pendaftaran paketnya
        $stmtDaftarKelas = $pdo->prepare("
            SELECT
                k.id_kelas,
                k.kode_kelas,
                k.nama_kelas,
                k.id_paket,
                k.status_kelas,
                t.nama_tutor,
                r.nama_ruangan,
                r.lokasi
            FROM anggota_kelas ak
            INNER JOIN kelas k
                ON k.id_kelas = ak.id_kelas
                AND k.status_kelas = 'Aktif'
            LEFT JOIN tutor t
                ON t.id_tutor = k.id_tutor
            LEFT JOIN ruangan r
                ON r.id_ruangan = k.id_ruangan
            WHERE ak.id_siswa = :id_siswa
              AND (:id_paket_cek = 0 OR k.id_paket = :id_paket_match)
            ORDER BY ak.id_anggota DESC
        ");
        $stmtDaftarKelas->execute([
            'id_siswa'       => $id_siswa,
            'id_paket_cek'   => $id_paket_daftar,
            'id_paket_match' => $id_paket_daftar,
        ]);
        $daftar_kelas_siswa = $stmtDaftarKelas->fetchAll(PDO::FETCH_ASSOC);

        // Ambil seluruh jadwal aktif dari tabel `jadwal` sesuai pendaftaran & kelas yang diikuti siswa
        $stmtJadwal = $pdo->prepare("
            SELECT
                j.id_jadwal,
                j.hari,
                j.jam_mulai,
                j.jam_selesai,
                j.status_jadwal,
                k.id_kelas,
                k.kode_kelas,
                k.nama_kelas,
                k.status_kelas,
                pb.nama_paket,
                pb.jenjang,
                t.nama_tutor,
                r.nama_ruangan,
                                r.lokasi
            FROM anggota_kelas ak
            INNER JOIN kelas k
                ON k.id_kelas = ak.id_kelas
                AND k.status_kelas = 'Aktif'
            INNER JOIN jadwal j
                ON j.id_kelas = k.id_kelas
                AND j.status_jadwal = 'Aktif'
            LEFT JOIN paket_belajar pb
                ON pb.id_paket = k.id_paket
            LEFT JOIN tutor t
                ON t.id_tutor = j.id_tutor
            LEFT JOIN ruangan r
                ON r.id_ruangan = j.id_ruangan
            WHERE ak.id_siswa = :id_siswa
              AND (:id_paket_cek = 0 OR k.id_paket = :id_paket_match)
            ORDER BY
                FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
                j.jam_mulai ASC
        ");
        $stmtJadwal->execute([
            'id_siswa'       => $id_siswa,
            'id_paket_cek'   => $id_paket_daftar,
            'id_paket_match' => $id_paket_daftar,
        ]);
        $daftar_jadwal_siswa = $stmtJadwal->fetchAll(PDO::FETCH_ASSOC);

        // Jadwal utama untuk tampilan kartu kelas reguler
        if (!empty($daftar_jadwal_siswa)) {
            $kelas_siswa = $daftar_jadwal_siswa[0];
        }

    } catch (PDOException $e) {
        $error_jadwal =
            'Informasi jadwal belum dapat dimuat. Silakan coba kembali.';

        error_log('Portal siswa: ' . $e->getMessage());
    }

} else {
    $error_jadwal =
        'Akun ini belum terhubung dengan data siswa.';
}

// =====================================================
// DATA PROFIL SISWA DAN ORANG TUA
// =====================================================

$data_siswa_profil = [];
$data_orang_tua_profil = [];

if ($id_siswa > 0) {
    try {
        // DATA SISWA
        $stmtProfil = $pdo->prepare("
            SELECT *
            FROM siswa
            WHERE id_siswa = :id_siswa
            LIMIT 1
        ");

        $stmtProfil->execute([
            'id_siswa' => $id_siswa
        ]);

        $data_siswa_profil =
            $stmtProfil->fetch(PDO::FETCH_ASSOC) ?: [];

        // DATA ORANG TUA
        $stmtOrangTua = $pdo->prepare("
            SELECT *
            FROM orang_tua
            WHERE id_siswa = :id_siswa
            LIMIT 1
        ");

        $stmtOrangTua->execute([
            'id_siswa' => $id_siswa
        ]);

        $data_orang_tua_profil =
            $stmtOrangTua->fetch(PDO::FETCH_ASSOC) ?: [];

    } catch (PDOException $e) {
        error_log('Profil siswa: ' . $e->getMessage());
    }
}

// Mengambil nilai dari kolom yang tersedia
$nilai_profil = function ($data, $kolom) {
    foreach ($kolom as $nama_kolom) {
        if (
            isset($data[$nama_kolom]) &&
            trim((string)$data[$nama_kolom]) !== ''
        ) {
            return $data[$nama_kolom];
        }
    }

    return '-';
};

// =====================================================
// DATA TAGIHAN, PEMBAYARAN & NOTIFIKASI SISWA
// =====================================================
$daftar_tagihan_siswa = [];
$riwayat_pembayaran_siswa = [];
$daftar_notifikasi_siswa = [];
$total_tagihan = 0.0;
$total_dibayar_siswa = 0.0;
$sisa_tagihan_siswa = 0.0;
$tagihan_belum_lunas_count = 0;

if ($id_siswa > 0) {
    try {
        $stmtTagSiswa = $pdo->prepare("
            SELECT
                t.*,
                pd.nomor_registrasi,
                pk.nama_paket,
                pk.jenjang
            FROM tagihan t
            INNER JOIN pendaftaran pd ON pd.id_pendaftaran = t.id_pendaftaran
            LEFT JOIN paket_belajar pk ON pk.id_paket = t.id_paket
            WHERE t.id_siswa = :id_siswa
            ORDER BY
                FIELD(t.status_tagihan, 'Belum Dibayar', 'Menunggu Verifikasi', 'Lunas', 'Dibatalkan'),
                t.jatuh_tempo ASC,
                t.id_tagihan DESC
        ");
        $stmtTagSiswa->execute([':id_siswa' => $id_siswa]);
        $daftar_tagihan_siswa = $stmtTagSiswa->fetchAll(PDO::FETCH_ASSOC);

        foreach ($daftar_tagihan_siswa as $tgRow) {
            $nom = (float)($tgRow['nominal'] ?? 0);
            if ($tgRow['status_tagihan'] !== 'Dibatalkan') {
                $total_tagihan += $nom;
            }
            if (in_array($tgRow['status_tagihan'], ['Belum Dibayar', 'Menunggu Verifikasi'], true)) {
                $sisa_tagihan_siswa += $nom;
                $tagihan_belum_lunas_count++;
            }
        }

        $stmtPaySiswa = $pdo->prepare("
            SELECT
                pb.id_pembayaran,
                pb.id_tagihan,
                pb.jenis_pembayaran,
                pb.jumlah_bayar,
                pb.tanggal_bayar,
                pb.metode_pembayaran,
                pb.status_pembayaran,
                pb.bukti_pembayaran,
                pb.keterangan,
                t.kode_tagihan,
                t.periode_tagihan,
                p.nomor_registrasi,
                pk.nama_paket,
                pk.jenjang
            FROM pembayaran pb
            INNER JOIN pendaftaran p ON p.id_pendaftaran = pb.id_pendaftaran
            LEFT JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
            LEFT JOIN paket_belajar pk ON pk.id_paket = p.id_paket
            WHERE p.id_siswa = :id_siswa OR pb.id_siswa = :id_siswa_direct
            ORDER BY pb.tanggal_bayar DESC, pb.id_pembayaran DESC
        ");
        $stmtPaySiswa->execute([
            ':id_siswa'        => $id_siswa,
            ':id_siswa_direct' => $id_siswa,
        ]);
        $riwayat_pembayaran_siswa = $stmtPaySiswa->fetchAll(PDO::FETCH_ASSOC);

        foreach ($riwayat_pembayaran_siswa as $pRow) {
            if (strtolower((string)$pRow['status_pembayaran']) === 'berhasil') {
                $total_dibayar_siswa += (float)$pRow['jumlah_bayar'];
            }
        }

        $stmtNotifSiswa = $pdo->prepare("
            SELECT id_notifikasi, judul, pesan, status_baca, created_at
            FROM notifikasi
            WHERE id_siswa = :id_siswa
            ORDER BY created_at DESC
            LIMIT 5
        ");
        $stmtNotifSiswa->execute([':id_siswa' => $id_siswa]);
        $daftar_notifikasi_siswa = $stmtNotifSiswa->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Portal siswa billing/notif: ' . $e->getMessage());
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= e_siswa($page_title) ?> | Smart Education
    </title>

    <!-- GOOGLE FONT -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <!-- BOOTSTRAP -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- BOOTSTRAP ICON -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <style>
        :root {
            --primary: #98EDE1;
            --secondary: #E8FDFF;
            --dark: #173B38;
            --accent: #287E72;
            --text: #183B38;
            --muted: #82918E;
            --background: #F5FAF9;
            --border: #E4EFEC;
            --sidebar-width: 268px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            background: var(--background);
            color: var(--text);
            font-family: 'Poppins', sans-serif;
            font-size: 13px;
        }

        a {
            text-decoration: none;
        }

        /* SIDEBAR */

        .sidebar {
            position: fixed;
            top: 5px;
            left: 5px;
            bottom: 5px;
            width: var(--sidebar-width);
            background: var(--primary);
            border-radius: 18px;
            padding: 25px 24px 20px;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow-y: auto;
            transition: .3s ease;
        }

        .sidebar::-webkit-scrollbar {
            width: 5px;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(40,126,114,.25);
            border-radius: 10px;
        }

        .brand {
            text-align: center;
            margin-bottom: 42px;
        }

        .brand-logo {
            width: 62px;
            height: 62px;
            background: white;
            border-radius: 50%;
            margin: 5px auto 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
        }

        .brand-logo img {
            width: 85%;
            height: 85%;
            object-fit: contain;
        }

        .brand h2 {
            font-size: 17px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .brand p {
            font-size: 11px;
            color: #386C65;
            margin: 0;
        }

        .menu-label {
            font-size: 10px;
            font-weight: 700;
            color: #39756D;
            letter-spacing: 1px;
            margin: 0 0 12px 13px;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 13px;
            min-height: 44px;
            padding: 11px 14px;
            border-radius: 11px;
            color: #174C45;
            font-size: 12px;
            font-weight: 500;
            transition: .2s ease;
        }

        .sidebar-link i {
            font-size: 17px;
            width: 20px;
            text-align: center;
        }

        .sidebar-link:hover {
            background: rgba(255,255,255,.45);
            color: #155D53;
        }

        .sidebar-link.active {
            background: var(--secondary);
            color: #12665D;
            font-weight: 600;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 30px;
        }

        .logout-link {
            color: #9B3939;
        }

        .logout-link:hover {
            background: #FFECEC;
            color: #9B3939;
        }

        /* MAIN */

        .main-wrapper {
            min-height: 100vh;
            margin-left: var(--sidebar-width);
            display: flex;
            flex-direction: column;
        }

        /* NAVBAR */

        .topbar {
            min-height: 68px;
            background: #FFFFFF;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 25px;
            position: sticky;
            top: 0;
            z-index: 900;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-name {
            font-size: 13px;
            font-weight: 700;
            color: var(--dark);
        }

        .sidebar-toggle {
            display: none;
            border: 0;
            background: transparent;
            color: var(--dark);
            font-size: 22px;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification {
            color: var(--accent);
            font-size: 19px;
            margin-right: 18px;
        }

        .user-avatar {
            width: 43px;
            height: 43px;
            border-radius: 50%;
            background: var(--primary);
            color: var(--dark);
            font-size: 16px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-info strong {
            display: block;
            font-size: 12px;
            color: var(--dark);
            font-weight: 700;
        }

        .user-info span {
            font-size: 10px;
            color: var(--muted);
        }

        /* CONTENT */

        .content {
            flex: 1;
            padding: 25px 16px 28px;
        }

        .content-heading {
            margin-bottom: 25px;
        }

        .content-heading h1 {
            font-size: 21px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .content-heading p {
            color: var(--muted);
            font-size: 12px;
            margin: 0;
        }

        /* WELCOME */

        .welcome-card {
            background: linear-gradient(110deg,#DFFFF9,#E8FDFF);
            border: 1px solid #D8F4EF;
            border-radius: 16px;
            padding: 25px 27px;
            margin-bottom: 24px;
        }

        .welcome-card h2 {
            font-size: 21px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 8px;
        }

        .welcome-card p {
            font-size: 12px;
            color: #597B74;
            margin: 0;
            line-height: 1.8;
        }

        /* SUMMARY */

        .summary-card {
            height: 100%;
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 5px 16px rgba(30,80,70,.025);
            transition: .2s;
        }

        .summary-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(30,80,70,.06);
        }

        .summary-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 12px;
            background: var(--secondary);
            color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .summary-info span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            margin-bottom: 5px;
        }

        .summary-info strong {
            font-size: 14px;
            color: var(--dark);
            font-weight: 700;
        }

        /* PANEL */

        .panel-card {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 23px;
            height: 100%;
            box-shadow: 0 5px 16px rgba(30,80,70,.025);
        }

        .panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 20px;
        }

        .panel-heading h3 {
            font-size: 14px;
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }

        .panel-heading i {
            color: var(--accent);
            margin-right: 7px;
        }

        .panel-badge {
            background: var(--secondary);
            color: var(--accent);
            font-size: 9px;
            border-radius: 20px;
            padding: 7px 12px;
            white-space: nowrap;
        }

        /* QUICK MENU */

        .quick-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 15px 0;
            border-bottom: 1px solid #EDF3F1;
            color: var(--dark);
            transition: .2s;
        }

        .quick-link:last-child {
            border-bottom: none;
        }

        .quick-link:hover {
            color: var(--accent);
        }

        .quick-icon {
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--secondary);
            color: var(--accent);
            font-size: 18px;
        }

        .quick-text strong {
            display: block;
            font-size: 12px;
            font-weight: 600;
        }

        .quick-text span {
            display: block;
            color: var(--muted);
            font-size: 10px;
            margin-top: 3px;
        }

        .quick-arrow {
            margin-left: auto;
            color: #A3B5B0;
        }

        /* PROFILE */

        .profile-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 13px 0;
            border-bottom: 1px solid #EDF3F1;
            font-size: 12px;
        }

        .profile-row:last-child {
            border-bottom: 0;
        }

        .profile-row span:first-child {
            color: var(--muted);
        }

        .profile-row strong {
            color: var(--dark);
            font-weight: 600;
            text-align: right;
        }

        /* EMPTY STATE */

        .empty-state {
            text-align: center;
            padding: 45px 20px;
        }

        .empty-state-icon {
            width: 65px;
            height: 65px;
            border-radius: 18px;
            background: var(--secondary);
            color: var(--accent);
            font-size: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 17px;
        }

        .empty-state h3 {
            font-size: 15px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
        }

        .empty-state p {
            font-size: 11px;
            color: var(--muted);
                    }

        .brand-logo img {
            width: 85%;
            height: 85%;
            object-fit: contain;
        }

        .brand h2 {
            font-size: 17px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .brand p {
            font-size: 11px;
            color: #386C65;
            margin: 0;
        }

        .menu-label {
            font-size: 10px;
            font-weight: 700;
            color: #39756D;
            letter-spacing: 1px;
            margin: 0 0 12px 13px;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 13px;
            min-height: 44px;
            padding: 11px 14px;
            border-radius: 11px;
            color: #174C45;
            font-size: 12px;
            font-weight: 500;
            transition: .2s ease;
        }

        .sidebar-link i {
            font-size: 17px;
            width: 20px;
            text-align: center;
        }

        .sidebar-link:hover {
            background: rgba(255,255,255,.45);
            color: #155D53;
        }

        .sidebar-link.active {
            background: var(--secondary);
            color: #12665D;
            font-weight: 600;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 30px;
        }

        .logout-link {
            color: #9B3939;
        }

        .logout-link:hover {
            background: #FFECEC;
            color: #9B3939;
        }

        /* MAIN */

        .main-wrapper {
            min-height: 100vh;
            margin-left: var(--sidebar-width);
            display: flex;
            flex-direction: column;
        }

        /* NAVBAR */

        .topbar {
            min-height: 68px;
            background: #FFFFFF;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 25px;
            position: sticky;
            top: 0;
            z-index: 900;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-name {
            font-size: 13px;
            font-weight: 700;
            color: var(--dark);
        }

        .sidebar-toggle {
            display: none;
            border: 0;
            background: transparent;
            color: var(--dark);
            font-size: 22px;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification {
            color: var(--accent);
            font-size: 19px;
            margin-right: 18px;
        }

        .user-avatar {
            width: 43px;
            height: 43px;
            border-radius: 50%;
            background: var(--primary);
            color: var(--dark);
            font-size: 16px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-info strong {
            display: block;
            font-size: 12px;
            color: var(--dark);
            font-weight: 700;
        }

        .user-info span {
            font-size: 10px;
            color: var(--muted);
        }

        /* CONTENT */

        .content {
            flex: 1;
            padding: 25px 16px 28px;
        }

        .content-heading {
            margin-bottom: 25px;
        }

        .content-heading h1 {
            font-size: 21px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .content-heading p {
            color: var(--muted);
            font-size: 12px;
            margin: 0;
        }

        /* WELCOME */

        .welcome-card {
            background: linear-gradient(110deg,#DFFFF9,#E8FDFF);
            border: 1px solid #D8F4EF;
            border-radius: 16px;
            padding: 25px 27px;
            margin-bottom: 24px;
        }

        .welcome-card h2 {
            font-size: 21px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 8px;
        }

        .welcome-card p {
            font-size: 12px;
            color: #597B74;
            margin: 0;
            line-height: 1.8;
        }

        /* SUMMARY */

        .summary-card {
            height: 100%;
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 5px 16px rgba(30,80,70,.025);
            transition: .2s;
        }

        .summary-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(30,80,70,.06);
        }

        .summary-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 12px;
            background: var(--secondary);
            color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .summary-info span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            margin-bottom: 5px;
        }

        .summary-info strong {
            font-size: 14px;
            color: var(--dark);
            font-weight: 700;
        }

        /* PANEL */

        .panel-card {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 23px;
            height: 100%;
            box-shadow: 0 5px 16px rgba(30,80,70,.025);
        }

        .panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 20px;
        }

        .panel-heading h3 {
            font-size: 14px;
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }

        .panel-heading i {
            color: var(--accent);
            margin-right: 7px;
        }

        .panel-badge {
            background: var(--secondary);
            color: var(--accent);
            font-size: 9px;
            border-radius: 20px;
            padding: 7px 12px;
            white-space: nowrap;
        }

        /* QUICK MENU */

        .quick-link {
            display: flex;
            align-items: center;
            gap: 14px;
                        padding: 15px 0;
            border-bottom: 1px solid #EDF3F1;
            color: var(--dark);
            transition: .2s;
        }

        .quick-link:last-child {
            border-bottom: none;
        }

        .quick-link:hover {
            color: var(--accent);
        }

        .quick-icon {
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--secondary);
            color: var(--accent);
            font-size: 18px;
        }

        .quick-text strong {
            display: block;
            font-size: 12px;
            font-weight: 600;
        }

        .quick-text span {
            display: block;
            color: var(--muted);
            font-size: 10px;
            margin-top: 3px;
        }

        .quick-arrow {
            margin-left: auto;
            color: #A3B5B0;
        }

        /* PROFILE */

        .profile-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 13px 0;
            border-bottom: 1px solid #EDF3F1;
            font-size: 12px;
        }

        .profile-row:last-child {
            border-bottom: 0;
        }

        .profile-row span:first-child {
            color: var(--muted);
        }

        .profile-row strong {
            color: var(--dark);
            font-weight: 600;
            text-align: right;
        }

        /* EMPTY STATE */

        .empty-state {
            text-align: center;
            padding: 45px 20px;
        }

        .empty-state-icon {
            width: 65px;
            height: 65px;
            border-radius: 18px;
            background: var(--secondary);
            color: var(--accent);
            font-size: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 17px;
        }

        .empty-state h3 {
            font-size: 15px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
        }

        .empty-state p {
            font-size: 11px;
            color: var(--muted);
            margin: 0;
        }

        /* FOOTER */

        .footer {
            background: #FFFFFF;
            border-top: 1px solid var(--border);
            padding: 15px 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 10px;
            color: var(--muted);
        }

        .footer strong {
            color: var(--dark);
        }

        /* RESPONSIVE */

        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-110%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .main-wrapper {
                margin-left: 0;
            }

            .sidebar-toggle {
                display: inline-block;
            }
        }

        @media (max-width: 576px) {
            .topbar {
                padding: 0 15px;
            }

            .topbar-user {
                gap: 8px;
            }

            .notification {
                margin-right: 5px;
            }

            .user-info {
                display: none;
            }

            .content {
                padding: 20px 14px;
            }

            .content-heading h1 {
                font-size: 19px;
            }

            .welcome-card {
                padding: 22px 19px;
            }

            .welcome-card h2 {
                font-size: 18px;
            }

            .footer {
                flex-direction: column;
                align-items: flex-start;
                padding: 14px;
            }

            .profile-row {
                flex-direction: column;
                gap: 5px;
            }

            .profile-row strong {
                text-align: left;
            }
        }

    </style>
</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar" id="sidebar">

    <div class="brand">
            <div class="brand-logo">
            <img
                src="<?= e_siswa($project_url . '/assets/images/logo.png') ?>"
                alt="Logo Smart Education"
            >
        </div>

        <h2>Smart Education</h2>
        <p>Bimbingan Belajar Parepare</p>
    </div>

    <div class="menu-label">MENU UTAMA</div>

    <nav class="sidebar-menu">

    <!-- DASHBOARD -->
    <a href="<?= e_siswa(siswa_url('dashboard')) ?>"
       class="sidebar-link <?= $page === 'dashboard' ? 'active' : '' ?>">
        <i class="bi bi-house-door"></i>
        <span>Dashboard</span>
    </a>

    <!-- INFORMASI JADWAL -->
    <a href="<?= e_siswa(siswa_url('jadwal')) ?>"
       class="sidebar-link <?= $page === 'jadwal' ? 'active' : '' ?>">
        <i class="bi bi-calendar-week"></i>
        <span>Informasi Jadwal</span>
    </a>

    <!-- TAGIHAN -->
    <a href="<?= e_siswa(siswa_url('tagihan')) ?>"
       class="sidebar-link <?= $page === 'tagihan' ? 'active' : '' ?>">
        <i class="bi bi-receipt"></i>
        <span>Tagihan &amp; Pembayaran</span>
    </a>

    <!-- RIWAYAT -->
    <a href="<?= e_siswa(siswa_url('pembayaran')) ?>"
       class="sidebar-link <?= $page === 'pembayaran' ? 'active' : '' ?>">
        <i class="bi bi-wallet2"></i>
        <span>Riwayat Pembayaran</span>
    </a>

</nav>

    <div class="sidebar-bottom">
        <div class="menu-label">AKUN</div>

        <a
            href="#"
            class="sidebar-link logout-link"
            data-bs-toggle="modal"
            data-bs-target="#modalLogoutSiswa"
        >
            <i class="bi bi-box-arrow-right"></i>
            <span>Logout</span>
        </a>
    </div>

</aside>


<!-- MAIN WRAPPER -->

<div class="main-wrapper">

    <!-- NAVBAR -->

    <header class="topbar">

        <div class="topbar-left">

            <button
                type="button"
                class="sidebar-toggle"
                id="sidebarToggle"
            >
                <i class="bi bi-list"></i>
            </button>

            <span class="page-name">
                <?= e_siswa($page_title) ?>
            </span>

        </div>

        <div class="topbar-user">

            <i class="bi bi-bell notification"></i>

            <div class="user-avatar">
                <?= e_siswa(strtoupper(substr($nama_pengguna, 0, 1))) ?>
            </div>

            <div class="user-info">
                <strong><?= e_siswa($nama_pengguna) ?></strong>
                <span>Siswa / Orang Tua</span>
            </div>

            <i class="bi bi-chevron-down small text-muted"></i>

        </div>

    </header>


    <!-- CONTENT -->

    <main class="content">

        <?php if ($page === 'dashboard'): ?>

            <div class="content-heading">
                <h1>Dashboard</h1>
                <p>Informasi penting akun dan kegiatan belajarmu.</p>
            </div>

            <section class="welcome-card">
                <h2>Halo, <?= e_siswa($nama_pengguna) ?>! 👋</h2>
                <p>Selamat datang di Portal Siswa Smart Education Parepare.</p>
                <p>Semangat belajar dan terus tingkatkan prestasimu!</p>
            </section>

            <!-- Ringkasan Akademik & Keuangan Siswa -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-6 col-xl-3">
                  <div class="summary-card">
    <div class="summary-icon">
        <i class="bi bi-journal-bookmark-fill"></i>
    </div>
    <div class="summary-info">
        <span>Paket Belajar Aktif</span>
        <strong><?= e_siswa($pendaftaran_siswa['nama_paket'] ?? 'Belum ada paket') ?></strong>
    </div>
</div>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <a href="<?= e_siswa(siswa_url('tagihan')) ?>">
                        <div class="summary-card">
                            <div class="summary-icon">
                                <i class="bi bi-receipt"></i>
                            </div>
                            <div class="summary-info">
                                <span>Total Tagihan</span>
                                <strong>Rp <?= number_format($total_tagihan, 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <a href="<?= e_siswa(siswa_url('pembayaran')) ?>">
                        <div class="summary-card">
                            <div class="summary-icon" style="background:#E8F8F0;color:#1E7E48;">
                                <i class="bi bi-check2-circle"></i>
                            </div>
                            <div class="summary-info">
                                <span>Total Pembayaran</span>
                                <strong>Rp <?= number_format($total_dibayar_siswa, 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <a href="<?= e_siswa(siswa_url('tagihan')) ?>">
                        <div class="summary-card">
                            <div class="summary-icon" style="background:#FFF3E0;color:#E65100;">
                                <i class="bi bi-exclamation-circle"></i>
                            </div>
                            <div class="summary-info">
                                <span>Sisa Tagihan (<?= $tagihan_belum_lunas_count ?>)</span>
                                <strong>Rp <?= number_format($sisa_tagihan_siswa, 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Paket belajar & Profil Ringkas -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3>
                        <i class="bi bi-journal-bookmark-fill"></i>
                        Paket Belajar &amp; Kelas Diikuti
                    </h3>

                </div>

                <?php if (!empty($pendaftaran_siswa)): ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="profile-row">
                                <span>Nama Siswa</span>
                                <strong><?= e_siswa($nilai_profil($data_siswa_profil, ['nama_lengkap', 'nama_siswa'])) ?></strong>
                                                            </div>
                            <div class="profile-row">
                                <span>Paket Belajar</span>
                                <strong><?= e_siswa($pendaftaran_siswa['nama_paket'] ?? '-') ?> (<?= e_siswa($pendaftaran_siswa['jenjang'] ?? '-') ?>)</strong>
                            </div>
                            <div class="profile-row">
                                <span>Jenis Program</span>
                                <strong><?= e_siswa($pendaftaran_siswa['jenis_program'] ?? '-') ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="profile-row">
                                <span>Status Pendaftaran</span>
                                <strong><?= e_siswa($pendaftaran_siswa['status_pendaftaran'] ?? '-') ?></strong>
                            </div>
                            <div class="profile-row">
                                <span>Kelas yang Diikuti</span>
                                <strong>
                                    <?php if (!empty($daftar_kelas_siswa)): ?>
                                        <?= e_siswa(implode(', ', array_column($daftar_kelas_siswa, 'nama_kelas'))) ?>
                                    <?php else: ?>
                                        Belum masuk kelas
                                    <?php endif; ?>
                                </strong>
                            </div>
                            <div class="profile-row">
                                <span>Nomor Registrasi</span>
                                <strong><?= e_siswa($pendaftaran_siswa['nomor_registrasi'] ?? '-') ?></strong>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">Belum ada informasi paket belajar.</p>
                <?php endif; ?>
            </div>

            <!-- Kelas & Jadwal Belajar Mendatang -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3>
                        <i class="bi bi-calendar-week"></i>
                        Jadwal Belajar Mendatang
                    </h3>

                </div>

                <?php if (!empty($daftar_jadwal_siswa)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Kelas</th>
                                    <th>Hari</th>
                                    <th>Waktu</th>
                                    <th>Tutor</th>
                                    <th>Ruangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($daftar_jadwal_siswa as $jd): ?>
                                    <tr>
                                        <td><strong><?= e_siswa($jd['nama_kelas']) ?></strong></td>
                                        <td><span class="badge bg-light text-dark border"><?= e_siswa($jd['hari']) ?></span></td>
                                        <td><?= e_siswa(date('H:i', strtotime($jd['jam_mulai']))) ?> - <?= e_siswa(date('H:i', strtotime($jd['jam_selesai']))) ?> WITA</td>
                                        <td><?= e_siswa($jd['nama_tutor'] ?? '-') ?></td>
                                        <td><?= e_siswa($jd['nama_ruangan'] ?? '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (!empty($daftar_kelas_siswa)): ?>
                    <div class="mb-2">
                        <strong>Kelas yang diikuti:</strong>
                        <?php foreach ($daftar_kelas_siswa as $dk): ?>
                            <span class="badge bg-success-subtle text-success border me-1"><?= e_siswa($dk['nama_kelas']) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-muted mb-0 small">Jadwal aktif untuk kelas Anda belum ditetapkan oleh Admin.</p>
                <?php else: ?>
                    <p class="text-muted mb-0">Belum terdaftar pada kelas atau jadwal aktif.</p>
                <?php endif; ?>
            </div>

            <!-- Riwayat Pembayaran Terbaru -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3>
                        <i class="bi bi-wallet2"></i>
                        Riwayat Pembayaran Terbaru
                    </h3>

                </div>

                <?php if (!empty($riwayat_pembayaran_siswa)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>No. Transaksi</th>
                                    <th>Tagihan</th>
                                    <th>Tanggal</th>
                                    <th>Metode</th>
                                    <th>Nominal</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($riwayat_pembayaran_siswa, 0, 5) as $rpb): ?>
                                    <?php
                                    $stPb = strtolower((string)($rpb['status_pembayaran'] ?? ''));
                                    $stCls = $stPb === 'berhasil' ? 'bg-success' : ($stPb === 'menunggu' ? 'bg-warning text-dark' : 'bg-danger');
                                    ?>
                                    <tr>
                                        <td><strong>PAY-<?= str_pad((string)$rpb['id_pembayaran'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                                        <td>
                                            <?= e_siswa($rpb['jenis_pembayaran'] ?? '-') ?>
                                            <?php if (!empty($rpb['kode_tagihan'])): ?>
                                                <small class="text-muted d-block"><?= e_siswa($rpb['kode_tagihan']) ?> (<?= e_siswa($rpb['periode_tagihan'] ?? '-') ?>)</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= !empty($rpb['tanggal_bayar']) ? e_siswa(date('d/m/Y', strtotime($rpb['tanggal_bayar']))) : '-' ?></td>
                                        <td><?= e_siswa($rpb['metode_pembayaran'] ?? '-') ?></td>
                                        <td>Rp <?= number_format((float)$rpb['jumlah_bayar'], 0, ',', '.') ?></td>
                                        <td><span class="badge <?= $stCls ?>"><?= e_siswa($rpb['status_pembayaran']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">Belum ada transaksi pembayaran tercatat.</p>
                <?php endif; ?>
            </div>

            <?php if (!empty($daftar_notifikasi_siswa)): ?>
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3>
                        <i class="bi bi-bell"></i>
                        Pemberitahuan Terbaru
                    </h3>
                </div>
                <?php foreach ($daftar_notifikasi_siswa as $ntf): ?>
                    <div class="profile-row align-items-start">
                        <div>
                            <strong style="display:block;text-align:left;"><?= e_siswa($ntf['judul'] ?? 'Notifikasi') ?></strong>
                            <small class="text-muted"><?= e_siswa($ntf['pesan'] ?? '') ?></small>
                        </div>
                        <small class="text-muted text-nowrap"><?= !empty($ntf['created_at']) ? e_siswa(date('d/m/Y', strtotime($ntf['created_at']))) : '' ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>


        <?php elseif ($page === 'jadwal'): ?>

            <div class="content-heading">

                <h1>Informasi Jadwal</h1>

                <p>
                    Informasi program dan jadwal kegiatan belajar
                    sesuai pendaftaran siswa.
                </p>

            </div>

            <?php if ($error_jadwal !== ''): ?>

                <div class="panel-card">

                    <div class="empty-state">

                        <div class="empty-state-icon">
                            <i class="bi bi-exclamation-circle"></i>
                        </div>

                        <h3>Informasi Belum Tersedia</h3>

                        <p><?= e_siswa($error_jadwal) ?></p>

                    </div>

                </div>

            <?php elseif (!$pendaftaran_siswa): ?>

                <div class="panel-card">

                    <div class="empty-state">

                        <div class="empty-state-icon">
                            <i class="bi bi-calendar-x"></i>
                        </div>

                        <h3>Belum Ada Data Pendaftaran</h3>

                        <p>                            Informasi jadwal akan muncul setelah
                            data pendaftaran siswa tersedia.
                        </p>

                    </div>

                </div>

            <?php else: ?>

                <?php
                $jenis_program = trim(
                    (string)($pendaftaran_siswa['jenis_program'] ?? '-')
                );

                $program_normal = strtolower($jenis_program);

                $status_daftar = trim(
                    (string)($pendaftaran_siswa['status_pendaftaran'] ?? '-')
                );

                $hari_pilihan = trim(
                    (string)($pendaftaran_siswa['pilihan_hari'] ?? '')
                );

                $jam_pilihan = trim(
                    (string)($pendaftaran_siswa['pilihan_jam'] ?? '')
                );
                ?>

                <div class="row g-3 mb-4">

                    <div class="col-12 col-md-6">

                        <div class="summary-card">

                            <div class="summary-icon">
                                <i class="bi bi-book"></i>
                            </div>

                            <div class="summary-info">
                                <span>Jenis Program</span>
                                <strong>
                                    <?= e_siswa($jenis_program ?: '-') ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                    <div class="col-12 col-md-6">

                        <div class="summary-card">

                            <div class="summary-icon">
                                <i class="bi bi-patch-check"></i>
                            </div>

                            <div class="summary-info">
                                <span>Status Pendaftaran</span>
                                <strong>
                                    <?= e_siswa($status_daftar ?: '-') ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                </div>


                <!-- INFORMASI PAKET -->

                <div class="panel-card mb-3">

                    <div class="panel-heading">

                        <h3>
                            <i class="bi bi-journal-bookmark"></i>
                            Program dan Paket Belajar
                        </h3>

                        <span class="panel-badge">
                            Data Pendaftaran
                        </span>

                    </div>

                    <div class="profile-row">
                        <span>Nama Paket</span>
                        <strong>
                            <?= e_siswa($pendaftaran_siswa['nama_paket'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Jenjang</span>
                        <strong>
                            <?= e_siswa($pendaftaran_siswa['jenjang'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Tanggal Pendaftaran</span>
                        <strong>
                            <?php
                            $tanggal_daftar =
                                $pendaftaran_siswa['tanggal_pendaftaran'] ?? '';

                            echo $tanggal_daftar
                                ? e_siswa(date(
                                    'd-m-Y',
                                    strtotime($tanggal_daftar)
                                ))
                                : '-';
                            ?>
                        </strong>
                    </div>

                </div>


                <?php if ($program_normal === 'privat'): ?>


                    <div class="panel-card">

                        <div class="panel-heading">

                            <h3>
                                <i class="bi bi-calendar-week"></i>
                                Jadwal Program Privat
                            </h3>

                            <span class="panel-badge">Privat</span>

                        </div>

                        <?php if ($kelas_siswa): ?>
                            <div class="profile-row">
                                <span>Nama Kelas</span>
                                <strong><?= e_siswa($kelas_siswa['nama_kelas'] ?? '-') ?> (<?= e_siswa($kelas_siswa['kode_kelas'] ?? '-') ?>)</strong>
                            </div>
                            <div class="profile-row">
                                <span>Hari Jadwal Final</span>
                                <strong><?= e_siswa($kelas_siswa['hari'] ?? ($hari_pilihan ?: 'Belum ditentukan')) ?></strong>
                            </div>
                            <div class="profile-row">
                                <span>Jam Mulai</span>
                                <strong>
                                    <?= !empty($kelas_siswa['jam_mulai']) ? e_siswa(date('H:i', strtotime($kelas_siswa['jam_mulai']))) . ' WITA' : e_siswa($jam_pilihan ?: 'Belum ditentukan') ?>
                                </strong>
                            </div>
                            <div class="profile-row">
                                <span>Jam Selesai</span>
                                <strong>
                                    <?= !empty($kelas_siswa['jam_selesai']) ? e_siswa(date('H:i', strtotime($kelas_siswa['jam_selesai']))) . ' WITA' : 'Belum ditentukan' ?>
                                </strong>
                            </div>
                            <div class="profile-row">
                                <span>Tutor</span>
                                <strong><?= e_siswa($kelas_siswa['nama_tutor'] ?? 'Belum ditentukan') ?></strong>
                            </div>
                            <div class="profile-row">
                                <span>Ruangan</span>
                                <strong>
                                    <?= e_siswa($kelas_siswa['nama_ruangan'] ?? 'Belum ditentukan') ?>
                                    <?php if (!empty($kelas_siswa['lokasi'])): ?>
                                        - <?= e_siswa($kelas_siswa['lokasi']) ?>
                                    <?php endif; ?>
                                </strong>
                            </div>
                        <?php else: ?>
                            <div class="profile-row">
                                <span>Hari Pilihan</span>
                                <strong><?= e_siswa($hari_pilihan ?: 'Belum dipilih') ?></strong>
                            </div>
                            <div class="profile-row">
                                <span>Jam Pilihan</span>
                                <strong><?= e_siswa($jam_pilihan ?: 'Belum dipilih') ?></strong>
                            </div>
                            <div class="profile-row">
                                <span>Tutor</span>
                                <strong>Belum ditentukan</strong>
                            </div>
                            <div class="profile-row">
                                <span>Ruangan</span>
                                <strong>Belum ditentukan</strong>
                            </div>
                            <div class="alert alert-info mt-3 mb-0" style="font-size:11px;">
                                <i class="bi bi-info-circle me-1"></i>
                                Hari dan jam di atas merupakan pilihan saat pendaftaran. Tutor, ruangan, dan jadwal final akan ditampilkan setelah ditetapkan Admin.
                            </div>
                        <?php endif; ?>

                    </div>
                                    <?php elseif ($program_normal === 'reguler'): ?>

                    <!-- PROGRAM REGULER -->

                    <?php if ($kelas_siswa): ?>

                        <div class="panel-card">

                            <div class="panel-heading">

                                <h3>
                                    <i class="bi bi-calendar-week"></i>
                                    Jadwal Kelas Reguler
                                </h3>

                                <span class="panel-badge">Reguler</span>

                            </div>

                            <div class="profile-row">
                                <span>Nama Kelas</span>
                                <strong>
                                    <?= e_siswa($kelas_siswa['nama_kelas'] ?? '-') ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Kode Kelas</span>
                                <strong>
                                    <?= e_siswa($kelas_siswa['kode_kelas'] ?? '-') ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Hari</span>
                                <strong>
                                    <?= e_siswa($kelas_siswa['hari'] ?? 'Belum ditentukan') ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Jam Mulai</span>
                                <strong>
                                    <?= !empty($kelas_siswa['jam_mulai']) ? e_siswa(date('H:i', strtotime($kelas_siswa['jam_mulai']))) . ' WITA' : 'Belum ditentukan' ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Jam Selesai</span>
                                <strong>
                                    <?= !empty($kelas_siswa['jam_selesai']) ? e_siswa(date('H:i', strtotime($kelas_siswa['jam_selesai']))) . ' WITA' : 'Belum ditentukan' ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Tutor</span>
                                <strong>
                                    <?= e_siswa(
                                        $kelas_siswa['nama_tutor']
                                        ?? 'Belum ditentukan'
                                    ) ?>
                                </strong>
                            </div>

                            <div class="profile-row">
                                <span>Ruangan</span>

                                <strong>
                                    <?= e_siswa(
                                        $kelas_siswa['nama_ruangan']
                                        ?? 'Belum ditentukan'
                                    ) ?>

                                    <?php if (!empty($kelas_siswa['lokasi'])): ?>
                                        - <?= e_siswa($kelas_siswa['lokasi']) ?>
                                    <?php endif; ?>
                                </strong>

                            </div>

                            <?php if (
                                empty($kelas_siswa['hari']) ||
                                empty($kelas_siswa['jam_mulai']) ||
                                empty($kelas_siswa['jam_selesai'])
                            ): ?>

                                <div class="alert alert-warning mt-3 mb-0"
                                     style="font-size:11px;">

                                    Data kelas sudah terhubung,
                                    tetapi hari atau jam belajar
                                    belum ditentukan Admin.

                                </div>

                            <?php endif; ?>

                        </div>

                        <?php if (count($daftar_jadwal_siswa) > 1): ?>
                            <div class="panel-card mt-3">
                                <div class="panel-heading">
                                    <h3>
                                        <i class="bi bi-list-check"></i>
                                        Semua Jadwal Kelas Aktif Anda
                                    </h3>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Kelas</th>
                                                <th>Hari</th>
                                                <th>Waktu</th>
                                                <th>Tutor</th>
                                                <th>Ruangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($daftar_jadwal_siswa as $jd): ?>
                                                <tr>
                                                    <td><strong><?= e_siswa($jd['nama_kelas']) ?></strong></td>
                                                    <td><?= e_siswa($jd['hari']) ?></td>
                                                    <td><?= e_siswa(date('H:i', strtotime($jd['jam_mulai']))) ?> - <?= e_siswa(date('H:i', strtotime($jd['jam_selesai']))) ?> WITA</td>
                                                    <td><?= e_siswa($jd['nama_tutor'] ?? '-') ?></td>
                                                    <td><?= e_siswa($jd['nama_ruangan'] ?? '-') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>

                        <div class="panel-card">

                            <div class="empty-state">

                                <div class="empty-state-icon">
                                    <i class="bi bi-calendar2-minus"></i>
                                </div>

                                <h3>Belum Mendapatkan Kelas</h3>

                                <p>
                                    Pendaftaran Reguler kamu sudah tercatat,
                                    tetapi Admin belum menambahkan akunmu
                                    ke kelas.
                                </p>

                                <?php if ($hari_pilihan || $jam_pilihan): ?>

                                    <div class="mt-4 text-start"
                                         style="max-width:420px;margin-left:auto;margin-right:auto;">

                                        <div class="profile-row">
                                            <span>Hari pilihan</span>
                                            <strong>
                                                <?= e_siswa($hari_pilihan ?: '-') ?>
                                            </strong>
                                        </div>

                                        <div class="profile-row">
                                            <span>Jam pilihan</span>
                                            <strong>
                                                <?= e_siswa($jam_pilihan ?: '-') ?>
                                            </strong>
                                        </div>

                                    </div>

                                <?php endif; ?>

                                <div class="alert alert-info mt-3 mb-0"
                                     style="font-size:11px;">

                                    Jadwal kelas reguler akan muncul
                                    setelah Admin menetapkan kelas
                                    dan menambahkan siswa ke anggota kelas.

                                </div>

                            </div>

                        </div>

                    <?php endif; ?>


                <?php else: ?>

                    <div class="panel-card">

                        <div class="empty-state">

                            <div class="empty-state-icon">
                                <i class="bi bi-info-circle"></i>
                                                            </div>

                            <h3>Jenis Program Belum Dikenali</h3>

                            <p>
                                Silakan hubungi Admin untuk memeriksa
                                data program pada pendaftaran.
                            </p>

                        </div>

                    </div>

                <?php endif; ?>

            <?php endif; ?>


   <?php elseif ($page === 'tagihan' || $page === 'pembayaran'): ?>
    

            <?php
            $riwayat_pembayaran = $riwayat_pembayaran_siswa;
            $error_pembayaran = ($id_siswa <= 0) ? 'Akun ini belum terhubung dengan data siswa.' : '';
            ?>
            <?php if ($page === 'tagihan'): ?>

            <div class="content-heading">
                <h1>Tagihan &amp; Pembayaran</h1>
                <p>
                    Pantau daftar tagihan aktif, konfirmasi pembayaran, dan unduh bukti pembayaran Anda.
                </p>
            </div>

            <!-- Ringkasan Tagihan & Pembayaran -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <div class="summary-card">
                        <div class="summary-icon"><i class="bi bi-receipt"></i></div>
                        <div class="summary-info">
                            <span>Total Tagihan</span>
                            <strong>Rp <?= number_format($total_tagihan, 0, ',', '.') ?></strong>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="summary-card">
                        <div class="summary-icon" style="background:#E8F8F0;color:#1E7E48;"><i class="bi bi-check2-circle"></i></div>
                        <div class="summary-info">
                            <span>Sudah Dibayar (Berhasil)</span>
                            <strong>Rp <?= number_format($total_dibayar_siswa, 0, ',', '.') ?></strong>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="summary-card">
                        <div class="summary-icon" style="background:#FFF3E0;color:#E65100;"><i class="bi bi-wallet2"></i></div>
                        <div class="summary-info">
                            <span>Sisa Tagihan Belum Lunas</span>
                            <strong>Rp <?= number_format($sisa_tagihan_siswa, 0, ',', '.') ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DAFTAR TAGIHAN SISWA -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3>
                        <i class="bi bi-receipt-cutoff"></i>
                        Daftar Tagihan Saya
                    </h3>
                    <span class="panel-badge"><?= count($daftar_tagihan_siswa) ?> Tagihan</span>
                </div>

                <?php if ($error_pembayaran !== ''): ?>
                    <p class="text-muted mb-0"><?= e_siswa($error_pembayaran) ?></p>
                <?php elseif (empty($daftar_tagihan_siswa)): ?>
                    <p class="text-muted mb-0">Belum ada tagihan terdaftar untuk akun ini.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Kode Tagihan</th>
                                    <th>Jenis &amp; Periode</th>
                                    <th>Paket</th>
                                    <th>Jatuh Tempo</th>
                                    <th>Nominal</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($daftar_tagihan_siswa as $tg): ?>
                                    <?php
                                    $stTag = $tg['status_tagihan'];
                                    $badgeTag = 'bg-secondary';
                                    if ($stTag === 'Lunas') {
                                        $badgeTag = 'bg-success';
                                    } elseif ($stTag === 'Belum Dibayar') {
                                        $badgeTag = 'bg-danger';
                                    } elseif ($stTag === 'Menunggu Verifikasi') {
                                        $badgeTag = 'bg-warning text-dark';
                                    }
                                    ?>
                                    <tr>
                                        <td><strong><?= e_siswa($tg['kode_tagihan']) ?></strong></td>
                                        <td>
                                            <?= e_siswa($tg['jenis_tagihan']) ?>
                                            <small class="text-muted d-block"><?= e_siswa($tg['periode_tagihan']) ?></small>
                                        </td>
                                        <td><?= e_siswa($tg['nama_paket'] ?? '-') ?></td>
                                        <td><?= !empty($tg['jatuh_tempo']) ? e_siswa(date('d/m/Y', strtotime($tg['jatuh_tempo']))) : '-' ?></td>
                                        <td><strong>Rp <?= number_format((float)$tg['nominal'], 0, ',', '.') ?></strong></td>
                                        <td><span class="badge <?= $badgeTag ?>"><?= e_siswa($stTag) ?></span></td>
                                        <td>
                                            <?php if ($stTag === 'Belum Dibayar'): ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-success btn-bayar-tagihan"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalBayarTagihan"
                                                        data-id="<?= (int)$tg['id_tagihan'] ?>"
                                                        data-kode="<?= e_siswa($tg['kode_tagihan']) ?>"
                                                        data-jenis="<?= e_siswa($tg['jenis_tagihan'] . ' - ' . $tg['periode_tagihan']) ?>"
                                                        data-nominal="Rp <?= number_format((float)$tg['nominal'], 0, ',', '.') ?>">
                                                    <i class="bi bi-upload me-1"></i> Konfirmasi Bayar
                                                </button>
                                            <?php elseif ($stTag === 'Menunggu Verifikasi'): ?>
                                                <span class="text-muted small">Menunggu Admin</span>
                                            <?php elseif ($stTag === 'Lunas'): ?>
                                                <span class="text-success small fw-semibold"><i class="bi bi-check-circle-fill"></i> Lunas</span>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php else: ?>

<div class="content-heading">
    <h1>Riwayat Pembayaran</h1>
    <p>
        Lihat transaksi pembayaran, status verifikasi, dan cetak kwitansi Anda.
    </p>
</div>

            <div class="panel-card">

                <div class="panel-heading">

                    <h3>
                        <i class="bi bi-wallet2"></i>
                        Riwayat Transaksi Pembayaran
                    </h3>

                    <span class="panel-badge">
                        <?= count($riwayat_pembayaran) ?> Transaksi
                    </span>

                </div>

                <?php if ($error_pembayaran !== ''): ?>

                    <div class="empty-state">

                        <div class="empty-state-icon">
                            <i class="bi bi-exclamation-circle"></i>
                        </div>

                        <h3>Informasi Belum Tersedia</h3>

                        <p>
                            <?= e_siswa($error_pembayaran) ?>
                        </p>

                    </div>

                <?php elseif (empty($riwayat_pembayaran)): ?>

                    <div class="empty-state">

                        <div class="empty-state-icon">
                            <i class="bi bi-receipt"></i>
                        </div>

                        <h3>Belum Ada Riwayat Pembayaran</h3>

                        <p>
                            Transaksi pembayaran akan muncul
                            setelah Admin mencatat pembayaran atau Anda mengonfirmasi tagihan.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>No. Pembayaran</th>
                                                                        <th>Tagihan &amp; Jenis</th>
                                    <th>Paket</th>
                                    <th>Jumlah</th>
                                    <th>Tanggal</th>
                                    <th>Metode</th>
                                    <th>Status</th>
                                    <th>Kwitansi</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach (
                                    $riwayat_pembayaran as $i => $bayar
                                ): ?>

                                    <tr>

                                        <td><?= $i + 1 ?></td>

                                        <td>
                                            PAY-<?= str_pad(
                                                (string)$bayar['id_pembayaran'],
                                                5,
                                                '0',
                                                STR_PAD_LEFT
                                            ) ?>

                                            <?php if (!empty($bayar['nomor_registrasi'])): ?>
                                                <small class="text-muted d-block">
                                                    <?= e_siswa($bayar['nomor_registrasi']) ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= e_siswa($bayar['jenis_pembayaran'] ?? '-') ?>
                                            <?php if (!empty($bayar['kode_tagihan'])): ?>
                                                <small class="text-muted d-block">
                                                    <?= e_siswa($bayar['kode_tagihan']) ?> &bull; <?= e_siswa($bayar['periode_tagihan'] ?? '-') ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= e_siswa(
                                                $bayar['nama_paket'] ?? '-'
                                            ) ?>

                                            <small class="text-muted d-block">
                                                <?= e_siswa(
                                                    $bayar['jenjang'] ?? ''
                                                ) ?>
                                            </small>
                                        </td>

                                        <td>
                                            Rp <?= number_format(
                                                (float)($bayar['jumlah_bayar'] ?? 0),
                                                0,
                                                ',',
                                                '.'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?php
                                            if (!empty($bayar['tanggal_bayar'])) {
                                                echo e_siswa(date(
                                                    'd/m/Y',
                                                    strtotime($bayar['tanggal_bayar'])
                                                ));
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>

                                        <td>
                                            <?= e_siswa(
                                                $bayar['metode_pembayaran'] ?? '-'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?php
                                            $status = trim(
                                                (string)($bayar['status_pembayaran'] ?? '-')
                                            );

                                            $statusClass = 'bg-secondary';

                                            if (strtolower($status) === 'berhasil') {
                                                $statusClass = 'bg-success';
                                            } elseif (strtolower($status) === 'menunggu') {
                                                $statusClass = 'bg-warning text-dark';
                                            } elseif (strtolower($status) === 'ditolak') {
                                                $statusClass = 'bg-danger';
                                            }
                                            ?>

                                            <span class="badge <?= $statusClass ?>">
                                                <?= e_siswa($status) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if (strtolower($status) === 'berhasil'): ?>
                                                <a href="<?= e_siswa($project_url . '/modules/pembayaran/cetak.php?id=' . (int)$bayar['id_pembayaran']) ?>"
                                                   class="btn btn-sm btn-outline-success"
                                                   target="_blank">
                                                    <i class="bi bi-printer"></i> Cetak
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

           <?php endif; ?>

<?php if ($page === 'tagihan'): ?>

<!-- MODAL KONFIRMASI PEMBAYARAN TAGIHAN -->
<div class="modal fade" id="modalBayarTagihan" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow rounded-4">
                       <form method="POST" action="dashboard_siswa.php?menu=tagihan" enctype="multipart/form-data">
                            <input type="hidden" name="aksi" value="konfirmasi_pembayaran">
                            <input type="hidden" name="csrf_token" value="<?= e_siswa($_SESSION['csrf_portal_siswa']) ?>">
                            <input type="hidden" name="id_tagihan" id="bayar_id_tagihan" value="">
                            <div class="modal-header border-0 pb-0">
                                <h5 class="modal-title fw-bold">Konfirmasi Pembayaran Tagihan</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="p-3 rounded-3 mb-3" style="background:#F3FBF9;border:1px solid #D9EFE9;">
                                    <div class="small text-muted">Tagihan</div>
                                    <div class="fw-bold" id="bayar_kode_label">-</div>
                                    <div class="small" id="bayar_jenis_label">-</div>
                                    <div class="fw-bold text-success fs-5 mt-1" id="bayar_nominal_label">Rp 0</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Metode Pembayaran</label>
                                    <select name="metode_pembayaran" class="form-select" required>
                                        <option value="QRIS">QRIS / Transfer</option>
                                        <option value="Tunai">Tunai di Kantor</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Bukti Pembayaran (JPG/PNG/WEBP, Opsional untuk Tunai)</label>
                                    <input type="file" name="bukti_pembayaran" class="form-control" accept="image/jpeg,image/png,image/webp">
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Keterangan</label>
                                    <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Pembayaran via QRIS a.n. Orang Tua">
                                </div>
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-success">Kirim Konfirmasi</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>


        <?php elseif ($page === 'profil'): ?>

            <div class="content-heading">
                <h1>Profil Siswa</h1>
                <p>
                    Informasi lengkap data pribadi, orang tua/wali,
                    akun, dan pendaftaran bimbingan belajar.
                </p>
            </div>

            <?php if (!empty($data_siswa_profil)): ?>

                <!-- IDENTITAS SISWA -->

                <div class="panel-card mb-3">

                    <div class="d-flex align-items-center gap-3">

                        <div class="user-avatar"
                             style="width:65px;height:65px;font-size:24px;">
                                                         <?= e_siswa(strtoupper(substr(
                                (string)$nilai_profil(
                                    $data_siswa_profil,
                                    ['nama_lengkap', 'nama_siswa']
                                ),
                                0,
                                1
                            ))) ?>

                        </div>

                        <div>

                            <h3 style="font-size:17px;font-weight:700;color:var(--dark);margin-bottom:5px;">
                                <?= e_siswa($nilai_profil(
                                    $data_siswa_profil,
                                    ['nama_lengkap', 'nama_siswa']
                                )) ?>
                            </h3>

                            <p class="text-muted mb-1" style="font-size:11px;">
                                ID Siswa: <?= e_siswa($id_siswa) ?>
                            </p>

                            <?php
                            $status_siswa_profil = $nilai_profil(
                                $data_siswa_profil,
                                ['status_siswa', 'status']
                            );
                            ?>

                            <?php if ($status_siswa_profil !== '-'): ?>
                                <span class="badge bg-success">
                                    <?= e_siswa($status_siswa_profil) ?>
                                </span>
                            <?php endif; ?>

                        </div>

                    </div>

                </div>


                <!-- DATA SISWA -->

                <div class="panel-card mb-3">

                    <div class="panel-heading">
                        <h3>
                            <i class="bi bi-person-vcard"></i>
                            Data Siswa
                        </h3>
                    </div>

                    <div class="profile-row">
                        <span>Nama Lengkap</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['nama_lengkap', 'nama_siswa']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Sekolah Asal</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['sekolah_asal']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Kelas</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['kelas']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Agama</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['agama']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Tempat Lahir</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['tempat_lahir']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Tanggal Lahir</span>
                        <strong>
                            <?php
                            $tanggal_lahir_profil = $nilai_profil(
                                $data_siswa_profil,
                                ['tanggal_lahir']
                            );

                            echo $tanggal_lahir_profil !== '-'
                                ? e_siswa(date(
                                    'd-m-Y',
                                    strtotime($tanggal_lahir_profil)
                                ))
                                : '-';
                            ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Nomor HP</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['no_hp', 'no_telepon', 'nomor_hp', 'no_hp_siswa']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Nomor Rumah</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['no_rumah', 'nomor_rumah']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Alamat Rumah</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_siswa_profil,
                                ['alamat_rumah', 'alamat']
                            )) ?>
                        </strong>
                    </div>

                </div>


                <!-- DATA ORANG TUA / WALI -->

                <div class="panel-card mb-3">

                    <div class="panel-heading">
                        <h3>
                            <i class="bi bi-people"></i>
                            Data Orang Tua / Wali
                        </h3>
                    </div>

                    <div class="profile-row">
                        <span>Nama Ayah</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['nama_ayah']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Nama Ibu</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['nama_ibu']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Nama Pemberi Informasi</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['nama_pemberi_informasi']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                                                <span>Nomor HP Ayah</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['no_hp_ayah', 'no_telepon_ayah']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Nomor HP Ibu</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['no_hp_ibu', 'no_telepon_ibu']
                            )) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Alamat Orang Tua</span>
                        <strong>
                            <?= e_siswa($nilai_profil(
                                $data_orang_tua_profil,
                                ['alamat_rumah', 'alamat']
                            )) ?>
                        </strong>
                    </div>

                </div>


                <!-- INFORMASI PENDAFTARAN -->

                <div class="panel-card mb-3">

                    <div class="panel-heading">
                        <h3>
                            <i class="bi bi-journal-bookmark"></i>
                            Informasi Pendaftaran
                        </h3>
                    </div>

                    <?php if ($pendaftaran_siswa): ?>

                        <div class="profile-row">
                            <span>Nomor Registrasi</span>
                            <strong>
                                <?= e_siswa(
                                    $pendaftaran_siswa['nomor_registrasi']
                                    ?? $pendaftaran_siswa['id_pendaftaran']
                                    ?? '-'
                                ) ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Paket Belajar</span>
                            <strong>
                                <?= e_siswa($pendaftaran_siswa['nama_paket'] ?? '-') ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Jenjang</span>
                            <strong>
                                <?= e_siswa($pendaftaran_siswa['jenjang'] ?? '-') ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Harga Paket</span>
                            <strong>
                                <?= isset($pendaftaran_siswa['harga'])
                                    ? 'Rp ' . number_format(
                                        (float)$pendaftaran_siswa['harga'],
                                        0,
                                        ',',
                                        '.'
                                    )
                                    : '-' ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Jenis Program</span>
                            <strong>
                                <?= e_siswa($pendaftaran_siswa['jenis_program'] ?? '-') ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Pilihan Hari</span>
                            <strong>
                                <?= e_siswa($pendaftaran_siswa['pilihan_hari'] ?? '-') ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Pilihan Jam</span>
                            <strong>
                                <?php
                                $jam_profil = $pendaftaran_siswa['pilihan_jam'] ?? '';

                                echo $jam_profil
                                    ? e_siswa(date('H:i', strtotime($jam_profil)))
                                    : '-';
                                ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Tanggal Pendaftaran</span>
                            <strong>
                                <?php
                                $tanggal_daftar_profil =
                                    $pendaftaran_siswa['tanggal_pendaftaran'] ?? '';

                                echo $tanggal_daftar_profil
                                    ? e_siswa(date(
                                        'd-m-Y',
                                        strtotime($tanggal_daftar_profil)
                                    ))
                                    : '-';
                                ?>
                            </strong>
                        </div>

                        <div class="profile-row">
                            <span>Status Pendaftaran</span>
                            <strong>
                                <?= e_siswa($pendaftaran_siswa['status_pendaftaran'] ?? '-') ?>
                            </strong>
                        </div>

                    <?php else: ?>

                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="bi bi-journal-x"></i>
                            </div>

                            <h3>Belum Ada Data Pendaftaran</h3>

                            <p>
                                Informasi pendaftaran belum tersedia.
                            </p>
                        </div>

                    <?php endif; ?>

                </div>


                <!-- INFORMASI AKUN -->

                <div class="panel-card">

                    <div class="panel-heading">
                        <h3>
                            <i class="bi bi-shield-lock"></i>
                            Informasi Akun
                        </h3>
                    </div>

                    <div class="profile-row">
                        <span>Username</span>
                        <strong>
                            <?= e_siswa($username) ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Email</span>
                        <strong>
                            <?= e_siswa($email ?: '-') ?>
                        </strong>
                    </div>

                    <div class="profile-row">
                        <span>Jenis Akun</span>
                        <strong>Siswa / Orang Tua</strong>
                    </div>

                </div>

            <?php else: ?>

                <div class="panel-card">

                    <div class="empty-state">

                        <div class="empty-state-icon">
                            <i class="bi bi-person-x"></i>
                        </div>

                        <h3>Data Siswa Tidak Ditemukan</h3>

                        <p>
                            Data siswa belum terhubung dengan akun                             yang sedang digunakan.
                        </p>

                    </div>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </main>


    <!-- FOOTER -->

    <footer class="footer">

        <div>
            &copy; <?= date('Y') ?>
            <strong>Smart Education Parepare.</strong>
            All rights reserved.
        </div>

        <div>
            Portal Siswa Smart Education
        </div>

    </footer>

</div>


<!-- MODAL KONFIRMASI LOGOUT -->
<div class="modal fade" id="modalLogoutSiswa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-body text-center p-4">
                <div class="mb-3" style="width:56px;height:56px;border-radius:50%;background:#FFF0F0;color:#DC3545;display:inline-flex;align-items:center;justify-content:center;font-size:24px;">
                    <i class="bi bi-box-arrow-right"></i>
                </div>
                <h5 class="fw-bold mb-2">Konfirmasi Logout</h5>
                <p class="text-muted small mb-4">Apakah Anda yakin ingin keluar dari akun?</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-light px-3" data-bs-dismiss="modal">Batal</button>
                    <a href="<?= e_siswa($logout_url) ?>" class="btn btn-danger px-3">Ya, Logout</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- JAVASCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php
$flash_siswa = get_flash();
if (!empty($flash_siswa)):
    $s_icon = 'success';
    $s_title = 'Berhasil!';
    if (($flash_siswa['type'] ?? '') === 'danger' || ($flash_siswa['type'] ?? '') === 'error') {
        $s_icon = 'error';
        $s_title = 'Gagal!';
    } elseif (($flash_siswa['type'] ?? '') === 'warning') {
        $s_icon = 'warning';
        $s_title = 'Perhatian!';
    } elseif (($flash_siswa['type'] ?? '') === 'info') {
        $s_icon = 'info';
        $s_title = 'Informasi';
    }
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: <?= json_encode($s_icon); ?>,
        title: <?= json_encode($s_title); ?>,
        text: <?= json_encode($flash_siswa['message']); ?>,
        confirmButtonText: 'OK',
        confirmButtonColor: '#27877B',
        background: '#FFFFFF',
        color: '#172B2A',
        allowOutsideClick: false
    });
});
</script>
<?php endif; ?>

<script>
document.querySelectorAll('.btn-bayar-tagihan').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('bayar_id_tagihan').value = this.getAttribute('data-id') || '';
        document.getElementById('bayar_kode_label').textContent = this.getAttribute('data-kode') || '-';
        document.getElementById('bayar_jenis_label').textContent = this.getAttribute('data-jenis') || '-';
        document.getElementById('bayar_nominal_label').textContent = this.getAttribute('data-nominal') || 'Rp 0';
    });
});

const sidebar = document.getElementById('sidebar');
const sidebarToggle = document.getElementById('sidebarToggle');

sidebarToggle.addEventListener('click', function () {
    sidebar.classList.toggle('show');
});

document.addEventListener('click', function(event) {
    if (window.innerWidth <= 992) {
        if (
            sidebar.classList.contains('show') &&
            !sidebar.contains(event.target) &&
            !sidebarToggle.contains(event.target)
        ) {
            sidebar.classList.remove('show');
        }
    }
});
</script>

</body>
</html>