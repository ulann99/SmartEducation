
<?php
/**
 * REGISTER
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/auth/register.php
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_once $root . '/includes/paket_data_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* AJAX ENDPOINT: Ambil daftar paket belajar sesuai jenjang pendidikan siswa */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'paket_by_jenjang') {
    header('Content-Type: application/json; charset=utf-8');
    $jenjangReq = normalize_jenjang_pendidikan($_GET['jenjang'] ?? '');
    if ($jenjangReq === '') {
        echo json_encode([
            'success'    => false,
            'message'    => 'Pilih jenjang pendidikan siswa terlebih dahulu (TK, SD, SMP, atau SMA).',
            'jenjang'    => '',
            'paket_list' => [],
        ]);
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

        echo json_encode([
            'success'    => true,
            'jenjang'    => $jenjangReq,
            'paket_list' => $items,
        ]);
    } catch (Throwable $e) {
        error_log('AJAX paket_by_jenjang error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success'    => false,
            'message'    => 'Gagal mengambil daftar paket belajar dari database.',
            'jenjang'    => $jenjangReq,
            'paket_list' => [],
        ]);
    }
    exit;
}

/* AJAX ENDPOINT: Ambil informasi paket & jadwal tersedia dari database */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'jadwal_paket') {
    header('Content-Type: application/json; charset=utf-8');
    $id_paket_req = filter_var($_GET['id_paket'] ?? null, FILTER_VALIDATE_INT);
    $jenjang_req = normalize_jenjang_pendidikan($_GET['jenjang'] ?? '');

    if (!$id_paket_req || $id_paket_req <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Pilih paket belajar terlebih dahulu.'
        ]);
        exit;
    }

    try {
        $result = get_paket_with_schedules($pdo, (int)$id_paket_req);
        if (!$result) {
            echo json_encode([
                'success' => false,
                'message' => 'Paket belajar tidak ditemukan atau sudah tidak aktif.'
            ]);
            exit;
        }

        if ($jenjang_req !== '' && !is_paket_allowed_for_student_jenjang($jenjang_req, (string)($result['paket']['jenjang'] ?? ''))) {
            echo json_encode([
                'success' => false,
                'message' => 'Paket belajar tidak sesuai dengan jenjang pendidikan siswa (' . $jenjang_req . ').'
            ]);
            exit;
        }

        echo json_encode([
            'success'           => true,
            'paket'             => $result['paket'],
            'schedules'         => $result['schedules'],
            'total_kelas_aktif' => $result['total_kelas_aktif'],
            'total_penuh'       => $result['total_penuh'],
        ]);
    } catch (Throwable $e) {
        error_log('AJAX jadwal_paket error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Gagal mengambil informasi jadwal dari database. Silakan coba lagi.'
        ]);
    }
    exit;
}

/* CSRF */
if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(32));
}

$pesan = '';
$old = $_POST ?? [];
$selectedJenjangAwal = normalize_jenjang_pendidikan($old['jenjang'] ?? ($_GET['jenjang'] ?? ''));
$daftar_paket = [];

/* Mengambil paket belajar aktif hanya sesuai jenjang jika sudah dipilih */
if ($selectedJenjangAwal !== '') {
    try {
        $daftar_paket = get_paket_tersedia_by_jenjang($pdo, $selectedJenjangAwal);
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $pesan = 'Data paket belajar gagal dimuat.';
    }
}

