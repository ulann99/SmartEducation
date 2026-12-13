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
require_once BASEPATH . '/includes/profile_helper.php';
require_once BASEPATH . '/includes/paket_data_helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';

require_login();

$role = strtolower(trim((string)($_SESSION['role'] ?? '')));

if (!in_array($role, ['siswa', 'siswa_orang_tua'], true)) {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini khusus siswa/orang tua.');
}

$ownUserId = (int)($_SESSION['user_id'] ?? 0);
$profileData = fetch_own_profile_data($pdo, $ownUserId);
if (!$profileData) {
    set_flash('danger', 'Data akun Anda tidak ditemukan.');
    header('Location: ../modules/auth/login.php');
    exit;
}

// DATA PENGGUNA
$nama_pengguna       = $profileData['user']['nama_lengkap'] ?? ($_SESSION['nama_lengkap'] ?? 'Pengguna');
$username            = $profileData['user']['username'] ?? ($_SESSION['username'] ?? '-');
$email               = $profileData['user']['email'] ?? ($_SESSION['email'] ?? '-');
$id_siswa            = (int)($profileData['user']['id_siswa'] ?? ($_SESSION['id_siswa'] ?? 0));
$siswa_profile       = $profileData['siswa'] ?? null;
$jenjang_siswa_login = $id_siswa > 0
    ? normalize_jenjang_pendidikan($siswa_profile['jenjang'] ?? '')
    : '';
$avatar_url_siswa    = get_user_avatar_url($profileData['user']['foto'] ?? null);

if (empty($_SESSION['csrf_portal_siswa'])) {
    $_SESSION['csrf_portal_siswa'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['aksi'] ?? '', ['update_profil', 'ubah_password'], true)) {
    handle_own_profile_post($pdo, $profileData['user'], 'csrf_portal_siswa', 'dashboard_siswa.php?menu=profil');
}

