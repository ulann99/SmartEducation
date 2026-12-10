<?php
/**
 * Tambah Data Siswa
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/paket_data_helper.php';

require_permission('siswa', 'manage');

// ========================================
// FUNGSI REDIRECT DAN NOTIFIKASI
// ========================================

function create_siswa_redirect($type, $message)
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;

    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

// ========================================
// VALIDASI METHOD POST
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

// ========================================
// VALIDASI CSRF TOKEN
// ========================================

$csrf_token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_siswa']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_siswa'], $csrf_token)
) {
    create_siswa_redirect(
        'danger',
        'Permintaan tidak valid. Silakan coba kembali.'
    );
}

// ========================================
// AMBIL DATA SISWA
// ========================================

$nama_lengkap  = trim($_POST['nama_lengkap'] ?? '');
$alamat_rumah  = trim($_POST['alamat_rumah'] ?? '');
$jenjang_in    = trim($_POST['jenjang'] ?? '');
$kat_sek_in    = trim($_POST['kategori_sekolah'] ?? '');
$sekolah_raw   = trim($_POST['sekolah_asal'] ?? '');
$asal_lainnya  = trim($_POST['asal_sekolah_lainnya'] ?? '');
$sekResolved   = resolve_asal_sekolah($jenjang_in, $kat_sek_in, $sekolah_raw, $asal_lainnya);
$jenjang_siswa = $sekResolved['jenjang'];
$kategori_sek  = $sekResolved['kategori_sekolah'];
$sekolah_asal  = $sekResolved['sekolah_asal'];
$kelas         = trim($_POST['kelas'] ?? '');
$agama         = trim($_POST['agama'] ?? '');
$tempat_lahir  = trim($_POST['tempat_lahir'] ?? '');
$tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
$no_hp         = trim($_POST['no_hp'] ?? '');
$no_rumah      = trim($_POST['no_rumah'] ?? '');

// Jam sekolah reguler & jeda perjalanan
$defaultMasukMap  = ['TK' => '08:00:00', 'SD' => '07:00:00', 'SMP' => '07:00:00', 'SMA' => '07:00:00'];
$defaultPulangMap = ['TK' => '10:30:00', 'SD' => '12:30:00', 'SMP' => '13:30:00', 'SMA' => '15:00:00'];
$normTimeSiswa = function (string $val, string $fallback): string {
    $val = trim($val);
    return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val) ? (substr($val, 0, 5) . ':00') : $fallback;
};
$jenjangKey = strtoupper($jenjang_siswa);
$jam_sekolah_mulai  = $normTimeSiswa((string)($_POST['jam_sekolah_mulai'] ?? ''), $defaultMasukMap[$jenjangKey] ?? '07:00:00');
$jam_pulang_sekolah = $normTimeSiswa((string)($_POST['jam_pulang_sekolah'] ?? ''), $defaultPulangMap[$jenjangKey] ?? '12:30:00');
$jam_pulang_jumat   = $normTimeSiswa((string)($_POST['jam_pulang_jumat'] ?? ''), $jenjangKey === 'TK' ? '10:30:00' : '11:30:00');
$sekolah_sabtu      = (isset($_POST['sekolah_sabtu']) && (string)$_POST['sekolah_sabtu'] === '1') ? 1 : 0;
$jam_pulang_sabtu   = $sekolah_sabtu ? $normTimeSiswa((string)($_POST['jam_pulang_sabtu'] ?? ''), '11:30:00') : null;
$jeda_perjalanan_menit = max(0, min(180, (int)($_POST['jeda_perjalanan_menit'] ?? 30)));
if ($jam_sekolah_mulai >= $jam_pulang_sekolah) {
    create_siswa_redirect('danger', 'Jam pulang sekolah reguler harus lebih besar dari jam masuk sekolah.');
}

// ========================================
// AMBIL DATA ORANG TUA
// ========================================

$nama_ayah = trim($_POST['nama_ayah'] ?? '');
$nama_ibu = trim($_POST['nama_ibu'] ?? '');

$alamat_orang_tua = trim(
    $_POST['alamat_orang_tua'] ?? ''
);

$no_hp_ayah = trim($_POST['no_hp_ayah'] ?? '');
$no_hp_ibu = trim($_POST['no_hp_ibu'] ?? '');

// ========================================
// AMBIL DATA PENDAFTARAN
// ========================================

$tanggal_pendaftaran = trim(
    $_POST['tanggal_pendaftaran'] ?? ''
);

$id_paket = (int)($_POST['id_paket'] ?? 0);
$id_jadwal_pilih = filter_var($_POST['id_jadwal'] ?? null, FILTER_VALIDATE_INT);

$jenis_program = trim(
    $_POST['jenis_program'] ?? ''
);

$pilihan_hari = trim(
    $_POST['pilihan_hari'] ?? ''
);

$pilihan_jam = trim(
    $_POST['pilihan_jam'] ?? ''
);

// ========================================
// VALIDASI DATA WAJIB
// ========================================

$required_fields = [
    $nama_lengkap,
    $alamat_rumah,
    $sekolah_asal,
    $kelas,
    $agama,
    $tempat_lahir,
    $tanggal_lahir,
    $no_hp,
    $nama_ayah,
    $nama_ibu,
    $alamat_orang_tua,
    $no_hp_ayah,
    $no_hp_ibu,
    $tanggal_pendaftaran,
    $pilihan_hari,
    $pilihan_jam
];

foreach ($required_fields as $field) {
    if ($field === '') {
        create_siswa_redirect(
            'danger',
            'Semua kolom wajib harus diisi.'
        );
    }
}

// ========================================
// VALIDASI PAKET BELAJAR
// ========================================

if ($id_paket <= 0) {
    create_siswa_redirect(
        'danger',
        'Silakan pilih paket belajar.'
    );
}

// ========================================
// VALIDASI JENIS PROGRAM
// ========================================

if (!in_array(
    $jenis_program,
    ['Reguler', 'Privat'],
    true
)) {
    create_siswa_redirect(
        'danger',
        'Jenis program yang dipilih tidak valid.'
    );
}

// ========================================
// VALIDASI TANGGAL
// ========================================

function create_siswa_valid_date($date)
{
    $d = DateTime::createFromFormat('Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

if (!create_siswa_valid_date($tanggal_lahir)) {
    create_siswa_redirect(
        'danger',
        'Tanggal lahir tidak valid.'
    );
}

if (!create_siswa_valid_date($tanggal_pendaftaran)) {
    create_siswa_redirect(
        'danger',
        'Tanggal pendaftaran tidak valid.'
    );
}

if ($tanggal_lahir > date('Y-m-d')) {
    create_siswa_redirect(
        'danger',
        'Tanggal lahir tidak boleh melebihi hari ini.'
    );
}

// ========================================
// VALIDASI NOMOR TELEPON
// ========================================

$phone_pattern = '/^[0-9+\-\s()]{6,20}$/';

foreach ([$no_hp, $no_hp_ayah, $no_hp_ibu] as $phone) {
    if (!preg_match($phone_pattern, $phone)) {
        create_siswa_redirect(
            'danger',
            'Format nomor HP tidak valid.'
        );
    }
}

// ========================================
// VALIDASI NOMOR RUMAH
// ========================================

/*
 * Nomor rumah bukan nomor telepon.
 * Karena itu, validasinya dibuat terpisah.
 *
 * Contoh format yang diterima:
 * 12
 * 12A
 * No. 12
 * Blok A/12
 * Jalan Mawar No. 5
 */

