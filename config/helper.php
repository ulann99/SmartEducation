<?php
/**
 * Helper Functions
 * SMART EDUCATION PAREPARE
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

/**
 * Base URL generator
 */
function base_url($path = '') {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    
    // Check script directory
    $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    
    // Normalize path to root project if inside a subfolder
    $base = rtrim($protocol . $host . $script_dir, '/');
    
    // Adjust if script_dir is inside /modules/... or /portal_siswa/...
    if (preg_match('#/(modules|portal_siswa)(/.*)?$#', $base)) {
        $base = preg_replace('#/(modules|portal_siswa)(/.*)?$#', '', $base);
    }
    
    $clean_path = ltrim($path, '/');
    return empty($clean_path) ? $base : $base . '/' . $clean_path;
}

/**
 * Format currency into Rupiah (Rp)
 */
function format_rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

/**
 * Format date to Indonesian format
 */
function format_tanggal($tanggal, $tampilkan_hari = false) {
    if (empty($tanggal) || $tanggal === '0000-00-00' || $tanggal === '0000-00-00 00:00:00') {
        return '-';
    }

    $hari_arr = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    $bulan_arr = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    $timestamp = strtotime($tanggal);
    $hari = $hari_arr[date('l', $timestamp)] ?? '';
    $tgl = date('d', $timestamp);
    $bln = $bulan_arr[(int)date('m', $timestamp)] ?? '';
    $thn = date('Y', $timestamp);
    $jam = date('H:i', $timestamp);

    $hasil = "$tgl $bln $thn";
    if ($tampilkan_hari) {
        $hasil = "$hari, $hasil";
    }
    if (strlen($tanggal) > 10 && $jam !== '00:00') {
        $hasil .= " pukul $jam WITA";
    }

    return $hasil;
}

/**
 * Flash message helper
 */
function set_flash($type, $message) {
    $_SESSION['flash_type'] = $type; // 'success', 'danger', 'warning', 'info'
    $_SESSION['flash_message'] = $message;
}

function get_flash() {
    if (isset($_SESSION['flash_message'])) {
        $flash = [
            'type' => $_SESSION['flash_type'] ?? 'info',
            'message' => $_SESSION['flash_message']
        ];
        unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['flash']);
        return $flash;
    }
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Authentication helpers
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function current_user() {
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id' => (int)$_SESSION['user_id'],
        'id_user' => (int)$_SESSION['user_id'],
        'kode_user' => $_SESSION['kode_user'] ?? '',
        'username' => $_SESSION['username'] ?? '',
        'nama_lengkap' => $_SESSION['nama_lengkap'] ?? '',
        'role' => $_SESSION['role'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'no_telepon' => $_SESSION['no_telepon'] ?? '',
        'alamat' => $_SESSION['alamat'] ?? '',
        'id_siswa' => $_SESSION['id_siswa'] ?? null,
        'foto' => $_SESSION['foto'] ?? 'default.png'
    ];
}

function get_logged_in_user_detail(PDO $pdo) {
    if (!is_logged_in()) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT id, kode_user, username, nama_lengkap, email, no_telepon, alamat, role, id_siswa, foto, status, created_at, updated_at
        FROM users
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => (int)$_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    $_SESSION['kode_user']    = $row['kode_user'] ?? '';
    $_SESSION['username']     = $row['username'];
    $_SESSION['nama_lengkap'] = $row['nama_lengkap'];
    $_SESSION['email']        = $row['email'] ?? '';
    $_SESSION['no_telepon']   = $row['no_telepon'] ?? '';
    $_SESSION['alamat']       = $row['alamat'] ?? '';
    $_SESSION['role']         = $row['role'];
    $_SESSION['id_siswa']     = $row['id_siswa'];
    $_SESSION['foto']         = $row['foto'] ?: 'default.png';

    return $row;
}

function get_user_avatar_url($foto) {
    $foto = trim((string)($foto ?? ''));
    if ($foto === '' || $foto === 'default.png') {
        return null;
    }
    $rootDir = dirname(__DIR__);
    $clean = ltrim(str_replace('\\', '/', $foto), '/');
    if (strpos($clean, '..') !== false) {
        return null;
    }
    if (is_file($rootDir . '/' . $clean)) {
        return base_url($clean);
    }
    $baseName = basename($clean);
    if (is_file($rootDir . '/assets/images/profil/' . $baseName)) {
        return base_url('assets/images/profil/' . $baseName);
    }
    if (is_file($rootDir . '/assets/images/uploads/' . $baseName)) {
        return base_url('assets/images/uploads/' . $baseName);
    }
    return null;
}

function upload_profile_photo($file, $old_foto = null, $max_size = 2097152) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Parameter berkas foto profil tidak valid.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Gagal mengunggah foto profil. Kode kesalahan: ' . $file['error']];
    }
    if ((int)$file['size'] <= 0 || (int)$file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran foto profil maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['success' => false, 'message' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed_mimes, true)) {
        return ['success' => false, 'message' => 'Tipe MIME berkas tidak valid. Hanya gambar JPG, PNG, atau WEBP yang diizinkan.'];
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    $imgType = $imgInfo[2] ?? 0;
    if ($imgInfo === false || !in_array($imgType, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return ['success' => false, 'message' => 'Berkas gambar tidak valid atau rusak.'];
    }

    $safe_ext = ($mime === 'image/png') ? 'png' : (($mime === 'image/webp') ? 'webp' : 'jpg');
    $new_filename = 'profil_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $safe_ext;

    $rootDir = dirname(__DIR__);
    $target_dir = $rootDir . '/assets/images/profil/';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $target_path = $target_dir . $new_filename;
    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        return ['success' => false, 'message' => 'Gagal menyimpan file foto profil.'];
    }

    if (!empty($old_foto) && $old_foto !== 'default.png') {
        $oldClean = ltrim(str_replace('\\', '/', (string)$old_foto), '/');
        if (strpos($oldClean, 'assets/images/profil/') === 0 && strpos($oldClean, '..') === false) {
            $oldPath = $rootDir . '/' . $oldClean;
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
    }

    return [
        'success' => true,
        'filename' => $new_filename,
        'relative_path' => 'assets/images/profil/' . $new_filename,
    ];
}

function require_login() {
    global $pdo;
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Expires: 0');
    }
    if (!is_logged_in()) {
        set_flash('danger', 'Silakan login terlebih dahulu untuk mengakses sistem.');
        header('Location: ' . base_url('modules/auth/login.php'));
        exit;
    }

    // Pastikan akun masih aktif di database
    try {
        $stmt = $pdo->prepare("SELECT status, role, id_siswa, foto, nama_lengkap, email, kode_user FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($row['status'] ?? 'Aktif') !== 'Aktif') {
            session_unset();
            session_destroy();
            session_start();
            set_flash('danger', 'Akun Anda telah dinonaktifkan atau tidak ditemukan.');
            header('Location: ' . base_url('modules/auth/login.php'));
            exit;
        }
        $_SESSION['role'] = $row['role'];
        $_SESSION['id_siswa'] = $row['id_siswa'];
        $_SESSION['kode_user'] = $row['kode_user'] ?? '';
        $_SESSION['nama_lengkap'] = $row['nama_lengkap'];
        $_SESSION['email'] = $row['email'] ?? '';
        $_SESSION['foto'] = $row['foto'] ?: 'default.png';
    } catch (PDOException $e) {
        error_log('require_login status check error: ' . $e->getMessage());
    }
}

function require_roles(array $allowed_roles) {
    require_login();
    $role = $_SESSION['role'] ?? '';
    // Normalisasi kompatibilitas role siswa dan siswa_orang_tua
    $is_siswa_role = in_array($role, ['siswa', 'siswa_orang_tua'], true);
    $allows_siswa = in_array('siswa', $allowed_roles, true) || in_array('siswa_orang_tua', $allowed_roles, true);

    if (!in_array($role, $allowed_roles, true) && !($is_siswa_role && $allows_siswa)) {
        set_flash('danger', 'Akses ditolak. Anda tidak memiliki izin untuk membuka halaman tersebut.');
        // Redirect ke dashboard yang sesuai dengan role
        if ($is_siswa_role) {
            header('Location: ' . base_url('portal_siswa/dashboard_siswa.php'));
        } elseif ($role === 'admin') {
            header('Location: ' . base_url('dashboard.php'));
        } elseif ($role === 'superadmin') {
            header('Location: ' . base_url('dashboard_superadmin.php'));
        } else {
            header('Location: ' . base_url('modules/auth/login.php'));
        }
        exit;
    }
}

/**
 * Role-Based Access Control (RBAC) Helpers
 * Pembagian kewenangan bersifat tetap (fixed) per role.
 * Super Admin selalu memiliki akses penuh ('manage') ke seluruh sistem.
 */
function rbac_normalize_role($role) {
    $role = strtolower(trim((string)$role));
    if ($role === 'siswa') {
        return 'siswa_orang_tua';
    }
    return $role;
}

function rbac_level_rank($level) {
    $ranks = [
        'none'    => 0,
        'view'    => 1,
        'monitor' => 2,
        'manage'  => 3,
    ];
    return $ranks[strtolower(trim((string)$level))] ?? 0;
}