// =====================================================
// PROSES PILIH / TAMBAH PAKET BELAJAR OLEH SISWA
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'pilih_paket') {
    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($_SESSION['csrf_portal_siswa'], $csrf_post)) {
        set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
        header('Location: dashboard_siswa.php?menu=paket');
        exit;
    }

    if ($id_siswa <= 0) {
        set_flash('danger', 'Akun Anda belum terhubung dengan data siswa.');
        header('Location: dashboard_siswa.php?menu=paket');
        exit;
    }

    $id_paket_post  = filter_var($_POST['id_paket'] ?? null, FILTER_VALIDATE_INT);
    $id_jadwal_post = filter_var($_POST['id_jadwal'] ?? null, FILTER_VALIDATE_INT);

    if (!$id_paket_post || $id_paket_post <= 0) {
        set_flash('danger', 'Paket belajar yang dipilih tidak valid.');
        header('Location: dashboard_siswa.php?menu=paket');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmtS = $pdo->prepare("
            SELECT id_siswa, nama_lengkap, jenjang, status_siswa
            FROM siswa
            WHERE id_siswa = :sid
            LIMIT 1
            FOR UPDATE
        ");
        $stmtS->execute([':sid' => $id_siswa]);
        $siswaRow = $stmtS->fetch(PDO::FETCH_ASSOC);
        if (!$siswaRow) {
            throw new RuntimeException('Data siswa tidak ditemukan di database.');
        }
        if (($siswaRow['status_siswa'] ?? 'Aktif') !== 'Aktif') {
            throw new RuntimeException('Status siswa sedang Nonaktif sehingga tidak dapat menambah paket baru.');
        }

        $jenjangSiswaDb = normalize_jenjang_pendidikan($siswaRow['jenjang'] ?? '');
        if ($jenjangSiswaDb === '') {
            throw new RuntimeException('Jenjang pendidikan pada profil siswa belum terdaftar atau tidak valid. Silakan hubungi Admin.');
        }

        $stmtP = $pdo->prepare("
            SELECT id_paket, kode_paket, nama_paket, jenjang, harga, durasi, status
            FROM paket_belajar
            WHERE id_paket = :pid
            LIMIT 1
        ");
        $stmtP->execute([':pid' => $id_paket_post]);
        $paketRow = $stmtP->fetch(PDO::FETCH_ASSOC);
        if (!$paketRow) {
            throw new RuntimeException('Paket belajar tidak ditemukan.');
        }
        if (!is_paket_allowed_for_student_jenjang($jenjangSiswaDb, (string)($paketRow['jenjang'] ?? ''))) {
            throw new RuntimeException('Paket yang Anda pilih tidak sesuai dengan jenjang pendidikan Anda.');
        }
        if (strtolower(trim((string)($paketRow['status'] ?? ''))) !== 'aktif') {
            throw new RuntimeException('Paket belajar sedang tidak aktif.');
        }

        // Cegah penambahan paket yang sama berulang apabila masih aktif atau menunggu verifikasi
        $stmtDupPaket = $pdo->prepare("
            SELECT id_pendaftaran, nomor_registrasi, status_pendaftaran
            FROM pendaftaran
            WHERE id_siswa = :sid
              AND id_paket = :pid
              AND status_pendaftaran IN ('Diterima', 'Menunggu')
            LIMIT 1
            FOR UPDATE
        ");
        $stmtDupPaket->execute([
            ':sid' => $id_siswa,
            ':pid' => $id_paket_post,
        ]);
        $dupPaket = $stmtDupPaket->fetch(PDO::FETCH_ASSOC);
        if ($dupPaket) {
            throw new RuntimeException(
                'Anda sudah memiliki paket "' . $paketRow['nama_paket'] . '" (' . $dupPaket['nomor_registrasi'] . ' - Status: ' . $dupPaket['status_pendaftaran'] . '). Paket yang sama tidak dapat ditambahkan berulang.'
            );
        }

        $id_kelas_pick  = null;
        $id_jadwal_pick = null;
        $pilihan_hari   = 'Menunggu Jadwal';
        $pilihan_jam    = '15:00:00';

        // Periksa apakah paket memiliki jadwal kelas aktif
        $stmtCekJadwalCount = $pdo->prepare("
            SELECT COUNT(*)
            FROM jadwal j
            INNER JOIN kelas k ON k.id_kelas = j.id_kelas
            WHERE k.id_paket = :pid
              AND j.status_jadwal = 'Aktif'
              AND k.status_kelas = 'Aktif'
        ");
        $stmtCekJadwalCount->execute([':pid' => $id_paket_post]);
        $availableScheduleCount = (int)$stmtCekJadwalCount->fetchColumn();

        if ($id_jadwal_post && $id_jadwal_post > 0) {
            $stmtJ = $pdo->prepare("
                SELECT j.id_jadwal, j.hari, j.tanggal, j.jam_mulai, j.jam_selesai,
                       k.id_kelas, k.nama_kelas, k.max_siswa, r.kapasitas AS kapasitas_ruangan
                FROM jadwal j
                INNER JOIN kelas k ON k.id_kelas = j.id_kelas
                LEFT JOIN tutor t ON t.id_tutor = j.id_tutor
                LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
                WHERE j.id_jadwal = :id_jadwal
                  AND k.id_paket = :id_paket
                  AND j.status_jadwal = 'Aktif'
                  AND k.status_kelas = 'Aktif'
                  AND (t.id_tutor IS NULL OR t.status_tutor = 'Aktif')
                  AND (r.id_ruangan IS NULL OR r.status_ruangan = 'Aktif')
                LIMIT 1
                FOR UPDATE
            ");
            $stmtJ->execute([
                ':id_jadwal' => $id_jadwal_post,
                ':id_paket'  => $id_paket_post,
            ]);
            $jRow = $stmtJ->fetch(PDO::FETCH_ASSOC);
            if (!$jRow) {
                throw new RuntimeException('Jadwal belajar yang dipilih tidak sesuai dengan paket.');
            }

            $id_kelas_pick  = (int)$jRow['id_kelas'];
            $id_jadwal_pick = (int)$jRow['id_jadwal'];
            $pilihan_hari   = $jRow['hari'];
            $pilihan_jam    = $jRow['jam_mulai'];

            // Cek kuota kelas
            $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
            $stmtCnt->execute([$id_kelas_pick]);
            $terisi = (int)$stmtCnt->fetchColumn();
            $kap  = (int)($jRow['kapasitas_ruangan'] ?? 0);
            $maxK = (int)($jRow['max_siswa'] ?? 0);
            if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) {
                $kap = $maxK;
            }
            if ($kap > 0 && $terisi >= $kap) {
                throw new RuntimeException("Kuota kelas {$jRow['nama_kelas']} sudah penuh ({$terisi}/{$kap}). Silakan pilih jadwal lain.");
            }

            // Cek bentrok jadwal dengan kelas lain yang sudah diikuti siswa (sadar tanggal)
            $jRowTgl = !empty($jRow['tanggal']) ? $jRow['tanggal'] : null;
            $stmtBentrok = $pdo->prepare("
                SELECT k2.nama_kelas, j2.hari, j2.tanggal, j2.jam_mulai, j2.jam_selesai
                FROM anggota_kelas ak
                INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                WHERE ak.id_siswa = ?
                  AND ak.id_kelas <> ?
                  AND (
                      (j2.tanggal IS NOT NULL AND ? IS NOT NULL AND j2.tanggal = ?)
                      OR ((j2.tanggal IS NULL OR ? IS NULL) AND j2.hari = ?)
                  )
                  AND j2.jam_mulai < ?
                  AND j2.jam_selesai > ?
                LIMIT 1
            ");
            $stmtBentrok->execute([$id_siswa, $id_kelas_pick, $jRowTgl, $jRowTgl, $jRowTgl, $jRow['hari'], $jRow['jam_selesai'], $jRow['jam_mulai']]);
            if ($b = $stmtBentrok->fetch(PDO::FETCH_ASSOC)) {
                $tglB = !empty($b['tanggal']) ? ' ' . $b['tanggal'] : '';
                throw new RuntimeException(
                    "Jadwal yang dipilih bentrok dengan kelas {$b['nama_kelas']} ({$b['hari']}{$tglB} " . substr($b['jam_mulai'], 0, 5) . "-" . substr($b['jam_selesai'], 0, 5) . ")."
                );
            }
        } elseif ($availableScheduleCount > 0) {
            throw new RuntimeException('Silakan pilih jadwal kelas yang tersedia untuk paket ini.');
        }

        $nomor_reg     = generate_entity_code($pdo, 'pendaftaran');
        $jenis_program = derive_program_by_paket($paketRow['nama_paket']);
        $periode_now   = date('Y-m');

        $stmtInsReg = $pdo->prepare("
            INSERT INTO pendaftaran (
                nomor_registrasi, id_siswa, id_paket, id_kelas, id_jadwal,
                periode, tanggal_pendaftaran, jenis_program, pilihan_hari, pilihan_jam,
                biaya_pendaftaran, status_pendaftaran, status_dokumen
            ) VALUES (
                :nomor, :id_siswa, :id_paket, :id_kelas, :id_jadwal,
                :periode, CURDATE(), :program, :hari, :jam,
                :biaya, 'Menunggu', 'Belum Diunggah'
            )
        ");
        $stmtInsReg->execute([
            ':nomor'     => $nomor_reg,
            ':id_siswa'  => $id_siswa,
            ':id_paket'  => $id_paket_post,
            ':id_kelas'  => null,
            ':id_jadwal' => null,
            ':periode'   => $periode_now,
            ':program'   => $jenis_program,
            ':hari'      => $pilihan_hari,
            ':jam'       => $pilihan_jam,
            ':biaya'     => (float)$paketRow['harga'],
        ]);
        $new_pendaftaran_id = (int)$pdo->lastInsertId();

        $kode_tagihan = 'INV-REG-' . str_pad((string)$new_pendaftaran_id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare("
            INSERT INTO tagihan (
                kode_tagihan, id_siswa, id_pendaftaran, id_paket,
                jenis_tagihan, periode_tagihan, nominal, jatuh_tempo,
                status_tagihan, keterangan
            ) VALUES (
                :kode, :id_siswa, :id_pendaftaran, :id_paket,
                'Bulanan', :periode, :nominal, CURDATE(),
                'Belum Dibayar', :ket
            )
        ")->execute([
            ':kode'           => $kode_tagihan,
            ':id_siswa'       => $id_siswa,
            ':id_pendaftaran' => $new_pendaftaran_id,
            ':id_paket'       => $id_paket_post,
            ':periode'        => $periode_now,
            ':nominal'        => (float)$paketRow['harga'],
            ':ket'            => 'Tagihan Paket (' . $nomor_reg . ' / ' . $periode_now . ') - ' . $paketRow['nama_paket'],
        ]);

        notify_siswa(
            $pdo,
            $id_siswa,
            'Paket Belajar Dipilih (' . $nomor_reg . ')',
            'Anda memilih paket belajar ' . $paketRow['nama_paket'] . ' (' . $paketRow['jenjang'] . '). Tagihan ' . $kode_tagihan . ' telah dibuat dan pendaftaran menunggu verifikasi Admin.',
            'paket',
            'pendaftaran',
            $new_pendaftaran_id,
            'siswa_pilih_paket_' . $new_pendaftaran_id,
            'portal_siswa/dashboard_siswa.php?menu=paket'
        );

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'pendaftaran',
            'Penambahan Paket Belajar Siswa',
            "{$nama_pengguna} memilih paket {$paketRow['nama_paket']} ({$nomor_reg}) dan menunggu verifikasi.",
            'pendaftaran',
            $new_pendaftaran_id,
            'adm_pilih_paket_' . $new_pendaftaran_id,
            'modules/pendaftaran/index.php'
        );

        $pdo->commit();
        set_flash(
            'success',
            'Paket belajar "' . $paketRow['nama_paket'] . '" berhasil ditambahkan (' . $nomor_reg . '). Tagihan telah dibuat pada menu Tagihan & Pembayaran.'
        );
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }

    header('Location: dashboard_siswa.php?menu=paket');
    exit;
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

    if (!$id_tagihan_post || $id_tagihan_post <= 0 || !in_array($metode_post, ['Tunai', 'Transfer Bank', 'QRIS'], true)) {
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

    if (in_array($metode_post, ['QRIS', 'Transfer Bank'], true) && empty($bukti_filename)) {
        set_flash('danger', 'Untuk pembayaran via ' . $metode_post . ', silakan unggah bukti pembayaran agar dapat diverifikasi oleh Admin.');
        header('Location: dashboard_siswa.php?menu=tagihan');
        exit;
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
            : ('Konfirmasi pembayaran siswa via ' . $metode_post . ' untuk ' . $tagihanRow['kode_tagihan'] . ' (' . $tagihanRow['periode_tagihan'] . ')');

        $kode_pembayaran = generate_entity_code($pdo, 'pembayaran');
        $stmtIns = $pdo->prepare("
            INSERT INTO pembayaran
                (kode_pembayaran, id_pendaftaran, id_tagihan, id_siswa, jenis_pembayaran, jumlah_bayar, tanggal_bayar, metode_pembayaran, status_pembayaran, bukti_pembayaran, keterangan)
            VALUES
                (:kode_pembayaran, :id_pendaftaran, :id_tagihan, :id_siswa, :jenis_pembayaran, :jumlah_bayar, CURDATE(), :metode_pembayaran, 'Menunggu', :bukti_pembayaran, :keterangan)
        ");
        $stmtIns->execute([
            ':kode_pembayaran'   => $kode_pembayaran,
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

        $newPayId = (int)$pdo->lastInsertId();
        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'verifikasi_pembayaran',
            'Pembayaran Perlu Diverifikasi',
            "{$nama_pengguna} mengonfirmasi pembayaran tagihan {$tagihanRow['kode_tagihan']} sebesar " . format_rupiah($tagihanRow['nominal']) . " ({$metode_post}) dan menunggu verifikasi.",
            'pembayaran',
            $newPayId,
            'pay_verify_' . $newPayId,
            'modules/pembayaran/index.php?tab=kelola'
        );

        $pdo->commit();
        set_flash('success', 'Konfirmasi pembayaran untuk tagihan ' . $tagihanRow['kode_tagihan'] . ' berhasil dikirim dan berstatus Menunggu Verifikasi Admin.');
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
    'paket',
    'jadwal',
    'tagihan',
    'pembayaran',
    'profil',
    'notifikasi'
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
    'paket'      => 'Paket Belajar',
    'jadwal'     => 'Informasi Jadwal',
    'tagihan'    => 'Tagihan & Pembayaran',
    'pembayaran' => 'Riwayat Pembayaran',
    'profil'     => 'Data Pribadi',
    'notifikasi' => 'Semua Notifikasi'
];

$page_title = $menu_titles[$page];

// =====================================================
// DATA PENDAFTARAN, KELAS, DAN JADWAL SISWA
// =====================================================

global $pdo;

$daftar_kelas_siswa  = [];
$daftar_jadwal_siswa = [];
$jadwal_terdekat     = null;
$error_jadwal        = '';

if ($id_siswa > 0) {
    try {
        // Ambil semua kelas aktif yang diikuti siswa (hanya dari pendaftaran berstatus Diterima)
        $stmtDaftarKelas = $pdo->prepare("
            SELECT
                k.id_kelas,
                k.kode_kelas,
                k.nama_kelas,
                k.id_paket,
                k.status_kelas,
                t.nama_tutor,
                t.keahlian AS mata_pelajaran,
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
              AND (
                  k.id_paket IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd_ok
                      WHERE pd_ok.id_siswa = ak.id_siswa
                        AND pd_ok.id_paket = k.id_paket
                        AND pd_ok.status_pendaftaran = 'Diterima'
                  )
              )
            ORDER BY ak.id_anggota DESC
        ");
        $stmtDaftarKelas->execute(['id_siswa' => $id_siswa]);
        $daftar_kelas_siswa = $stmtDaftarKelas->fetchAll(PDO::FETCH_ASSOC);

        // Ambil seluruh jadwal aktif dari tabel `jadwal` sesuai kelas yang sah diikuti siswa (status Diterima)
        $stmtJadwal = $pdo->prepare("
            SELECT
                j.id_jadwal,
                j.kode_jadwal,
                j.hari,
                j.tanggal,
                j.periode,
                j.jam_mulai,
                j.jam_selesai,
                j.status_jadwal,
                j.metode_pembuatan,
                k.id_kelas,
                k.kode_kelas,
                k.nama_kelas,
                k.status_kelas,
                pb.nama_paket,
                pb.jenjang,
                pb.jenjang AS jenjang_paket,
                t.nama_tutor,
                t.keahlian AS mata_pelajaran,
                r.nama_ruangan,
                r.kapasitas,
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
                ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
            LEFT JOIN ruangan r
                ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
            WHERE ak.id_siswa = :id_siswa
              AND (
                  k.id_paket IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd_ok
                      WHERE pd_ok.id_siswa = ak.id_siswa
                        AND pd_ok.id_paket = k.id_paket
                        AND pd_ok.status_pendaftaran = 'Diterima'
                  )
              )
            ORDER BY
                (j.tanggal IS NULL) ASC,
                j.tanggal ASC,
                FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
                j.jam_mulai ASC
        ");
        $stmtJadwal->execute(['id_siswa' => $id_siswa]);
        $daftar_jadwal_siswa = $stmtJadwal->fetchAll(PDO::FETCH_ASSOC);

        // Tentukan jadwal belajar terdekat dari tanggal/hari & jam saat ini
        if (!empty($daftar_jadwal_siswa)) {
            $todayDate = date('Y-m-d');
            $nowTime = date('H:i:s');
            $bestTimestamp = PHP_INT_MAX;
            foreach ($daftar_jadwal_siswa as $jdItem) {
                if (!empty($jdItem['tanggal'])) {
                    $dtStr = $jdItem['tanggal'] . ' ' . $jdItem['jam_mulai'];
                    if ($jdItem['tanggal'] > $todayDate || ($jdItem['tanggal'] === $todayDate && (string)$jdItem['jam_selesai'] >= $nowTime)) {
                        $tsItem = strtotime($dtStr);
                        if ($tsItem !== false && $tsItem < $bestTimestamp) {
                            $bestTimestamp = $tsItem;
                            $jadwal_terdekat = $jdItem;
                        }
                    }
                }
            }
            if ($jadwal_terdekat === null) {
                $dayOrder = [
                    'Senin'  => 1, 'Selasa' => 2, 'Rabu'   => 3,
                    'Kamis'  => 4, 'Jumat'  => 5, 'Sabtu'  => 6, 'Minggu' => 7,
                ];
                $todayNum = (int)date('N');
                $bestDiff = PHP_INT_MAX;

                foreach ($daftar_jadwal_siswa as $jdItem) {
                    $dNum = $dayOrder[$jdItem['hari']] ?? 8;
                    $dayDelta = ($dNum - $todayNum + 7) % 7;
                    if ($dayDelta === 0 && (string)$jdItem['jam_selesai'] < $nowTime) {
                        $dayDelta = 7;
                    }
                    $timeMinutes = ((int)substr((string)$jdItem['jam_mulai'], 0, 2) * 60) + (int)substr((string)$jdItem['jam_mulai'], 3, 2);
                    $score = ($dayDelta * 1440) + $timeMinutes;
                    if ($score < $bestDiff) {
                        $bestDiff = $score;
                        $jadwal_terdekat = $jdItem;
                    }
                }
            }
        }
    } catch (PDOException $e) {
        $error_jadwal = 'Informasi jadwal belum dapat dimuat. Silakan coba kembali.';
        error_log('Portal siswa: ' . $e->getMessage());
    }
} else {
    $error_jadwal = 'Akun ini belum terhubung dengan data siswa.';
}

// =====================================================
// DATA TAGIHAN, PEMBAYARAN & NOTIFIKASI SISWA
// =====================================================
$daftar_tagihan_siswa     = [];
$riwayat_pembayaran_siswa = [];
$daftar_notifikasi_siswa  = [];
$total_dibayar_siswa      = 0.0;
$sisa_tagihan_siswa       = 0.0;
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
            if (in_array($tgRow['status_tagihan'], ['Belum Dibayar', 'Menunggu Verifikasi'], true)) {
                $sisa_tagihan_siswa += $nom;
                $tagihan_belum_lunas_count++;
            }
        }

        $stmtPaySiswa = $pdo->prepare("
            SELECT
                pb.id_pembayaran,
                pb.kode_pembayaran,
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
            LEFT JOIN paket_belajar pk ON pk.id_paket = COALESCE(t.id_paket, p.id_paket)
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

        if (empty($_SESSION['csrf_notifikasi'])) {
            $_SESSION['csrf_notifikasi'] = bin2hex(random_bytes(32));
        }
    } catch (PDOException $e) {
        error_log('Portal siswa billing/notif: ' . $e->getMessage());
    }
}

sync_user_notifications($pdo, $ownUserId, $role, $id_siswa);
$unread_notif_count      = get_unread_notification_count($pdo, $ownUserId, $role, $id_siswa);
$daftar_notifikasi_siswa = get_user_notifications($pdo, $ownUserId, $role, $id_siswa, 8, 0, 'all');

$siswa_paket_overview  = get_student_paket_overview($pdo, $id_siswa);
$paket_tersedia_list   = [];
$jadwal_by_paket_siswa = [];
$enrolled_paket_ids    = [];
foreach ($siswa_paket_overview['riwayat_paket'] as $pkRw) {
    $stPkRw = $pkRw['status_pendaftaran'] ?? '';
    if (in_array($stPkRw, ['Diterima', 'Menunggu'], true)) {
        $pidRw = (int)$pkRw['id_paket'];
        if (!isset($enrolled_paket_ids[$pidRw]) || $stPkRw === 'Diterima') {
            $enrolled_paket_ids[$pidRw] = $stPkRw;
        }
    }
}

if ($page === 'paket') {
    $paket_tersedia_list = ($id_siswa > 0 && $jenjang_siswa_login !== '')
        ? get_paket_tersedia_by_jenjang($pdo, $jenjang_siswa_login)
        : [];
    $jadwal_by_paket_siswa = get_jadwal_by_paket_map($pdo);
}

$pengaturan_sistem = get_setting();
$qris_rel_path     = trim((string)($pengaturan_sistem['qris_image'] ?? 'assets/images/qris-smart-education.png'));
if ($qris_rel_path === '' || !is_file(BASEPATH . '/' . ltrim($qris_rel_path, '/'))) {
    $qris_rel_path = 'assets/images/qris-smart-education.png';
}
$qris_img_url = $project_url . '/' . ltrim($qris_rel_path, '/');

$notif_filter_page = trim((string)($_GET['status'] ?? 'all'));
if (!in_array($notif_filter_page, ['all', 'unread', 'read'], true)) {
    $notif_filter_page = 'all';
}
$notif_all_page_items = ($page === 'notifikasi')
    ? get_user_notifications($pdo, $ownUserId, $role, $id_siswa, 30, 0, $notif_filter_page)
    : [];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e_siswa($page_title) ?> | Smart Education</title>

    <!-- GOOGLE FONT -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- BOOTSTRAP -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- BOOTSTRAP ICON -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        :root {
            --primary: #98EDE1;
            --secondary: #E8FDFF;
            --dark: #173B38;
            --accent: #287E72;
            --text: #000000;
            --muted: #5a6c68;
            --background: #F5FAF9;
            --border: #E4EFEC;
            --sidebar-width: 264px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            max-width: 100%;
            overflow-x: clip;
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
        .sidebar-overlay {
            display: none;
        }

        .sidebar {
            position: fixed;
            top: 5px;
            left: 5px;
            bottom: 5px;
            width: var(--sidebar-width);
            background: var(--primary);
            border-radius: 18px;
            padding: 22px 14px 20px;
            display: flex;
            flex-direction: column;
            z-index: 1050;
            overflow-y: auto;
            overflow-x: hidden;
            transition: transform .25s ease;
        }

        .sidebar::-webkit-scrollbar {
            width: 5px;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(40,126,114,.25);
            border-radius: 10px;
        }

        .brand {
            position: relative;
            text-align: center;
            margin-bottom: 28px;
            padding: 4px 6px;
        }

        .sidebar-close-btn {
            display: none;
            position: absolute;
            top: 0;
            right: 0;
            width: 34px;
            height: 34px;
            border: none;
            border-radius: 9px;
            background: rgba(255, 255, 255, 0.55);
            color: #000000;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            cursor: pointer;
        }

        .brand-logo {
            width: 58px;
            height: 58px;
            background: white;
            border-radius: 50%;
            margin: 4px auto 10px;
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
            color: #000000;
            margin-bottom: 4px;
        }

        .brand p {
            font-size: 11px;
            color: #173B38;
            margin: 0;
        }

        .menu-label {
            font-size: 10px;
            font-weight: 700;
            color: #39756D;
            letter-spacing: 1px;
            margin: 0 0 10px 12px;
            text-transform: uppercase;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
            height: 43px;
            min-height: 43px;
            padding: 9px 12px;
            border-radius: 10px;
            color: #000000;
            font-size: 12px;
            font-weight: 500;
            white-space: nowrap;
            transition: background .2s ease, color .2s ease;
        }

        .sidebar-link i {
            font-size: 17px;
            width: 22px;
            min-width: 22px;
            text-align: center;
        }

        .sidebar-link span {
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sidebar-link:hover,
        .sidebar-link.active {
            background: var(--secondary);
            color: #000000;
        }

        .sidebar-link.active {
            font-weight: 600;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 22px;
        }

        .logout-link {
            color: #9B3939 !important;
        }

        .logout-link:hover {
            background: #FFECEC !important;
            color: #9B3939 !important;
        }

        /* MAIN */
        .main-wrapper {
            min-height: 100vh;
            margin-left: calc(var(--sidebar-width) + 5px);
            width: calc(100% - var(--sidebar-width) - 5px);
            min-width: 0;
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
            padding: 0 22px;
            position: sticky;
            top: 0;
            z-index: 900;
            gap: 12px;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .page-name {
            font-size: 14px;
            font-weight: 700;
            color: #000000;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sidebar-toggle {
            display: none;
            width: 40px;
            height: 40px;
            border: 1px solid #d6e8e4;
            border-radius: 10px;
            background: #ffffff;
            color: #000000;
            font-size: 20px;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .sidebar-toggle:hover {
            background: var(--secondary);
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            min-width: 40px;
            border-radius: 50%;
            background: var(--primary);
            color: #000000;
            font-size: 15px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-info strong {
            display: block;
            font-size: 12px;
            color: #000000;
            font-weight: 700;
        }

        .user-info span {
            font-size: 10px;
            color: var(--muted);
        }

        /* CONTENT */
        .content {
            flex: 1;
            padding: 22px 20px 28px;
            width: 100%;
            min-width: 0;
        }

        .content-heading {
            margin-bottom: 20px;
        }

        .content-heading h1 {
            font-size: 21px;
            font-weight: 800;
            color: #000000;
            margin-bottom: 4px;
        }

        .content-heading p {
            color: var(--muted);
            font-size: 12px;
            margin: 0;
        }

        /* WELCOME */
        .welcome-card {
            background: linear-gradient(115deg, #98EDE1 0%, #E8FDFF 100%);
            border: 1px solid #bfeae2;
            border-radius: 16px;
            padding: 22px 24px;
            margin-bottom: 20px;
        }

        .welcome-card h2 {
            font-size: clamp(18px, 2vw, 22px);
            font-weight: 800;
            color: #000000;
            margin-bottom: 5px;
        }

        .welcome-card p {
            font-size: 12px;
            color: #173B38;
            margin: 0;
        }

        /* SUMMARY */
        .summary-card {
            height: 100%;
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 4px 14px rgba(30,80,70,.03);
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
            color: #000000;
        }

        .summary-card:hover {
            transform: translateY(-2px);
            border-color: #98EDE1;
            box-shadow: 0 8px 20px rgba(30,80,70,.07);
        }

        .summary-icon {
            width: 46px;
            height: 46px;
            flex-shrink: 0;
            border-radius: 12px;
            background: var(--secondary);
            border: 1px solid #c5ece4;
            color: #000000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .summary-info {
            min-width: 0;
            flex: 1;
        }

        .summary-info span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            margin-bottom: 3px;
        }

        .summary-info strong {
            display: block;
            font-size: 15px;
            color: #000000;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .summary-info small {
            display: block;
            margin-top: 2px;
            font-size: 11px;
            color: var(--muted);
        }

        /* PANEL */
        .panel-card {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            height: 100%;
            box-shadow: 0 4px 14px rgba(30,80,70,.03);
            color: #000000;
        }

        .panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 16px;
        }

        .panel-heading h3 {
            font-size: 14px;
            font-weight: 700;
            color: #000000;
            margin: 0;
        }

        .panel-heading i {
            color: var(--accent);
            margin-right: 6px;
        }

        .panel-badge {
            background: var(--secondary);
            color: #000000;
            border: 1px solid #bfeae2;
            font-size: 10px;
            font-weight: 600;
            border-radius: 20px;
            padding: 5px 11px;
            white-space: nowrap;
        }

        /* JADWAL HARIAN */
        .day-schedule-card {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 15px;
            overflow: hidden;
            margin-bottom: 16px;
            box-shadow: 0 4px 14px rgba(30,80,70,.03);
        }

        .day-schedule-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 13px 18px;
            border-bottom: 1px solid var(--border);
            font-weight: 700;
            color: #000000;
        }

        .day-badge-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            font-weight: 700;
            color: #000000;
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
        }

        .empty-state-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            background: var(--secondary);
            color: var(--accent);
            font-size: 26px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 14px;
        }

        .empty-state h3 {
            font-size: 15px;
            font-weight: 700;
            color: #000000;
            margin-bottom: 6px;
        }

        .empty-state p {
            font-size: 12px;
            color: var(--muted);
            margin: 0;
        }

        /* FOOTER */
        .footer {
            background: #FFFFFF;
            border-top: 1px solid var(--border);
            padding: 14px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 11px;
            color: var(--muted);
        }

        .footer strong {
            color: #000000;
        }

        /* RESPONSIVE */
        @media (max-width: 991px) {
            .sidebar-overlay {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(15, 35, 27, 0.48);
                z-index: 1040;
                opacity: 0;
                visibility: hidden;
                transition: opacity .25s ease, visibility .25s ease;
            }

            .sidebar-overlay.show {
                opacity: 1;
                visibility: visible;
            }

            .sidebar {
                top: 0;
                left: 0;
                bottom: 0;
                max-width: 82vw;
                border-radius: 0 18px 18px 0;
                transform: translateX(-110%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .sidebar-close-btn {
                display: inline-flex;
            }

            .main-wrapper {
                margin-left: 0;
                width: 100%;
            }

            .sidebar-toggle {
                display: inline-flex;
            }
        }

        @media (max-width: 576px) {
            .topbar {
                padding: 0 12px;
                min-height: 62px;
            }

            .topbar-user {
                gap: 6px;
            }

            .user-info {
                display: none;
            }

            .user-avatar {
                width: 34px;
                height: 34px;
                min-width: 34px;
                font-size: 13px;
            }

            .content {
                padding: 16px 12px 24px;
            }

            .content-heading h1 {
                font-size: 18px;
            }

            .welcome-card {
                padding: 18px 16px;
            }

            .panel-card {
                padding: 16px 14px;
            }

            .footer {
                flex-direction: column;
                align-items: flex-start;
                padding: 12px 14px;
            }
        }

        /* MODAL SCROLLING */
        .modal {
            overflow-x: hidden;
            overflow-y: auto;
            overscroll-behavior: contain;
        }

        .modal .modal-dialog {
            max-height: calc(100vh - 1.5rem);
            max-height: calc(100dvh - 1.5rem);
        }

        .modal .modal-content {
            max-height: 90vh;
            max-height: 90dvh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal .modal-content > form {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
            max-height: 100%;
            overflow: hidden;
        }

        .modal .modal-header,
        .modal .modal-footer {
            flex-shrink: 0;
        }

        .modal .modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
        }
    </style>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup Menu">
            <i class="bi bi-x-lg"></i>
        </button>

        <div class="brand-logo">
            <img src="<?= e_siswa($project_url . '/assets/images/logo.png') ?>" alt="Logo Smart Education">
        </div>

        <h2>Smart Education</h2>
        <p>Bimbingan Belajar Parepare</p>
    </div>

    <div class="menu-label">MENU UTAMA</div>

    <nav class="sidebar-menu">
        <a href="<?= e_siswa(siswa_url('dashboard')) ?>"
           class="sidebar-link <?= $page === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
        </a>

        <a href="<?= e_siswa(siswa_url('paket')) ?>"
           class="sidebar-link <?= $page === 'paket' ? 'active' : '' ?>">
            <i class="bi bi-journal-bookmark"></i>
            <span>Paket Belajar</span>
        </a>

        <a href="<?= e_siswa(siswa_url('jadwal')) ?>"
           class="sidebar-link <?= $page === 'jadwal' ? 'active' : '' ?>">
            <i class="bi bi-calendar-week"></i>
            <span>Informasi Jadwal</span>
        </a>

        <a href="<?= e_siswa(siswa_url('tagihan')) ?>"
           class="sidebar-link <?= $page === 'tagihan' ? 'active' : '' ?>">
            <i class="bi bi-receipt"></i>
            <span>Tagihan &amp; Pembayaran</span>
        </a>

        <a href="<?= e_siswa(siswa_url('pembayaran')) ?>"
           class="sidebar-link <?= $page === 'pembayaran' ? 'active' : '' ?>">
            <i class="bi bi-wallet2"></i>
            <span>Riwayat Pembayaran</span>
        </a>
    </nav>

    <div class="sidebar-bottom">
        <div class="menu-label">AKUN</div>

        <a href="#"
           class="sidebar-link logout-link"
           data-bs-toggle="modal"
           data-bs-target="#modalLogoutSiswa">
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
            <button type="button"
                    class="sidebar-toggle"
                    id="sidebarToggle"
                    aria-label="Buka Menu Navigasi"
                    aria-expanded="false">
                <i class="bi bi-list"></i>
            </button>

            <span class="page-name"><?= e_siswa($page_title) ?></span>
        </div>

        <div class="topbar-user">

            <!-- DROPDOWN NOTIFIKASI SISWA -->
            <div class="dropdown">
                <button type="button"
                        class="btn border-0 bg-transparent position-relative p-2"
                        id="notifDropdownBtn"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                        aria-label="Notifikasi"
                        title="Notifikasi"
                        style="color:var(--accent);font-size:19px;">
                    <i class="bi bi-bell"></i>
                    <span id="notifBadgeCount"
                          class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unread_notif_count > 0 ? '' : 'd-none'; ?>"
                          style="font-size:10px;min-width:18px;">
                        <?= $unread_notif_count > 99 ? '99+' : $unread_notif_count; ?>
                    </span>
                </button>

                <div class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-0 mt-2"
                     style="width:360px;max-width:calc(100vw - 24px);overflow:hidden;"
                     aria-labelledby="notifDropdownBtn">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom" style="background:#98EDE1;">
                        <div>
                            <strong style="color:#000000;font-size:13px;">Notifikasi</strong>
                            <span id="notifHeaderUnread" class="badge bg-white text-dark ms-1" style="font-size:10px;">
                                <?= $unread_notif_count; ?> Belum Dibaca
                            </span>
                        </div>
                        <button type="button"
                                id="btnMarkAllNotifRead"
                                class="btn btn-sm py-0 px-2 fw-semibold <?= $unread_notif_count > 0 ? '' : 'd-none'; ?>"
                                style="background:#E8FDFF;color:#000000;font-size:11px;border-radius:6px;">
                            Tandai Semua Dibaca
                        </button>
                    </div>

                    <div id="notifDropdownList" style="max-height:min(340px, 60dvh);overflow-y:auto;overscroll-behavior:contain;">
                        <?php if (!empty($daftar_notifikasi_siswa)): ?>
                            <?php foreach ($daftar_notifikasi_siswa as $nf): ?>
                                <?php
                                $isUnread   = ($nf['status_baca'] === 'Belum Dibaca');
                                $meta       = notification_category_meta($nf['kategori'] ?? 'umum');
                                $targetLink = !empty($nf['link_tujuan']) ? ($project_url . '/' . ltrim($nf['link_tujuan'], '/')) : '';
                                ?>
                                <a href="#"
                                   class="dropdown-item notif-dropdown-item p-3 border-bottom <?= $isUnread ? 'notif-unread' : ''; ?>"
                                   style="white-space:normal;<?= $isUnread ? 'background:#E8FDFF;' : 'background:#ffffff;'; ?>"
                                   data-id="<?= (int)$nf['id_notifikasi']; ?>"
                                   data-judul="<?= e_siswa($nf['judul']); ?>"
                                   data-pesan="<?= e_siswa($nf['pesan']); ?>"
                                   data-kategori="<?= e_siswa($meta['label']); ?>"
                                   data-waktu="<?= e_siswa(format_tanggal($nf['created_at'])); ?>"
                                   data-status="<?= e_siswa($nf['status_baca']); ?>"
                                   data-link="<?= e_siswa($targetLink); ?>"
                                   data-unread="<?= $isUnread ? '1' : '0'; ?>">
                                    <div class="d-flex align-items-start gap-2">
                                        <span class="rounded-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width:32px;height:32px;background:#98EDE1;color:#000000;font-size:14px;">
                                            <i class="bi <?= e_siswa($meta['icon']); ?>"></i>
                                        </span>
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                                                <span class="notif-item-title <?= $isUnread ? 'fw-bold' : 'fw-medium'; ?>" style="color:#000000;font-size:12px;">
                                                    <?= e_siswa($nf['judul']); ?>
                                                </span>
                                                <?php if ($isUnread): ?>
                                                    <span class="notif-unread-dot rounded-circle bg-danger flex-shrink-0" style="width:8px;height:8px;"></span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mb-1 text-muted" style="font-size:11px;line-height:1.45;">
                                                <?= e_siswa(mb_strimwidth($nf['pesan'], 0, 88, '...')); ?>
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted" style="font-size:10px;"><?= e_siswa(format_tanggal($nf['created_at'])); ?></small>
                                                <span class="badge notif-item-status <?= $isUnread ? 'bg-danger' : 'bg-light text-muted border'; ?>" style="font-size:9px;">
                                                    <?= e_siswa($nf['status_baca']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4 px-3 text-muted small">
                                <i class="bi bi-bell-slash d-block fs-4 mb-1"></i>
                                Belum ada notifikasi saat ini.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="p-2 text-center border-top bg-white">
                        <a href="<?= e_siswa(siswa_url('notifikasi')); ?>" class="text-decoration-none fw-semibold small" style="color:#287E72;">
                            Lihat Semua Notifikasi <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- DROPDOWN PROFIL SISWA -->
            <div class="dropdown">
                <button type="button" class="btn border-0 bg-transparent d-flex align-items-center gap-2 p-1" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar" style="overflow:hidden;">
                        <?php if ($avatar_url_siswa): ?>
                            <img src="<?= e_siswa($avatar_url_siswa) ?>" alt="Foto" style="width:100%;height:100%;object-fit:cover;">
                        <?php else: ?>
                            <?= e_siswa(strtoupper(substr($nama_pengguna, 0, 1))) ?>
                        <?php endif; ?>
                    </div>

                    <div class="user-info text-start">
                        <strong><?= e_siswa($nama_pengguna) ?></strong>
                        <span>Siswa / Orang Tua</span>
                    </div>

                    <i class="bi bi-chevron-down small text-muted"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2">
                    <li>
                        <a class="dropdown-item py-2" href="<?= e_siswa(siswa_url('profil')) ?>">
                            <i class="bi bi-person-circle me-2 text-success"></i>
                            Data Pribadi
                        </a>
                    </li>
                </ul>
            </div>

        </div>

    </header>

    <!-- CONTENT -->
    <main class="content">

        <?php if ($page === 'dashboard'): ?>

            <?php
            $paketAktifList      = $siswa_paket_overview['paket_diikuti'] ?? [];
            $paketMenungguList   = $siswa_paket_overview['paket_menunggu'] ?? [];
            $jumlahPaketAktif    = count($paketAktifList);
            $jumlahPaketMenunggu = count($paketMenungguList);
            $namaPaketUtama      = $jumlahPaketAktif > 0
                ? ($paketAktifList[0]['nama_paket'] ?? '-')
                : ($jumlahPaketMenunggu > 0 ? 'Menunggu Verifikasi' : 'Belum ada paket');
            ?>

            <section class="welcome-card">
                <h2>Halo, <?= e_siswa($nama_pengguna) ?>!</h2>
                <p>
                    Selamat datang kembali di Portal Siswa Smart Education Parepare.
                    <?php if ($jenjang_siswa_login !== ''): ?>
                        <span class="badge ms-1" style="background:#FFFFFF;color:#173B38;border:1px solid #98EDE1;">
                            Jenjang Pendidikan: <?= e_siswa($jenjang_siswa_login) ?>
                        </span>
                    <?php endif; ?>
                </p>
            </section>

            <!-- 3 KARTU RINGKASAN UTAMA -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <a href="<?= e_siswa(siswa_url('paket')) ?>" class="d-block h-100">
                        <div class="summary-card">
                            <div class="summary-icon">
                                <i class="bi bi-journal-bookmark"></i>
                            </div>
                            <div class="summary-info">
                                <span>Paket Belajar Diikuti</span>
                                <strong><?= e_siswa($namaPaketUtama) ?></strong>
                                <small>
                                    <?php if ($jumlahPaketAktif > 1): ?>
                                        +<?= $jumlahPaketAktif - 1 ?> paket lainnya Diterima<?= $jumlahPaketMenunggu > 0 ? ' &bull; ' . $jumlahPaketMenunggu . ' Menunggu' : '' ?>
                                    <?php elseif ($jumlahPaketAktif === 1): ?>
                                        Status: Diterima<?= $jumlahPaketMenunggu > 0 ? ' &bull; ' . $jumlahPaketMenunggu . ' Menunggu verifikasi' : '' ?>
                                    <?php elseif ($jumlahPaketMenunggu > 0): ?>
                                        <?= $jumlahPaketMenunggu ?> pendaftaran berstatus Menunggu
                                    <?php else: ?>
                                        Pilih paket belajar
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-4">
                    <a href="<?= e_siswa(siswa_url('jadwal')) ?>" class="d-block h-100">
                        <div class="summary-card">
                            <div class="summary-icon">
                                <i class="bi bi-easel"></i>
                            </div>
                            <div class="summary-info">
                                <span>Kelas Aktif</span>
                                <strong><?= count($daftar_kelas_siswa) ?> Kelas</strong>
                                <small><?= count($daftar_jadwal_siswa) ?> jadwal belajar aktif</small>
                            </div>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-4">
                    <a href="<?= e_siswa(siswa_url('tagihan')) ?>" class="d-block h-100">
                        <div class="summary-card">
                            <div class="summary-icon" style="<?= $tagihan_belum_lunas_count > 0 ? 'background:#FFF5E9;border-color:#F6D5A9;' : '' ?>">
                                <i class="bi bi-receipt"></i>
                            </div>
                            <div class="summary-info">
                                <span>Tagihan Belum Lunas</span>
                                <strong>Rp <?= number_format($sisa_tagihan_siswa, 0, ',', '.') ?></strong>
                                <small><?= $tagihan_belum_lunas_count ?> tagihan perlu diselesaikan</small>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- JADWAL TERDEKAT & RIWAYAT PEMBAYARAN TERBARU -->
            <div class="row g-3">
                <div class="col-12 col-lg-5">
                    <div class="panel-card">
                        <div class="panel-heading">
                            <h3><i class="bi bi-clock"></i> Jadwal Belajar Terdekat</h3>
                            <a href="<?= e_siswa(siswa_url('jadwal')) ?>" class="panel-badge">Lihat Jadwal</a>
                        </div>

                        <?php if ($jadwal_terdekat): ?>
                            <div class="p-3 rounded-3" style="background:#E8FDFF;border:1px solid #98EDE1;color:#000000;">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-white text-dark border fw-bold">
                                        <?= !empty($jadwal_terdekat['tanggal']) ? e_siswa(format_tanggal($jadwal_terdekat['tanggal'], true)) : e_siswa($jadwal_terdekat['hari']) ?>
                                    </span>
                                    <span class="fw-bold small">
                                        <?= e_siswa(date('H:i', strtotime($jadwal_terdekat['jam_mulai']))) ?> - <?= e_siswa(date('H:i', strtotime($jadwal_terdekat['jam_selesai']))) ?> WITA
                                    </span>
                                </div>
                                <h6 class="fw-bold mb-1" style="color:#000000;"><?= e_siswa($jadwal_terdekat['nama_kelas']) ?></h6>
                                <div class="small mb-1">
                                    <strong>Mata Pelajaran:</strong> <?= e_siswa($jadwal_terdekat['mata_pelajaran'] ?: ($jadwal_terdekat['nama_paket'] ?? '-')) ?>
                                </div>
                                <div class="small mb-1">
                                    <strong>Tutor:</strong> <?= e_siswa($jadwal_terdekat['nama_tutor'] ?? '-') ?>
                                </div>
                                <div class="small mb-0">
                                    <strong>Ruangan:</strong> <?= e_siswa($jadwal_terdekat['nama_ruangan'] ?? '-') ?>
                                    <?= !empty($jadwal_terdekat['lokasi']) ? ' (' . e_siswa($jadwal_terdekat['lokasi']) . ')' : '' ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="text-muted small py-3">
                                Belum ada jadwal belajar aktif yang terdaftar.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-12 col-lg-7">
                    <div class="panel-card">
                        <div class="panel-heading">
                            <h3><i class="bi bi-wallet2"></i> Aktivitas Pembayaran Terbaru</h3>
                            <a href="<?= e_siswa(siswa_url('pembayaran')) ?>" class="panel-badge">Semua Riwayat</a>
                        </div>

                        <?php if (!empty($riwayat_pembayaran_siswa)): ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Tagihan</th>
                                            <th>Tanggal</th>
                                            <th>Nominal</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($riwayat_pembayaran_siswa, 0, 4) as $rpb): ?>
                                            <?php
                                            $stPb  = strtolower((string)($rpb['status_pembayaran'] ?? ''));
                                            $stCls = $stPb === 'berhasil' ? 'bg-success' : ($stPb === 'menunggu' ? 'bg-warning text-dark' : 'bg-danger');
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e_siswa($rpb['jenis_pembayaran'] ?? '-') ?></strong>
                                                    <?php if (!empty($rpb['kode_tagihan'])): ?>
                                                        <small class="text-muted d-block"><?= e_siswa($rpb['kode_tagihan']) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= !empty($rpb['tanggal_bayar']) ? e_siswa(date('d/m/Y', strtotime($rpb['tanggal_bayar']))) : '-' ?></td>
                                                <td><strong>Rp <?= number_format((float)$rpb['jumlah_bayar'], 0, ',', '.') ?></strong></td>
                                                <td><span class="badge <?= $stCls ?>"><?= e_siswa($rpb['status_pembayaran']) ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-muted small py-3">
                                Belum ada aktivitas pembayaran tercatat.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>


        <?php elseif ($page === 'paket'): ?>

            <div class="content-heading">
                <h1></h1>
                <p></p>
            </div>

            <!-- PAKET YANG SEDANG DIIKUTI (HANYA BERSTATUS DITERIMA) -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <h3><i class="bi bi-bookmark-star-fill"></i> Paket yang Sedang Diikuti</h3>
                    <span class="panel-badge"><?= count($siswa_paket_overview['paket_diikuti']) ?> Paket Aktif</span>
                </div>

                <?php if (!empty($siswa_paket_overview['paket_diikuti'])): ?>
                    <div class="row g-3">
                        <?php foreach ($siswa_paket_overview['paket_diikuti'] as $pkIkut): ?>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 h-100" style="background:#E8FDFF;border:1px solid #98EDE1;color:#000000;">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-white text-dark border"><?= e_siswa($pkIkut['nomor_registrasi']) ?></span>
                                        <span class="badge bg-success">Diterima</span>
                                    </div>
                                    <h5 class="fw-bold mb-1" style="color:#000000;font-size:15px;"><?= e_siswa($pkIkut['nama_paket']) ?></h5>
                                    <div class="small mb-2" style="color:#000000;">
                                        <strong><?= format_rupiah($pkIkut['harga']) ?></strong> / <?= e_siswa($pkIkut['durasi'] ?: '1 Bulan') ?>
                                        &bull; Jenjang <?= e_siswa($pkIkut['jenjang']) ?>
                                        &bull; <?= e_siswa($pkIkut['jenis_program']) ?>
                                    </div>
                                    <div class="small mb-1">
                                        <?php if (!empty($pkIkut['is_penempatan_sah']) && !empty($pkIkut['nama_kelas'])): ?>
                                            <strong>Kelas:</strong> <?= e_siswa($pkIkut['nama_kelas']) ?>
                                            <?php if (!empty($pkIkut['jadwal_hari'])): ?>
                                                (<?= e_siswa($pkIkut['jadwal_hari'] . ' ' . substr((string)$pkIkut['jam_mulai'], 0, 5) . '-' . substr((string)$pkIkut['jam_selesai'], 0, 5)) ?> WITA<?= !empty($pkIkut['nama_tutor']) ? ' &bull; ' . e_siswa($pkIkut['nama_tutor']) : '' ?><?= !empty($pkIkut['nama_ruangan']) ? ' &bull; ' . e_siswa($pkIkut['nama_ruangan']) : '' ?>)
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">Belum dijadwalkan</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <strong>Kelas:</strong> <span class="text-muted">Menunggu penempatan kelas oleh Admin</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($pkIkut['fasilitas'])): ?>
                                        <div class="small mt-2 pt-2 border-top" style="border-color:rgba(0,0,0,.08) !important;">
                                            <strong>Fasilitas:</strong> <?= e_siswa($pkIkut['fasilitas']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">Belum ada paket belajar berstatus Diterima yang sedang diikuti saat ini.</p>
                <?php endif; ?>
            </div>

            <?php if (!empty($siswa_paket_overview['paket_menunggu'])): ?>
                <!-- PENDAFTARAN PAKET MENUNGGU VERIFIKASI -->
                <div class="panel-card mb-4">
                    <div class="panel-heading">
                        <h3><i class="bi bi-hourglass-split text-warning"></i> Pendaftaran Menunggu Verifikasi</h3>
                        <span class="panel-badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?= count($siswa_paket_overview['paket_menunggu']) ?> Menunggu</span>
                    </div>

                    <div class="row g-3">
                        <?php foreach ($siswa_paket_overview['paket_menunggu'] as $pkWait): ?>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 h-100" style="background:#FFFDF5;border:1px solid #F2DF9F;color:#000000;">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-white text-dark border"><?= e_siswa($pkWait['nomor_registrasi']) ?></span>
                                        <span class="badge bg-warning text-dark">Menunggu</span>
                                    </div>
                                    <h5 class="fw-bold mb-1" style="color:#000000;font-size:15px;"><?= e_siswa($pkWait['nama_paket']) ?></h5>
                                    <div class="small mb-2" style="color:#000000;">
                                        <strong><?= format_rupiah($pkWait['harga']) ?></strong> / <?= e_siswa($pkWait['durasi'] ?: '1 Bulan') ?>
                                        &bull; Jenjang <?= e_siswa($pkWait['jenjang']) ?>
                                        &bull; <?= e_siswa($pkWait['jenis_program']) ?>
                                    </div>
                                    <div class="small text-muted">
                                        <i class="bi bi-info-circle me-1 text-warning"></i>
                                        <strong>Kelas &amp; Jadwal:</strong> Belum ditempatkan. Kelas, tutor, jadwal, dan ruangan akan aktif setelah pendaftaran diverifikasi dan berstatus <strong>Diterima</strong>.
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- DAFTAR PAKET BELAJAR TERSEDIA -->
            <div class="panel-card mb-4">
                <div class="panel-heading">
                    <div>
                        <h3><i class="bi bi-journals"></i> Daftar Paket Belajar Tersedia</h3>
                        <small class="text-muted">
                            Menampilkan paket belajar khusus jenjang pendidikan Anda:
                            <strong style="color:#173B38;"><?= e_siswa($jenjang_siswa_login !== '' ? $jenjang_siswa_login : 'Belum Terdaftar') ?></strong>
                        </small>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <?php if ($jenjang_siswa_login !== ''): ?>
                            <span class="panel-badge" style="background:#98EDE1;border-color:#76d8ca;">
                                <i class="bi bi-mortarboard me-1"></i>Jenjang <?= e_siswa($jenjang_siswa_login) ?>
                            </span>
                        <?php endif; ?>
                        <span class="panel-badge"><?= count($paket_tersedia_list) ?> Paket</span>
                    </div>
                </div>

                <?php if (!empty($paket_tersedia_list)): ?>
                    <div class="row g-3">
                        <?php foreach ($paket_tersedia_list as $pk): ?>
                            <?php
                            $pid          = (int)$pk['id_paket'];
                            $stAktif      = strtolower(trim((string)($pk['status'] ?? ''))) === 'aktif';
                            $durasiP      = trim((string)($pk['durasi'] ?? '')) !== '' ? $pk['durasi'] : '1 Bulan';
                            $fasilP       = trim((string)($pk['fasilitas'] ?? ''));
                            $jadItems     = $jadwal_by_paket_siswa[$pid] ?? [];
                            $alreadyTaken = isset($enrolled_paket_ids[$pid]);
                            $takenStatus  = $alreadyTaken ? $enrolled_paket_ids[$pid] : '';
                            $programP     = derive_program_by_paket($pk['nama_paket']);
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="card h-100 border rounded-4 shadow-sm" style="border-color:#d8efea !important;color:#000000;">
                                    <div class="card-body d-flex flex-column p-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div class="d-flex flex-wrap gap-1">
                                                <span class="badge bg-light text-dark border"><?= e_siswa($pk['kode_paket'] ?: ('P' . str_pad((string)$pid, 3, '0', STR_PAD_LEFT))) ?></span>
                                                <span class="badge" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;"><?= e_siswa($pk['jenjang']) ?></span>
                                            </div>
                                            <span class="badge <?= $stAktif ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' ?>">
                                                <?= $stAktif ? 'Aktif' : 'Tidak Aktif' ?>
                                            </span>
                                        </div>

                                        <h6 class="fw-bold mb-1" style="color:#000000;font-size:15px;"><?= e_siswa($pk['nama_paket']) ?></h6>
                                        <div class="mb-2">
                                            <strong style="font-size:17px;color:#000000;"><?= format_rupiah($pk['harga']) ?></strong>
                                            <span class="text-muted small">/ <?= e_siswa($durasiP) ?></span>
                                        </div>

                                        <p class="small mb-2" style="color:#000000;line-height:1.55;">
                                            <?= e_siswa($pk['deskripsi'] ?: 'Program bimbingan belajar intensif.') ?>
                                        </p>

                                        <div class="small p-2 rounded-3 mb-2" style="background:#E8FDFF;border:1px solid #cceee8;color:#000000;">
                                            <strong>Fasilitas &amp; Materi:</strong><br>
                                            <?= e_siswa($fasilP !== '' ? mb_strimwidth($fasilP, 0, 100, '...') : 'Modul pembelajaran, latihan soal & pendampingan tutor.') ?>
                                        </div>

                                        <?php
                                        $jadAktifPreview = array_values(array_filter($jadItems, function ($ji) {
                                            return !empty($ji['hari']);
                                        }));
                                        ?>
                                        <div class="small p-2 rounded-3 mb-3 mt-auto" style="background:#f8fcfb;border:1px solid #e2efec;color:#000000;">
                                            <i class="bi bi-calendar3 me-1 text-success"></i>
                                            <?php if (!empty($jadAktifPreview)): ?>
                                                <strong>Jadwal Tersedia (<?= count($jadAktifPreview) ?> kelas):</strong><br>
                                                <?php $firstJad = $jadAktifPreview[0]; ?>
                                                <?= e_siswa($firstJad['nama_kelas'] . ': ' . $firstJad['hari'] . ' ' . substr((string)$firstJad['jam_mulai'], 0, 5) . '-' . substr((string)$firstJad['jam_selesai'], 0, 5) . ' WITA') ?>
                                                <?php if (count($jadAktifPreview) > 1): ?>
                                                    <span class="text-muted">(+<?= count($jadAktifPreview) - 1 ?> lainnya)</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-warning-emphasis">Jadwal kelas belum ditetapkan</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="d-flex gap-2">
                                            <button type="button"
                                                    class="btn btn-sm flex-fill fw-semibold"
                                                    style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;border-radius:9px;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalSiswaDetailPaket<?= $pid ?>">
                                                <i class="bi bi-eye me-1"></i>
                                                Lihat Detail
                                            </button>

                                            <?php if (!$stAktif): ?>
                                                <button type="button" class="btn btn-sm btn-secondary flex-fill" disabled style="border-radius:9px;">
                                                    Tidak Aktif
                                                </button>
                                            <?php elseif ($alreadyTaken): ?>
                                                <?php if ($takenStatus === 'Diterima'): ?>
                                                    <button type="button" class="btn btn-sm flex-fill fw-semibold" disabled
                                                            style="background:#e9f7f2;color:#1b6d5a;border:1px solid #b9e4d9;border-radius:9px;">
                                                        <i class="bi bi-check-circle me-1"></i>
                                                        Sudah Diikuti (Diterima)
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-sm flex-fill fw-semibold" disabled
                                                            style="background:#fff8e6;color:#8a6100;border:1px solid #f2d795;border-radius:9px;">
                                                        <i class="bi bi-hourglass-split me-1"></i>
                                                        Menunggu Verifikasi
                                                    </button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button type="button"
                                                        class="btn btn-sm flex-fill fw-semibold btn-pilih-paket"
                                                        style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:9px;"
                                                        data-id="<?= $pid ?>"
                                                        data-nama="<?= e_siswa($pk['nama_paket']) ?>"
                                                        data-jenjang="<?= e_siswa($pk['jenjang']) ?>"
                                                        data-program="<?= e_siswa($programP) ?>"
                                                        data-durasi="<?= e_siswa($durasiP) ?>"
                                                        data-harga="<?= e_siswa(format_rupiah($pk['harga'])) ?>">
                                                    <i class="bi bi-plus-circle me-1"></i>
                                                    Pilih Paket
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- MODAL DETAIL PAKET SISWA -->
                            <div class="modal fade" id="modalSiswaDetailPaket<?= $pid ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered modal-lg">
                                    <div class="modal-content border-0 shadow rounded-4" style="color:#000000;">
                                        <div class="modal-header" style="background:#98EDE1;">
                                            <h5 class="modal-title fw-bold" style="color:#000000;">
                                                <i class="bi bi-journal-bookmark-fill me-2"></i>
                                                Detail Paket: <?= e_siswa($pk['nama_paket']) ?>
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body p-4">
                                            <div class="row g-3 mb-3">
                                                <div class="col-md-6">
                                                    <div class="p-3 rounded-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                                                        <small class="text-muted d-block">Kode, Jenjang &amp; Program</small>
                                                        <strong>
                                                            <?= e_siswa($pk['kode_paket'] ?: ('P' . str_pad((string)$pid, 3, '0', STR_PAD_LEFT))) ?>
                                                            &bull; Jenjang <?= e_siswa($pk['jenjang']) ?>
                                                            &bull; <?= e_siswa($programP) ?>
                                                        </strong>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="p-3 rounded-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                                                        <small class="text-muted d-block">Harga &amp; Durasi</small>
                                                        <strong><?= format_rupiah($pk['harga']) ?> / <?= e_siswa($durasiP) ?></strong>
                                                        <span class="badge ms-2 <?= $stAktif ? 'bg-success' : 'bg-danger' ?>"><?= $stAktif ? 'Aktif' : 'Tidak Aktif' ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <h6 class="fw-bold mb-1">Deskripsi Paket</h6>
                                                <p class="small mb-0"><?= nl2br(e_siswa($pk['deskripsi'] ?: 'Program bimbingan belajar intensif Smart Education Parepare.')) ?></p>
                                            </div>
                                            <div class="p-3 rounded-3 mb-3" style="background:#f8fcfb;border:1px solid #e2efec;">
                                                <h6 class="fw-bold mb-1">Fasilitas &amp; Materi / Mata Pelajaran</h6>
                                                <p class="small mb-0"><?= nl2br(e_siswa($fasilP !== '' ? $fasilP : 'Modul pembelajaran terstruktur, latihan soal, dan evaluasi berkala.')) ?></p>
                                            </div>
                                            <div>
                                                <h6 class="fw-bold mb-2">Kelas, Tutor &amp; Jadwal Tersedia</h6>
                                                <?php if (!empty($jadItems)): ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-bordered align-middle mb-0 small">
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
                                                                <?php foreach ($jadItems as $ji): ?>
                                                                    <?php
                                                                    $kapJi = (int)($ji['kapasitas'] ?? 0);
                                                                    $maxJi = (int)($ji['max_siswa'] ?? 0);
                                                                    if ($maxJi > 0 && ($kapJi <= 0 || $maxJi < $kapJi)) {
                                                                        $kapJi = $maxJi;
                                                                    }
                                                                    ?>
                                                                    <tr>
                                                                        <td><strong><?= e_siswa($ji['nama_kelas']) ?></strong></td>
                                                                        <td>
                                                                            <?= !empty($ji['hari'])
                                                                                ? e_siswa($ji['hari'] . ', ' . substr((string)$ji['jam_mulai'], 0, 5) . '-' . substr((string)$ji['jam_selesai'], 0, 5) . ' WITA')
                                                                                : 'Belum dijadwalkan' ?>
                                                                        </td>
                                                                        <td><?= e_siswa($ji['nama_tutor'] ?? '-') ?></td>
                                                                        <td><?= e_siswa($ji['nama_ruangan'] ?? '-') ?></td>
                                                                        <td><?= (int)$ji['terisi'] ?> / <?= $kapJi ?></td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                <?php else: ?>
                                                    <p class="text-muted small mb-0">Belum ada kelas/jadwal aktif ditetapkan untuk paket ini.</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="modal-footer border-top">
                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                                            <?php if ($stAktif && !$alreadyTaken): ?>
                                                <button type="button"
                                                        class="btn fw-semibold btn-pilih-paket"
                                                        style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;"
                                                        data-id="<?= $pid ?>"
                                                        data-nama="<?= e_siswa($pk['nama_paket']) ?>"
                                                        data-jenjang="<?= e_siswa($pk['jenjang']) ?>"
                                                        data-program="<?= e_siswa($programP) ?>"
                                                        data-durasi="<?= e_siswa($durasiP) ?>"
                                                        data-harga="<?= e_siswa(format_rupiah($pk['harga'])) ?>">
                                                    <i class="bi bi-plus-circle me-1"></i>
                                                    Pilih Paket Ini
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state py-4">
                        <div class="empty-state-icon"><i class="bi bi-journal-x"></i></div>
                        <h3>Paket Belajar Belum Tersedia</h3>
                        <p>Belum tersedia paket belajar untuk jenjang pendidikan Anda.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- RIWAYAT PAKET BELAJAR -->
            <div class="panel-card">
                <div class="panel-heading">
                    <h3><i class="bi bi-clock-history"></i> Riwayat Paket Belajar</h3>
                    <span class="panel-badge"><?= count($siswa_paket_overview['riwayat_paket']) ?> Riwayat</span>
                </div>

                <?php if (!empty($siswa_paket_overview['riwayat_paket'])): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>No. Registrasi</th>
                                    <th>Nama Paket</th>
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
                                    $stRw  = $rw['status_pendaftaran'] ?? 'Menunggu';
                                    $clsRw = $stRw === 'Diterima' ? 'bg-success' : ($stRw === 'Menunggu' ? 'bg-warning text-dark' : 'bg-danger');
                                    ?>
                                    <tr>
                                        <td><strong><?= e_siswa($rw['nomor_registrasi']) ?></strong></td>
                                        <td>
                                            <strong><?= e_siswa($rw['nama_paket']) ?></strong>
                                            <small class="d-block text-muted"><?= e_siswa($rw['jenjang']) ?> &bull; <?= e_siswa($rw['jenis_program']) ?></small>
                                        </td>
                                        <td><?= e_siswa($rw['durasi'] ?: '1 Bulan') ?></td>
                                        <td><?= format_rupiah($rw['harga']) ?></td>
                                        <td>
                                            <?php if ($stRw === 'Diterima' && !empty($rw['is_penempatan_sah']) && !empty($rw['nama_kelas'])): ?>
                                                <strong><?= e_siswa($rw['nama_kelas']) ?></strong>
                                                <?php if (!empty($rw['jadwal_hari'])): ?>
                                                    <small class="d-block text-muted">
                                                        <?= e_siswa($rw['jadwal_hari'] . ' ' . substr((string)$rw['jam_mulai'], 0, 5) . '-' . substr((string)$rw['jam_selesai'], 0, 5)) ?> WITA
                                                        <?= !empty($rw['nama_tutor']) ? ' &bull; ' . e_siswa($rw['nama_tutor']) : '' ?>
                                                        <?= !empty($rw['nama_ruangan']) ? ' &bull; ' . e_siswa($rw['nama_ruangan']) : '' ?>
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
                                        <td><?= format_tanggal($rw['tanggal_pendaftaran']) ?></td>
                                        <td><span class="badge <?= $clsRw ?>"><?= e_siswa($stRw) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">Belum ada riwayat paket belajar.</p>
                <?php endif; ?>
            </div>

            <!-- MODAL PILIH PAKET BELAJAR (KONFIRMASI) -->
            <?php
            // Siapkan map jadwal (dari tabel jadwal aktif) per paket khusus jenjang siswa
            $jadwalSelectMap = ($id_siswa > 0 && $jenjang_siswa_login !== '')
                ? get_jadwal_select_map_for_jenjang($pdo, $jenjang_siswa_login)
                : [];
            ?>
            <div class="modal fade" id="modalPilihPaketSiswa" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow rounded-4" style="color:#000000;">
                        <form method="POST" action="dashboard_siswa.php?menu=paket" id="formPilihPaketSiswa">
                            <input type="hidden" name="aksi" value="pilih_paket">
                            <input type="hidden" name="csrf_token" value="<?= e_siswa($_SESSION['csrf_portal_siswa']) ?>">
                            <input type="hidden" name="id_paket" id="pilih_id_paket" value="">

                            <div class="modal-header" style="background:#98EDE1;">
                                <h5 class="modal-title fw-bold" style="color:#000000;">
                                    <i class="bi bi-journal-plus me-2"></i>
                                    Konfirmasi Pilih Paket Belajar
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>

                            <div class="modal-body p-4">
                                <div class="p-3 rounded-3 mb-3" style="background:#E8FDFF;border:1px solid #98EDE1;">
                                    <div class="small text-muted">Paket Belajar yang Dipilih</div>
                                    <h6 class="fw-bold mb-1" id="pilih_nama_paket" style="color:#000000;">-</h6>
                                    <div class="small mb-1" id="pilih_meta_paket">-</div>
                                    <div class="fw-bold fs-5" id="pilih_harga_paket" style="color:#000000;">Rp 0</div>
                                </div>

                                <div class="mb-3" id="pilih_jadwal_wrap">
                                    <label class="form-label fw-semibold" style="color:#000000;">Pilih Jadwal Kelas Tersedia</label>
                                    <select name="id_jadwal" id="pilih_id_jadwal" class="form-select">
                                        <option value="">-- Pilih Jadwal --</option>
                                    </select>
                                    <small class="text-muted d-block mt-1" id="pilih_jadwal_help"></small>
                                </div>

                                <div class="alert alert-light border small mb-0" style="color:#000000;">
                                    <i class="bi bi-info-circle me-1 text-success"></i>
                                    Setelah dikonfirmasi, paket akan disimpan ke akun Anda dengan status <strong>Menunggu</strong> verifikasi Admin dan tagihan akan diterbitkan di menu <strong>Tagihan &amp; Pembayaran</strong>.
                                </div>
                            </div>

                            <div class="modal-footer border-top">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn fw-semibold px-4" style="background:#287E72;color:#ffffff;">
                                    <i class="bi bi-check-circle me-1"></i>
                                    Konfirmasi &amp; Tambah Paket
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <script>
            window.paketJadwalMap = <?= json_encode($jadwalSelectMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
            </script>


        <?php elseif ($page === 'jadwal'): ?>

            <?php
            $monthsIdSiswa = jadwal_indonesian_months();
            $sCalYear = isset($_GET['tahun']) ? max(2020, min(2100, (int)$_GET['tahun'])) : (int)date('Y');
            $sCalMonth = isset($_GET['bulan']) ? max(1, min(12, (int)$_GET['bulan'])) : (int)date('n');
            $sPrevDt = new DateTime("{$sCalYear}-{$sCalMonth}-01");
            $sPrevDt->modify('-1 month');
            $sNextDt = new DateTime("{$sCalYear}-{$sCalMonth}-01");
            $sNextDt->modify('+1 month');
            $sPrevUrl = $project_url . '/portal_siswa/dashboard_siswa.php?menu=jadwal&bulan=' . (int)$sPrevDt->format('n') . '&tahun=' . (int)$sPrevDt->format('Y');
            $sNextUrl = $project_url . '/portal_siswa/dashboard_siswa.php?menu=jadwal&bulan=' . (int)$sNextDt->format('n') . '&tahun=' . (int)$sNextDt->format('Y');
            ?>

            <div class="content-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h1></h1>
                    <p></p>
                </div>
                <form method="GET" action="dashboard_siswa.php" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="menu" value="jadwal">
                    <select name="bulan" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <?php foreach ($monthsIdSiswa as $mNum => $mLbl): ?>
                            <option value="<?= (int)$mNum ?>" <?= $sCalMonth === (int)$mNum ? 'selected' : '' ?>><?= e_siswa($mLbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="tahun" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <?php for ($y = (int)date('Y') - 1; $y <= (int)date('Y') + 2; $y++): ?>
                            <option value="<?= $y ?>" <?= $sCalYear === $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </form>
            </div>

            <?php if ($error_jadwal !== ''): ?>

                <div class="panel-card">
                    <div class="empty-state">
                        <div class="empty-state-icon"><i class="bi bi-exclamation-circle"></i></div>
                        <h3>Informasi Belum Tersedia</h3>
                        <p><?= e_siswa($error_jadwal) ?></p>
                    </div>
                </div>

            <?php elseif (empty($daftar_jadwal_siswa)): ?>

                <div class="panel-card">
                    <div class="empty-state">
                        <div class="empty-state-icon"><i class="bi bi-calendar-x"></i></div>
                        <h3>Belum Ada Jadwal Belajar Aktif</h3>
                        <p>
                            <?= !empty($daftar_kelas_siswa)
                                ? 'Anda sudah terdaftar di kelas aktif, namun jadwal resmi belum ditetapkan oleh Admin.'
                                : 'Jadwal belajar akan tampil di sini setelah pendaftaran diverifikasi dan Anda ditempatkan ke kelas.' ?>
                        </p>
                    </div>
                </div>

            <?php else: ?>

                <?= jadwal_render_monthly_calendar($sCalYear, $sCalMonth, $daftar_jadwal_siswa, [
                    'title'        => 'Kalender Jadwal Saya — ' . ($monthsIdSiswa[$sCalMonth] ?? '') . ' ' . $sCalYear,
                    'subtitle'     => 'Hanya menampilkan jadwal kelas yang Anda ikuti (Senin–Sabtu).',
                    'prev_url'     => $sPrevUrl,
                    'next_url'     => $sNextUrl,
                    'can_manage'   => false,
                    'modal_prefix' => 'siswaCalModal',
                ]); ?>

                <?php
                // Ringkasan mingguan tanpa duplikasi tanggal berulang untuk kelas yang sama
                $hariUrutan = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
                $jadwalPerHari = [];
                $seenSummaryKey = [];
                foreach ($daftar_jadwal_siswa as $jdRow) {
                    $hrKey = $jdRow['hari'] ?: 'Lainnya';
                    $sumKey = $jdRow['id_kelas'] . '|' . $hrKey . '|' . $jdRow['jam_mulai'] . '|' . $jdRow['jam_selesai'];
                    if (isset($seenSummaryKey[$sumKey])) {
                        continue;
                    }
                    $seenSummaryKey[$sumKey] = true;
                    $jadwalPerHari[$hrKey][] = $jdRow;
                }

                // Pembeda visual lembut yang selaras dengan palet #98EDE1 / #E8FDFF
                $dayThemeMap = [
                    'Senin'  => ['bg' => '#E8FDFF', 'border' => '#98EDE1', 'dot' => '#287E72'],
                    'Selasa' => ['bg' => '#EDF7F5', 'border' => '#A8DFD6', 'dot' => '#1F6D62'],
                    'Rabu'   => ['bg' => '#F0F9FF', 'border' => '#B8DCEB', 'dot' => '#2B6C8F'],
                    'Kamis'  => ['bg' => '#FFF9EB', 'border' => '#EAD9A6', 'dot' => '#99741D'],
                    'Jumat'  => ['bg' => '#EFF8F0', 'border' => '#B8DFBE', 'dot' => '#2F7A3E'],
                    'Sabtu'  => ['bg' => '#F6F3FF', 'border' => '#D4C8EE', 'dot' => '#5C468E'],
                    'Minggu' => ['bg' => '#FFF3F3', 'border' => '#E8C5C5', 'dot' => '#9B3D3D'],
                ];
                ?>

                <?php foreach ($hariUrutan as $hariNama): ?>
                    <?php if (empty($jadwalPerHari[$hariNama])) continue; ?>
                    <?php
                    $itemsHari = $jadwalPerHari[$hariNama];
                    $theme = $dayThemeMap[$hariNama] ?? ['bg' => '#E8FDFF', 'border' => '#98EDE1', 'dot' => '#287E72'];
                    ?>
                    <div class="day-schedule-card" style="border-color:<?= e_siswa($theme['border']) ?>;">
                        <div class="day-schedule-header" style="background:<?= e_siswa($theme['bg']) ?>;border-bottom-color:<?= e_siswa($theme['border']) ?>;">
                            <div class="day-badge-pill">
                                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= e_siswa($theme['dot']) ?>;"></span>
                                <span><?= e_siswa($hariNama) ?></span>
                            </div>
                            <span class="badge bg-white text-dark border" style="font-size:11px;">
                                <?= count($itemsHari) ?> Kelas
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Jam Belajar</th>
                                        <th>Nama Kelas</th>
                                        <th>Mata Pelajaran</th>
                                        <th>Tutor</th>
                                        <th>Ruangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($itemsHari as $jd): ?>
                                        <tr>
                                            <td class="text-nowrap">
                                                <span class="badge px-2 py-2" style="background:<?= e_siswa($theme['bg']) ?>;color:#000000;border:1px solid <?= e_siswa($theme['border']) ?>;font-weight:700;">
                                                    <i class="bi bi-clock me-1"></i>
                                                    <?= e_siswa(date('H:i', strtotime($jd['jam_mulai']))) ?> - <?= e_siswa(date('H:i', strtotime($jd['jam_selesai']))) ?> WITA
                                                </span>
                                            </td>
                                            <td>
                                                <strong style="color:#000000;"><?= e_siswa($jd['nama_kelas']) ?></strong>
                                                <?php if (!empty($jd['kode_kelas'])): ?>
                                                    <small class="text-muted d-block"><?= e_siswa($jd['kode_kelas']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= e_siswa($jd['mata_pelajaran'] ?: ($jd['nama_paket'] ?? '-')) ?>
                                            </td>
                                            <td>
                                                <i class="bi bi-person me-1 text-success"></i>
                                                <?= e_siswa($jd['nama_tutor'] ?? '-') ?>
                                            </td>
                                            <td>
                                                <strong><?= e_siswa($jd['nama_ruangan'] ?? '-') ?></strong>
                                                <?php if (!empty($jd['lokasi'])): ?>
                                                    <small class="text-muted d-block"><?= e_siswa($jd['lokasi']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>


        <?php elseif ($page === 'tagihan' || $page === 'pembayaran'): ?>

            <?php
            $riwayat_pembayaran = $riwayat_pembayaran_siswa;
            $error_pembayaran   = ($id_siswa <= 0) ? 'Akun ini belum terhubung dengan data siswa.' : '';
            ?>

            <?php if ($page === 'tagihan'): ?>

                <div class="content-heading">
                    <h1></h1>
                    <p></p>
                </div>

                <!-- Ringkasan Pembayaran (Tanpa Kartu Total Tagihan) -->
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <div class="summary-card">
                            <div class="summary-icon" style="background:#E8F8F0;border-color:#BCE7CE;color:#1E7E48;">
                                <i class="bi bi-check2-circle"></i>
                            </div>
                            <div class="summary-info">
                                <span>Sudah Dibayar (Terverifikasi)</span>
                                <strong>Rp <?= number_format($total_dibayar_siswa, 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="summary-card">
                            <div class="summary-icon" style="background:#FFF3E0;border-color:#F6D5A9;color:#E65100;">
                                <i class="bi bi-wallet2"></i>
                            </div>
                            <div class="summary-info">
                                <span>Sisa Tagihan Belum Lunas (<?= $tagihan_belum_lunas_count ?>)</span>
                                <strong>Rp <?= number_format($sisa_tagihan_siswa, 0, ',', '.') ?></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- DAFTAR TAGIHAN SISWA -->
                <div class="panel-card mb-4">
                    <div class="panel-heading">
                        <h3><i class="bi bi-receipt-cutoff"></i> Daftar Tagihan Saya</h3>
                        <span class="panel-badge"><?= count($daftar_tagihan_siswa) ?> Tagihan</span>
                    </div>

                    <?php if ($error_pembayaran !== ''): ?>
                        <p class="text-muted mb-0"><?= e_siswa($error_pembayaran) ?></p>
                    <?php elseif (empty($daftar_tagihan_siswa)): ?>
                        <p class="text-muted mb-0">Belum ada tagihan terdaftar untuk akun ini.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama Tagihan</th>
                                        <th>Paket Belajar</th>
                                        <th>Nominal Pembayaran</th>
                                        <th>Jatuh Tempo</th>
                                        <th>Status Pembayaran</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($daftar_tagihan_siswa as $tg): ?>
                                        <?php
                                        $stTag    = $tg['status_tagihan'];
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
                                            <td>
                                                <strong><?= e_siswa($tg['kode_tagihan']) ?></strong>
                                                <small class="text-muted d-block">
                                                    <?= e_siswa($tg['jenis_tagihan']) ?> &bull; <?= e_siswa($tg['periode_tagihan']) ?>
                                                </small>
                                            </td>
                                            <td><?= e_siswa($tg['nama_paket'] ?? '-') ?></td>
                                            <td><strong>Rp <?= number_format((float)$tg['nominal'], 0, ',', '.') ?></strong></td>
                                            <td><?= !empty($tg['jatuh_tempo']) ? e_siswa(date('d/m/Y', strtotime($tg['jatuh_tempo']))) : '-' ?></td>
                                            <td><span class="badge <?= $badgeTag ?>"><?= e_siswa($stTag) ?></span></td>
                                            <td>
                                                <?php if ($stTag === 'Belum Dibayar'): ?>
                                                    <button type="button"
                                                            class="btn btn-sm fw-semibold btn-bayar-tagihan"
                                                            style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:8px;"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#modalBayarTagihan"
                                                            data-id="<?= (int)$tg['id_tagihan'] ?>"
                                                            data-kode="<?= e_siswa($tg['kode_tagihan']) ?>"
                                                            data-paket="<?= e_siswa($tg['nama_paket'] ?? '-') ?>"
                                                            data-jenis="<?= e_siswa($tg['jenis_tagihan'] . ' - ' . $tg['periode_tagihan']) ?>"
                                                            data-nominal="Rp <?= number_format((float)$tg['nominal'], 0, ',', '.') ?>"
                                                            data-status="<?= e_siswa($stTag) ?>">
                                                        <i class="bi bi-qr-code-scan me-1"></i>
                                                        Konfirmasi Bayar
                                                    </button>
                                                <?php elseif ($stTag === 'Menunggu Verifikasi'): ?>
                                                    <span class="text-muted small">Menunggu Verifikasi Admin</span>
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

                <!-- MODAL KONFIRMASI PEMBAYARAN TAGIHAN (DENGAN QRIS RESMI SISTEM) -->
                <div class="modal fade" id="modalBayarTagihan" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0 shadow rounded-4" style="color:#000000;">
                            <form method="POST" action="dashboard_siswa.php?menu=tagihan" enctype="multipart/form-data" id="formBayarTagihan">
                                <input type="hidden" name="aksi" value="konfirmasi_pembayaran">
                                <input type="hidden" name="csrf_token" value="<?= e_siswa($_SESSION['csrf_portal_siswa']) ?>">
                                <input type="hidden" name="id_tagihan" id="bayar_id_tagihan" value="">

                                <div class="modal-header" style="background:#98EDE1;">
                                    <h5 class="modal-title fw-bold" style="color:#000000;">
                                        <i class="bi bi-wallet2 me-2"></i>
                                        Konfirmasi Pembayaran Tagihan
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                </div>

                                <div class="modal-body p-4">
                                    <div class="p-3 rounded-3 mb-3" style="background:#E8FDFF;border:1px solid #98EDE1;">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div>
                                                <div class="small text-muted">Tagihan</div>
                                                <div class="fw-bold" id="bayar_kode_label">-</div>
                                                <div class="small" id="bayar_jenis_label">-</div>
                                                <div class="small text-muted" id="bayar_paket_label">-</div>
                                            </div>
                                            <span class="badge bg-danger" id="bayar_status_label">Belum Dibayar</span>
                                        </div>
                                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center" style="border-color:rgba(0,0,0,.08) !important;">
                                            <span class="small fw-semibold">Nominal Pembayaran:</span>
                                            <strong class="fs-5" id="bayar_nominal_label" style="color:#000000;">Rp 0</strong>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold" style="color:#000000;">Metode Pembayaran</label>
                                        <select name="metode_pembayaran" id="bayar_metode_select" class="form-select" required>
                                            <option value="QRIS">QRIS (E-Wallet / Mobile Banking)</option>
                                            <option value="Transfer Bank">Transfer Bank</option>
                                            <option value="Tunai">Tunai di Kantor</option>
                                        </select>
                                    </div>

                                    <!-- PANEL QRIS RESMI SISTEM -->
                                    <div id="qrisPaymentSection" class="p-3 rounded-3 mb-3 text-center" style="background:#f8fcfb;border:1px solid #cdebe4;">
                                        <div class="fw-bold mb-1" style="color:#000000;">
                                            <i class="bi bi-qr-code me-1 text-success"></i>
                                            Scan Kode QRIS Resmi <?= e_siswa($pengaturan_sistem['atas_nama'] ?? 'Smart Education Parepare') ?>
                                        </div>
                                        <div class="small text-muted mb-2">
                                            Nominal yang harus dibayarkan: <strong id="bayar_qris_nominal" style="color:#000000;">Rp 0</strong>
                                        </div>

                                        <div class="bg-white p-2 rounded-3 border d-inline-block mb-2">
                                            <img src="<?= e_siswa($qris_img_url) ?>"
                                                 alt="QRIS Smart Education Parepare"
                                                 class="img-fluid rounded-2"
                                                 style="max-width:230px;width:100%;height:auto;">
                                        </div>

                                        <div class="text-start small p-2 rounded-2 mb-2" style="background:#E8FDFF;border:1px solid #bfeae2;color:#000000;">
                                            <strong>Petunjuk Pembayaran QRIS:</strong>
                                            <ol class="mb-0 ps-3 mt-1">
                                                <li>Buka aplikasi e-wallet (GoPay, OVO, DANA, ShopeePay) atau Mobile Banking Anda.</li>
                                                <li>Pilih menu <strong>Scan QR / QRIS</strong> dan pindai gambar QRIS di atas.</li>
                                                <li>Pastikan nominal sesuai (<strong id="bayar_qris_nominal_step">Rp 0</strong>), lalu selesaikan pembayaran.</li>
                                                <li>Simpan bukti transaksi dan unggah pada kolom di bawah untuk verifikasi manual oleh Admin.</li>
                                            </ol>
                                        </div>

                                        <div class="small fw-semibold text-start p-2 rounded-2" style="background:#FFF8E6;border:1px solid #F2D795;color:#7A5600;">
                                            <i class="bi bi-hourglass-split me-1"></i>
                                            Status Pembayaran: <strong>Menunggu Pembayaran &amp; Verifikasi Manual Admin</strong> (tidak otomatis lunas tanpa pengecekan bukti oleh Admin).
                                        </div>
                                    </div>

                                    <!-- PANEL TRANSFER BANK -->
                                    <div id="bankPaymentSection" class="p-3 rounded-3 mb-3 d-none" style="background:#f8fcfb;border:1px solid #cdebe4;color:#000000;">
                                        <div class="small">
                                            <strong><i class="bi bi-bank me-1 text-success"></i>Transfer Bank Resmi</strong><br>
                                            Bank: <strong><?= e_siswa($pengaturan_sistem['nama_bank'] ?? 'BRI') ?></strong><br>
                                            No. Rekening: <strong><?= e_siswa($pengaturan_sistem['no_rekening'] ?? '-') ?></strong><br>
                                            Atas Nama: <strong><?= e_siswa($pengaturan_sistem['atas_nama'] ?? 'Smart Education Parepare') ?></strong>
                                        </div>
                                    </div>

                                    <!-- PANEL TUNAI -->
                                    <div id="tunaiPaymentSection" class="p-3 rounded-3 mb-3 d-none" style="background:#f8fcfb;border:1px solid #cdebe4;color:#000000;">
                                        <div class="small">
                                            <strong><i class="bi bi-building me-1 text-success"></i>Pembayaran Tunai di Kantor</strong><br>
                                            Silakan lakukan pembayaran langsung di loket administrasi Smart Education Parepare, lalu kirim konfirmasi ini agar dicatat oleh Admin.
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold" id="label_bukti_bayar" style="color:#000000;">
                                            Unggah Bukti Pembayaran QRIS (PNG/JPG/WEBP) <span class="text-danger" id="bukti_req_star">*</span>
                                        </label>
                                        <input type="file"
                                               name="bukti_pembayaran"
                                               id="input_bukti_bayar"
                                               class="form-control"
                                               accept="image/jpeg,image/png,image/webp"
                                               required>
                                        <small class="text-muted" id="help_bukti_bayar">Wajib unggah screenshot/foto bukti transfer QRIS (maks. 3 MB).</small>
                                    </div>

                                    <div class="mb-0">
                                        <label class="form-label fw-semibold" style="color:#000000;">Keterangan</label>
                                        <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Pembayaran QRIS a.n. Orang Tua">
                                    </div>
                                </div>

                                <div class="modal-footer border-top">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kembali / Tutup</button>
                                    <button type="submit" class="btn fw-semibold px-4" style="background:#287E72;color:#ffffff;">
                                        <i class="bi bi-send-check me-1"></i>
                                        Kirim Konfirmasi Pembayaran
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <?php else: ?>

                <div class="content-heading">
                    <h1></h1>
                    <p></p>
                </div>

                <div class="panel-card">
                    <div class="panel-heading">
                        <h3><i class="bi bi-wallet2"></i> Riwayat Transaksi Pembayaran</h3>
                        <span class="panel-badge"><?= count($riwayat_pembayaran) ?> Transaksi</span>
                    </div>

                    <?php if ($error_pembayaran !== ''): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon"><i class="bi bi-exclamation-circle"></i></div>
                            <h3>Informasi Belum Tersedia</h3>
                            <p><?= e_siswa($error_pembayaran) ?></p>
                        </div>
                    <?php elseif (empty($riwayat_pembayaran)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon"><i class="bi bi-receipt"></i></div>
                            <h3>Belum Ada Riwayat Pembayaran</h3>
                            <p>Transaksi pembayaran akan muncul setelah Admin mencatat pembayaran atau Anda mengonfirmasi tagihan.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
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
                                    <?php foreach ($riwayat_pembayaran as $i => $bayar): ?>
                                        <?php
                                        $status      = trim((string)($bayar['status_pembayaran'] ?? '-'));
                                        $statusClass = 'bg-secondary';
                                        if (strtolower($status) === 'berhasil') {
                                            $statusClass = 'bg-success';
                                        } elseif (strtolower($status) === 'menunggu') {
                                            $statusClass = 'bg-warning text-dark';
                                        } elseif (strtolower($status) === 'ditolak') {
                                            $statusClass = 'bg-danger';
                                        }
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <?= e_siswa(!empty($bayar['kode_pembayaran']) ? $bayar['kode_pembayaran'] : ('PAY-' . str_pad((string)$bayar['id_pembayaran'], 5, '0', STR_PAD_LEFT))) ?>
                                                <?php if (!empty($bayar['nomor_registrasi'])): ?>
                                                    <small class="text-muted d-block"><?= e_siswa($bayar['nomor_registrasi']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= e_siswa($bayar['jenis_pembayaran'] ?? '-') ?>
                                                <?php if (!empty($bayar['kode_tagihan'])): ?>
                                                    <small class="text-muted d-block"><?= e_siswa($bayar['kode_tagihan']) ?> &bull; <?= e_siswa($bayar['periode_tagihan'] ?? '-') ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= e_siswa($bayar['nama_paket'] ?? '-') ?>
                                                <small class="text-muted d-block"><?= e_siswa($bayar['jenjang'] ?? '') ?></small>
                                            </td>
                                            <td>Rp <?= number_format((float)($bayar['jumlah_bayar'] ?? 0), 0, ',', '.') ?></td>
                                            <td><?= !empty($bayar['tanggal_bayar']) ? e_siswa(date('d/m/Y', strtotime($bayar['tanggal_bayar']))) : '-' ?></td>
                                            <td><?= e_siswa($bayar['metode_pembayaran'] ?? '-') ?></td>
                                            <td><span class="badge <?= $statusClass ?>"><?= e_siswa($status) ?></span></td>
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


        <?php elseif ($page === 'notifikasi'): ?>

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4" style="color:#000000;">
                <div>
                    <h1 class="fw-bold mb-1" style="font-size:21px;color:#000000;">Semua Notifikasi</h1>
                    <p class="text-muted mb-0" style="font-size:12px;">Pemberitahuan pembayaran, pengingat tagihan, jadwal belajar, dan informasi paket belajar Anda.</p>
                </div>
                <?php if ($unread_notif_count > 0): ?>
                    <form method="POST" action="<?= e_siswa($project_url . '/modules/notifikasi/aksi.php') ?>">
                        <input type="hidden" name="aksi" value="mark_all_read">
                        <input type="hidden" name="csrf_token" value="<?= e_siswa($_SESSION['csrf_notifikasi']) ?>">
                        <button type="submit" class="btn btn-sm fw-semibold px-3 py-2" style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:9px;">
                            <i class="bi bi-check2-all me-1"></i>
                            Tandai Semua Dibaca (<?= $unread_notif_count ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="panel-card mb-3 py-2 px-3">
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e_siswa(siswa_url('notifikasi') . '&status=all') ?>" class="btn btn-sm <?= $notif_filter_page === 'all' ? 'fw-bold' : 'btn-light' ?>" style="<?= $notif_filter_page === 'all' ? 'background:#98EDE1;color:#000000;' : 'color:#000000;' ?>">Semua</a>
                    <a href="<?= e_siswa(siswa_url('notifikasi') . '&status=unread') ?>" class="btn btn-sm <?= $notif_filter_page === 'unread' ? 'fw-bold' : 'btn-light' ?>" style="<?= $notif_filter_page === 'unread' ? 'background:#98EDE1;color:#000000;' : 'color:#000000;' ?>">Belum Dibaca (<?= $unread_notif_count ?>)</a>
                    <a href="<?= e_siswa(siswa_url('notifikasi') . '&status=read') ?>" class="btn btn-sm <?= $notif_filter_page === 'read' ? 'fw-bold' : 'btn-light' ?>" style="<?= $notif_filter_page === 'read' ? 'background:#98EDE1;color:#000000;' : 'color:#000000;' ?>">Sudah Dibaca</a>
                </div>
            </div>

            <div class="panel-card p-0 overflow-hidden" style="color:#000000;">
                <?php if (!empty($notif_all_page_items)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($notif_all_page_items as $nf): ?>
                            <?php
                            $isUnread   = ($nf['status_baca'] === 'Belum Dibaca');
                            $meta       = notification_category_meta($nf['kategori'] ?? 'umum');
                            $targetLink = !empty($nf['link_tujuan']) ? ($project_url . '/' . ltrim($nf['link_tujuan'], '/')) : '';
                            ?>
                            <div class="list-group-item p-3 notif-page-item <?= $isUnread ? 'notif-page-unread' : '' ?>" data-id="<?= (int)$nf['id_notifikasi'] ?>" style="<?= $isUnread ? 'background:#E8FDFF;border-left:4px solid #287e72;' : 'background:#ffffff;' ?>">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="badge <?= e_siswa($meta['badge']) ?>"><?= e_siswa($meta['label']) ?></span>
                                            <span class="badge notif-status-badge <?= $isUnread ? 'bg-danger' : 'bg-secondary-subtle text-dark border' ?>"><?= e_siswa($nf['status_baca']) ?></span>
                                            <small class="text-muted"><?= e_siswa(format_tanggal($nf['created_at'])) ?></small>
                                        </div>
                                        <h6 class="mb-1 <?= $isUnread ? 'fw-bold' : 'fw-semibold' ?>" style="color:#000000;"><?= e_siswa($nf['judul']) ?></h6>
                                        <p class="small mb-0" style="color:#000000;"><?= e_siswa($nf['pesan']) ?></p>
                                    </div>
                                    <div class="d-flex gap-2 flex-shrink-0">
                                        <button type="button"
                                                class="btn btn-sm fw-semibold btn-open-notif-detail"
                                                style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;"
                                                data-id="<?= (int)$nf['id_notifikasi'] ?>"
                                                data-judul="<?= e_siswa($nf['judul']) ?>"
                                                data-pesan="<?= e_siswa($nf['pesan']) ?>"
                                                data-kategori="<?= e_siswa($meta['label']) ?>"
                                                data-waktu="<?= e_siswa(format_tanggal($nf['created_at'])) ?>"
                                                data-status="<?= e_siswa($nf['status_baca']) ?>"
                                                data-link="<?= e_siswa($targetLink) ?>"
                                                data-unread="<?= $isUnread ? '1' : '0' ?>">
                                            <i class="bi bi-eye me-1"></i> Detail
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="p-4 text-center text-muted small">Belum ada notifikasi pada kategori ini.</div>
                <?php endif; ?>
            </div>

        <?php elseif ($page === 'profil'): ?>

            <?php
            $profileActionUrl = 'dashboard_siswa.php?menu=profil';
            $profileCsrfToken = $_SESSION['csrf_portal_siswa'];
            require BASEPATH . '/includes/profile_view.php';
            ?>

        <?php endif; ?>

    </main>

    <!-- FOOTER -->
    <footer class="footer">
        <div>
            &copy; <?= date('Y') ?>
            <strong>Smart Education Parepare.</strong>
            All rights reserved.
        </div>
        <div>Portal Siswa Smart Education</div>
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
<?php require_once BASEPATH . '/includes/notification_modal_js.php'; ?>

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
        color: '#000000',
        allowOutsideClick: false
    });
});
</script>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile Sidebar Drawer (Hamburger, Close Button, Overlay, Auto-close on Menu Click)
    const sidebar       = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarClose  = document.getElementById('sidebarCloseBtn');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    function openSiswaSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('show');
        if (sidebarOverlay) sidebarOverlay.classList.add('show');
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'true');
        if (window.innerWidth <= 991) document.body.style.overflow = 'hidden';
    }

    function closeSiswaSidebar() {
        if (!sidebar) return;
        const wasOpen = sidebar.classList.contains('show');
        sidebar.classList.remove('show');
        if (sidebarOverlay) sidebarOverlay.classList.remove('show');
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
        if (wasOpen && !document.querySelector('.modal.show')) {
            document.body.style.overflow = '';
        }
    }

    document.addEventListener('hidden.bs.modal', function () {
        if (!document.querySelector('.modal.show') && (!sidebar || !sidebar.classList.contains('show'))) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = '';
            document.body.style.paddingRight = '';
        }
    });

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (sidebar.classList.contains('show')) {
                closeSiswaSidebar();
            } else {
                openSiswaSidebar();
            }
        });
    }

    if (sidebarClose) {
        sidebarClose.addEventListener('click', closeSiswaSidebar);
    }

    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', closeSiswaSidebar);
    }

    if (sidebar) {
        sidebar.querySelectorAll('a.sidebar-link').forEach(function (lnk) {
            lnk.addEventListener('click', function () {
                if (window.innerWidth <= 991) {
                    closeSiswaSidebar();
                }
            });
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('show')) {
            closeSiswaSidebar();
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 991) {
            closeSiswaSidebar();
        }
    });

    // 2. Modal Konfirmasi Pilih Paket Belajar
    const pilihModalEl = document.getElementById('modalPilihPaketSiswa');
    const pilihForm = document.getElementById('formPilihPaketSiswa');
    if (pilihModalEl && pilihForm) {
        const pilihModal = new bootstrap.Modal(pilihModalEl);
        const inpIdPaket = document.getElementById('pilih_id_paket');
        const lblNama = document.getElementById('pilih_nama_paket');
        const lblMeta = document.getElementById('pilih_meta_paket');
        const lblHarga = document.getElementById('pilih_harga_paket');
        const selJadwal = document.getElementById('pilih_id_jadwal');
        const helpJadwal = document.getElementById('pilih_jadwal_help');
        const jadwalWrap = document.getElementById('pilih_jadwal_wrap');

        document.querySelectorAll('.btn-pilih-paket').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const pid = this.getAttribute('data-id') || '';
                const nama = this.getAttribute('data-nama') || '-';
                const jenjang = this.getAttribute('data-jenjang') || '-';
                const program = this.getAttribute('data-program') || '-';
                const durasi = this.getAttribute('data-durasi') || '1 Bulan';
                const harga = this.getAttribute('data-harga') || 'Rp 0';

                inpIdPaket.value = pid;
                lblNama.textContent = nama;
                lblMeta.textContent = 'Jenjang ' + jenjang + ' • ' + program + ' • Durasi ' + durasi;
                lblHarga.textContent = harga + ' / ' + durasi;

                const jadList = (window.paketJadwalMap && window.paketJadwalMap[pid]) ? window.paketJadwalMap[pid] : [];
                selJadwal.innerHTML = '';

                if (jadList.length > 0) {
                    jadwalWrap.classList.remove('d-none');
                    selJadwal.required = true;
                    const optDef = document.createElement('option');
                    optDef.value = '';
                    optDef.textContent = '-- Pilih Jadwal Kelas --';
                    selJadwal.appendChild(optDef);

                    jadList.forEach(function (jd) {
                        const opt = document.createElement('option');
                        opt.value = String(jd.id_jadwal);
                        opt.textContent = jd.nama_kelas + ' (' + jd.hari + ', ' + jd.jam + ' • ' + jd.nama_tutor + ')';
                        if (jd.sisa_kuota <= 0) {
                            opt.disabled = true;
                            opt.textContent += ' [Penuh]';
                        }
                        selJadwal.appendChild(opt);
                    });

                    if (jadList.length === 1 && jadList[0].sisa_kuota > 0) {
                        selJadwal.value = String(jadList[0].id_jadwal);
                    }
                    helpJadwal.textContent = 'Pilih salah satu jadwal kelas aktif yang sesuai dengan waktu luang Anda.';
                } else {
                    selJadwal.required = false;
                    const optNone = document.createElement('option');
                    optNone.value = '';
                    optNone.textContent = 'Jadwal akan ditentukan oleh Admin';
                    selJadwal.appendChild(optNone);
                    helpJadwal.textContent = 'Belum ada jadwal kelas aktif untuk paket ini. Admin akan menjadwalkan setelah verifikasi.';
                }

                const parentModalEl = this.closest('.modal');
                if (parentModalEl && parentModalEl.classList.contains('show')) {
                    const parentInst = bootstrap.Modal.getInstance(parentModalEl);
                    if (parentInst) {
                        parentModalEl.addEventListener('hidden.bs.modal', function () {
                            pilihModal.show();
                        }, { once: true });
                        parentInst.hide();
                        return;
                    }
                }
                pilihModal.show();
            });
        });

        let confirmedSubmitPaket = false;
        pilihForm.addEventListener('submit', function (e) {
            if (confirmedSubmitPaket) return;
            e.preventDefault();
            const paketNama = lblNama.textContent || 'paket ini';
            const paketHarga = lblHarga.textContent || '';
            Swal.fire({
                icon: 'question',
                title: 'Konfirmasi Tambah Paket',
                text: 'Apakah Anda yakin ingin memilih paket "' + paketNama + '" (' + paketHarga + ')?',
                showCancelButton: true,
                confirmButtonText: 'Ya, Pilih Paket',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#287E72',
                cancelButtonColor: '#6c757d',
                reverseButtons: true
            }).then(function (res) {
                if (res.isConfirmed) {
                    confirmedSubmitPaket = true;
                    pilihForm.submit();
                }
            });
        });
    }

    // 3. Modal Konfirmasi Pembayaran Tagihan & Tampilan QRIS Dinamis
    const metodeSelect = document.getElementById('bayar_metode_select');
    const qrisBox = document.getElementById('qrisPaymentSection');
    const bankBox = document.getElementById('bankPaymentSection');
    const tunaiBox = document.getElementById('tunaiPaymentSection');
    const inputBukti = document.getElementById('input_bukti_bayar');
    const labelBukti = document.getElementById('label_bukti_bayar');
    const helpBukti = document.getElementById('help_bukti_bayar');

    function syncMetodePembayaranUI() {
        if (!metodeSelect || !qrisBox || !tunaiBox) return;
        const val = metodeSelect.value;
        const isQris = val === 'QRIS';
        const isBank = val === 'Transfer Bank';
        qrisBox.classList.toggle('d-none', !isQris);
        if (bankBox) bankBox.classList.toggle('d-none', !isBank);
        tunaiBox.classList.toggle('d-none', isQris || isBank);
        if (isQris || isBank) {
            if (inputBukti) inputBukti.required = true;
            if (labelBukti) labelBukti.innerHTML = 'Unggah Bukti Pembayaran ' + val + ' (PNG/JPG/WEBP) <span class="text-danger">*</span>';
            if (helpBukti) helpBukti.textContent = 'Wajib unggah screenshot/foto bukti pembayaran ' + val + ' (maks. 3 MB).';
        } else {
            if (inputBukti) inputBukti.required = false;
            if (labelBukti) labelBukti.innerHTML = 'Bukti Pembayaran (Opsional untuk Tunai)';
            if (helpBukti) helpBukti.textContent = 'Opsional jika membayar langsung secara tunai di kantor.';
        }
    }

    if (metodeSelect) {
        metodeSelect.addEventListener('change', syncMetodePembayaranUI);
        syncMetodePembayaranUI();
    }

    document.querySelectorAll('.btn-bayar-tagihan').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const nomText = this.getAttribute('data-nominal') || 'Rp 0';
            document.getElementById('bayar_id_tagihan').value = this.getAttribute('data-id') || '';
            document.getElementById('bayar_kode_label').textContent = this.getAttribute('data-kode') || '-';
            document.getElementById('bayar_jenis_label').textContent = this.getAttribute('data-jenis') || '-';
            document.getElementById('bayar_paket_label').textContent = 'Paket: ' + (this.getAttribute('data-paket') || '-');
            document.getElementById('bayar_nominal_label').textContent = nomText;
            document.getElementById('bayar_status_label').textContent = this.getAttribute('data-status') || 'Belum Dibayar';
            const qrisNom = document.getElementById('bayar_qris_nominal');
            const qrisNomStep = document.getElementById('bayar_qris_nominal_step');
            if (qrisNom) qrisNom.textContent = nomText;
            if (qrisNomStep) qrisNomStep.textContent = nomText;
            if (metodeSelect) {
                metodeSelect.value = 'QRIS';
                syncMetodePembayaranUI();
            }
        });
    });
});
</script>

</body>
</html>