$house_pattern = '/^[\p{L}\p{N}\s.,\/#-]{1,30}$/u';

if (
    $no_rumah !== '' &&
    !preg_match($house_pattern, $no_rumah)
) {
    create_siswa_redirect(
        'danger',
        'Format nomor rumah tidak valid.'
    );
}

// ========================================
// PROSES PENYIMPANAN DATABASE
// ========================================

try {

    // Mulai transaksi
    $pdo->beginTransaction();

    // ------------------------------------
    // 1. PERIKSA PAKET BELAJAR
    // ------------------------------------

    $stmt_paket = $pdo->prepare("
        SELECT id_paket, nama_paket, jenjang
        FROM paket_belajar
        WHERE id_paket = :id_paket
          AND LOWER(status) = 'aktif'
        LIMIT 1
    ");

    $stmt_paket->execute([
        ':id_paket' => $id_paket
    ]);

    $paket = $stmt_paket->fetch(PDO::FETCH_ASSOC);

    if (!$paket) {
        throw new RuntimeException(
            'Paket belajar tidak ditemukan atau tidak aktif.'
        );
    }

    if ($jenjang_siswa === '') {
        throw new RuntimeException('Silakan pilih jenjang pendidikan siswa (TK, SD, SMP, atau SMA).');
    }

    if (!is_paket_allowed_for_student_jenjang($jenjang_siswa, (string)($paket['jenjang'] ?? ''))) {
        throw new RuntimeException(
            'Paket belajar (' . $paket['nama_paket'] . ' - Jenjang ' . $paket['jenjang'] . ') tidak sesuai dengan jenjang pendidikan siswa (' . $jenjang_siswa . ').'
        );
    }

    $jenis_program = derive_program_by_paket($paket['nama_paket']);

    $id_kelas_pilih = null;
    if ($id_jadwal_pilih && $id_jadwal_pilih > 0) {
        $stmt_j = $pdo->prepare("
            SELECT j.id_kelas, j.hari, j.jam_mulai
            FROM jadwal j
            INNER JOIN kelas k ON k.id_kelas = j.id_kelas
            WHERE j.id_jadwal = :id_jadwal
              AND k.id_paket = :id_paket
              AND j.status_jadwal = 'Aktif'
              AND k.status_kelas = 'Aktif'
            LIMIT 1
        ");
        $stmt_j->execute([':id_jadwal' => $id_jadwal_pilih, ':id_paket' => $id_paket]);
        if ($jRow = $stmt_j->fetch(PDO::FETCH_ASSOC)) {
            $id_kelas_pilih = (int)$jRow['id_kelas'];
            $pilihan_hari = $jRow['hari'];
            $pilihan_jam = substr((string)$jRow['jam_mulai'], 0, 5);
        }
    }

    // ------------------------------------
    // 2. CEK DUPLIKASI & SIMPAN DATA SISWA
    // ------------------------------------
    $stmt_dup = $pdo->prepare("
        SELECT id_siswa, kode_siswa
        FROM siswa
        WHERE LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(:nama_lengkap))
          AND tanggal_lahir = :tanggal_lahir
        LIMIT 1
    ");
    $stmt_dup->execute([
        ':nama_lengkap'  => $nama_lengkap,
        ':tanggal_lahir' => $tanggal_lahir,
    ]);
    if ($dupSiswa = $stmt_dup->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException(
            'Data siswa sudah terdaftar sebelumnya (Kode: ' . $dupSiswa['kode_siswa'] . '). Gunakan menu Ubah Data jika ingin memperbarui.'
        );
    }

    $kode_siswa = generate_entity_code($pdo, 'siswa');

    $stmt_siswa = $pdo->prepare("
        INSERT INTO siswa (
            kode_siswa,
            nama_lengkap,
            alamat_rumah,
            jenjang,
            kategori_sekolah,
            sekolah_asal,
            kelas,
            agama,
            tempat_lahir,
            tanggal_lahir,
            no_hp,
            no_rumah,
            jam_sekolah_mulai,
            jam_pulang_sekolah,
            jam_pulang_jumat,
            sekolah_sabtu,
            jam_pulang_sabtu,
            jeda_perjalanan_menit
        ) VALUES (
            :kode_siswa,
            :nama_lengkap,
            :alamat_rumah,
            :jenjang,
            :kategori_sekolah,
            :sekolah_asal,
            :kelas,
            :agama,
            :tempat_lahir,
            :tanggal_lahir,
            :no_hp,
            :no_rumah,
            :jam_sekolah_mulai,
            :jam_pulang_sekolah,
            :jam_pulang_jumat,
            :sekolah_sabtu,
            :jam_pulang_sabtu,
            :jeda_perjalanan_menit
        )
    ");

    $stmt_siswa->execute([
        ':kode_siswa'            => $kode_siswa,
        ':nama_lengkap'          => $nama_lengkap,
        ':alamat_rumah'          => $alamat_rumah,
        ':jenjang'               => $jenjang_siswa,
        ':kategori_sekolah'      => $kategori_sek,
        ':sekolah_asal'          => $sekolah_asal,
        ':kelas'                 => $kelas,
        ':agama'                 => $agama,
        ':tempat_lahir'          => $tempat_lahir,
        ':tanggal_lahir'         => $tanggal_lahir,
        ':no_hp'                 => $no_hp,
        ':no_rumah'              => $no_rumah !== '' ? $no_rumah : null,
        ':jam_sekolah_mulai'     => $jam_sekolah_mulai,
        ':jam_pulang_sekolah'    => $jam_pulang_sekolah,
        ':jam_pulang_jumat'      => $jam_pulang_jumat,
        ':sekolah_sabtu'         => $sekolah_sabtu,
        ':jam_pulang_sabtu'      => $jam_pulang_sabtu,
        ':jeda_perjalanan_menit' => $jeda_perjalanan_menit,
    ]);

    $id_siswa = (int)$pdo->lastInsertId();

    // ------------------------------------
    // 3. SIMPAN DATA ORANG TUA
    // ------------------------------------

    $stmt_orang_tua = $pdo->prepare("
        INSERT INTO orang_tua (
            id_siswa,
            nama_ayah,
            nama_ibu,
            alamat_rumah,
            no_hp_ayah,
            no_hp_ibu
        ) VALUES (
            :id_siswa,
            :nama_ayah,
            :nama_ibu,
            :alamat_rumah,
            :no_hp_ayah,
            :no_hp_ibu
        )
    ");

    $stmt_orang_tua->execute([
        ':id_siswa' => $id_siswa,
        ':nama_ayah' => $nama_ayah,
        ':nama_ibu' => $nama_ibu,
        ':alamat_rumah' => $alamat_orang_tua,
        ':no_hp_ayah' => $no_hp_ayah,
        ':no_hp_ibu' => $no_hp_ibu
    ]);

    // ------------------------------------
    // 4. BUAT NOMOR REGISTRASI (REG001...)
    // ------------------------------------

    $nomor_registrasi = generate_entity_code($pdo, 'pendaftaran');
    $periode_daftar = substr((string)$tanggal_pendaftaran, 0, 7) ?: date('Y-m');

    // ------------------------------------
    // 5. SIMPAN DATA PENDAFTARAN
    // ------------------------------------

    $stmt_pendaftaran = $pdo->prepare("
        INSERT INTO pendaftaran (
            nomor_registrasi,
            id_siswa,
            id_paket,
            id_kelas,
            id_jadwal,
            periode,
            tanggal_pendaftaran,
            jenis_program,
            pilihan_hari,
            pilihan_jam,
            biaya_pendaftaran,
            status_pendaftaran,
            status_dokumen
        ) VALUES (
            :nomor_registrasi,
            :id_siswa,
            :id_paket,
            :id_kelas,
            :id_jadwal,
            :periode,
            :tanggal_pendaftaran,
            :jenis_program,
            :pilihan_hari,
            :pilihan_jam,
            220000,
            'Menunggu',
            'Belum Diunggah'
        )
    ");

    $stmt_pendaftaran->execute([
        ':nomor_registrasi' => $nomor_registrasi,
        ':id_siswa' => $id_siswa,
        ':id_paket' => $id_paket,
        ':id_kelas' => null,
        ':id_jadwal' => null,
        ':periode' => $periode_daftar,
        ':tanggal_pendaftaran' => $tanggal_pendaftaran,
        ':jenis_program' => $jenis_program,
        ':pilihan_hari' => $pilihan_hari,
        ':pilihan_jam' => $pilihan_jam
    ]);

    $id_pendaftaran = (int)$pdo->lastInsertId();

    // ------------------------------------
    // 5b. BUAT TAGIHAN PENDAFTARAN AWAL
    // ------------------------------------

    $kode_tagihan = 'INV-REG-' . str_pad((string)$id_pendaftaran, 4, '0', STR_PAD_LEFT);
    $stmt_tagihan = $pdo->prepare("
        INSERT INTO tagihan (
            kode_tagihan,
            id_siswa,
            id_pendaftaran,
            id_paket,
            jenis_tagihan,
            periode_tagihan,
            nominal,
            jatuh_tempo,
            status_tagihan,
            keterangan
        ) VALUES (
            :kode_tagihan,
            :id_siswa,
            :id_pendaftaran,
            :id_paket,
            'Pendaftaran',
            'Pendaftaran',
            220000,
            :jatuh_tempo,
            'Belum Dibayar',
            'Tagihan Pendaftaran Awal Siswa Baru'
        )
    ");
    $stmt_tagihan->execute([
        ':kode_tagihan' => $kode_tagihan,
        ':id_siswa' => $id_siswa,
        ':id_pendaftaran' => $id_pendaftaran,
        ':id_paket' => $id_paket,
        ':jatuh_tempo' => $tanggal_pendaftaran
    ]);

    notify_role_users(
        $pdo,
        ['admin', 'superadmin'],
        'pendaftaran',
        'Pendaftaran Siswa Baru',
        'Siswa baru ' . $nama_lengkap . ' (' . $nomor_registrasi . ') berhasil didaftarkan ke sistem.',
        'pendaftaran',
        $id_pendaftaran,
        'reg_new_' . $id_pendaftaran,
        'modules/pendaftaran/index.php'
    );

    // ------------------------------------
    // 6. SIMPAN SEMUA PERUBAHAN
    // ------------------------------------

    $pdo->commit();

    // Hapus token setelah berhasil digunakan
    unset($_SESSION['csrf_siswa']);

    create_siswa_redirect(
        'success',
        'Data siswa ' . $nama_lengkap .
        ' berhasil ditambahkan. Nomor registrasi: ' .
        $nomor_registrasi
    );

} catch (Throwable $e) {

    // Batalkan seluruh transaksi jika gagal
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Catat kesalahan ke log PHP
    error_log(
        'Gagal menambahkan siswa: ' . $e->getMessage()
    );

    create_siswa_redirect(
        'danger',
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Data siswa gagal disimpan. Periksa kembali data dan koneksi database.'
    );
}