/* Proses pendaftaran */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !isset($_SESSION['csrf_register']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_register'], $token)
    ) {
        $pesan = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        /* DATA AKUN */
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        /* DATA SISWA */
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $alamat_siswa = trim($_POST['alamat_siswa'] ?? '');
        $jenjang_in = trim($_POST['jenjang'] ?? '');
        $kategori_sekolah_in = trim($_POST['kategori_sekolah'] ?? '');
        $sekolah_raw = trim($_POST['sekolah_asal'] ?? '');
        $asal_lainnya = trim($_POST['asal_sekolah_lainnya'] ?? '');
        $sekolah_resolved = resolve_asal_sekolah($jenjang_in, $kategori_sekolah_in, $sekolah_raw, $asal_lainnya);
        $jenjang_siswa = $sekolah_resolved['jenjang'];
        $kategori_sekolah = $sekolah_resolved['kategori_sekolah'];
        $sekolah = $sekolah_resolved['sekolah_asal'];
        $kelas = trim($_POST['kelas'] ?? '');
        $agama = trim($_POST['agama'] ?? '');
        $tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
        $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');
        $no_rumah = trim($_POST['no_rumah'] ?? '');

        /* DATA ORANG TUA */
        $nama_ayah = trim($_POST['nama_ayah'] ?? '');
        $nama_ibu = trim($_POST['nama_ibu'] ?? '');
        $alamat_orang_tua = trim($_POST['alamat_orang_tua'] ?? '');
        $no_hp_ayah = trim($_POST['no_hp_ayah'] ?? '');
        $no_hp_ibu = trim($_POST['no_hp_ibu'] ?? '');

        /* DATA PENDAFTARAN */
        $id_paket = filter_var(
            $_POST['id_paket'] ?? null,
            FILTER_VALIDATE_INT
        );
        $id_jadwal = filter_var(
            $_POST['id_jadwal'] ?? null,
            FILTER_VALIDATE_INT
        );

        /* VALIDASI DATA WAJIB */
        $wajib = [
            $username,
            $email,
            $password,
            $konfirmasi,
            $nama,
            $alamat_siswa,
            $sekolah,
            $kelas,
            $agama,
            $tempat_lahir,
            $tanggal_lahir,
            $no_hp,
            $nama_ayah,
            $nama_ibu,
            $alamat_orang_tua,
            $no_hp_ayah,
            $no_hp_ibu
        ];

        foreach ($wajib as $nilai) {
            if ($nilai === '') {
                $pesan = 'Mohon lengkapi seluruh data yang wajib diisi.';
                break;
            }
        }

        if ($pesan === '' && $jenjang_siswa === '') {
            $pesan = 'Silakan pilih jenjang pendidikan siswa (SD, SMP, SMA, atau TK).';
        }

        if ($pesan === '' && (!$id_paket || $id_paket <= 0)) {
            $pesan = 'Silakan pilih paket belajar terlebih dahulu.';
        }

        if ($pesan === '' && (!$id_jadwal || $id_jadwal <= 0)) {
            $pesan = 'Silakan pilih jadwal belajar yang tersedia sesuai paket.';
        }

        /* VALIDASI KATEGORI LAINNYA */
        if ($pesan === '' && $kategori_sekolah_in === 'Lainnya' && $asal_lainnya === '' && $sekolah_raw === '') {
            $pesan = 'Silakan isi nama sekolah atau kategori lainnya.';
        }

        /* VALIDASI USERNAME */
        if (
            $pesan === '' &&
            !preg_match('/^[a-zA-Z0-9._-]{4,50}$/', $username)
        ) {
            $pesan = 'Username harus terdiri dari 4 sampai 50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        }

        /* VALIDASI EMAIL */
        if (
            $pesan === '' &&
            (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($email) > 100)
        ) {
            $pesan = 'Format email tidak valid.';
        }

        /* VALIDASI PASSWORD */
        if ($pesan === '' && strlen($password) < 8) {
            $pesan = 'Password minimal 8 karakter.';
        }

        if ($pesan === '' && $password !== $konfirmasi) {
            $pesan = 'Konfirmasi password tidak sesuai.';
        }

        /* VALIDASI PANJANG DATA */
        if (
            $pesan === '' &&
            (
                mb_strlen($nama) > 150 ||
                mb_strlen($sekolah) > 150 ||
                mb_strlen($kelas) > 30 ||
                mb_strlen($agama) > 30 ||
                mb_strlen($tempat_lahir) > 100 ||
                mb_strlen($no_hp) > 20 ||
                mb_strlen($no_rumah) > 20 ||
                mb_strlen($nama_ayah) > 150 ||
                mb_strlen($nama_ibu) > 150 ||
                mb_strlen($no_hp_ayah) > 20 ||
                mb_strlen($no_hp_ibu) > 20
            )
        ) {
            $pesan = 'Salah satu data melebihi batas karakter.';
        }

        /* VALIDASI TANGGAL LAHIR */
        if ($pesan === '') {
            $tanggal = DateTime::createFromFormat('Y-m-d', $tanggal_lahir);

            if (
                !$tanggal ||
                $tanggal->format('Y-m-d') !== $tanggal_lahir ||
                $tanggal_lahir > date('Y-m-d')
            ) {
                $pesan = 'Tanggal lahir tidak valid.';
            }
        }

        /* VALIDASI PAKET & KESESUAIAN JENJANG PENDIDIKAN */
        $paket_terpilih = null;

        if ($pesan === '') {
            $stmtPaketCheck = $pdo->prepare("
                SELECT id_paket, nama_paket, jenjang, harga, deskripsi, status
                FROM paket_belajar
                WHERE id_paket = :id_paket
                  AND LOWER(status) = 'aktif'
                LIMIT 1
            ");
            $stmtPaketCheck->execute([':id_paket' => (int)$id_paket]);
            $paket_terpilih = $stmtPaketCheck->fetch(PDO::FETCH_ASSOC) ?: null;

            if (!$paket_terpilih) {
                $pesan = 'Paket belajar tidak tersedia atau tidak aktif.';
            } elseif (!is_paket_allowed_for_student_jenjang($jenjang_siswa, (string)($paket_terpilih['jenjang'] ?? ''))) {
                $pesan = 'Paket belajar yang dipilih (' . $paket_terpilih['nama_paket'] . ' - Jenjang ' . $paket_terpilih['jenjang'] . ') tidak sesuai dengan jenjang pendidikan siswa (' . $jenjang_siswa . ').';
                $paket_terpilih = null;
            }
        }

        /* CEK AKUN DUPLIKAT */
        if ($pesan === '') {
            $cek = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = :username
                   OR email = :email
                LIMIT 1
            ");

            $cek->execute([
                ':username' => $username,
                ':email' => $email
            ]);

            if ($cek->fetch(PDO::FETCH_ASSOC)) {
                $pesan = 'Username atau email sudah digunakan.';
            } else {
                $cekSiswa = $pdo->prepare("
                    SELECT id_siswa
                    FROM siswa
                    WHERE LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(:nama))
                      AND tanggal_lahir = :tanggal_lahir
                    LIMIT 1
                ");
                $cekSiswa->execute([
                    ':nama'          => $nama,
                    ':tanggal_lahir' => $tanggal_lahir,
                ]);
                if ($cekSiswa->fetch(PDO::FETCH_ASSOC)) {
                    $pesan = 'Data siswa dengan nama lengkap dan tanggal lahir tersebut sudah terdaftar di sistem.';
                }
            }
        }

        /* PENYIMPANAN DATA */
        $uploaded_bukti_path = null;
        if ($pesan === '') {
            /* UPLOAD BUKTI STATUS SISWA AKTIF (PNG, OPSIONAL) */
            $bukti_siswa_aktif_db = null;
            $status_dokumen_db = 'Belum Diunggah';
            if (isset($_FILES['bukti_siswa_aktif']) && (int)($_FILES['bukti_siswa_aktif']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upRes = upload_bukti_siswa_aktif($_FILES['bukti_siswa_aktif']);
                if (empty($upRes['success'])) {
                    $pesan = $upRes['message'] ?? 'Bukti status siswa aktif gagal diunggah.';
                } else {
                    $bukti_siswa_aktif_db = $upRes['path'];
                    $status_dokumen_db = 'Menunggu Verifikasi';
                    $uploaded_bukti_path = $root . '/' . $upRes['path'];
                }
            }
        }

        if ($pesan === '') {

            try {
                $pdo->beginTransaction();

                /* 0. VALIDASI & KUNCI JADWAL TERPILIH DARI DATABASE */
                $stmtPaketLock = $pdo->prepare("
                    SELECT id_paket, nama_paket, jenjang, status
                    FROM paket_belajar
                    WHERE id_paket = :id_paket
                      AND LOWER(status) = 'aktif'
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmtPaketLock->execute([':id_paket' => $id_paket]);
                $paketLockRow = $stmtPaketLock->fetch(PDO::FETCH_ASSOC);
                if (!$paketLockRow || !is_paket_allowed_for_student_jenjang($jenjang_siswa, (string)($paketLockRow['jenjang'] ?? ''))) {
                    throw new RuntimeException('Paket belajar yang dipilih tidak sesuai dengan jenjang pendidikan siswa (' . $jenjang_siswa . ').');
                }

                $stmtJadwal = $pdo->prepare("
                    SELECT
                        j.id_jadwal,
                        j.hari,
                        j.jam_mulai,
                        j.jam_selesai,
                        k.id_kelas,
                        k.nama_kelas,
                        k.max_siswa,
                        r.kapasitas AS kapasitas_ruangan
                    FROM jadwal j
                    INNER JOIN kelas k ON k.id_kelas = j.id_kelas
                    INNER JOIN tutor t ON t.id_tutor = j.id_tutor
                    INNER JOIN ruangan r ON r.id_ruangan = j.id_ruangan
                    WHERE j.id_jadwal = :id_jadwal
                      AND k.id_paket = :id_paket
                      AND j.status_jadwal = 'Aktif'
                      AND k.status_kelas = 'Aktif'
                      AND t.status_tutor = 'Aktif'
                      AND r.status_ruangan = 'Aktif'
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmtJadwal->execute([
                    ':id_jadwal' => $id_jadwal,
                    ':id_paket'  => $id_paket,
                ]);
                $jadwal_terpilih = $stmtJadwal->fetch(PDO::FETCH_ASSOC);

                if (!$jadwal_terpilih) {
                    throw new RuntimeException('Jadwal yang dipilih tidak sesuai dengan paket belajar atau sudah tidak tersedia.');
                }

                $stmtKuota = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = :id_kelas");
                $stmtKuota->execute([':id_kelas' => (int)$jadwal_terpilih['id_kelas']]);
                $jml_terisi = (int)$stmtKuota->fetchColumn();

                $kap_efektif = (int)$jadwal_terpilih['kapasitas_ruangan'];
                $max_kelas = (int)$jadwal_terpilih['max_siswa'];
                if ($max_kelas > 0 && ($kap_efektif <= 0 || $max_kelas < $kap_efektif)) {
                    $kap_efektif = $max_kelas;
                }
                if ($jml_terisi >= $kap_efektif) {
                    throw new RuntimeException('Kuota kelas untuk jadwal yang dipilih sudah penuh. Silakan pilih jadwal lain.');
                }

                $jenis_program = derive_program_by_paket($paket_terpilih['nama_paket']);
                $pilihan_hari = $jadwal_terpilih['hari'];
                $pilihan_jam = substr((string)$jadwal_terpilih['jam_mulai'], 0, 5);

                /* 1. SIMPAN DATA SISWA */
                $kode_siswa = generate_entity_code($pdo, 'siswa');
                $stmt = $pdo->prepare("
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
                        status_siswa
                    ) VALUES (
                        :kode_siswa,
                        :nama,
                        :alamat,
                        :jenjang,
                        :kategori_sekolah,
                        :sekolah,
                        :kelas,
                        :agama,
                        :tempat,
                        :tanggal,
                        :hp,
                        :rumah,
                        'Aktif'
                    )
                ");

                $stmt->execute([
                    ':kode_siswa' => $kode_siswa,
                    ':nama' => $nama,
                    ':alamat' => $alamat_siswa,
                    ':jenjang' => $jenjang_siswa,
                    ':kategori_sekolah' => $kategori_sekolah,
                    ':sekolah' => $sekolah,
                    ':kelas' => $kelas,
                    ':agama' => $agama,
                    ':tempat' => $tempat_lahir,
                    ':tanggal' => $tanggal_lahir,
                    ':hp' => $no_hp,
                    ':rumah' => $no_rumah !== '' ? $no_rumah : null
                ]);

                $id_siswa = (int)$pdo->lastInsertId();

                /* 2. SIMPAN DATA ORANG TUA */
                $stmt = $pdo->prepare("
                    INSERT INTO orang_tua (
                        id_siswa,
                        nama_ayah,
                        nama_ibu,
                        alamat_rumah,
                        no_hp_ayah,
                        no_hp_ibu
                    ) VALUES (
                        :id_siswa,
                        :ayah,
                        :ibu,
                        :alamat,
                        :hp_ayah,
                        :hp_ibu
                    )
                ");

                $stmt->execute([
                    ':id_siswa' => $id_siswa,
                    ':ayah' => $nama_ayah,
                    ':ibu' => $nama_ibu,
                    ':alamat' => $alamat_orang_tua,
                    ':hp_ayah' => $no_hp_ayah,
                    ':hp_ibu' => $no_hp_ibu
                ]);

                /* 3. MEMBUAT NOMOR REGISTRASI (REG001...) */
                $nomor_registrasi = generate_entity_code($pdo, 'pendaftaran');

                /* 4. SIMPAN PENDAFTARAN */
                $periode_reg = date('Y-m');
                $stmt = $pdo->prepare("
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
                        bukti_siswa_aktif,
                        status_dokumen
                    ) VALUES (
                        :nomor,
                        :siswa,
                        :paket,
                        :kelas,
                        :jadwal,
                        :periode,
                        :tanggal,
                        :program,
                        :hari,
                        :jam,
                        220000,
                        'Menunggu',
                        :bukti,
                        :status_dokumen
                    )
                ");

                $stmt->execute([
                    ':nomor' => $nomor_registrasi,
                    ':siswa' => $id_siswa,
                    ':paket' => $id_paket,
                    ':kelas' => null,
                    ':jadwal' => null,
                    ':periode' => $periode_reg,
                    ':tanggal' => date('Y-m-d'),
                    ':program' => $jenis_program,
                    ':hari' => $pilihan_hari,
                    ':jam' => $pilihan_jam . ':00',
                    ':bukti' => $bukti_siswa_aktif_db,
                    ':status_dokumen' => $status_dokumen_db
                ]);

                $id_pendaftaran = (int)$pdo->lastInsertId();

                /* 4b. BUAT TAGIHAN PENDAFTARAN AWAL (UNIK PER PENDAFTARAN) */
                $kode_tagihan = 'INV-REG-' . str_pad((string)$id_pendaftaran, 4, '0', STR_PAD_LEFT);
                $stmtTag = $pdo->prepare("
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
                        :periode_tagihan,
                        220000,
                        :jatuh_tempo,
                        'Belum Dibayar',
                        :keterangan
                    )
                ");
                $stmtTag->execute([
                    ':kode_tagihan'   => $kode_tagihan,
                    ':id_siswa'       => $id_siswa,
                    ':id_pendaftaran' => $id_pendaftaran,
                    ':id_paket'       => $id_paket,
                    ':periode_tagihan'=> $periode_reg,
                    ':jatuh_tempo'    => date('Y-m-d'),
                    ':keterangan'     => 'Tagihan Pendaftaran (' . $nomor_registrasi . ') - ' . $paket_terpilih['nama_paket'],
                ]);

                /* 5. SIMPAN AKUN USERS */
                $hash_password = password_hash(
                    $password,
                    PASSWORD_BCRYPT
                );

                if ($hash_password === false) {
                    throw new Exception('Gagal membuat password.');
                }

                $kode_user = generate_entity_code($pdo, 'users');
                $stmt = $pdo->prepare("
                    INSERT INTO users (
                        kode_user,
                        username,
                        password,
                        nama_lengkap,
                        email,
                        role,
                        id_siswa
                    ) VALUES (
                        :kode_user,
                        :username,
                        :password,
                        :nama,
                        :email,
                        'siswa_orang_tua',
                        :id_siswa
                    )
                ");

                $stmt->execute([
                    ':kode_user' => $kode_user,
                    ':username' => $username,
                    ':password' => $hash_password,
                    ':nama' => $nama,
                    ':email' => $email,
                    ':id_siswa' => $id_siswa
                ]);

                /* 6. NOTIFIKASI AWAL SISWA & ADMIN */
                notify_siswa(
                    $pdo,
                    $id_siswa,
                    'Pendaftaran Berhasil Dikirim',
                    'Pendaftaran paket ' . $paket_terpilih['nama_paket'] . ' (' . $paket_terpilih['jenjang'] . ' - ' . $jenis_program . ') untuk jadwal ' . $pilihan_hari . ' ' . $pilihan_jam . '-' . substr((string)$jadwal_terpilih['jam_selesai'], 0, 5) . ' WITA telah diterima dan menunggu verifikasi Admin.',
                    'pendaftaran',
                    'pendaftaran',
                    (int)$id_pendaftaran,
                    'reg_awal_' . $id_pendaftaran,
                    'portal_siswa/dashboard_siswa.php?menu=paket'
                );

                notify_role_users(
                    $pdo,
                    ['admin', 'superadmin'],
                    'pendaftaran',
                    'Pendaftaran Siswa Baru',
                    'Siswa baru ' . $nama . ' (' . $nomor_registrasi . ') mendaftar paket ' . $paket_terpilih['nama_paket'] . ' (' . $paket_terpilih['jenjang'] . ') dan menunggu verifikasi.',
                    'pendaftaran',
                    (int)$id_pendaftaran,
                    'reg_new_' . $id_pendaftaran,
                    'modules/pendaftaran/index.php'
                );

                /* SELESAI */
                $pdo->commit();

                unset($_SESSION['csrf_register']);

                header('Location: ' . base_url('modules/auth/login.php?daftar=berhasil'));
                exit;

            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploaded_bukti_path && is_file($uploaded_bukti_path)) {
                    @unlink($uploaded_bukti_path);
                }
                $pesan = $e->getMessage();
            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploaded_bukti_path && is_file($uploaded_bukti_path)) {
                    @unlink($uploaded_bukti_path);
                }

                error_log('Register Smart Education: ' . $e->getMessage());

                $pesan = 'Pendaftaran gagal disimpan. Silakan periksa kembali data Anda.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Daftar Akun - Smart Education Parepare</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <style>
        :root {
            --se-primary: #98EDE1;
            --se-secondary: #E8FDFF;
            --se-dark: #173B38;
            --se-accent: #258c80;
            --se-accent-hover: #176f65;
            --se-border: #d5e8e4;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 35px 15px;
            font-family: 'Poppins', sans-serif;
            color: var(--se-dark);

            display: flex;
            align-items: center;
            justify-content: center;

            background:
                linear-gradient(
                    rgba(15, 35, 27, 0.48),
                    rgba(15, 35, 27, 0.48)
                ),
                url("../../assets/images/background-login.jpg")
                center center / cover no-repeat fixed;
        }

        .register-container {
            width: 100%;
            max-width: 880px;
            background: #fff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 15px 45px rgba(0, 0, 0, .22);
        }

        .register-header {
            background: var(--se-primary);
            padding: 25px 35px;
            text-align: center;
        }

        .register-header h2 {
            margin: 0;
            color: var(--se-dark);
            font-size: 27px;
            font-weight: 800;
        }

        .register-header p {
            margin: 7px 0 0;
            color: #245e59;
            font-size: 14px;
        }

        .register-body {
            padding: 30px 38px;
        }

        .section-title {
            color: #16877c;
            font-size: 17px;
            font-weight: 700;
            margin: 25px 0 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid #dcefeb;
        }

        .section-title:first-child {
            margin-top: 0;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--se-dark);
            margin-bottom: 8px;
        }

        .form-control,
        .form-select {
            min-height: 48px;
            border: 1px solid var(--se-border);
            border-radius: 12px;
            padding: 11px 14px;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            color: var(--se-dark);
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #269b8d;
            box-shadow: 0 0 0 3px rgba(38, 155, 141, .12);
        }

        .form-control[readonly] {
            background-color: var(--se-secondary);
            color: var(--se-dark);
            font-weight: 600;
            cursor: not-allowed;
        }

        textarea.form-control {
            min-height: 90px;
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper .form-control {
            padding-right: 75px;
        }

        .toggle-password {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #16877c;
            font-size: 12px;
            font-weight: 600;
        }

        .paket-summary-box {
            background: var(--se-secondary);
            border: 1px solid #bcece4;
            border-radius: 16px;
            padding: 18px 20px;
            color: var(--se-dark);
        }

        .paket-meta-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ffffff;
            border: 1px solid #bfeae3;
            color: var(--se-dark);
            border-radius: 999px;
            padding: 6px 13px;
            font-size: 12px;
            font-weight: 600;
        }

        .schedule-option-card {
            display: block;
            background: #ffffff;
            border: 2px solid var(--se-border);
            border-radius: 14px;
            padding: 14px 16px;
            cursor: pointer;
            transition: all .2s ease;
            color: var(--se-dark);
        }

        .schedule-option-card:hover {
            border-color: #54c9b9;
            background: #f7fffe;
        }

        .schedule-option-card.selected {
            border-color: var(--se-accent);
            background: var(--se-secondary);
            box-shadow: 0 4px 14px rgba(37, 140, 128, .12);
        }

        .schedule-loading-box {
            background: var(--se-secondary);
            border: 1px dashed #67cbbd;
            border-radius: 14px;
            padding: 18px;
            text-align: center;
            color: var(--se-dark);
        }

        .paket-choice-card {
            background: #ffffff;
            border: 2px solid var(--se-border);
            border-radius: 14px;
            padding: 14px 16px;
            cursor: pointer;
            transition: all .2s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 8px;
        }

        .paket-choice-card:hover {
            border-color: #54c9b9;
            background: #f7fffe;
        }

        .paket-choice-card.selected {
            border-color: var(--se-accent);
            background: var(--se-secondary);
            box-shadow: 0 4px 14px rgba(37, 140, 128, .12);
        }

        .paket-choice-price {
            color: #16877c;
            font-weight: 800;
            font-size: 15px;
        }

        .btn-register {
            width: 100%;
            min-height: 50px;
            border: none;
            border-radius: 12px;
            background: var(--se-accent);
            color: #fff;
            font-family: 'Poppins', sans-serif;
            font-size: 15px;
            font-weight: 700;
            transition: .2s;
        }

        .btn-register:hover:not(:disabled) {
            background: var(--se-accent-hover);
            color: #fff;
        }

        .btn-register:disabled {
            background: #9ebcb8;
            cursor: not-allowed;
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            color: #687f7b;
        }

        .login-link a {
            color: #16877c;
            font-weight: 700;
            text-decoration: none;
        }

        .required {
            color: #dc3545;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px 10px;
            }

            .register-header {
                padding: 22px 15px;
            }

            .register-body {
                padding: 22px 18px;
            }

            .register-header h2 {
                font-size: 22px;
            }
        }
    </style>
</head>

<body>

<?php
$oldVal = function ($key, $default = '') use ($old) {
    return htmlspecialchars((string)($old[$key] ?? $default), ENT_QUOTES, 'UTF-8');
};
$selectedPaketIdRaw = (int)($old['id_paket'] ?? 0);
$allowedPaketIds = array_map(fn($p) => (int)$p['id_paket'], $daftar_paket);
$selectedPaketId = in_array($selectedPaketIdRaw, $allowedPaketIds, true) ? $selectedPaketIdRaw : 0;
$selectedJadwalId = $selectedPaketId > 0 ? (int)($old['id_jadwal'] ?? 0) : 0;
?>

<div class="register-container">

    <div class="register-header">
        <h2>Daftar Akun Siswa</h2>
        <p>Smart Education Parepare &bull; Pendaftaran Terintegrasi Jadwal Otomatis</p>
    </div>

    <div class="register-body">

        <?php if ($pesan !== ''): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div><?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php endif; ?>

        <form method="POST"
              action=""
              id="formRegisterSiswa"
              enctype="multipart/form-data"
              autocomplete="off">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_register'], ENT_QUOTES, 'UTF-8') ?>">

            <!-- INFORMASI AKUN -->
            <h5 class="section-title">
                <i class="bi bi-person-lock me-2"></i>
                Informasi Akun
            </h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        Username <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="username"
                           class="form-control"
                           value="<?= $oldVal('username') ?>"
                           autocomplete="off"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Email <span class="required">*</span>
                    </label>
                    <input type="email"
                           name="email"
                           class="form-control"
                           value="<?= $oldVal('email') ?>"
                           autocomplete="off"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Password <span class="required">*</span>
                    </label>

                    <div class="password-wrapper">
                        <input type="password"
                               name="password"
                               id="password"
                               class="form-control"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                onclick="togglePassword('password', this)">
                            Lihat
                        </button>
                    </div>

                    <small class="text-muted">Minimal 8 karakter.</small>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Konfirmasi Password <span class="required">*</span>
                    </label>

                    <div class="password-wrapper">
                        <input type="password"
                               name="konfirmasi_password"
                               id="konfirmasi_password"
                               class="form-control"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                onclick="togglePassword('konfirmasi_password', this)">
                            Lihat
                        </button>
                    </div>
                </div>

            </div>

            <!-- DATA SISWA -->
            <h5 class="section-title">
                <i class="bi bi-mortarboard me-2"></i>
                Data Siswa
            </h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        Nama Lengkap <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="nama_lengkap"
                           id="nama_lengkap"
                           class="form-control"
                           value="<?= $oldVal('nama_lengkap') ?>"
                           required>
                </div>

                <?php
                $schoolOptionsMap = get_school_options_by_jenjang();
                $oldJenjang = strtoupper(trim((string)($old['jenjang'] ?? '')));
                $oldKategoriSekolah = trim((string)($old['kategori_sekolah'] ?? ''));
                $oldAsalLainnya = trim((string)($old['asal_sekolah_lainnya'] ?? ''));
                ?>
                <div class="col-md-4">
                    <label class="form-label">
                        Jenjang Pendidikan <span class="required">*</span>
                    </label>
                    <select name="jenjang" id="reg_jenjang" class="form-select" required>
                        <option value="">-- Pilih Jenjang --</option>
                        <?php foreach (['SD' => 'SD / Sederajat', 'SMP' => 'SMP / Sederajat', 'SMA' => 'SMA / SMK / Sederajat', 'TK' => 'TK / PAUD'] as $jv => $jl): ?>
                            <option value="<?= $jv ?>" <?= ($oldJenjang === $jv) ? 'selected' : '' ?>><?= $jl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">
                        Asal Sekolah / Kategori <span class="required">*</span>
                    </label>
                    <select name="kategori_sekolah" id="reg_kategori_sekolah" class="form-select" required>
                        <option value="">-- Pilih Jenjang Terlebih Dahulu --</option>
                        <?php
                        $optsForOld = $schoolOptionsMap[$oldJenjang] ?? [];
                        foreach ($optsForOld as $optSek):
                        ?>
                            <option value="<?= htmlspecialchars($optSek, ENT_QUOTES, 'UTF-8') ?>" <?= ($oldKategoriSekolah === $optSek) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($optSek, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">
                        Nama Sekolah Asal <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="sekolah_asal"
                           id="reg_sekolah_asal"
                           class="form-control"
                           placeholder="Nama lengkap sekolah siswa"
                           value="<?= $oldVal('sekolah_asal') ?>"
                           required>
                </div>

                <div class="col-12 <?= ($oldKategoriSekolah === 'Lainnya') ? '' : 'd-none' ?>" id="wrapAsalSekolahLainnya">
                    <label class="form-label">
                        Sebutkan Nama Sekolah / Kategori Lainnya <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="asal_sekolah_lainnya"
                           id="reg_asal_sekolah_lainnya"
                           class="form-control"
                           placeholder="Contoh: SDIT Bina Insan Parepare / Homeschooling"
                           value="<?= htmlspecialchars($oldAsalLainnya, ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Kelas <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="kelas"
                           class="form-control"
                           placeholder="Contoh: Kelas 5 SD / 8 SMP / 11 SMA"
                           value="<?= $oldVal('kelas') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Agama <span class="required">*</span>
                    </label>
                    <?php $oldAgama = $old['agama'] ?? ''; ?>
                    <select name="agama" class="form-select" required>
                        <option value="">Pilih Agama</option>
                        <?php foreach (['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'] as $ag): ?>
                            <option value="<?= $ag ?>" <?= ($oldAgama === $ag) ? 'selected' : '' ?>><?= $ag ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Tempat Lahir <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="tempat_lahir"
                           class="form-control"
                           value="<?= $oldVal('tempat_lahir') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Tanggal Lahir <span class="required">*</span>
                    </label>
                    <input type="date"
                           name="tanggal_lahir"
                           class="form-control"
                           value="<?= $oldVal('tanggal_lahir') ?>"
                           max="<?= date('Y-m-d') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Nomor HP <span class="required">*</span>
                    </label>
                    <input type="tel"
                           name="no_hp"
                           class="form-control"
                           value="<?= $oldVal('no_hp') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Nomor Rumah</label>
                    <input type="text"
                           name="no_rumah"
                           class="form-control"
                           value="<?= $oldVal('no_rumah') ?>">
                </div>

                <div class="col-12">
                    <label class="form-label">
                        Alamat Rumah <span class="required">*</span>
                    </label>
                    <textarea name="alamat_siswa"
                              class="form-control"
                              required><?= $oldVal('alamat_siswa') ?></textarea>
                </div>

            </div>

            <!-- DATA ORANG TUA -->
            <h5 class="section-title">
                <i class="bi bi-people me-2"></i>
                Data Orang Tua / Wali
            </h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        Nama Ayah <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="nama_ayah"
                           class="form-control"
                           value="<?= $oldVal('nama_ayah') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Nama Ibu <span class="required">*</span>
                    </label>
                    <input type="text"
                           name="nama_ibu"
                           class="form-control"
                           value="<?= $oldVal('nama_ibu') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Nomor HP Ayah <span class="required">*</span>
                    </label>
                    <input type="tel"
                           name="no_hp_ayah"
                           class="form-control"
                           value="<?= $oldVal('no_hp_ayah') ?>"
                           required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Nomor HP Ibu <span class="required">*</span>
                    </label>
                    <input type="tel"
                           name="no_hp_ibu"
                           class="form-control"
                           value="<?= $oldVal('no_hp_ibu') ?>"
                           required>
                </div>

                <div class="col-12">
                    <label class="form-label">
                        Alamat Orang Tua <span class="required">*</span>
                    </label>
                    <textarea name="alamat_orang_tua"
                              class="form-control"
                              required><?= $oldVal('alamat_orang_tua') ?></textarea>
                </div>

            </div>

            <!-- INFORMASI PENDAFTARAN & JADWAL OTOMATIS -->
            <h5 class="section-title">
                <i class="bi bi-journal-check me-2"></i>
                Paket Belajar &amp; Jadwal Otomatis
            </h5>

            <div class="row g-3">

                <div class="col-12">
                    <div id="paketJenjangNotice" class="alert <?= $selectedJenjangAwal === '' ? 'alert-info' : (empty($daftar_paket) ? 'alert-warning' : 'd-none'); ?> d-flex align-items-start gap-2 mb-3">
                        <i class="bi <?= $selectedJenjangAwal === '' ? 'bi-info-circle-fill' : 'bi-exclamation-triangle-fill'; ?> mt-1"></i>
                        <div id="paketJenjangNoticeText">
                            <?php if ($selectedJenjangAwal === ''): ?>
                                Silakan pilih <strong>Jenjang Pendidikan</strong> pada bagian Data Siswa terlebih dahulu untuk menampilkan paket belajar yang sesuai (TK, SD, SMP, atau SMA).
                            <?php elseif (empty($daftar_paket)): ?>
                                Paket belajar untuk jenjang <strong><?= htmlspecialchars($selectedJenjangAwal, ENT_QUOTES, 'UTF-8') ?></strong> belum tersedia saat ini.
                            <?php endif; ?>
                        </div>
                    </div>

                    <div id="paketJenjangCards" class="row g-2 mb-3 <?= empty($daftar_paket) ? 'd-none' : ''; ?>">
                        <?php foreach ($daftar_paket as $paket): ?>
                            <?php $progPaket = derive_program_by_paket($paket['nama_paket']); ?>
                            <div class="col-md-6">
                                <div class="paket-choice-card <?= ($selectedPaketId === (int)$paket['id_paket']) ? 'selected' : '' ?>"
                                     data-paket-id="<?= (int)$paket['id_paket'] ?>">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                            <strong class="text-dark"><?= htmlspecialchars($paket['nama_paket'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="badge rounded-pill" style="background:#98EDE1;color:#173B38;">Jenjang <?= htmlspecialchars($paket['jenjang'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <p class="small text-muted mb-2"><?= htmlspecialchars($paket['deskripsi'] ?: 'Program bimbingan belajar Smart Education Parepare.', ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="paket-choice-price"><?= format_rupiah($paket['harga']) ?> <small class="text-muted fw-normal">/ bulan</small></span>
                                        <span class="small fw-semibold text-success"><?= htmlspecialchars($progPaket, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <label class="form-label" for="id_paket">
                        Pilih Paket Belajar <span class="required">*</span>
                    </label>

                    <select name="id_paket"
                            id="id_paket"
                            class="form-select"
                            <?= ($selectedJenjangAwal === '' || empty($daftar_paket)) ? 'disabled' : '' ?>
                            required>

                        <option value=""><?= $selectedJenjangAwal === '' ? '-- Pilih Jenjang Pendidikan Terlebih Dahulu --' : (empty($daftar_paket) ? '-- Paket untuk Jenjang ' . htmlspecialchars($selectedJenjangAwal, ENT_QUOTES, 'UTF-8') . ' Belum Tersedia --' : '-- Pilih Paket Belajar (Jenjang ' . htmlspecialchars($selectedJenjangAwal, ENT_QUOTES, 'UTF-8') . ') --') ?></option>

                        <?php foreach ($daftar_paket as $paket): ?>
                            <?php $progPaket = derive_program_by_paket($paket['nama_paket']); ?>
                            <option value="<?= (int)$paket['id_paket'] ?>"
                                    data-nama="<?= htmlspecialchars($paket['nama_paket'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-jenjang="<?= htmlspecialchars($paket['jenjang'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-program="<?= htmlspecialchars($progPaket, ENT_QUOTES, 'UTF-8') ?>"
                                    data-harga="<?= htmlspecialchars(format_rupiah($paket['harga']), ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($selectedPaketId === (int)$paket['id_paket']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($paket['nama_paket'], ENT_QUOTES, 'UTF-8') ?>
                                - Jenjang <?= htmlspecialchars($paket['jenjang'], ENT_QUOTES, 'UTF-8') ?>
                                (<?= htmlspecialchars($progPaket, ENT_QUOTES, 'UTF-8') ?> &bull; <?= format_rupiah($paket['harga']) ?>/bulan)
                            </option>
                        <?php endforeach; ?>

                    </select>
                    <small class="text-muted d-block mt-1">
                        Daftar paket belajar hanya menampilkan paket yang sesuai dengan jenjang pendidikan siswa yang dipilih.
                    </small>
                </div>

                <!-- LOADING INDICATOR -->
                <div class="col-12 d-none" id="jadwalLoading">
                    <div class="schedule-loading-box d-flex align-items-center justify-content-center gap-3">
                        <div class="spinner-border spinner-border-sm text-success" role="status">
                            <span class="visually-hidden">Memuat...</span>
                        </div>
                        <span class="fw-semibold">Mengambil informasi paket dan jadwal tersedia dari database...</span>
                    </div>
                </div>

                <!-- RINGKASAN OTOMATIS PAKET -->
                <div class="col-12 d-none" id="paketInfoSection">
                    <div class="paket-summary-box">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <div class="small text-muted fw-semibold">Paket Belajar Terpilih</div>
                                <h6 class="fw-bold mb-1" id="infoNamaPaket">-</h6>
                                <p class="small mb-0 text-muted" id="infoDeskripsiPaket"></p>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="paket-meta-pill">
                                    <i class="bi bi-mortarboard text-success"></i>
                                    Jenjang: <strong id="infoJenjang">-</strong>
                                </span>
                                <span class="paket-meta-pill">
                                    <i class="bi bi-bookmark-check text-success"></i>
                                    Program: <strong id="infoProgram">-</strong>
                                </span>
                                <span class="paket-meta-pill">
                                    <i class="bi bi-cash-coin text-success"></i>
                                    <strong id="infoHarga">-</strong> / bulan
                                </span>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Jenjang Pendidikan</label>
                                <input type="text" id="autoJenjang" class="form-control" value="" readonly placeholder="Otomatis dari paket">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Jenis Program</label>
                                <input type="text" id="autoJenisProgram" class="form-control" value="" readonly placeholder="Otomatis dari paket">
                                <input type="hidden" name="jenis_program" id="hidden_jenis_program" value="">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- NOTIFIKASI JADWAL TIDAK TERSEDIA / ERROR -->
                <div class="col-12 d-none" id="jadwalAlertBox">
                    <div class="alert alert-warning d-flex align-items-start gap-2 mb-0" id="jadwalAlertInner">
                        <i class="bi bi-exclamation-circle-fill fs-5 mt-1"></i>
                        <div>
                            <strong id="jadwalAlertTitle">Jadwal Belum Tersedia</strong>
                            <div class="small" id="jadwalAlertMessage"></div>
                        </div>
                    </div>
                </div>

                <!-- PILIHAN JADWAL DARI DATABASE -->
                <div class="col-12 d-none" id="jadwalChoicesSection">
                    <label class="form-label">
                        Pilihan Jadwal Tersedia <span class="required">*</span>
                    </label>
                    <input type="hidden" name="id_jadwal" id="selected_id_jadwal" value="<?= $selectedJadwalId > 0 ? $selectedJadwalId : '' ?>">
                    <div id="jadwalChoicesList" class="row g-2"></div>
                </div>

                <!-- HARI & JAM TERISI OTOMATIS (READONLY) -->
                <div class="col-12 d-none" id="jadwalAutoDetailSection">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Hari Belajar (Otomatis)</label>
                            <input type="text" name="pilihan_hari_display" id="autoHari" class="form-control" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Jam Mulai (Otomatis)</label>
                            <input type="text" id="autoJamMulai" class="form-control" readonly required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Jam Selesai (Otomatis)</label>
                            <input type="text" id="autoJamSelesai" class="form-control" readonly required>
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">
                        <i class="bi bi-lock-fill me-1"></i>
                        Hari dan jam belajar diisi otomatis sesuai jadwal resmi paket yang dipilih dan tidak dapat diubah manual.
                    </small>
                </div>

            </div>

            <!-- DOKUMEN BUKTI STATUS SISWA AKTIF -->
            <h5 class="section-title">
                <i class="bi bi-file-earmark-image me-2"></i>
                Bukti Status Siswa Aktif
            </h5>

            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">
                        Upload Bukti Status Siswa Aktif (Format PNG, Maks. 2 MB)
                    </label>
                    <input type="file"
                           name="bukti_siswa_aktif"
                           id="reg_bukti_siswa_aktif"
                           class="form-control"
                           accept="image/png,.png">
                    <small class="text-muted d-block mt-1">
                        Unggah kartu pelajar / surat keterangan siswa aktif dalam format <strong>.PNG</strong>. Dapat juga diunggah atau diperbarui kemudian melalui Portal Siswa.
                    </small>
                    <div class="mt-2 d-none" id="wrapPreviewBuktiAktif">
                        <img id="previewBuktiAktif" src="" alt="Pratinjau Bukti Siswa Aktif" class="img-thumbnail" style="max-height:160px;">
                    </div>
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" id="btnSubmitRegister" class="btn-register">
                    <i class="bi bi-person-plus me-2"></i>
                    Daftar Sekarang
                </button>
            </div>

            <div class="login-link">
                Sudah memiliki akun?
                <a href="<?= base_url('modules/auth/login.php') ?>">
                    Masuk di sini
                </a>
            </div>

        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function togglePassword(id, button) {
    const input = document.getElementById(id);

    if (input.type === 'password') {
        input.type = 'text';
        button.textContent = 'Sembunyikan';
    } else {
        input.type = 'password';
        button.textContent = 'Lihat';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('formRegisterSiswa');
    const selJenjang = document.getElementById('reg_jenjang');
    const selectPaket = document.getElementById('id_paket');
    const paketJenjangNotice = document.getElementById('paketJenjangNotice');
    const paketJenjangNoticeText = document.getElementById('paketJenjangNoticeText');
    const paketJenjangCards = document.getElementById('paketJenjangCards');
    const loadingBox = document.getElementById('jadwalLoading');
    const paketInfoSection = document.getElementById('paketInfoSection');
    const jadwalAlertBox = document.getElementById('jadwalAlertBox');
    const jadwalAlertInner = document.getElementById('jadwalAlertInner');
    const jadwalAlertTitle = document.getElementById('jadwalAlertTitle');
    const jadwalAlertMessage = document.getElementById('jadwalAlertMessage');
    const jadwalChoicesSection = document.getElementById('jadwalChoicesSection');
    const jadwalChoicesList = document.getElementById('jadwalChoicesList');
    const jadwalAutoDetailSection = document.getElementById('jadwalAutoDetailSection');

    const infoNamaPaket = document.getElementById('infoNamaPaket');
    const infoDeskripsiPaket = document.getElementById('infoDeskripsiPaket');
    const infoJenjang = document.getElementById('infoJenjang');
    const infoProgram = document.getElementById('infoProgram');
    const infoHarga = document.getElementById('infoHarga');

    const autoJenjang = document.getElementById('autoJenjang');
    const autoJenisProgram = document.getElementById('autoJenisProgram');
    const hiddenJenisProgram = document.getElementById('hidden_jenis_program');
    const selectedIdJadwal = document.getElementById('selected_id_jadwal');
    const autoHari = document.getElementById('autoHari');
    const autoJamMulai = document.getElementById('autoJamMulai');
    const autoJamSelesai = document.getElementById('autoJamSelesai');
    const btnSubmit = document.getElementById('btnSubmitRegister');

    let previousPaketId = selectPaket.value || '';
    let currentPaketData = null;
    let currentSchedules = [];
    let isSubmittingConfirmed = false;

    function resetScheduleState(hidePaketInfo) {
        if (hidePaketInfo) {
            paketInfoSection.classList.add('d-none');
            autoJenjang.value = '';
            autoJenisProgram.value = '';
            hiddenJenisProgram.value = '';
            currentPaketData = null;
        }
        jadwalAlertBox.classList.add('d-none');
        jadwalChoicesSection.classList.add('d-none');
        jadwalChoicesList.innerHTML = '';
        jadwalAutoDetailSection.classList.add('d-none');
        selectedIdJadwal.value = '';
        autoHari.value = '';
        autoJamMulai.value = '';
        autoJamSelesai.value = '';
        currentSchedules = [];
    }

    function showScheduleAlert(type, title, message) {
        jadwalAlertInner.className = 'alert d-flex align-items-start gap-2 mb-0 ' + (type === 'danger' ? 'alert-danger' : 'alert-warning');
        jadwalAlertTitle.textContent = title;
        jadwalAlertMessage.textContent = message;
        jadwalAlertBox.classList.remove('d-none');
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function selectScheduleItem(schedule) {
        selectedIdJadwal.value = String(schedule.id_jadwal);
        autoHari.value = schedule.hari;
        autoJamMulai.value = schedule.jam_mulai + ' WITA';
        autoJamSelesai.value = schedule.jam_selesai + ' WITA';
        jadwalAutoDetailSection.classList.remove('d-none');

        document.querySelectorAll('.schedule-option-card').forEach(function (card) {
            const isMatch = String(card.dataset.jadwalId) === String(schedule.id_jadwal);
            card.classList.toggle('selected', isMatch);
            const radio = card.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = isMatch;
            }
        });
    }

    function renderSchedules(data, preferredJadwalId) {
        const paket = data.paket;
        const schedules = Array.isArray(data.schedules) ? data.schedules : [];
        currentPaketData = paket;
        currentSchedules = schedules;

        infoNamaPaket.textContent = paket.nama_paket;
        infoDeskripsiPaket.textContent = paket.deskripsi ? paket.deskripsi : 'Program bimbingan belajar Smart Education Parepare.';
        infoJenjang.textContent = paket.jenjang;
        infoProgram.textContent = paket.jenis_program;
        infoHarga.textContent = paket.harga_format;

        autoJenjang.value = paket.jenjang;
        autoJenisProgram.value = paket.jenis_program;
        hiddenJenisProgram.value = paket.jenis_program;
        paketInfoSection.classList.remove('d-none');

        if (schedules.length === 0) {
            btnSubmit.disabled = true;
            const alasan = (data.total_penuh > 0)
                ? 'Seluruh jadwal kelas untuk paket "' + paket.nama_paket + '" (' + paket.jenjang + ') saat ini sudah penuh. Silakan pilih paket belajar lainnya atau hubungi Admin.'
                : 'Jadwal untuk paket "' + paket.nama_paket + '" (' + paket.jenjang + ') belum tersedia di database. Silakan pilih paket lain atau hubungi Admin.';
            showScheduleAlert('warning', 'Jadwal Belum Tersedia', alasan);
            return;
        }

        btnSubmit.disabled = false;
        jadwalAlertBox.classList.add('d-none');
        jadwalChoicesList.innerHTML = '';

        schedules.forEach(function (sch) {
            const col = document.createElement('div');
            col.className = schedules.length === 1 ? 'col-12' : 'col-md-6';

            const label = document.createElement('label');
            label.className = 'schedule-option-card';
            label.dataset.jadwalId = String(sch.id_jadwal);

            label.innerHTML =
                '<div class="d-flex justify-content-between align-items-start gap-2">' +
                    '<div class="d-flex align-items-start gap-2">' +
                        '<input type="radio" class="form-check-input mt-1" name="jadwal_radio" value="' + escapeHtml(sch.id_jadwal) + '">' +
                        '<div>' +
                            '<div class="fw-bold">' + escapeHtml(sch.hari) + ', ' + escapeHtml(sch.jam_mulai) + ' - ' + escapeHtml(sch.jam_selesai) + ' WITA</div>' +
                            '<div class="small text-muted mt-1"><i class="bi bi-easel me-1"></i>' + escapeHtml(sch.nama_kelas) + '</div>' +
                            '<div class="small text-muted"><i class="bi bi-person me-1"></i>Tutor: ' + escapeHtml(sch.nama_tutor) + '</div>' +
                            '<div class="small text-muted"><i class="bi bi-door-open me-1"></i>' + escapeHtml(sch.nama_ruangan) + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<span class="badge rounded-pill" style="background:#98EDE1;color:#173B38;">Sisa ' + escapeHtml(sch.sisa_kuota) + ' Kursi</span>' +
                '</div>';

            label.addEventListener('click', function () {
                selectScheduleItem(sch);
            });

            col.appendChild(label);
            jadwalChoicesList.appendChild(col);
        });

        jadwalChoicesSection.classList.remove('d-none');

        let initialSchedule = schedules[0];
        if (preferredJadwalId) {
            const found = schedules.find(function (s) {
                return String(s.id_jadwal) === String(preferredJadwalId);
            });
            if (found) {
                initialSchedule = found;
            }
        }
        selectScheduleItem(initialSchedule);
    }

    function loadPaketSchedules(paketId, preferredJadwalId) {
        if (!paketId) {
            resetScheduleState(true);
            btnSubmit.disabled = false;
            return;
        }

        resetScheduleState(false);
        loadingBox.classList.remove('d-none');
        btnSubmit.disabled = true;

        const jenjangSelected = selJenjang ? selJenjang.value : '';
        fetch('?ajax=jadwal_paket&id_paket=' + encodeURIComponent(paketId) + '&jenjang=' + encodeURIComponent(jenjangSelected), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (resp) {
            if (!resp.ok) {
                throw new Error('HTTP ' + resp.status);
            }
            return resp.json();
        })
        .then(function (data) {
            loadingBox.classList.add('d-none');
            if (!data || !data.success) {
                resetScheduleState(true);
                btnSubmit.disabled = true;
                showScheduleAlert('danger', 'Gagal Memuat Jadwal', (data && data.message) ? data.message : 'Terjadi kesalahan saat memuat jadwal paket.');
                return;
            }
            renderSchedules(data, preferredJadwalId || null);
        })
        .catch(function () {
            loadingBox.classList.add('d-none');
            resetScheduleState(true);
            btnSubmit.disabled = true;
            showScheduleAlert('danger', 'Kesalahan Koneksi', 'Tidak dapat mengambil informasi jadwal dari server. Silakan periksa koneksi Anda dan coba lagi.');
        });
    }

    function syncPaketCardHighlight(paketId) {
        if (!paketJenjangCards) return;
        paketJenjangCards.querySelectorAll('.paket-choice-card').forEach(function (card) {
            card.classList.toggle('selected', String(card.dataset.paketId) === String(paketId));
        });
    }

    function showPaketNotice(type, htmlMsg) {
        if (!paketJenjangNotice || !paketJenjangNoticeText) return;
        paketJenjangNotice.className = 'alert d-flex align-items-start gap-2 mb-3 ' + (type === 'warning' ? 'alert-warning' : 'alert-info');
        const icon = paketJenjangNotice.querySelector('i');
        if (icon) {
            icon.className = 'bi mt-1 ' + (type === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill');
        }
        paketJenjangNoticeText.innerHTML = htmlMsg;
        paketJenjangNotice.classList.remove('d-none');
    }

    function renderPaketListForJenjang(jenjangVal, paketItems, preferredPaketId) {
        previousPaketId = '';
        resetScheduleState(true);

        if (!jenjangVal) {
            selectPaket.innerHTML = '<option value="">-- Pilih Jenjang Pendidikan Terlebih Dahulu --</option>';
            selectPaket.disabled = true;
            if (paketJenjangCards) {
                paketJenjangCards.innerHTML = '';
                paketJenjangCards.classList.add('d-none');
            }
            showPaketNotice('info', 'Silakan pilih <strong>Jenjang Pendidikan</strong> pada bagian Data Siswa terlebih dahulu untuk menampilkan paket belajar yang sesuai (TK, SD, SMP, atau SMA).');
            btnSubmit.disabled = false;
            return;
        }

        if (!Array.isArray(paketItems) || paketItems.length === 0) {
            selectPaket.innerHTML = '<option value="">-- Paket untuk Jenjang ' + escapeHtml(jenjangVal) + ' Belum Tersedia --</option>';
            selectPaket.disabled = true;
            if (paketJenjangCards) {
                paketJenjangCards.innerHTML = '';
                paketJenjangCards.classList.add('d-none');
            }
            showPaketNotice('warning', 'Paket belajar untuk jenjang <strong>' + escapeHtml(jenjangVal) + '</strong> belum tersedia saat ini.');
            btnSubmit.disabled = true;
            return;
        }

        if (paketJenjangNotice) {
            paketJenjangNotice.classList.add('d-none');
        }
        selectPaket.disabled = false;
        btnSubmit.disabled = false;
        selectPaket.innerHTML = '<option value="">-- Pilih Paket Belajar (Jenjang ' + escapeHtml(jenjangVal) + ') --</option>';

        if (paketJenjangCards) {
            paketJenjangCards.innerHTML = '';
            paketJenjangCards.classList.remove('d-none');
        }

        paketItems.forEach(function (pkt) {
            const opt = document.createElement('option');
            opt.value = String(pkt.id_paket);
            opt.dataset.nama = pkt.nama_paket;
            opt.dataset.jenjang = pkt.jenjang;
            opt.dataset.program = pkt.jenis_program;
            opt.dataset.harga = pkt.harga_format;
            opt.textContent = pkt.nama_paket + ' - Jenjang ' + pkt.jenjang + ' (' + pkt.jenis_program + ' • ' + pkt.harga_format + '/bulan)';
            if (preferredPaketId && String(preferredPaketId) === String(pkt.id_paket)) {
                opt.selected = true;
            }
            selectPaket.appendChild(opt);

            if (paketJenjangCards) {
                const col = document.createElement('div');
                col.className = 'col-md-6';

                const card = document.createElement('div');
                card.className = 'paket-choice-card' + (preferredPaketId && String(preferredPaketId) === String(pkt.id_paket) ? ' selected' : '');
                card.dataset.paketId = String(pkt.id_paket);
                card.innerHTML =
                    '<div>' +
                        '<div class="d-flex justify-content-between align-items-start gap-2 mb-1">' +
                            '<strong class="text-dark">' + escapeHtml(pkt.nama_paket) + '</strong>' +
                            '<span class="badge rounded-pill" style="background:#98EDE1;color:#173B38;">Jenjang ' + escapeHtml(pkt.jenjang) + '</span>' +
                        '</div>' +
                        '<p class="small text-muted mb-2">' + escapeHtml(pkt.deskripsi || 'Program bimbingan belajar Smart Education Parepare.') + '</p>' +
                    '</div>' +
                    '<div class="d-flex justify-content-between align-items-center pt-2 border-top">' +
                        '<span class="paket-choice-price">' + escapeHtml(pkt.harga_format) + ' <small class="text-muted fw-normal">/ bulan</small></span>' +
                        '<span class="small fw-semibold text-success">' + escapeHtml(pkt.jenis_program) + '</span>' +
                    '</div>';

                card.addEventListener('click', function () {
                    if (selectPaket.value !== String(pkt.id_paket)) {
                        selectPaket.value = String(pkt.id_paket);
                        selectPaket.dispatchEvent(new Event('change'));
                    }
                });

                col.appendChild(card);
                paketJenjangCards.appendChild(col);
            }
        });
    }

    function loadPaketByJenjang(jenjangVal, preferredPaketId) {
        if (!jenjangVal) {
            renderPaketListForJenjang('', [], null);
            return;
        }
        selectPaket.disabled = true;
        selectPaket.innerHTML = '<option value="">Memuat paket jenjang ' + escapeHtml(jenjangVal) + '...</option>';

        fetch('?ajax=paket_by_jenjang&jenjang=' + encodeURIComponent(jenjangVal), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            return resp.json();
        })
        .then(function (data) {
            if (!data || !data.success) {
                renderPaketListForJenjang(jenjangVal, [], null);
                return;
            }
            renderPaketListForJenjang(jenjangVal, data.paket_list || [], preferredPaketId || null);
        })
        .catch(function () {
            renderPaketListForJenjang(jenjangVal, [], null);
            showPaketNotice('warning', 'Gagal mengambil daftar paket belajar dari database. Silakan coba pilih ulang jenjang pendidikan.');
        });
    }

    if (paketJenjangCards) {
        paketJenjangCards.querySelectorAll('.paket-choice-card').forEach(function (card) {
            card.addEventListener('click', function () {
                const pid = card.dataset.paketId || '';
                if (pid && selectPaket.value !== pid) {
                    selectPaket.value = pid;
                    selectPaket.dispatchEvent(new Event('change'));
                }
            });
        });
    }

    selectPaket.addEventListener('change', function () {
        const newPaketId = selectPaket.value;
        if (!newPaketId) {
            previousPaketId = '';
            syncPaketCardHighlight('');
            loadPaketSchedules('', null);
            return;
        }

        const opt = selectPaket.options[selectPaket.selectedIndex];
        const namaPaket = opt ? (opt.dataset.nama || opt.textContent) : '';
        const jenjang = opt ? (opt.dataset.jenjang || '') : '';
        const program = opt ? (opt.dataset.program || '') : '';
        const isChange = previousPaketId !== '' && previousPaketId !== newPaketId;

        Swal.fire({
            icon: 'question',
            title: isChange ? 'Ubah Paket Belajar?' : 'Konfirmasi Pilihan Paket Belajar',
            html: isChange
                ? 'Anda akan mengubah pilihan ke <strong>' + escapeHtml(namaPaket) + '</strong> (Jenjang ' + escapeHtml(jenjang) + ' &bull; Program ' + escapeHtml(program) + ').<br><small class="text-muted">Jadwal belajar akan diperbarui otomatis sesuai paket baru.</small>'
                : 'Anda memilih <strong>' + escapeHtml(namaPaket) + '</strong> (Jenjang ' + escapeHtml(jenjang) + ' &bull; Program ' + escapeHtml(program) + ').<br><small class="text-muted">Hari dan jam belajar akan disesuaikan otomatis dari database.</small>',
            showCancelButton: true,
            confirmButtonText: isChange ? 'Ya, Ubah Paket' : 'Ya, Pilih Paket',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#258c80',
            cancelButtonColor: '#6c757d',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) {
                previousPaketId = newPaketId;
                syncPaketCardHighlight(newPaketId);
                loadPaketSchedules(newPaketId, null);
            } else {
                selectPaket.value = previousPaketId;
                syncPaketCardHighlight(previousPaketId);
            }
        });
    });

    form.addEventListener('submit', function (e) {
        if (isSubmittingConfirmed) {
            return;
        }
        e.preventDefault();

        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        if (!selectPaket.value || !selectedIdJadwal.value) {
            Swal.fire({
                icon: 'warning',
                title: 'Jadwal Belum Dipilih',
                text: 'Pastikan Anda telah memilih paket belajar yang memiliki jadwal tersedia.',
                confirmButtonColor: '#258c80'
            });
            return;
        }

        const namaSiswa = (document.getElementById('nama_lengkap').value || '').trim();
        const namaPaket = currentPaketData ? currentPaketData.nama_paket : '-';
        const jenjang = autoJenjang.value || '-';
        const program = autoJenisProgram.value || '-';
        const hari = autoHari.value || '-';
        const jam = (autoJamMulai.value && autoJamSelesai.value)
            ? (autoJamMulai.value + ' s/d ' + autoJamSelesai.value)
            : '-';

        Swal.fire({
            icon: 'question',
            title: 'Konfirmasi Kirim Pendaftaran',
            html:
                '<div class="text-start small">' +
                '<div class="mb-1"><strong>Nama Siswa:</strong> ' + escapeHtml(namaSiswa) + '</div>' +
                '<div class="mb-1"><strong>Paket Belajar:</strong> ' + escapeHtml(namaPaket) + ' (' + escapeHtml(jenjang) + ')</div>' +
                '<div class="mb-1"><strong>Jenis Program:</strong> ' + escapeHtml(program) + '</div>' +
                '<div><strong>Jadwal Belajar:</strong> ' + escapeHtml(hari) + ', ' + escapeHtml(jam) + '</div>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: 'Ya, Kirim Pendaftaran',
            cancelButtonText: 'Periksa Lagi',
            confirmButtonColor: '#258c80',
            cancelButtonColor: '#6c757d',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) {
                isSubmittingConfirmed = true;
                form.submit();
            }
        });
    });

    <?php if ($selectedPaketId > 0): ?>
    loadPaketSchedules('<?= $selectedPaketId ?>', <?= $selectedJadwalId > 0 ? $selectedJadwalId : 'null' ?>);
    <?php endif; ?>

    /* Dropdown Dinamis Jenjang -> Asal Sekolah & Opsi Lainnya + Daftar Paket Sesuai Jenjang */
    const schoolOptionsMap = <?= json_encode($schoolOptionsMap, JSON_UNESCAPED_UNICODE) ?>;
    const selKategoriSek = document.getElementById('reg_kategori_sekolah');
    const inpSekolahAsal = document.getElementById('reg_sekolah_asal');
    const wrapLainnya = document.getElementById('wrapAsalSekolahLainnya');
    const inpLainnya = document.getElementById('reg_asal_sekolah_lainnya');

    function populateKategoriSekolah(selectedKat) {
        const jvj = selJenjang ? selJenjang.value : '';
        const list = schoolOptionsMap[jvj] || [];
        if (!selKategoriSek) return;
        selKategoriSek.innerHTML = '<option value="">-- Pilih Sekolah / Kategori --</option>';
        list.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = item;
            opt.textContent = item;
            if (selectedKat && selectedKat === item) opt.selected = true;
            selKategoriSek.appendChild(opt);
        });
        toggleLainnya();
    }

    function toggleLainnya() {
        if (!selKategoriSek || !wrapLainnya) return;
        const val = selKategoriSek.value;
        if (val === 'Lainnya') {
            wrapLainnya.classList.remove('d-none');
            if (inpLainnya) inpLainnya.required = true;
        } else {
            wrapLainnya.classList.add('d-none');
            if (inpLainnya) inpLainnya.required = false;
            if (val && val.indexOf('Lainnya') === -1 && inpSekolahAsal) {
                inpSekolahAsal.value = val;
            }
        }
    }

    if (selJenjang) {
        selJenjang.addEventListener('change', function () {
            populateKategoriSekolah('');
            loadPaketByJenjang(this.value, null);
        });
    }
    if (selKategoriSek) {
        selKategoriSek.addEventListener('change', toggleLainnya);
    }
    if (inpLainnya && inpSekolahAsal) {
        inpLainnya.addEventListener('input', function () {
            if (selKategoriSek && selKategoriSek.value === 'Lainnya') {
                inpSekolahAsal.value = inpLainnya.value;
            }
        });
    }

    /* Validasi & Preview File PNG Bukti Siswa Aktif */
    const inpBukti = document.getElementById('reg_bukti_siswa_aktif');
    const wrapPreviewBukti = document.getElementById('wrapPreviewBuktiAktif');
    const imgPreviewBukti = document.getElementById('previewBuktiAktif');
    if (inpBukti) {
        inpBukti.addEventListener('change', function () {
            const f = this.files && this.files[0];
            if (!f) {
                wrapPreviewBukti.classList.add('d-none');
                return;
            }
            if (f.type !== 'image/png' && !f.name.toLowerCase().endsWith('.png')) {
                Swal.fire({
                    icon: 'error',
                    title: 'Format Tidak Didukung',
                    text: 'Bukti status siswa aktif wajib berformat PNG (.png).',
                    confirmButtonColor: '#258c80'
                });
                this.value = '';
                wrapPreviewBukti.classList.add('d-none');
                return;
            }
            if (f.size > 2 * 1024 * 1024) {
                Swal.fire({
                    icon: 'error',
                    title: 'Ukuran File Terlalu Besar',
                    text: 'Ukuran maksimal file bukti siswa aktif adalah 2 MB.',
                    confirmButtonColor: '#258c80'
                });
                this.value = '';
                wrapPreviewBukti.classList.add('d-none');
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                imgPreviewBukti.src = ev.target.result;
                wrapPreviewBukti.classList.remove('d-none');
            };
            reader.readAsDataURL(f);
        });
    }
});
</script>

</body>
</html>
