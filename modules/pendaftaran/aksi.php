<?php
/**
 * Aksi Modul Data Pendaftaran & Verifikasi Dokumen
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/pendaftaran/aksi.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$root = dirname(__DIR__, 2);
if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/database.php';
require_once $root . '/config/helper.php';
require_once $root . '/includes/paket_data_helper.php';

require_permission('pendaftaran', 'manage');

function reg_redirect($type, $message, $back = null) {
    $_SESSION['flash_type'] = $type;
    $_SESSION['flash_message'] = $message;
    $target = $back ?: base_url('modules/pendaftaran/index.php');
    header('Location: ' . $target);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('danger', 'Permintaan tidak valid.');
}

$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_pendaftaran']) || !is_string($token) || !hash_equals($_SESSION['csrf_pendaftaran'], $token)) {
    reg_redirect('danger', 'Sesi keamanan tidak valid. Silakan muat ulang halaman.');
}

$returnUrl = trim((string)($_POST['return_url'] ?? ''));
if ($returnUrl !== '' && strpos($returnUrl, 'http') === 0) {
    $returnUrl = '';
}
$backTarget = $returnUrl !== '' ? $returnUrl : base_url('modules/pendaftaran/index.php');

$aksi = trim((string)($_POST['aksi'] ?? ''));
$currentUser = current_user();
$adminId = (int)($currentUser['id_user'] ?? 0);

if ($aksi === 'tambah_pendaftaran') {
    $id_siswa = filter_var($_POST['id_siswa'] ?? null, FILTER_VALIDATE_INT);
    $id_paket = filter_var($_POST['id_paket'] ?? null, FILTER_VALIDATE_INT);
    $id_jadwal = filter_var($_POST['id_jadwal'] ?? null, FILTER_VALIDATE_INT);
    $periode = trim((string)($_POST['periode'] ?? date('Y-m')));
    $status_pendaftaran = trim((string)($_POST['status_pendaftaran'] ?? 'Menunggu'));
    $tanggal_daftar = trim((string)($_POST['tanggal_pendaftaran'] ?? date('Y-m-d')));

    if (!$id_siswa || $id_siswa <= 0 || !$id_paket || $id_paket <= 0) {
        reg_redirect('danger', 'Siswa dan paket belajar wajib dipilih.', $backTarget);
    }
    if (!in_array($status_pendaftaran, ['Menunggu', 'Diterima'], true)) {
        $status_pendaftaran = 'Menunggu';
    }
    if ($periode === '') {
        $periode = date('Y-m');
    }

    $dtCheck = DateTime::createFromFormat('Y-m-d', $tanggal_daftar);
    if (!$dtCheck || $dtCheck->format('Y-m-d') !== $tanggal_daftar) {
        $tanggal_daftar = date('Y-m-d');
    }

    $uploadedAbs = null;
    $buktiPath = null;
    $statusDok = 'Belum Diunggah';
    if (isset($_FILES['bukti_siswa_aktif']) && (int)($_FILES['bukti_siswa_aktif']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $upRes = upload_bukti_siswa_aktif($_FILES['bukti_siswa_aktif']);
        if (empty($upRes['success'])) {
            reg_redirect('danger', $upRes['message'] ?? 'Bukti siswa aktif gagal diunggah.', $backTarget);
        }
        $buktiPath = $upRes['path'];
        $statusDok = 'Menunggu Verifikasi';
        $uploadedAbs = $root . '/' . $upRes['path'];
    }

    try {
        $pdo->beginTransaction();

        $stmtS = $pdo->prepare("SELECT id_siswa, nama_lengkap, jenjang, status_siswa FROM siswa WHERE id_siswa = ? LIMIT 1 FOR UPDATE");
        $stmtS->execute([$id_siswa]);
        $siswaRow = $stmtS->fetch(PDO::FETCH_ASSOC);
        if (!$siswaRow) {
            throw new RuntimeException('Data siswa tidak ditemukan.');
        }

        $jenjangSiswaDb = normalize_jenjang_pendidikan($siswaRow['jenjang'] ?? '');
        if ($jenjangSiswaDb === '') {
            throw new RuntimeException('Jenjang pendidikan siswa belum diisi. Lengkapi jenjang siswa terlebih dahulu.');
        }

        $stmtP = $pdo->prepare("SELECT id_paket, kode_paket, nama_paket, jenjang, harga FROM paket_belajar WHERE id_paket = ? AND LOWER(status) = 'aktif' LIMIT 1");
        $stmtP->execute([$id_paket]);
        $paketRow = $stmtP->fetch(PDO::FETCH_ASSOC);
        if (!$paketRow) {
            throw new RuntimeException('Paket belajar tidak ditemukan atau tidak aktif.');
        }

        if (!is_paket_allowed_for_student_jenjang($jenjangSiswaDb, (string)($paketRow['jenjang'] ?? ''))) {
            throw new RuntimeException(
                'Paket belajar (' . $paketRow['nama_paket'] . ' - Jenjang ' . $paketRow['jenjang'] . ') tidak sesuai dengan jenjang pendidikan siswa (' . $jenjangSiswaDb . ').'
            );
        }

        $id_kelas_pick = null;
        $id_jadwal_pick = null;
        $pilihan_hari = 'Belum ditentukan';
        $pilihan_jam = '15:00:00';

        if ($id_jadwal && $id_jadwal > 0) {
            $stmtJ = $pdo->prepare("
                SELECT j.id_jadwal, j.hari, j.tanggal, j.jam_mulai, j.jam_selesai,
                       k.id_kelas, k.nama_kelas, k.max_siswa, r.kapasitas AS kapasitas_ruangan
                FROM jadwal j
                INNER JOIN kelas k ON k.id_kelas = j.id_kelas
                LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
                WHERE j.id_jadwal = :id_jadwal
                  AND k.id_paket = :id_paket
                  AND j.status_jadwal = 'Aktif'
                  AND k.status_kelas = 'Aktif'
                LIMIT 1
                FOR UPDATE
            ");
            $stmtJ->execute([':id_jadwal' => $id_jadwal, ':id_paket' => $id_paket]);
            $jRow = $stmtJ->fetch(PDO::FETCH_ASSOC);
            if (!$jRow) {
                throw new RuntimeException('Jadwal belajar yang dipilih tidak sesuai dengan paket.');
            }
            $id_kelas_pick = (int)$jRow['id_kelas'];
            $id_jadwal_pick = (int)$jRow['id_jadwal'];
            $pilihan_hari = $jRow['hari'];
            $pilihan_jam = $jRow['jam_mulai'];

            /* Cek kuota kelas */
            $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
            $stmtCnt->execute([$id_kelas_pick]);
            $terisi = (int)$stmtCnt->fetchColumn();
            $kap = (int)($jRow['kapasitas_ruangan'] ?? 0);
            $maxK = (int)($jRow['max_siswa'] ?? 0);
            if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) {
                $kap = $maxK;
            }
            if ($kap > 0 && $terisi >= $kap) {
                throw new RuntimeException("Kuota kelas {$jRow['nama_kelas']} sudah penuh ({$terisi}/{$kap}).");
            }

            /* Cek bentrok jadwal dengan kelas lain yang sudah diikuti siswa (sadar tanggal) */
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
                throw new RuntimeException("Jadwal bentrok dengan kelas {$b['nama_kelas']} ({$b['hari']}{$tglB} " . substr($b['jam_mulai'], 0, 5) . "-" . substr($b['jam_selesai'], 0, 5) . ").");
            }
        }

        $nomor_reg = generate_entity_code($pdo, 'pendaftaran');
        $jenis_program = derive_program_by_paket($paketRow['nama_paket']);

        $id_kelas_save = ($status_pendaftaran === 'Diterima') ? $id_kelas_pick : null;
        $id_jadwal_save = ($status_pendaftaran === 'Diterima') ? $id_jadwal_pick : null;

        $stmtIns = $pdo->prepare("
            INSERT INTO pendaftaran (
                nomor_registrasi, id_siswa, id_paket, id_kelas, id_jadwal,
                periode, tanggal_pendaftaran, jenis_program, pilihan_hari, pilihan_jam,
                biaya_pendaftaran, status_pendaftaran, bukti_siswa_aktif, status_dokumen,
                verified_by, verified_at
            ) VALUES (
                :nomor, :id_siswa, :id_paket, :id_kelas, :id_jadwal,
                :periode, :tanggal, :program, :hari, :jam,
                :biaya, :status_pendaftaran, :bukti, :status_dok,
                :verified_by, :verified_at
            )
        ");
        $stmtIns->execute([
            ':nomor'              => $nomor_reg,
            ':id_siswa'           => $id_siswa,
            ':id_paket'           => $id_paket,
            ':id_kelas'           => $id_kelas_save,
            ':id_jadwal'          => $id_jadwal_save,
            ':periode'            => $periode,
            ':tanggal'            => $tanggal_daftar,
            ':program'            => $jenis_program,
            ':hari'               => $pilihan_hari,
            ':jam'                => $pilihan_jam,
            ':biaya'              => (float)$paketRow['harga'],
            ':status_pendaftaran' => $status_pendaftaran,
            ':bukti'              => $buktiPath,
            ':status_dok'         => $statusDok,
            ':verified_by'        => ($status_pendaftaran === 'Diterima' && $adminId > 0) ? $adminId : null,
            ':verified_at'        => ($status_pendaftaran === 'Diterima') ? date('Y-m-d H:i:s') : null,
        ]);
        $id_pendaftaran = (int)$pdo->lastInsertId();

        /* Jika langsung diterima dan kelas dipilih, masukkan ke anggota_kelas */
        if ($status_pendaftaran === 'Diterima' && $id_kelas_pick) {
            $cekAk = $pdo->prepare("SELECT id_anggota FROM anggota_kelas WHERE id_kelas = ? AND id_siswa = ?");
            $cekAk->execute([$id_kelas_pick, $id_siswa]);
            if (!$cekAk->fetch()) {
                $pdo->prepare("INSERT INTO anggota_kelas (id_kelas, id_siswa, tanggal_gabung) VALUES (?, ?, CURDATE())")
                    ->execute([$id_kelas_pick, $id_siswa]);
            }
        }

        /* Buat tagihan paket tambahan yang unik untuk pendaftaran ini */
        $kode_tagihan = 'INV-REG-' . str_pad((string)$id_pendaftaran, 4, '0', STR_PAD_LEFT);
        $pdo->prepare("
            INSERT INTO tagihan (
                kode_tagihan, id_siswa, id_pendaftaran, id_paket,
                jenis_tagihan, periode_tagihan, nominal, jatuh_tempo,
                status_tagihan, keterangan
            ) VALUES (
                :kode, :id_siswa, :id_pendaftaran, :id_paket,
                'Bulanan', :periode, :nominal, :jatuh_tempo,
                'Belum Dibayar', :ket
            )
        ")->execute([
            ':kode'           => $kode_tagihan,
            ':id_siswa'       => $id_siswa,
            ':id_pendaftaran' => $id_pendaftaran,
            ':id_paket'       => $id_paket,
            ':periode'        => $periode,
            ':nominal'        => (float)$paketRow['harga'],
            ':jatuh_tempo'    => $tanggal_daftar,
            ':ket'            => 'Tagihan Paket (' . $nomor_reg . ' / ' . $periode . ') - ' . $paketRow['nama_paket'],
        ]);

        notify_siswa(
            $pdo,
            $id_siswa,
            'Pendaftaran Paket Baru (' . $nomor_reg . ')',
            'Anda terdaftar pada paket belajar ' . $paketRow['nama_paket'] . ' (Periode ' . $periode . ') dengan status ' . $status_pendaftaran . '.'
        );

        $pdo->commit();
        reg_redirect('success', "Pendaftaran tambahan {$nomor_reg} untuk {$siswaRow['nama_lengkap']} berhasil ditambahkan.", $backTarget);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($uploadedAbs && is_file($uploadedAbs)) {
            @unlink($uploadedAbs);
        }
        reg_redirect('danger', $e->getMessage(), $backTarget);
    }
}