function rbac_fixed_matrix() {
    return [
        'dashboard' => [
            'label'           => 'Dashboard',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'users' => [
            'label'           => 'Manajemen Pengguna',
            'superadmin'      => 'manage',
            'admin'           => 'none',
            'siswa_orang_tua' => 'none',
        ],
        'administrator' => [
            'label'           => 'Manajemen Administrator',
            'superadmin'      => 'manage',
            'admin'           => 'none',
            'siswa_orang_tua' => 'none',
        ],
        'hak_akses' => [
            'label'           => 'Pengaturan Hak Akses',
            'superadmin'      => 'manage',
            'admin'           => 'none',
            'siswa_orang_tua' => 'none',
        ],
        'pengaturan' => [
            'label'           => 'Pengaturan Sistem & Pembayaran',
            'superadmin'      => 'manage',
            'admin'           => 'none',
            'siswa_orang_tua' => 'none',
        ],
        'siswa' => [
            'label'           => 'Data Siswa',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'pendaftaran' => [
            'label'           => 'Data Pendaftaran',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'paket' => [
            'label'           => 'Paket Belajar',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'tutor' => [
            'label'           => 'Data Tutor',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'ruangan' => [
            'label'           => 'Data Ruangan',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'none',
        ],
        'kelas' => [
            'label'           => 'Data Kelas',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'pembayaran' => [
            'label'           => 'Pembayaran & Riwayat',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'rfm' => [
            'label'           => 'Analisis RFM',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'none',
        ],
        'penjadwalan' => [
            'label'           => 'Penjadwalan Otomatis',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'none',
        ],
        'informasi_jadwal' => [
            'label'           => 'Informasi Jadwal',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
        'profil' => [
            'label'           => 'Data Pribadi (Akun Sendiri)',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'manage',
        ],
        'notifikasi' => [
            'label'           => 'Notifikasi Sistem',
            'superadmin'      => 'manage',
            'admin'           => 'manage',
            'siswa_orang_tua' => 'view',
        ],
    ];
}

function get_role_permission($module_key, $role = null) {
    $norm_role = rbac_normalize_role($role ?? ($_SESSION['role'] ?? ''));
    if ($norm_role === '') {
        return 'none';
    }

    // Super Admin selalu mempunyai akses penuh terhadap seluruh sistem
    if ($norm_role === 'superadmin') {
        return 'manage';
    }

    $matrix = rbac_fixed_matrix();
    return $matrix[$module_key][$norm_role] ?? 'none';
}

function has_permission($module_key, $required_level = 'view', $role = null) {
    $norm_role = rbac_normalize_role($role ?? ($_SESSION['role'] ?? ''));
    if ($norm_role === 'superadmin') {
        return true;
    }
    $current = get_role_permission($module_key, $norm_role);
    return rbac_level_rank($current) >= rbac_level_rank($required_level);
}

function require_permission($module_key, $required_level = 'view') {
    require_login();
    $role = $_SESSION['role'] ?? '';
    if (!has_permission($module_key, $required_level, $role)) {
        set_flash('danger', 'Akses ditolak oleh RBAC. Anda tidak memiliki hak akses (' . $required_level . ') untuk modul ini.');
        $norm = rbac_normalize_role($role);
        if ($norm === 'siswa_orang_tua') {
            header('Location: ' . base_url('portal_siswa/dashboard_siswa.php'));
        } elseif ($norm === 'admin') {
            header('Location: ' . base_url('dashboard.php'));
        } elseif ($norm === 'superadmin') {
            header('Location: ' . base_url('dashboard_superadmin.php'));
        } else {
            header('Location: ' . base_url('modules/auth/login.php'));
        }
        exit;
    }
}

/**
 * Sanitize string input
 */
function sanitize($data) {
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * System Settings
 */
function get_setting($key = null) {
    global $pdo;
    static $settings = null;
    
    if ($settings === null) {
        try {
            $stmt = $pdo->query("SELECT * FROM pengaturan LIMIT 1");
            $settings = $stmt->fetch() ?: [];
        } catch (Exception $e) {
            $settings = [];
        }
    }

    if ($key !== null) {
        return $settings[$key] ?? null;
    }
    return $settings;
}

/**
 * File Upload Helper
 */
function upload_image($file, $subfolder = 'uploads', $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'], $max_size = 3145728) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Parameter berkas tidak valid.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Gagal mengunggah berkas. Kode kesalahan: ' . $file['error']];
    }

    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran berkas terlalu besar! Maksimal 3MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!in_array($mime, $allowed_types)) {
        return ['success' => false, 'message' => 'Format berkas tidak diizinkan! Hanya JPG, PNG, atau WEBP.'];
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $new_filename = uniqid('file_', true) . '.' . strtolower($ext);
    
    $target_dir = __DIR__ . '/../assets/images/' . trim($subfolder, '/') . '/';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $target_path = $target_dir . $new_filename;
    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        return ['success' => false, 'message' => 'Gagal memindahkan berkas yang diunggah.'];
    }

    return [
        'success' => true,
        'filename' => $new_filename,
        'relative_path' => 'assets/images/' . trim($subfolder, '/') . '/' . $new_filename
    ];
}

/**
 * Tentukan jenis program (Reguler / Privat) secara konsisten berdasarkan nama paket belajar.
 */
function derive_program_by_paket($nama_paket) {
    return (stripos((string)$nama_paket, 'privat') !== false) ? 'Privat' : 'Reguler';
}

/**
 * Ambil detail paket belajar aktif beserta daftar jadwal kelas yang masih tersedia di database.
 * Jadwal yang sudah penuh (sisa kuota <= 0) atau kelas/tutor/ruangannya nonaktif tidak dimasukkan ke pilihan tersedia.
 */
function get_paket_with_schedules(PDO $pdo, $id_paket) {
    $id_paket = (int)$id_paket;
    if ($id_paket <= 0) {
        return null;
    }

    $stmtPaket = $pdo->prepare("
        SELECT id_paket, nama_paket, jenjang, harga, deskripsi, status
        FROM paket_belajar
        WHERE id_paket = :id_paket
          AND LOWER(status) = 'aktif'
        LIMIT 1
    ");
    $stmtPaket->execute([':id_paket' => $id_paket]);
    $paket = $stmtPaket->fetch(PDO::FETCH_ASSOC);

    if (!$paket) {
        return null;
    }

    $jenis_program = derive_program_by_paket($paket['nama_paket']);

    $stmtJadwal = $pdo->prepare("
        SELECT
            j.id_jadwal,
            j.id_kelas,
            j.id_tutor,
            j.id_ruangan,
            j.hari,
            j.jam_mulai,
            j.jam_selesai,
            k.kode_kelas,
            k.nama_kelas,
            k.max_siswa,
            t.nama_tutor,
            r.nama_ruangan,
            r.kapasitas AS kapasitas_ruangan,
            r.lokasi,
            (
                SELECT COUNT(*)
                FROM anggota_kelas ak
                WHERE ak.id_kelas = k.id_kelas
            ) AS jumlah_siswa
        FROM kelas k
        INNER JOIN jadwal j
            ON j.id_jadwal = (
                SELECT ja.id_jadwal
                FROM jadwal ja
                WHERE ja.id_kelas = k.id_kelas
                  AND ja.status_jadwal = 'Aktif'
                ORDER BY (ja.tanggal IS NULL) ASC, ja.tanggal ASC, ja.id_jadwal ASC
                LIMIT 1
            )
        INNER JOIN tutor t
            ON t.id_tutor = j.id_tutor
           AND t.status_tutor = 'Aktif'
        INNER JOIN ruangan r
            ON r.id_ruangan = j.id_ruangan
           AND r.status_ruangan = 'Aktif'
        WHERE k.id_paket = :id_paket
          AND k.status_kelas = 'Aktif'
        ORDER BY
            FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
            j.jam_mulai ASC,
            k.id_kelas ASC
    ");
    $stmtJadwal->execute([':id_paket' => $id_paket]);
    $rows = $stmtJadwal->fetchAll(PDO::FETCH_ASSOC);

    $available_schedules = [];
    $total_kelas_aktif = count($rows);
    $total_penuh = 0;

    foreach ($rows as $row) {
        $jumlah_siswa = (int)$row['jumlah_siswa'];
        $max_siswa = (int)$row['max_siswa'];
        $kapasitas_ruangan = (int)$row['kapasitas_ruangan'];

        $kapasitas_efektif = $kapasitas_ruangan;
        if ($max_siswa > 0 && ($kapasitas_efektif <= 0 || $max_siswa < $kapasitas_efektif)) {
            $kapasitas_efektif = $max_siswa;
        }

        $sisa_kuota = max(0, $kapasitas_efektif - $jumlah_siswa);
        if ($sisa_kuota <= 0) {
            $total_penuh++;
            continue;
        }

        $available_schedules[] = [
            'id_jadwal'         => (int)$row['id_jadwal'],
            'id_kelas'          => (int)$row['id_kelas'],
            'kode_kelas'        => $row['kode_kelas'] ?? '',
            'nama_kelas'        => $row['nama_kelas'],
            'hari'              => $row['hari'],
            'jam_mulai'         => substr((string)$row['jam_mulai'], 0, 5),
            'jam_selesai'       => substr((string)$row['jam_selesai'], 0, 5),
            'nama_tutor'        => $row['nama_tutor'],
            'nama_ruangan'      => $row['nama_ruangan'],
            'lokasi'            => $row['lokasi'] ?? '',
            'jumlah_siswa'      => $jumlah_siswa,
            'kapasitas_efektif' => $kapasitas_efektif,
            'sisa_kuota'        => $sisa_kuota,
        ];
    }

    return [
        'paket' => [
            'id_paket'      => (int)$paket['id_paket'],
            'nama_paket'    => $paket['nama_paket'],
            'jenjang'       => $paket['jenjang'],
            'harga'         => (float)$paket['harga'],
            'harga_format'  => format_rupiah($paket['harga']),
            'deskripsi'     => $paket['deskripsi'] ?? '',
            'jenis_program' => $jenis_program,
        ],
        'schedules'         => $available_schedules,
        'total_kelas_aktif' => $total_kelas_aktif,
        'total_penuh'       => $total_penuh,
    ];
}

/**
 * Audit seluruh jadwal aktif terhadap aturan penjadwalan (Tutor, Ruangan, Siswa, Kapasitas, Paket).
 */
function audit_jadwal_conflicts(PDO $pdo) {
    $conflicts = [];

    // 1. Konflik Tutor (sadar tanggal: jika kedua sesi memiliki tanggal, bandingkan tanggal; jika salah satu null, bandingkan hari)
    $qTutor = $pdo->query("
        SELECT j1.hari, j1.tanggal, j1.jam_mulai, j1.jam_selesai, t.nama_tutor,
               k1.nama_kelas AS kelas_a, k2.nama_kelas AS kelas_b
        FROM jadwal j1
        INNER JOIN jadwal j2
            ON j1.id_jadwal < j2.id_jadwal
           AND j1.status_jadwal = 'Aktif'
           AND j2.status_jadwal = 'Aktif'
           AND j1.id_tutor = j2.id_tutor
           AND (
               (j1.tanggal IS NOT NULL AND j2.tanggal IS NOT NULL AND j1.tanggal = j2.tanggal)
               OR ((j1.tanggal IS NULL OR j2.tanggal IS NULL) AND j1.hari = j2.hari)
           )
           AND j1.jam_mulai < j2.jam_selesai
           AND j1.jam_selesai > j2.jam_mulai
        INNER JOIN tutor t ON t.id_tutor = j1.id_tutor
        INNER JOIN kelas k1 ON k1.id_kelas = j1.id_kelas
        INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
    ");
    foreach ($qTutor->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tglInfo = !empty($r['tanggal']) ? " ({$r['tanggal']})" : '';
        $conflicts[] = [
            'jenis'  => 'Tutor',
            'detail' => "Tutor {$r['nama_tutor']} mengajar {$r['kelas_a']} dan {$r['kelas_b']} bersamaan pada {$r['hari']}{$tglInfo} (" . substr($r['jam_mulai'], 0, 5) . " - " . substr($r['jam_selesai'], 0, 5) . ")."
        ];
    }

    // 2. Konflik Ruangan (sadar tanggal)
    $qRuang = $pdo->query("
        SELECT j1.hari, j1.tanggal, j1.jam_mulai, j1.jam_selesai, r.nama_ruangan,
               k1.nama_kelas AS kelas_a, k2.nama_kelas AS kelas_b
        FROM jadwal j1
        INNER JOIN jadwal j2
            ON j1.id_jadwal < j2.id_jadwal
           AND j1.status_jadwal = 'Aktif'
           AND j2.status_jadwal = 'Aktif'
           AND j1.id_ruangan = j2.id_ruangan
           AND (
               (j1.tanggal IS NOT NULL AND j2.tanggal IS NOT NULL AND j1.tanggal = j2.tanggal)
               OR ((j1.tanggal IS NULL OR j2.tanggal IS NULL) AND j1.hari = j2.hari)
           )
           AND j1.jam_mulai < j2.jam_selesai
           AND j1.jam_selesai > j2.jam_mulai
        INNER JOIN ruangan r ON r.id_ruangan = j1.id_ruangan
        INNER JOIN kelas k1 ON k1.id_kelas = j1.id_kelas
        INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
    ");
    foreach ($qRuang->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tglInfo = !empty($r['tanggal']) ? " ({$r['tanggal']})" : '';
        $conflicts[] = [
            'jenis'  => 'Ruangan',
            'detail' => "Ruangan {$r['nama_ruangan']} dipakai bersamaan oleh {$r['kelas_a']} dan {$r['kelas_b']} pada {$r['hari']}{$tglInfo} (" . substr($r['jam_mulai'], 0, 5) . " - " . substr($r['jam_selesai'], 0, 5) . ")."
        ];
    }

    // 3. Konflik Siswa (sadar tanggal)
    $qSiswa = $pdo->query("
        SELECT s.nama_lengkap, j1.hari, j1.tanggal, j1.jam_mulai, j1.jam_selesai,
               k1.nama_kelas AS kelas_a, k2.nama_kelas AS kelas_b
        FROM anggota_kelas ak1
        INNER JOIN anggota_kelas ak2
            ON ak1.id_siswa = ak2.id_siswa
           AND ak1.id_kelas < ak2.id_kelas
        INNER JOIN siswa s ON s.id_siswa = ak1.id_siswa AND s.status_siswa = 'Aktif'
        INNER JOIN jadwal j1 ON j1.id_kelas = ak1.id_kelas AND j1.status_jadwal = 'Aktif'
        INNER JOIN jadwal j2 ON j2.id_kelas = ak2.id_kelas AND j2.status_jadwal = 'Aktif'
        INNER JOIN kelas k1 ON k1.id_kelas = j1.id_kelas
        INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
        WHERE (
                (j1.tanggal IS NOT NULL AND j2.tanggal IS NOT NULL AND j1.tanggal = j2.tanggal)
                OR ((j1.tanggal IS NULL OR j2.tanggal IS NULL) AND j1.hari = j2.hari)
              )
          AND j1.jam_mulai < j2.jam_selesai
          AND j1.jam_selesai > j2.jam_mulai
    ");
    foreach ($qSiswa->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tglInfo = !empty($r['tanggal']) ? " ({$r['tanggal']})" : '';
        $conflicts[] = [
            'jenis'  => 'Siswa',
            'detail' => "Siswa {$r['nama_lengkap']} terjadwal bentrok di {$r['kelas_a']} dan {$r['kelas_b']} pada {$r['hari']}{$tglInfo} (" . substr($r['jam_mulai'], 0, 5) . " - " . substr($r['jam_selesai'], 0, 5) . ")."
        ];
    }

    // 4. Konflik Kapasitas, Status Kelas & Kesesuaian Paket Kelas
    $qKap = $pdo->query("
        SELECT k.id_kelas, k.nama_kelas, k.max_siswa, k.id_paket, k.status_kelas,
               r.nama_ruangan, MIN(r.kapasitas) AS kapasitas,
               (SELECT COUNT(*) FROM anggota_kelas ak INNER JOIN siswa s ON s.id_siswa = ak.id_siswa WHERE ak.id_kelas = k.id_kelas AND s.status_siswa = 'Aktif') AS jumlah_siswa
        FROM jadwal j
        INNER JOIN kelas k ON k.id_kelas = j.id_kelas
        INNER JOIN ruangan r ON r.id_ruangan = j.id_ruangan
        WHERE j.status_jadwal = 'Aktif'
        GROUP BY k.id_kelas, k.nama_kelas, k.max_siswa, k.id_paket, k.status_kelas, r.nama_ruangan
    ");
    foreach ($qKap->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $jml = (int)$r['jumlah_siswa'];
        $kap = (int)$r['kapasitas'];
        if (($r['status_kelas'] ?? '') !== 'Aktif') {
            $conflicts[] = [
                'jenis'  => 'Status Kelas',
                'detail' => "Kelas {$r['nama_kelas']} berstatus {$r['status_kelas']} tetapi masih memiliki jadwal aktif."
            ];
        }
        if ($jml > $kap) {
            $conflicts[] = [
                'jenis'  => 'Kapasitas',
                'detail' => "Kelas {$r['nama_kelas']} memiliki {$jml} siswa, melebihi kapasitas {$r['nama_ruangan']} ({$kap} kursi)."
            ];
        }
        if (empty($r['id_paket'])) {
            $conflicts[] = [
                'jenis'  => 'Paket',
                'detail' => "Kelas {$r['nama_kelas']} memiliki jadwal aktif tetapi belum terhubung dengan paket belajar."
            ];
        }
    }

    return $conflicts;
}

/**
 * Metadata ikon & warna kategori notifikasi.
 */
function notification_category_meta($kategori) {
    $map = [
        'pembayaran' => [
            'label' => 'Pembayaran',
            'icon'  => 'bi-wallet2',
            'badge' => 'bg-success-subtle text-success border border-success-subtle',
        ],
        'verifikasi_pembayaran' => [
            'label' => 'Verifikasi Pembayaran',
            'icon'  => 'bi-shield-exclamation',
            'badge' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        ],
        'pengingat_pembayaran' => [
            'label' => 'Pengingat Pembayaran',
            'icon'  => 'bi-alarm',
            'badge' => 'bg-danger-subtle text-danger border border-danger-subtle',
        ],
        'pendaftaran' => [
            'label' => 'Pendaftaran',
            'icon'  => 'bi-person-plus',
            'badge' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        ],
        'perubahan_data' => [
            'label' => 'Perubahan Data',
            'icon'  => 'bi-pencil-square',
            'badge' => 'bg-primary-subtle text-primary border border-primary-subtle',
        ],
        'jadwal' => [
            'label' => 'Jadwal & Kelas',
            'icon'  => 'bi-calendar3',
            'badge' => 'bg-teal-subtle text-dark border',
        ],
        'paket' => [
            'label' => 'Paket Belajar',
            'icon'  => 'bi-journal-bookmark',
            'badge' => 'bg-secondary-subtle text-dark border',
        ],
    ];
    return $map[$kategori] ?? [
        'label' => 'Informasi',
        'icon'  => 'bi-bell',
        'badge' => 'bg-light text-dark border',
    ];
}

/**
 * Buat satu notifikasi tersimpan di database dengan proteksi duplikasi event_key.
 */
function create_notification(PDO $pdo, array $data) {
    $id_user   = !empty($data['id_user']) ? (int)$data['id_user'] : null;
    $id_siswa  = !empty($data['id_siswa']) ? (int)$data['id_siswa'] : null;
    $role      = !empty($data['role_target']) ? (string)$data['role_target'] : null;
    $kategori  = trim((string)($data['kategori'] ?? 'umum')) ?: 'umum';
    $judul     = mb_substr(trim((string)($data['judul'] ?? 'Notifikasi')), 0, 150);
    $pesan     = trim((string)($data['pesan'] ?? ''));
    $ref_tipe  = !empty($data['referensi_tipe']) ? mb_substr((string)$data['referensi_tipe'], 0, 50) : null;
    $ref_id    = !empty($data['referensi_id']) ? (int)$data['referensi_id'] : null;
    $event_key = !empty($data['event_key']) ? mb_substr(trim((string)$data['event_key']), 0, 120) : null;
    $link      = !empty($data['link_tujuan']) ? mb_substr(trim((string)$data['link_tujuan']), 0, 255) : null;

    if ($judul === '' || $pesan === '' || ($id_user === null && $id_siswa === null)) {
        return false;
    }

    try {
        if ($event_key !== null && $id_user === null && $id_siswa !== null) {
            $cek = $pdo->prepare("SELECT id_notifikasi FROM notifikasi WHERE id_siswa = :sid AND event_key = :ek LIMIT 1");
            $cek->execute([':sid' => $id_siswa, ':ek' => $event_key]);
            if ($cek->fetchColumn()) {
                return false;
            }
        }

        $sql = ($event_key !== null && $id_user !== null)
            ? "INSERT IGNORE INTO notifikasi (id_user, id_siswa, role_target, kategori, judul, pesan, referensi_tipe, referensi_id, event_key, link_tujuan, status_baca)
               VALUES (:id_user, :id_siswa, :role_target, :kategori, :judul, :pesan, :ref_tipe, :ref_id, :event_key, :link_tujuan, 'Belum Dibaca')"
            : "INSERT INTO notifikasi (id_user, id_siswa, role_target, kategori, judul, pesan, referensi_tipe, referensi_id, event_key, link_tujuan, status_baca)
               VALUES (:id_user, :id_siswa, :role_target, :kategori, :judul, :pesan, :ref_tipe, :ref_id, :event_key, :link_tujuan, 'Belum Dibaca')";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_user'     => $id_user,
            ':id_siswa'    => $id_siswa,
            ':role_target' => $role,
            ':kategori'    => $kategori,
            ':judul'       => $judul,
            ':pesan'       => $pesan,
            ':ref_tipe'    => $ref_tipe,
            ':ref_id'      => $ref_id,
            ':event_key'   => $event_key,
            ':link_tujuan' => $link,
        ]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        error_log('create_notification error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Kirim notifikasi ke seluruh pengguna aktif pada role tertentu (mis. admin, superadmin).
 */
function notify_role_users(
    PDO $pdo,
    array $roles,
    $kategori,
    $judul,
    $pesan,
    $referensi_tipe = null,
    $referensi_id = null,
    $event_key_prefix = null,
    $link_tujuan = null
) {
    if (empty($roles)) {
        return 0;
    }
    try {
        $placeholders = [];
        $params = [];
        foreach (array_values($roles) as $idx => $r) {
            $ph = ':r' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $r;
        }
        $stmt = $pdo->prepare("
            SELECT id, role
            FROM users
            WHERE status = 'Aktif'
              AND role IN (" . implode(',', $placeholders) . ")
        ");
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count = 0;
        foreach ($users as $u) {
            $ek = $event_key_prefix ? ($event_key_prefix . '_u' . (int)$u['id']) : null;
            if (create_notification($pdo, [
                'id_user'        => (int)$u['id'],
                'role_target'    => $u['role'],
                'kategori'       => $kategori,
                'judul'          => $judul,
                'pesan'          => $pesan,
                'referensi_tipe' => $referensi_tipe,
                'referensi_id'   => $referensi_id,
                'event_key'      => $ek,
                'link_tujuan'    => $link_tujuan,
            ])) {
                $count++;
            }
        }
        return $count;
    } catch (Throwable $e) {
        error_log('notify_role_users error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Kirim notifikasi ke siswa pada tabel notifikasi (terhubung otomatis dengan akun users.id).
 */
function notify_siswa(
    PDO $pdo,
    $id_siswa,
    $judul,
    $pesan,
    $kategori = 'umum',
    $referensi_tipe = null,
    $referensi_id = null,
    $event_key = null,
    $link_tujuan = null
) {
    $id_siswa = (int)$id_siswa;
    if ($id_siswa <= 0) {
        return false;
    }
    try {
        $stmtU = $pdo->prepare("SELECT id FROM users WHERE id_siswa = :sid LIMIT 1");
        $stmtU->execute([':sid' => $id_siswa]);
        $uid = $stmtU->fetchColumn();

        return create_notification($pdo, [
            'id_user'        => $uid ? (int)$uid : null,
            'id_siswa'       => $id_siswa,
            'role_target'    => 'siswa_orang_tua',
            'kategori'       => $kategori,
            'judul'          => $judul,
            'pesan'          => $pesan,
            'referensi_tipe' => $referensi_tipe,
            'referensi_id'   => $referensi_id,
            'event_key'      => $event_key,
            'link_tujuan'    => $link_tujuan,
        ]);
    } catch (Throwable $e) {
        error_log('notify_siswa error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Sinkronisasi notifikasi berbasis kejadian nyata di database (idempoten via event_key).
 * Tidak pernah membuat notifikasi berulang kali untuk kejadian yang sama.
 */
function sync_user_notifications(PDO $pdo, $user_id, $role = null, $id_siswa = null) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return;
    }
    $normRole = rbac_normalize_role($role ?? ($_SESSION['role'] ?? ''));
    $id_siswa = (int)($id_siswa ?? ($_SESSION['id_siswa'] ?? 0));

    try {
        if ($normRole === 'admin' || $normRole === 'superadmin') {
            // 1. Pembayaran menunggu verifikasi
            $qPendingPay = $pdo->query("
                SELECT pb.id_pembayaran, pb.jumlah_bayar, pb.metode_pembayaran, pb.jenis_pembayaran,
                       s.nama_lengkap, t.kode_tagihan
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                LEFT JOIN siswa s ON s.id_siswa = COALESCE(pb.id_siswa, pd.id_siswa)
                LEFT JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                WHERE pb.status_pembayaran = 'Menunggu'
                ORDER BY pb.id_pembayaran DESC
                LIMIT 10
            ");
            foreach ($qPendingPay->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $pid = (int)$r['id_pembayaran'];
                $nama = $r['nama_lengkap'] ?? 'Siswa';
                $kodeTag = !empty($r['kode_tagihan']) ? " ({$r['kode_tagihan']})" : '';
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'role_target'    => $normRole,
                    'kategori'       => 'verifikasi_pembayaran',
                    'judul'          => 'Pembayaran Perlu Diverifikasi',
                    'pesan'          => "{$nama} melakukan pembayaran {$r['jenis_pembayaran']}{$kodeTag} sebesar " . format_rupiah($r['jumlah_bayar']) . " via {$r['metode_pembayaran']} dan menunggu verifikasi.",
                    'referensi_tipe' => 'pembayaran',
                    'referensi_id'   => $pid,
                    'event_key'      => "sync_pay_verify_{$pid}_u{$user_id}",
                    'link_tujuan'    => 'modules/pembayaran/index.php?tab=kelola',
                ]);
            }

            // 2. Pendaftaran siswa baru / menunggu verifikasi
            $qPendingReg = $pdo->query("
                SELECT pd.id_pendaftaran, pd.nomor_registrasi, s.nama_lengkap, pk.nama_paket
                FROM pendaftaran pd
                INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
                LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
                WHERE pd.status_pendaftaran = 'Menunggu'
                ORDER BY pd.id_pendaftaran DESC
                LIMIT 10
            ");
            foreach ($qPendingReg->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rid = (int)$r['id_pendaftaran'];
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'role_target'    => $normRole,
                    'kategori'       => 'pendaftaran',
                    'judul'          => 'Pendaftaran Siswa Baru',
                    'pesan'          => "Pendaftaran {$r['nomor_registrasi']} atas nama {$r['nama_lengkap']} untuk paket " . ($r['nama_paket'] ?? '-') . " berstatus Menunggu verifikasi.",
                    'referensi_tipe' => 'pendaftaran',
                    'referensi_id'   => $rid,
                    'event_key'      => "sync_reg_pending_{$rid}_u{$user_id}",
                    'link_tujuan'    => 'modules/pendaftaran/index.php',
                ]);
            }

            // 3. Pembayaran siswa terbaru yang berhasil (7 hari terakhir)
            $qRecentPay = $pdo->query("
                SELECT pb.id_pembayaran, pb.jumlah_bayar, pb.metode_pembayaran, s.nama_lengkap, t.kode_tagihan
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                LEFT JOIN siswa s ON s.id_siswa = COALESCE(pb.id_siswa, pd.id_siswa)
                LEFT JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                WHERE pb.status_pembayaran = 'Berhasil'
                  AND pb.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ORDER BY pb.id_pembayaran DESC
                LIMIT 5
            ");
            foreach ($qRecentPay->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $pid = (int)$r['id_pembayaran'];
                $nama = $r['nama_lengkap'] ?? 'Siswa';
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'role_target'    => $normRole,
                    'kategori'       => 'pembayaran',
                    'judul'          => 'Pembayaran Siswa Tercatat',
                    'pesan'          => "Pembayaran dari {$nama} sebesar " . format_rupiah($r['jumlah_bayar']) . " ({$r['metode_pembayaran']}) berstatus Berhasil.",
                    'referensi_tipe' => 'pembayaran',
                    'referensi_id'   => $pid,
                    'event_key'      => "sync_pay_ok_{$pid}_u{$user_id}",
                    'link_tujuan'    => 'modules/pembayaran/index.php?tab=riwayat',
                ]);
            }

            // 4. Notifikasi terkait jadwal dan kelas
            $conflicts = audit_jadwal_conflicts($pdo);
            if (!empty($conflicts)) {
                $first = $conflicts[0];
                $sig = substr(md5($first['detail']), 0, 10);
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'role_target'    => $normRole,
                    'kategori'       => 'jadwal',
                    'judul'          => 'Peringatan Jadwal & Kelas (' . count($conflicts) . ' Konflik)',
                    'pesan'          => $first['detail'] . (count($conflicts) > 1 ? ' Serta ' . (count($conflicts) - 1) . ' konflik jadwal lainnya.' : ''),
                    'referensi_tipe' => 'jadwal',
                    'event_key'      => "sync_jadwal_conflict_{$sig}_u{$user_id}",
                    'link_tujuan'    => 'modules/jadwal/informasi.php',
                ]);
            } else {
                $qJadwal = $pdo->query("
                    SELECT j.id_jadwal, j.hari, j.jam_mulai, j.jam_selesai, k.nama_kelas, t.nama_tutor
                    FROM jadwal j
                    INNER JOIN kelas k ON k.id_kelas = j.id_kelas
                    INNER JOIN tutor t ON t.id_tutor = j.id_tutor
                    WHERE j.status_jadwal = 'Aktif'
                    ORDER BY j.id_jadwal DESC
                    LIMIT 3
                ");
                foreach ($qJadwal->fetchAll(PDO::FETCH_ASSOC) as $j) {
                    $jid = (int)$j['id_jadwal'];
                    create_notification($pdo, [
                        'id_user'        => $user_id,
                        'role_target'    => $normRole,
                        'kategori'       => 'jadwal',
                        'judul'          => 'Jadwal Kelas Aktif: ' . $j['nama_kelas'],
                        'pesan'          => "Kelas {$j['nama_kelas']} dijadwalkan setiap {$j['hari']} pukul " . substr((string)$j['jam_mulai'], 0, 5) . "-" . substr((string)$j['jam_selesai'], 0, 5) . " WITA bersama {$j['nama_tutor']}.",
                        'referensi_tipe' => 'jadwal',
                        'referensi_id'   => $jid,
                        'event_key'      => "sync_jadwal_info_{$jid}_u{$user_id}",
                        'link_tujuan'    => 'modules/jadwal/informasi.php',
                    ]);
                }
            }
        } elseif ($normRole === 'siswa_orang_tua' && $id_siswa > 0) {
            // 1. Tagihan belum dibayar / pengingat pembayaran
            $stmtTag = $pdo->prepare("
                SELECT t.id_tagihan, t.kode_tagihan, t.jenis_tagihan, t.periode_tagihan, t.nominal, t.jatuh_tempo, pk.nama_paket
                FROM tagihan t
                LEFT JOIN paket_belajar pk ON pk.id_paket = t.id_paket
                WHERE t.id_siswa = :sid
                  AND t.status_tagihan = 'Belum Dibayar'
                ORDER BY t.jatuh_tempo ASC
                LIMIT 10
            ");
            $stmtTag->execute([':sid' => $id_siswa]);
            $today = date('Y-m-d');
            foreach ($stmtTag->fetchAll(PDO::FETCH_ASSOC) as $tg) {
                $tid = (int)$tg['id_tagihan'];
                $isOverdue = !empty($tg['jatuh_tempo']) && $tg['jatuh_tempo'] < $today;
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'id_siswa'       => $id_siswa,
                    'role_target'    => 'siswa_orang_tua',
                    'kategori'       => $isOverdue ? 'pengingat_pembayaran' : 'pembayaran',
                    'judul'          => $isOverdue ? 'Pengingat Pembayaran Jatuh Tempo' : 'Informasi Tagihan Pembayaran',
                    'pesan'          => "Tagihan {$tg['kode_tagihan']} ({$tg['jenis_tagihan']} - {$tg['periode_tagihan']}) untuk paket " . ($tg['nama_paket'] ?? '-') . " sebesar " . format_rupiah($tg['nominal']) . " jatuh tempo " . format_tanggal($tg['jatuh_tempo']) . ".",
                    'referensi_tipe' => 'tagihan',
                    'referensi_id'   => $tid,
                    'event_key'      => ($isOverdue ? "sync_tag_overdue_" : "sync_tag_due_") . "{$tid}_u{$user_id}",
                    'link_tujuan'    => 'portal_siswa/dashboard_siswa.php?menu=tagihan',
                ]);
            }

            // 2. Status pembayaran siswa terbaru
            $stmtPay = $pdo->prepare("
                SELECT pb.id_pembayaran, pb.jenis_pembayaran, pb.jumlah_bayar, pb.status_pembayaran, t.kode_tagihan
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                LEFT JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                WHERE pb.id_siswa = :sid1 OR pd.id_siswa = :sid2
                ORDER BY pb.id_pembayaran DESC
                LIMIT 5
            ");
            $stmtPay->execute([':sid1' => $id_siswa, ':sid2' => $id_siswa]);
            foreach ($stmtPay->fetchAll(PDO::FETCH_ASSOC) as $pb) {
                $pid = (int)$pb['id_pembayaran'];
                $st = $pb['status_pembayaran'];
                $stSlug = strtolower($st);
                $kodeT = !empty($pb['kode_tagihan']) ? " ({$pb['kode_tagihan']})" : '';
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'id_siswa'       => $id_siswa,
                    'role_target'    => 'siswa_orang_tua',
                    'kategori'       => 'pembayaran',
                    'judul'          => "Status Pembayaran: {$st}",
                    'pesan'          => "Pembayaran {$pb['jenis_pembayaran']}{$kodeT} sebesar " . format_rupiah($pb['jumlah_bayar']) . " saat ini berstatus {$st}.",
                    'referensi_tipe' => 'pembayaran',
                    'referensi_id'   => $pid,
                    'event_key'      => "sync_siswa_pay_{$pid}_{$stSlug}_u{$user_id}",
                    'link_tujuan'    => 'portal_siswa/dashboard_siswa.php?menu=pembayaran',
                ]);
            }

            // 3. Informasi paket belajar yang diikuti
            $stmtPak = $pdo->prepare("
                SELECT pd.id_pendaftaran, pd.nomor_registrasi, pd.status_pendaftaran, pk.nama_paket, pk.jenjang, pk.durasi
                FROM pendaftaran pd
                INNER JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
                WHERE pd.id_siswa = :sid
                ORDER BY pd.id_pendaftaran DESC
                LIMIT 2
            ");
            $stmtPak->execute([':sid' => $id_siswa]);
            foreach ($stmtPak->fetchAll(PDO::FETCH_ASSOC) as $pk) {
                $pdid = (int)$pk['id_pendaftaran'];
                $stSlug = strtolower((string)$pk['status_pendaftaran']);
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'id_siswa'       => $id_siswa,
                    'role_target'    => 'siswa_orang_tua',
                    'kategori'       => 'paket',
                    'judul'          => 'Informasi Paket Belajar',
                    'pesan'          => "Anda terdaftar pada paket {$pk['nama_paket']} ({$pk['jenjang']}, durasi {$pk['durasi']}) dengan nomor registrasi {$pk['nomor_registrasi']} (Status: {$pk['status_pendaftaran']}).",
                    'referensi_tipe' => 'pendaftaran',
                    'referensi_id'   => $pdid,
                    'event_key'      => "sync_siswa_paket_{$pdid}_{$stSlug}_u{$user_id}",
                    'link_tujuan'    => 'portal_siswa/dashboard_siswa.php?menu=paket',
                ]);
            }

            // 4. Jadwal belajar aktif siswa (hanya kelas dari pendaftaran berstatus Diterima)
            $stmtJad = $pdo->prepare("
                SELECT j.id_jadwal, j.hari, j.jam_mulai, j.jam_selesai, k.nama_kelas, t.nama_tutor, r.nama_ruangan
                FROM anggota_kelas ak
                INNER JOIN kelas k ON k.id_kelas = ak.id_kelas AND k.status_kelas = 'Aktif'
                INNER JOIN jadwal j ON j.id_kelas = k.id_kelas AND j.status_jadwal = 'Aktif'
                LEFT JOIN tutor t ON t.id_tutor = j.id_tutor
                LEFT JOIN ruangan r ON r.id_ruangan = j.id_ruangan
                WHERE ak.id_siswa = :sid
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
                ORDER BY j.id_jadwal DESC
                LIMIT 5
            ");
            $stmtJad->execute([':sid' => $id_siswa]);
            foreach ($stmtJad->fetchAll(PDO::FETCH_ASSOC) as $jd) {
                $jid = (int)$jd['id_jadwal'];
                create_notification($pdo, [
                    'id_user'        => $user_id,
                    'id_siswa'       => $id_siswa,
                    'role_target'    => 'siswa_orang_tua',
                    'kategori'       => 'jadwal',
                    'judul'          => 'Jadwal Belajar: ' . $jd['nama_kelas'],
                    'pesan'          => "Kelas {$jd['nama_kelas']} berlangsung setiap {$jd['hari']} pukul " . substr((string)$jd['jam_mulai'], 0, 5) . "-" . substr((string)$jd['jam_selesai'], 0, 5) . " WITA bersama " . ($jd['nama_tutor'] ?? '-') . " di " . ($jd['nama_ruangan'] ?? '-') . ".",
                    'referensi_tipe' => 'jadwal',
                    'referensi_id'   => $jid,
                    'event_key'      => "sync_siswa_jadwal_{$jid}_u{$user_id}",
                    'link_tujuan'    => 'portal_siswa/dashboard_siswa.php?menu=jadwal',
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log('sync_user_notifications error: ' . $e->getMessage());
    }
}

/**
 * Bangun klausa WHERE kepemilikan notifikasi untuk pengguna aktif saja.
 */
function build_notification_owner_where($user_id, $role, $id_siswa, array &$params) {
    $user_id = (int)$user_id;
    $id_siswa = (int)($id_siswa ?? 0);
    $normRole = rbac_normalize_role($role);
    $params[':uid'] = $user_id;

    if ($normRole === 'siswa_orang_tua' && $id_siswa > 0) {
        $params[':sid'] = $id_siswa;
        return "(n.id_user = :uid OR (n.id_user IS NULL AND n.id_siswa = :sid))";
    }
    return "n.id_user = :uid";
}

function get_unread_notification_count(PDO $pdo, $user_id, $role = null, $id_siswa = null) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return 0;
    }
    $role = $role ?? ($_SESSION['role'] ?? '');
    $id_siswa = $id_siswa ?? ($_SESSION['id_siswa'] ?? 0);
    $params = [];
    $ownerWhere = build_notification_owner_where($user_id, $role, $id_siswa, $params);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifikasi n WHERE {$ownerWhere} AND n.status_baca = 'Belum Dibaca'");
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function get_user_notifications(PDO $pdo, $user_id, $role = null, $id_siswa = null, $limit = 10, $offset = 0, $filter = 'all') {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return [];
    }
    $role = $role ?? ($_SESSION['role'] ?? '');
    $id_siswa = $id_siswa ?? ($_SESSION['id_siswa'] ?? 0);
    $params = [];
    $ownerWhere = build_notification_owner_where($user_id, $role, $id_siswa, $params);

    $statusClause = '';
    if ($filter === 'unread') {
        $statusClause = " AND n.status_baca = 'Belum Dibaca'";
    } elseif ($filter === 'read') {
        $statusClause = " AND n.status_baca = 'Sudah Dibaca'";
    }

    $limit = max(1, (int)$limit);
    $offset = max(0, (int)$offset);

    $stmt = $pdo->prepare("
        SELECT n.*
        FROM notifikasi n
        WHERE {$ownerWhere} {$statusClause}
        ORDER BY
            CASE WHEN n.status_baca = 'Belum Dibaca' THEN 0 ELSE 1 END ASC,
            n.created_at DESC,
            n.id_notifikasi DESC
        LIMIT {$limit} OFFSET {$offset}
    ");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function count_user_notifications(PDO $pdo, $user_id, $role = null, $id_siswa = null, $filter = 'all') {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return 0;
    }
    $role = $role ?? ($_SESSION['role'] ?? '');
    $id_siswa = $id_siswa ?? ($_SESSION['id_siswa'] ?? 0);
    $params = [];
    $ownerWhere = build_notification_owner_where($user_id, $role, $id_siswa, $params);

    $statusClause = '';
    if ($filter === 'unread') {
        $statusClause = " AND n.status_baca = 'Belum Dibaca'";
    } elseif ($filter === 'read') {
        $statusClause = " AND n.status_baca = 'Sudah Dibaca'";
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifikasi n WHERE {$ownerWhere} {$statusClause}");
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function mark_notification_read(PDO $pdo, $id_notifikasi, $user_id, $role = null, $id_siswa = null) {
    $id_notifikasi = (int)$id_notifikasi;
    $user_id = (int)$user_id;
    if ($id_notifikasi <= 0 || $user_id <= 0) {
        return false;
    }
    $role = $role ?? ($_SESSION['role'] ?? '');
    $id_siswa = $id_siswa ?? ($_SESSION['id_siswa'] ?? 0);
    $params = [':nid' => $id_notifikasi];
    $ownerWhere = build_notification_owner_where($user_id, $role, $id_siswa, $params);

    $stmt = $pdo->prepare("
        UPDATE notifikasi n
        SET n.status_baca = 'Sudah Dibaca',
            n.read_at = COALESCE(n.read_at, NOW())
        WHERE n.id_notifikasi = :nid
          AND {$ownerWhere}
    ");
    $stmt->execute($params);
    return $stmt->rowCount() > 0;
}

function mark_all_notifications_read(PDO $pdo, $user_id, $role = null, $id_siswa = null) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return 0;
    }
    $role = $role ?? ($_SESSION['role'] ?? '');
    $id_siswa = $id_siswa ?? ($_SESSION['id_siswa'] ?? 0);
    $params = [];
    $ownerWhere = build_notification_owner_where($user_id, $role, $id_siswa, $params);

    $stmt = $pdo->prepare("
        UPDATE notifikasi n
        SET n.status_baca = 'Sudah Dibaca',
            n.read_at = COALESCE(n.read_at, NOW())
        WHERE {$ownerWhere}
          AND n.status_baca = 'Belum Dibaca'
    ");
    $stmt->execute($params);
    return $stmt->rowCount();
}

/**
 * Generator kode ID otomatis dengan prefix berbeda untuk setiap entitas:
 * S001 (siswa), T001 (tutor), R001 (ruangan), P001 (paket),
 * K001 (kelas), BYR001 (pembayaran), REG001 (pendaftaran),
 * U001 (users), JDW001 (jadwal).
 */
function generate_entity_code(PDO $pdo, $entity) {
    $map = [
        'siswa'       => ['table' => 'siswa',         'col' => 'kode_siswa',       'prefix' => 'S',   'pad' => 3],
        'tutor'       => ['table' => 'tutor',         'col' => 'kode_tutor',       'prefix' => 'T',   'pad' => 3],
        'ruangan'     => ['table' => 'ruangan',       'col' => 'kode_ruangan',     'prefix' => 'R',   'pad' => 3],
        'paket'       => ['table' => 'paket_belajar', 'col' => 'kode_paket',       'prefix' => 'P',   'pad' => 3],
        'kelas'       => ['table' => 'kelas',         'col' => 'kode_kelas',       'prefix' => 'K',   'pad' => 3],
        'pembayaran'  => ['table' => 'pembayaran',    'col' => 'kode_pembayaran',  'prefix' => 'BYR', 'pad' => 3],
        'pendaftaran' => ['table' => 'pendaftaran',   'col' => 'nomor_registrasi', 'prefix' => 'REG', 'pad' => 3],
        'users'       => ['table' => 'users',         'col' => 'kode_user',        'prefix' => 'U',   'pad' => 3],
        'jadwal'      => ['table' => 'jadwal',        'col' => 'kode_jadwal',      'prefix' => 'JDW', 'pad' => 3],
    ];

    if (!isset($map[$entity])) {
        throw new InvalidArgumentException('Entitas kode tidak dikenali: ' . $entity);
    }

    $cfg = $map[$entity];
    $tbl = $cfg['table'];
    $col = $cfg['col'];
    $prefix = $cfg['prefix'];
    $pad = $cfg['pad'];
    $regex = '^' . $prefix . '[0-9]+$';

    $stmt = $pdo->prepare("
        SELECT COALESCE(MAX(CAST(SUBSTRING(`{$col}`, :plen) AS UNSIGNED)), 0)
        FROM `{$tbl}`
        WHERE `{$col}` REGEXP :rx
    ");
    $stmt->execute([
        ':plen' => strlen($prefix) + 1,
        ':rx'   => $regex,
    ]);
    $next = ((int)$stmt->fetchColumn()) + 1;

    $cek = $pdo->prepare("SELECT 1 FROM `{$tbl}` WHERE `{$col}` = :code LIMIT 1");
    do {
        $code = $prefix . str_pad((string)$next, $pad, '0', STR_PAD_LEFT);
        $cek->execute([':code' => $code]);
        if (!$cek->fetchColumn()) {
            return $code;
        }
        $next++;
    } while (true);
}

/**
 * Upload bukti status siswa aktif (Khusus PNG, maks 2 MB) ke direktori aman.
 */
function upload_bukti_siswa_aktif($file, $max_size = 2097152) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Parameter berkas bukti siswa aktif tidak valid.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Gagal mengunggah bukti siswa aktif. Kode kesalahan: ' . $file['error']];
    }
    if ($file['size'] <= 0 || $file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran file bukti siswa aktif maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext !== 'png') {
        return ['success' => false, 'message' => 'Bukti status siswa aktif wajib berformat PNG (.png).'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime !== 'image/png') {
        return ['success' => false, 'message' => 'File tidak valid! Pastikan berkas benar-benar bertipe PNG (image/png).'];
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false || ($imgInfo[2] ?? 0) !== IMAGETYPE_PNG) {
        return ['success' => false, 'message' => 'File gambar PNG rusak atau tidak valid.'];
    }

    $target_dir = dirname(__DIR__) . '/uploads/bukti_siswa_aktif/';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $new_filename = 'aktif_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.png';
    $target_path = $target_dir . $new_filename;

    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        return ['success' => false, 'message' => 'Gagal menyimpan file bukti siswa aktif ke penyimpanan aman.'];
    }

    return [
        'success'  => true,
        'filename' => $new_filename,
        'path'     => 'uploads/bukti_siswa_aktif/' . $new_filename,
    ];
}

/**
 * Upload bukti pembayaran (PNG atau JPG/JPEG, maks 2 MB).
 */
function upload_bukti_pembayaran($file, $max_size = 2097152) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Parameter berkas bukti pembayaran tidak valid.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Gagal mengunggah bukti pembayaran. Kode kesalahan: ' . $file['error']];
    }
    if ($file['size'] <= 0 || $file['size'] > $max_size) {
        return ['success' => false, 'message' => 'Ukuran file bukti pembayaran maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
        return ['success' => false, 'message' => 'Format bukti pembayaran wajib PNG atau JPG/JPEG.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, ['image/png', 'image/jpeg'], true)) {
        return ['success' => false, 'message' => 'MIME type berkas tidak valid! Hanya menerima PNG atau JPG/JPEG.'];
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    $imgType = $imgInfo[2] ?? 0;
    if ($imgInfo === false || !in_array($imgType, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        return ['success' => false, 'message' => 'Berkas gambar bukti pembayaran tidak valid.'];
    }

    $safe_ext = ($mime === 'image/png') ? 'png' : 'jpg';
    $new_filename = 'bayar_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $safe_ext;

    $target_dir = dirname(__DIR__) . '/assets/images/uploads/';
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $target_dir . $new_filename)) {
        return ['success' => false, 'message' => 'Gagal menyimpan file bukti pembayaran.'];
    }

    return [
        'success'       => true,
        'filename'      => $new_filename,
        'relative_path' => 'assets/images/uploads/' . $new_filename,
    ];
}

/**
 * Daftar pilihan asal sekolah / kategori berdasarkan jenjang pendidikan.
 */
function get_school_options_by_jenjang() {
    return [
        'SD' => [
            'SD Negeri 1 Parepare',
            'SD Negeri 2 Parepare',
            'SD Negeri 3 Parepare',
            'SD Negeri 4 Parepare',
            'SD Negeri 5 Parepare',
            'SD Negeri / Swasta Lainnya',
            'SD Muhammadiyah 1 Parepare',
            'SDIT Al-Biruni Parepare',
            'MIN 1 Parepare (Madrasah Ibtidaiyah)',
            'Lainnya',
        ],
        'SMP' => [
            'SMP Negeri 1 Parepare',
            'SMP Negeri 2 Parepare',
            'SMP Negeri 3 Parepare',
            'SMP Negeri 4 Parepare',
            'SMP Negeri 5 Parepare',
            'SMP Frater Parepare',
            'MTsN Kota Parepare',
            'SMP Negeri / Swasta Lainnya',
            'Lainnya',
        ],
        'SMA' => [
            'SMA Negeri 1 Parepare',
            'SMA Negeri 2 Parepare',
            'SMA Negeri 3 Parepare',
            'SMA Negeri 4 Parepare',
            'SMA Negeri 5 Parepare',
            'SMK Negeri / Swasta Parepare',
            'MAN 1 Kota Parepare',
            'MAN 2 Kota Parepare',
            'SMA / MA / SMK Lainnya',
            'Lainnya',
        ],
        'TK' => [
            'TK Pertiwi Parepare',
            'TK Aisyiyah Bustanul Athfal',
            'TK Kemala Bhayangkari Parepare',
            'TK Kristen Kalam Kudus',
            'RA DDI Kota Parepare',
            'TK / RA / PAUD Lainnya',
            'Lainnya',
        ],
    ];
}

/**
 * Normalisasi pilihan jenjang & asal sekolah termasuk opsi "Lainnya".
 */
function resolve_asal_sekolah($jenjang_in, $kategori_in, $sekolah_in, $lainnya_in = '') {
    $jenjang_in = strtoupper(trim((string)$jenjang_in));
    if (!in_array($jenjang_in, ['TK', 'SD', 'SMP', 'SMA'], true)) {
        $jenjang_in = '';
    }
    $kategori_in = trim((string)$kategori_in);
    $sekolah_in = trim((string)$sekolah_in);
    $lainnya_in = trim((string)$lainnya_in);

    if ($kategori_in === 'Lainnya') {
        $final_sekolah = $lainnya_in !== '' ? $lainnya_in : $sekolah_in;
        $final_kat = 'Lainnya';
    } else {
        $final_kat = $kategori_in !== '' ? $kategori_in : ($jenjang_in !== '' ? $jenjang_in : 'Lainnya');
        $final_sekolah = $sekolah_in !== '' ? $sekolah_in : $kategori_in;
    }

    return [
        'jenjang'          => $jenjang_in,
        'kategori_sekolah' => $final_kat,
        'sekolah_asal'     => $final_sekolah,
    ];
}

/**
 * Konversi tanggal YYYY-MM-DD ke nama hari Indonesia.
 */
function indonesian_day_from_date($date) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return null;
    }
    $map = [
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
        'Sunday'    => 'Minggu',
    ];
    return $map[$dt->format('l')] ?? null;
}

/**
 * Shared query builder untuk Informasi Jadwal (Admin & Portal Siswa menggunakan sumber DB yang sama).
 */
function build_jadwal_where(array $filters, array &$params) {
    $where = " WHERE 1=1 ";
    $params = [];

    if (!empty($filters['id_siswa'])) {
        $where .= " AND EXISTS (
            SELECT 1 FROM anggota_kelas ak_own
            WHERE ak_own.id_kelas = j.id_kelas
              AND ak_own.id_siswa = :filter_own_siswa
              AND (
                  k.id_paket IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd_own
                      WHERE pd_own.id_siswa = ak_own.id_siswa
                        AND pd_own.id_paket = k.id_paket
                        AND pd_own.status_pendaftaran = 'Diterima'
                  )
              )
        )";
        $params[':filter_own_siswa'] = (int)$filters['id_siswa'];
    }

    if (!empty($filters['nama_siswa'])) {
        $where .= " AND EXISTS (
            SELECT 1 FROM anggota_kelas ak_nm
            INNER JOIN siswa s_nm ON s_nm.id_siswa = ak_nm.id_siswa
            WHERE ak_nm.id_kelas = j.id_kelas
              AND (s_nm.nama_lengkap LIKE :filter_nama_siswa OR s_nm.kode_siswa LIKE :filter_kode_siswa)
              AND (
                  k.id_paket IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd_nm
                      WHERE pd_nm.id_siswa = ak_nm.id_siswa
                        AND pd_nm.id_paket = k.id_paket
                        AND pd_nm.status_pendaftaran = 'Diterima'
                  )
              )
        )";
        $kw = '%' . trim((string)$filters['nama_siswa']) . '%';
        $params[':filter_nama_siswa'] = $kw;
        $params[':filter_kode_siswa'] = $kw;
    }

    if (!empty($filters['id_tutor']) && ctype_digit((string)$filters['id_tutor'])) {
        $where .= " AND j.id_tutor = :filter_id_tutor";
        $params[':filter_id_tutor'] = (int)$filters['id_tutor'];
    } elseif (!empty($filters['nama_tutor'])) {
        $where .= " AND t.nama_tutor LIKE :filter_nama_tutor";
        $params[':filter_nama_tutor'] = '%' . trim((string)$filters['nama_tutor']) . '%';
    }

    if (!empty($filters['id_paket']) && ctype_digit((string)$filters['id_paket'])) {
        $where .= " AND k.id_paket = :filter_id_paket";
        $params[':filter_id_paket'] = (int)$filters['id_paket'];
    }

    $hari_valid = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    if (!empty($filters['hari']) && in_array($filters['hari'], $hari_valid, true)) {
        $where .= " AND j.hari = :filter_hari";
        $params[':filter_hari'] = $filters['hari'];
    }

    if (!empty($filters['tanggal'])) {
        $hari_tgl = indonesian_day_from_date($filters['tanggal']);
        if ($hari_tgl !== null) {
            $where .= " AND (j.tanggal = :filter_tanggal OR (j.tanggal IS NULL AND j.hari = :filter_hari_tgl))";
            $params[':filter_tanggal'] = $filters['tanggal'];
            $params[':filter_hari_tgl'] = $hari_tgl;
        }
    }

    if (!empty($filters['periode']) && preg_match('/^\d{4}-\d{2}$/', (string)$filters['periode'])) {
        $pStart = $filters['periode'] . '-01';
        $pEnd = date('Y-m-t', strtotime($pStart));
        $where .= " AND ((j.tanggal BETWEEN :filter_periode_start AND :filter_periode_end) OR j.periode = :filter_periode_code)";
        $params[':filter_periode_start'] = $pStart;
        $params[':filter_periode_end'] = $pEnd;
        $params[':filter_periode_code'] = $filters['periode'];
    }

    if (!empty($filters['id_ruangan']) && ctype_digit((string)$filters['id_ruangan'])) {
        $where .= " AND j.id_ruangan = :filter_id_ruangan";
        $params[':filter_id_ruangan'] = (int)$filters['id_ruangan'];
    }

    $status_valid = ['Aktif', 'Dibatalkan', 'Selesai'];
    if (!empty($filters['status_jadwal']) && in_array($filters['status_jadwal'], $status_valid, true)) {
        $where .= " AND j.status_jadwal = :filter_status_jadwal";
        $params[':filter_status_jadwal'] = $filters['status_jadwal'];
    }

    return $where;
}

function count_jadwal_list(PDO $pdo, array $filters = []) {
    $params = [];
    $where = build_jadwal_where($filters, $params);
    $sql = "
        SELECT COUNT(*)
        FROM jadwal j
        INNER JOIN kelas k ON j.id_kelas = k.id_kelas
        LEFT JOIN paket_belajar pb ON k.id_paket = pb.id_paket
        INNER JOIN tutor t ON j.id_tutor = t.id_tutor
        INNER JOIN ruangan r ON j.id_ruangan = r.id_ruangan
        {$where}
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function get_jadwal_list(PDO $pdo, array $filters = [], $limit = null, $offset = 0) {
    $params = [];
    $where = build_jadwal_where($filters, $params);
    $sql = "
        SELECT
            j.id_jadwal,
            j.kode_jadwal,
            j.id_kelas,
            j.id_tutor,
            j.id_ruangan,
            j.hari,
            j.tanggal,
            j.periode,
            j.jam_mulai,
            j.jam_selesai,
            j.status_jadwal,
            j.keterangan,
            j.metode_pembuatan,
            k.kode_kelas,
            k.nama_kelas,
            k.id_paket,
            k.max_siswa,
            k.status_kelas,
            pb.kode_paket,
            pb.nama_paket,
            pb.jenjang AS jenjang_paket,
            t.kode_tutor,
            t.nama_tutor,
            r.kode_ruangan,
            r.lokasi,
            r.nama_ruangan,
            r.kapasitas,
            (
                SELECT COUNT(*)
                FROM anggota_kelas ak
                WHERE ak.id_kelas = k.id_kelas
            ) AS total_siswa,
            (
                SELECT GROUP_CONCAT(s2.nama_lengkap ORDER BY s2.nama_lengkap ASC SEPARATOR ', ')
                FROM anggota_kelas ak2
                INNER JOIN siswa s2 ON s2.id_siswa = ak2.id_siswa
                WHERE ak2.id_kelas = k.id_kelas
            ) AS daftar_siswa_kelas
        FROM jadwal j
        INNER JOIN kelas k ON j.id_kelas = k.id_kelas
        LEFT JOIN paket_belajar pb ON k.id_paket = pb.id_paket
        INNER JOIN tutor t ON j.id_tutor = t.id_tutor
        INNER JOIN ruangan r ON j.id_ruangan = r.id_ruangan
        {$where}
        ORDER BY
            FIELD(j.status_jadwal, 'Aktif', 'Selesai', 'Dibatalkan'),
            (j.tanggal IS NULL) ASC,
            j.tanggal ASC,
            FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'),
            j.jam_mulai ASC,
            j.id_jadwal DESC
    ";

    if ($limit !== null && (int)$limit > 0) {
        $sql .= " LIMIT " . (int)$limit . " OFFSET " . max(0, (int)$offset);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Ringkasan keuangan aktual dari database:
 * Sisa Tagihan = Total Tagihan - Total Pembayaran Terverifikasi (status_pembayaran = 'Berhasil').
 */
function get_financial_summary(PDO $pdo, $id_siswa = null) {
    if ($id_siswa !== null && (int)$id_siswa > 0) {
        $sid = (int)$id_siswa;

        $stmtTag = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN status_tagihan <> 'Dibatalkan' THEN nominal ELSE 0 END), 0) AS total_tagihan,
                SUM(CASE WHEN status_tagihan IN ('Belum Dibayar', 'Menunggu Verifikasi') THEN 1 ELSE 0 END) AS tagihan_belum_lunas_count
            FROM tagihan
            WHERE id_siswa = :sid
        ");
        $stmtTag->execute([':sid' => $sid]);
        $tagRow = $stmtTag->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmtPay = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN pb.status_pembayaran = 'Berhasil' THEN pb.jumlah_bayar ELSE 0 END), 0) AS total_verified,
                COALESCE(SUM(CASE WHEN pb.status_pembayaran = 'Menunggu' THEN pb.jumlah_bayar ELSE 0 END), 0) AS total_menunggu,
                SUM(CASE WHEN pb.status_pembayaran = 'Menunggu' THEN 1 ELSE 0 END) AS cnt_menunggu,
                SUM(CASE WHEN pb.status_pembayaran = 'Berhasil' THEN 1 ELSE 0 END) AS cnt_berhasil
            FROM pembayaran pb
            INNER JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
            WHERE pd.id_siswa = :sid OR pb.id_siswa = :sid2
        ");
        $stmtPay->execute([':sid' => $sid, ':sid2' => $sid]);
        $payRow = $stmtPay->fetch(PDO::FETCH_ASSOC) ?: [];
    } else {
        $tagRow = $pdo->query("
            SELECT
                COALESCE(SUM(CASE WHEN status_tagihan <> 'Dibatalkan' THEN nominal ELSE 0 END), 0) AS total_tagihan,
                SUM(CASE WHEN status_tagihan IN ('Belum Dibayar', 'Menunggu Verifikasi') THEN 1 ELSE 0 END) AS tagihan_belum_lunas_count
            FROM tagihan
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $payRow = $pdo->query("
            SELECT
                COALESCE(SUM(CASE WHEN status_pembayaran = 'Berhasil' THEN jumlah_bayar ELSE 0 END), 0) AS total_verified,
                COALESCE(SUM(CASE WHEN status_pembayaran = 'Menunggu' THEN jumlah_bayar ELSE 0 END), 0) AS total_menunggu,
                SUM(CASE WHEN status_pembayaran = 'Menunggu' THEN 1 ELSE 0 END) AS cnt_menunggu,
                SUM(CASE WHEN status_pembayaran = 'Berhasil' THEN 1 ELSE 0 END) AS cnt_berhasil
            FROM pembayaran
        ")->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $total_tagihan = (float)($tagRow['total_tagihan'] ?? 0);
    $total_verified = (float)($payRow['total_verified'] ?? 0);
    $sisa_tagihan = max(0.0, $total_tagihan - $total_verified);

    return [
        'total_tagihan'                   => $total_tagihan,
        'total_pembayaran_terverifikasi'  => $total_verified,
        'sisa_tagihan'                    => $sisa_tagihan,
        'total_menunggu'                  => (float)($payRow['total_menunggu'] ?? 0),
        'cnt_menunggu'                    => (int)($payRow['cnt_menunggu'] ?? 0),
        'cnt_berhasil'                    => (int)($payRow['cnt_berhasil'] ?? 0),
        'tagihan_belum_lunas_count'       => (int)($tagRow['tagihan_belum_lunas_count'] ?? 0),
    ];
}

/**
 * Hitung metadata pagination.
 */
function paginate_params($total_rows, $per_page = 10, $current_page_num = 1) {
    $total_rows = max(0, (int)$total_rows);
    $per_page = max(1, (int)$per_page);
    $total_pages = max(1, (int)ceil($total_rows / $per_page));
    $current = max(1, min($total_pages, (int)$current_page_num));
    $offset = ($current - 1) * $per_page;
    $start_item = $total_rows > 0 ? ($offset + 1) : 0;
    $end_item = min($total_rows, $offset + $per_page);

    return [
        'total_rows'  => $total_rows,
        'per_page'    => $per_page,
        'total_pages' => $total_pages,
        'current'     => $current,
        'offset'      => $offset,
        'start_item'  => $start_item,
        'end_item'    => $end_item,
    ];
}

/**
 * Render pagination Bootstrap 5.3 dengan mempertahankan parameter filter GET.
 */
function render_pagination($total_rows, $per_page, $current_page_num, array $query_params = [], $page_param = 'page') {
    $meta = paginate_params($total_rows, $per_page, $current_page_num);
    $total_pages = $meta['total_pages'];
    $current = $meta['current'];

    unset($query_params[$page_param]);

    $buildUrl = function ($p) use ($query_params, $page_param) {
        $params = $query_params;
        $params[$page_param] = $p;
        return '?' . http_build_query($params);
    };

    ob_start();
    ?>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 px-3 py-3 border-top bg-white">
        <div class="text-muted small">
            Menampilkan <strong><?= number_format($meta['start_item'], 0, ',', '.') ?></strong>–<strong><?= number_format($meta['end_item'], 0, ',', '.') ?></strong>
            dari <strong><?= number_format($meta['total_rows'], 0, ',', '.') ?></strong> data
            (Halaman <?= $current ?> dari <?= $total_pages ?>)
        </div>

        <?php if ($total_pages > 1): ?>
            <nav aria-label="Navigasi Halaman">
                <ul class="pagination pagination-sm mb-0 flex-wrap">
                    <li class="page-item <?= $current <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $current <= 1 ? '#' : htmlspecialchars($buildUrl($current - 1), ENT_QUOTES, 'UTF-8') ?>">
                            &laquo; Sebelumnya
                        </a>
                    </li>

                    <?php
                    $window = 2;
                    $startPage = max(1, $current - $window);
                    $endPage = min($total_pages, $current + $window);

                    if ($startPage > 1) {
                        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($buildUrl(1), ENT_QUOTES, 'UTF-8') . '">1</a></li>';
                        if ($startPage > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }

                    for ($i = $startPage; $i <= $endPage; $i++) {
                        $active = ($i === $current) ? 'active' : '';
                        $style = ($i === $current) ? ' style="background:#287E72;border-color:#287E72;color:#fff;"' : '';
                        echo '<li class="page-item ' . $active . '"><a class="page-link"' . $style . ' href="' . htmlspecialchars($buildUrl($i), ENT_QUOTES, 'UTF-8') . '">' . $i . '</a></li>';
                    }

                    if ($endPage < $total_pages) {
                        if ($endPage < $total_pages - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($buildUrl($total_pages), ENT_QUOTES, 'UTF-8') . '">' . $total_pages . '</a></li>';
                    }
                    ?>

                    <li class="page-item <?= $current >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $current >= $total_pages ? '#' : htmlspecialchars($buildUrl($current + 1), ENT_QUOTES, 'UTF-8') ?>">
                            Berikutnya &raquo;
                        </a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}



