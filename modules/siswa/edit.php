
<?php
/**
 * Edit Data Siswa
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/paket_data_helper.php';

require_permission('siswa', 'manage');

function edit_siswa_redirect($type, $message) {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;

    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

// Validasi CSRF
$csrf_token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_siswa']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_siswa'], $csrf_token)
) {
    edit_siswa_redirect('danger', 'Permintaan tidak valid.');
}

// Ambil ID siswa
$id_siswa = filter_var(
    $_POST['id_siswa'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id_siswa || $id_siswa <= 0) {
    edit_siswa_redirect('danger', 'ID siswa tidak valid.');
}

// ========================================
// DATA SISWA
// ========================================

$nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
$alamat_rumah = trim($_POST['alamat_rumah'] ?? '');
$jenjang_in = trim($_POST['jenjang'] ?? '');
$kat_sek_in = trim($_POST['kategori_sekolah'] ?? '');
$sekolah_raw = trim($_POST['sekolah_asal'] ?? '');
$asal_lainnya = trim($_POST['asal_sekolah_lainnya'] ?? '');
$sekResolved = resolve_asal_sekolah($jenjang_in, $kat_sek_in, $sekolah_raw, $asal_lainnya);
$jenjang_siswa = $sekResolved['jenjang'];
$kategori_sek = $sekResolved['kategori_sekolah'];
$sekolah_asal = $sekResolved['sekolah_asal'];
$kelas = trim($_POST['kelas'] ?? '');
$agama = trim($_POST['agama'] ?? '');
$tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
$tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
$no_hp = trim($_POST['no_hp'] ?? '');
$no_rumah = trim($_POST['no_rumah'] ?? '');

// Jam sekolah reguler & jeda perjalanan
$defaultMasukMap  = ['TK' => '08:00:00', 'SD' => '07:00:00', 'SMP' => '07:00:00', 'SMA' => '07:00:00'];
$defaultPulangMap = ['TK' => '10:30:00', 'SD' => '12:30:00', 'SMP' => '13:30:00', 'SMA' => '15:00:00'];
$normTimeEdit = function (string $val, string $fallback): string {
    $val = trim($val);
    return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val) ? (substr($val, 0, 5) . ':00') : $fallback;
};
$jenjangKeyEdit = strtoupper($jenjang_siswa);
$jam_sekolah_mulai  = $normTimeEdit((string)($_POST['jam_sekolah_mulai'] ?? ''), $defaultMasukMap[$jenjangKeyEdit] ?? '07:00:00');
$jam_pulang_sekolah = $normTimeEdit((string)($_POST['jam_pulang_sekolah'] ?? ''), $defaultPulangMap[$jenjangKeyEdit] ?? '12:30:00');
$jam_pulang_jumat   = $normTimeEdit((string)($_POST['jam_pulang_jumat'] ?? ''), $jenjangKeyEdit === 'TK' ? '10:30:00' : '11:30:00');
$sekolah_sabtu      = (isset($_POST['sekolah_sabtu']) && (string)$_POST['sekolah_sabtu'] === '1') ? 1 : 0;
$jam_pulang_sabtu   = $sekolah_sabtu ? $normTimeEdit((string)($_POST['jam_pulang_sabtu'] ?? ''), '11:30:00') : null;
$jeda_perjalanan_menit = max(0, min(180, (int)($_POST['jeda_perjalanan_menit'] ?? 30)));
if ($jam_sekolah_mulai >= $jam_pulang_sekolah) {
    edit_siswa_redirect('danger', 'Jam pulang sekolah reguler harus lebih besar dari jam masuk sekolah.');
}

// ========================================
// DATA ORANG TUA
// ========================================

$nama_ayah = trim($_POST['nama_ayah'] ?? '');
$nama_ibu = trim($_POST['nama_ibu'] ?? '');
$alamat_orang_tua = trim($_POST['alamat_orang_tua'] ?? '');
$no_hp_ayah = trim($_POST['no_hp_ayah'] ?? '');
$no_hp_ibu = trim($_POST['no_hp_ibu'] ?? '');

// ========================================
// DATA PENDAFTARAN
// ========================================

$tanggal_pendaftaran = trim(
    $_POST['tanggal_pendaftaran'] ?? ''
);

$id_paket = (int)($_POST['id_paket'] ?? 0);
$id_jadwal_pilih = filter_var($_POST['id_jadwal'] ?? null, FILTER_VALIDATE_INT);

$jenis_program = trim($_POST['jenis_program'] ?? '');
$pilihan_hari = trim($_POST['pilihan_hari'] ?? '');
$pilihan_jam = trim($_POST['pilihan_jam'] ?? '');

// ========================================
// VALIDASI INPUT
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
    $no_hp_ibu
];

foreach ($required_fields as $field) {
    if ($field === '') {
        edit_siswa_redirect(
            'danger',
            'Semua kolom wajib data siswa dan orang tua harus diisi.'
        );
    }
}

if (!in_array($jenis_program, ['Reguler', 'Privat'], true)) {
    edit_siswa_redirect('danger', 'Jenis program tidak valid.');
}

function edit_valid_date($date) {
    $d = DateTime::createFromFormat('Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

if (!edit_valid_date($tanggal_lahir)) {
    edit_siswa_redirect('danger', 'Tanggal lahir tidak valid.');
}

if ($tanggal_lahir > date('Y-m-d')) {
    edit_siswa_redirect(
        'danger',
        'Tanggal lahir tidak boleh melebihi hari ini.'
    );
}

if (
    $tanggal_pendaftaran !== '' &&
    !edit_valid_date($tanggal_pendaftaran)
) {
    edit_siswa_redirect(
        'danger',
        'Tanggal pendaftaran tidak valid.'
    );
}

// ========================================
// VALIDASI NOMOR TELEPON
// ========================================

$phone_pattern = '/^[0-9+\-\s()]{6,20}$/';

foreach ([$no_hp, $no_hp_ayah, $no_hp_ibu] as $phone) {
    if (!preg_match($phone_pattern, $phone)) {
        edit_siswa_redirect('danger', 'Format nomor HP tidak valid.');
    }
}

// ========================================
// VALIDASI NOMOR RUMAH
// ========================================

/*
 * Nomor rumah memiliki format berbeda
 * dengan nomor telepon.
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
    edit_siswa_redirect(
        'danger',
        'Format nomor rumah tidak valid.'
    );
}

// ========================================
// PROSES UPDATE
// ========================================

try {

    $pdo->beginTransaction();

    // Periksa apakah siswa tersedia
    $stmt_cek = $pdo->prepare("
        SELECT id_siswa, jenjang, kategori_sekolah
        FROM siswa
        WHERE id_siswa = :id_siswa
        FOR UPDATE
    ");

    $stmt_cek->execute([
        ':id_siswa' => $id_siswa
    ]);

    $existingSiswa = $stmt_cek->fetch(PDO::FETCH_ASSOC);
    if (!$existingSiswa) {
        throw new RuntimeException('Data siswa tidak ditemukan.');
    }

    // Cegah duplikasi identitas siswa dengan siswa lain
    $stmt_dup = $pdo->prepare("
        SELECT id_siswa, kode_siswa
        FROM siswa
        WHERE LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(:nama_lengkap))
          AND tanggal_lahir = :tanggal_lahir
          AND id_siswa <> :id_siswa
        LIMIT 1
    ");
    $stmt_dup->execute([
        ':nama_lengkap'  => $nama_lengkap,
        ':tanggal_lahir' => $tanggal_lahir,
        ':id_siswa'      => $id_siswa,
    ]);
    if ($dupSiswa = $stmt_dup->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('Data siswa dengan nama dan tanggal lahir tersebut sudah digunakan oleh siswa lain (' . $dupSiswa['kode_siswa'] . ').');
    }

    if ($jenjang_siswa === '') {
        $jenjang_siswa = $existingSiswa['jenjang'] ?: null;
    }
    if ($kat_sek_in === '') {
        $kategori_sek = $existingSiswa['kategori_sekolah'] ?: $kategori_sek;
    }

    // Update data siswa
    $stmt_siswa = $pdo->prepare("
        UPDATE siswa SET
            nama_lengkap = :nama_lengkap,
            alamat_rumah = :alamat_rumah,
            jenjang = :jenjang,
            kategori_sekolah = :kategori_sekolah,
            sekolah_asal = :sekolah_asal,
            kelas = :kelas,
            agama = :agama,
            tempat_lahir = :tempat_lahir,
            tanggal_lahir = :tanggal_lahir,
            no_hp = :no_hp,
            no_rumah = :no_rumah,
            jam_sekolah_mulai = :jam_sekolah_mulai,
            jam_pulang_sekolah = :jam_pulang_sekolah,
            jam_pulang_jumat = :jam_pulang_jumat,
            sekolah_sabtu = :sekolah_sabtu,
            jam_pulang_sabtu = :jam_pulang_sabtu,
            jeda_perjalanan_menit = :jeda_perjalanan_menit
        WHERE id_siswa = :id_siswa
    ");

    $stmt_siswa->execute([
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
        ':id_siswa'              => $id_siswa
    ]);

    // Sinkronkan identitas siswa pada akun user portal siswa terkait
    $stmt_sync_user = $pdo->prepare("
        UPDATE users SET
            nama_lengkap = :nama_lengkap,
            no_telepon = :no_telepon,
            alamat = :alamat
        WHERE id_siswa = :id_siswa
    ");
    $stmt_sync_user->execute([
        ':nama_lengkap' => $nama_lengkap,
        ':no_telepon'   => $no_hp,
        ':alamat'       => $alamat_rumah,
        ':id_siswa'     => $id_siswa,
    ]);

    // Update data orang tua
    $stmt_cek_orang_tua = $pdo->prepare("
        SELECT id_orang_tua
        FROM orang_tua
        WHERE id_siswa = :id_siswa
        LIMIT 1
    ");

    $stmt_cek_orang_tua->execute([
        ':id_siswa' => $id_siswa
    ]);

    $orang_tua = $stmt_cek_orang_tua->fetch(PDO::FETCH_ASSOC);

    if ($orang_tua) {

        $stmt_orang_tua = $pdo->prepare("
            UPDATE orang_tua SET
                nama_ayah = :nama_ayah,
                nama_ibu = :nama_ibu,
                alamat_rumah = :alamat_rumah,
                no_hp_ayah = :no_hp_ayah,
                no_hp_ibu = :no_hp_ibu
            WHERE id_siswa = :id_siswa
        ");

    } else {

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

    }

    $stmt_orang_tua->execute([
        ':id_siswa' => $id_siswa,
        ':nama_ayah' => $nama_ayah,
        ':nama_ibu' => $nama_ibu,
        ':alamat_rumah' => $alamat_orang_tua,
        ':no_hp_ayah' => $no_hp_ayah,
        ':no_hp_ibu' => $no_hp_ibu
    ]);

    // Periksa pendaftaran terbaru
    $stmt_pendaftaran = $pdo->prepare("
        SELECT id_pendaftaran, id_paket, id_kelas, id_jadwal, status_pendaftaran
        FROM pendaftaran
        WHERE id_siswa = :id_siswa
        ORDER BY id_pendaftaran DESC
        LIMIT 1
        FOR UPDATE
    ");

    $stmt_pendaftaran->execute([
        ':id_siswa' => $id_siswa
    ]);

    $pendaftaran = $stmt_pendaftaran->fetch(PDO::FETCH_ASSOC);

    // Paket wajib valid dan aktif
    $stmt_paket = $pdo->prepare("
        SELECT id_paket, nama_paket, jenjang, harga
        FROM paket_belajar
        WHERE id_paket = :id_paket
          AND LOWER(status) = 'aktif'
        LIMIT 1
    ");

    $stmt_paket->execute([
        ':id_paket' => $id_paket
    ]);

    $paketRow = $stmt_paket->fetch(PDO::FETCH_ASSOC);
    if (!$paketRow) {
        throw new RuntimeException(
            'Paket belajar tidak ditemukan atau tidak aktif.'
        );
    }

    $jenjangEfektif = normalize_jenjang_pendidikan($jenjang_siswa ?? '');
    if ($jenjangEfektif === '' || !is_paket_allowed_for_student_jenjang($jenjangEfektif, (string)($paketRow['jenjang'] ?? ''))) {
        throw new RuntimeException(
            'Paket belajar (' . $paketRow['nama_paket'] . ' - Jenjang ' . $paketRow['jenjang'] . ') tidak sesuai dengan jenjang pendidikan siswa (' . ($jenjangEfektif ?: 'Belum dipilih') . ').'
        );
    }

    $jenis_program = derive_program_by_paket($paketRow['nama_paket']);

    $isRegDiterima = ($pendaftaran && ($pendaftaran['status_pendaftaran'] ?? '') === 'Diterima');
    $id_kelas_pilih = $isRegDiterima ? ($pendaftaran['id_kelas'] ? (int)$pendaftaran['id_kelas'] : null) : null;
    $id_jadwal_save = $isRegDiterima ? ($pendaftaran['id_jadwal'] ? (int)$pendaftaran['id_jadwal'] : null) : null;
    if ($pendaftaran && (int)$pendaftaran['id_paket'] !== $id_paket) {
        $id_kelas_pilih = null;
        $id_jadwal_save = null;
    }

    if ($id_jadwal_pilih && $id_jadwal_pilih > 0) {
        $stmt_j = $pdo->prepare("
            SELECT j.id_jadwal, j.id_kelas, j.hari, j.jam_mulai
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
            if ($isRegDiterima) {
                $id_kelas_pilih = (int)$jRow['id_kelas'];
                $id_jadwal_save = (int)$jRow['id_jadwal'];
            }
            $pilihan_hari = $jRow['hari'];
            $pilihan_jam = substr((string)$jRow['jam_mulai'], 0, 5);
        }
    }

    // Update pendaftaran jika datanya ada
    if ($pendaftaran) {

        $id_pendaftaran = (int)$pendaftaran['id_pendaftaran'];
        $id_paket_lama = (int)$pendaftaran['id_paket'];

        $stmt_update_pendaftaran = $pdo->prepare("
            UPDATE pendaftaran SET
                id_paket = :id_paket,
                id_kelas = :id_kelas,
                id_jadwal = :id_jadwal,
                tanggal_pendaftaran = :tanggal_pendaftaran,
                jenis_program = :jenis_program,
                pilihan_hari = :pilihan_hari,
                pilihan_jam = :pilihan_jam
            WHERE id_pendaftaran = :id_pendaftaran
        ");

        $stmt_update_pendaftaran->execute([
            ':id_paket' => $id_paket,
            ':id_kelas' => $id_kelas_pilih,
            ':id_jadwal' => $id_jadwal_save,
            ':tanggal_pendaftaran' => $tanggal_pendaftaran !== ''
                ? $tanggal_pendaftaran
                : date('Y-m-d'),
            ':jenis_program' => $jenis_program,
            ':pilihan_hari' => $pilihan_hari,
            ':pilihan_jam' => $pilihan_jam,
            ':id_pendaftaran' => $id_pendaftaran
        ]);

        if ($id_paket_lama !== $id_paket) {
            // Hanya lepas kelas untuk paket lama jika siswa tidak punya pendaftaran Diterima lain pada paket lama tersebut
            $stmtOther = $pdo->prepare("
                SELECT COUNT(*) FROM pendaftaran
                WHERE id_siswa = :id_siswa
                  AND id_paket = :id_paket_lama
                  AND id_pendaftaran <> :id_pendaftaran
                  AND status_pendaftaran = 'Diterima'
            ");
            $stmtOther->execute([
                ':id_siswa'       => $id_siswa,
                ':id_paket_lama'  => $id_paket_lama,
                ':id_pendaftaran' => $id_pendaftaran,
            ]);
            if ((int)$stmtOther->fetchColumn() === 0) {
                $pdo->prepare("
                    DELETE ak FROM anggota_kelas ak
                    INNER JOIN kelas k ON k.id_kelas = ak.id_kelas
                    WHERE ak.id_siswa = :id_siswa
                      AND k.id_paket = :id_paket_lama
                ")->execute([
                    ':id_siswa'      => $id_siswa,
                    ':id_paket_lama' => $id_paket_lama,
                ]);
            }

            // Sinkronkan tagihan bulanan yang belum dibayar dengan paket & nominal terbaru
            $pdo->prepare("
                UPDATE tagihan
                SET id_paket = :id_paket,
                    nominal = :nominal,
                    keterangan = CONCAT('Tagihan Bulanan (', periode_tagihan, ') - ', :nama_paket)
                WHERE id_pendaftaran = :id_pendaftaran
                  AND jenis_tagihan = 'Bulanan'
                  AND status_tagihan = 'Belum Dibayar'
            ")->execute([
                ':id_paket'       => $id_paket,
                ':nominal'        => (float)$paketRow['harga'],
                ':nama_paket'     => $paketRow['nama_paket'],
                ':id_pendaftaran' => $id_pendaftaran,
            ]);

            notify_siswa(
                $pdo,
                $id_siswa,
                'Perubahan Paket Belajar',
                'Paket belajar Anda telah diperbarui menjadi ' . $paketRow['nama_paket'] . ' (' . $jenis_program . ') dengan jadwal pilihan ' . $pilihan_hari . ' ' . substr($pilihan_jam, 0, 5) . ' WITA.',
                'paket',
                'pendaftaran',
                (int)$id_pendaftaran,
                'paket_ubah_' . $id_pendaftaran . '_' . $id_paket . '_' . date('YmdHi'),
                'portal_siswa/dashboard_siswa.php?menu=paket'
            );

            notify_role_users(
                $pdo,
                ['admin', 'superadmin'],
                'perubahan_data',
                'Perubahan Data Paket Siswa',
                'Paket belajar siswa ' . $nama_lengkap . ' diperbarui menjadi ' . $paketRow['nama_paket'] . '.',
                'siswa',
                (int)$id_siswa,
                'adm_siswa_paket_' . $id_siswa . '_' . date('YmdHi'),
                'modules/siswa/index.php'
            );
        }

    } else {

        // Jika belum memiliki pendaftaran, buat pendaftaran baru
        $nomor_registrasi = generate_entity_code($pdo, 'pendaftaran');

        $stmt_buat_pendaftaran = $pdo->prepare("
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

        $tglBuat = $tanggal_pendaftaran !== '' ? $tanggal_pendaftaran : date('Y-m-d');
        $stmt_buat_pendaftaran->execute([
            ':nomor_registrasi' => $nomor_registrasi,
            ':id_siswa' => $id_siswa,
            ':id_paket' => $id_paket,
            ':id_kelas' => $id_kelas_pilih,
            ':id_jadwal' => $id_jadwal_save,
            ':periode' => substr($tglBuat, 0, 7) ?: date('Y-m'),
            ':tanggal_pendaftaran' => $tglBuat,
            ':jenis_program' => $jenis_program,
            ':pilihan_hari' => $pilihan_hari,
            ':pilihan_jam' => $pilihan_jam
        ]);

        $id_pendaftaran_baru = (int)$pdo->lastInsertId();
        $kode_tagihan_baru = 'INV-REG-' . str_pad((string)$id_pendaftaran_baru, 4, '0', STR_PAD_LEFT);
        $pdo->prepare("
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
        ")->execute([
            ':kode_tagihan'   => $kode_tagihan_baru,
            ':id_siswa'       => $id_siswa,
            ':id_pendaftaran' => $id_pendaftaran_baru,
            ':id_paket'       => $id_paket,
            ':jatuh_tempo'    => $tglBuat,
        ]);
    }

    $pdo->commit();

    edit_siswa_redirect(
        'success',
        'Data siswa ' . $nama_lengkap . ' berhasil diperbarui.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Gagal memperbarui data siswa: ' . $e->getMessage()
    );

    edit_siswa_redirect(
        'danger',
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Data siswa gagal diperbarui. Periksa kembali data yang dimasukkan.'
    );
}