if ($aksi === 'verifikasi') {
    $id_pendaftaran = filter_var($_POST['id_pendaftaran'] ?? null, FILTER_VALIDATE_INT);
    $status_pendaftaran = trim((string)($_POST['status_pendaftaran'] ?? 'Menunggu'));
    $status_dokumen = trim((string)($_POST['status_dokumen'] ?? ''));
    $alasan_penolakan_dokumen = trim((string)($_POST['alasan_penolakan_dokumen'] ?? ''));
    $id_kelas_penempatan = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT);

    if (!$id_pendaftaran || $id_pendaftaran <= 0 || !in_array($status_pendaftaran, ['Menunggu', 'Diterima', 'Ditolak'], true)) {
        reg_redirect('danger', 'Data verifikasi pendaftaran tidak valid.', $backTarget);
    }
    if ($status_dokumen !== '' && !in_array($status_dokumen, ['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'], true)) {
        reg_redirect('danger', 'Status dokumen tidak valid.', $backTarget);
    }
    if ($status_dokumen === 'Ditolak' && $alasan_penolakan_dokumen === '') {
        reg_redirect('danger', 'Alasan penolakan dokumen wajib diisi jika dokumen ditolak.', $backTarget);
    }

    try {
        $pdo->beginTransaction();

        $resVer = sync_pendaftaran_verifikasi(
            $pdo,
            (int)$id_pendaftaran,
            $status_pendaftaran,
            $status_dokumen,
            $alasan_penolakan_dokumen,
            $id_kelas_penempatan ?: null,
            $adminId
        );
        $daftar = $resVer['daftar'];
        $pesanExtra = $resVer['pesan_extra'];

        $pdo->commit();
        reg_redirect('success', "Verifikasi {$daftar['nomor_registrasi']} ({$daftar['nama_lengkap']}) berhasil disimpan{$pesanExtra}.", $backTarget);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        reg_redirect('danger', $e->getMessage(), $backTarget);
    }
}

reg_redirect('danger', 'Aksi pendaftaran tidak dikenal.', $backTarget);
