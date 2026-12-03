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

        $stmtS = $pdo->prepare("SELECT id_siswa, nama_lengkap, status_siswa FROM siswa WHERE id_siswa = ? LIMIT 1 FOR UPDATE");
        $stmtS->execute([$id_siswa]);
        $siswaRow = $stmtS->fetch(PDO::FETCH_ASSOC);
        if (!$siswaRow) {
            throw new RuntimeException('Data siswa tidak ditemukan.');
        }

        $stmtP = $pdo->prepare("SELECT id_paket, kode_paket, nama_paket, jenjang, harga FROM paket_belajar WHERE id_paket = ? AND LOWER(status) = 'aktif' LIMIT 1");
        $stmtP->execute([$id_paket]);
        $paketRow = $stmtP->fetch(PDO::FETCH_ASSOC);
        if (!$paketRow) {
            throw new RuntimeException('Paket belajar tidak ditemukan atau tidak aktif.');
        }

        $id_kelas_pick = null;
        $id_jadwal_pick = null;
        $pilihan_hari = 'Belum ditentukan';
        $pilihan_jam = '15:00:00';

        if ($id_jadwal && $id_jadwal > 0) {
            $stmtJ = $pdo->prepare("
                SELECT j.id_jadwal, j.hari, j.jam_mulai, j.jam_selesai,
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

            /* Cek bentrok jadwal dengan kelas lain yang sudah diikuti siswa */
            $stmtBentrok = $pdo->prepare("
                SELECT k2.nama_kelas, j2.hari, j2.jam_mulai, j2.jam_selesai
                FROM anggota_kelas ak
                INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                WHERE ak.id_siswa = ?
                  AND ak.id_kelas <> ?
                  AND j2.hari = ?
                  AND j2.jam_mulai < ?
                  AND j2.jam_selesai > ?
                LIMIT 1
            ");
            $stmtBentrok->execute([$id_siswa, $id_kelas_pick, $jRow['hari'], $jRow['jam_selesai'], $jRow['jam_mulai']]);
            if ($b = $stmtBentrok->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException("Jadwal bentrok dengan kelas {$b['nama_kelas']} ({$b['hari']} " . substr($b['jam_mulai'], 0, 5) . "-" . substr($b['jam_selesai'], 0, 5) . ").");
            }
        }

        $nomor_reg = generate_entity_code($pdo, 'pendaftaran');
        $jenis_program = derive_program_by_paket($paketRow['nama_paket']);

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
            ':id_kelas'           => $id_kelas_pick,
            ':id_jadwal'          => $id_jadwal_pick,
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

        $stmtD = $pdo->prepare("
            SELECT pd.*, s.nama_lengkap, s.status_siswa, pk.nama_paket
            FROM pendaftaran pd
            INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
            INNER JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
            WHERE pd.id_pendaftaran = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmtD->execute([$id_pendaftaran]);
        $daftar = $stmtD->fetch(PDO::FETCH_ASSOC);
        if (!$daftar) {
            throw new RuntimeException('Data pendaftaran tidak ditemukan.');
        }

        $finalStatusDok = $status_dokumen !== '' ? $status_dokumen : ($daftar['status_dokumen'] ?: 'Belum Diunggah');
        if ($finalStatusDok === 'Belum Diunggah' && !empty($daftar['bukti_siswa_aktif'])) {
            $finalStatusDok = 'Menunggu Verifikasi';
        }
        $finalAlasanDok = ($finalStatusDok === 'Ditolak') ? $alasan_penolakan_dokumen : null;

        $updateKelasId = $daftar['id_kelas'];
        $updateJadwalId = $daftar['id_jadwal'];
        $pesanExtra = '';

        if ($status_pendaftaran === 'Diterima' && $id_kelas_penempatan && $id_kelas_penempatan > 0) {
            if (($daftar['status_siswa'] ?? 'Aktif') !== 'Aktif') {
                throw new RuntimeException('Siswa berstatus Nonaktif tidak dapat ditempatkan ke kelas.');
            }
            $stmtK = $pdo->prepare("
                SELECT k.id_kelas, k.nama_kelas, k.id_paket, k.max_siswa, k.status_kelas,
                       r.kapasitas AS kapasitas_ruangan
                FROM kelas k
                LEFT JOIN ruangan r ON r.id_ruangan = k.id_ruangan
                WHERE k.id_kelas = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmtK->execute([$id_kelas_penempatan]);
            $kRow = $stmtK->fetch(PDO::FETCH_ASSOC);
            if (!$kRow || ($kRow['status_kelas'] ?? '') !== 'Aktif') {
                throw new RuntimeException('Kelas penempatan tidak aktif atau tidak ditemukan.');
            }
            if ((int)$kRow['id_paket'] !== (int)$daftar['id_paket']) {
                throw new RuntimeException('Kelas tidak sesuai dengan paket belajar pendaftaran ini.');
            }

            $cekAk = $pdo->prepare("SELECT id_anggota FROM anggota_kelas WHERE id_kelas = ? AND id_siswa = ?");
            $cekAk->execute([$id_kelas_penempatan, (int)$daftar['id_siswa']]);
            if (!$cekAk->fetch()) {
                $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
                $stmtCnt->execute([$id_kelas_penempatan]);
                $jml = (int)$stmtCnt->fetchColumn();
                $kap = (int)($kRow['kapasitas_ruangan'] ?? 0);
                $maxK = (int)($kRow['max_siswa'] ?? 0);
                if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) {
                    $kap = $maxK;
                }
                if ($kap > 0 && $jml >= $kap) {
                    throw new RuntimeException("Kapasitas kelas {$kRow['nama_kelas']} sudah penuh.");
                }

                $stmtJK = $pdo->prepare("SELECT id_jadwal, hari, jam_mulai, jam_selesai FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif'");
                $stmtJK->execute([$id_kelas_penempatan]);
                $jTargets = $stmtJK->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($jTargets)) {
                    $stmtBentrok = $pdo->prepare("
                        SELECT k2.nama_kelas, j2.hari, j2.jam_mulai, j2.jam_selesai
                        FROM anggota_kelas ak
                        INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                        INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                        WHERE ak.id_siswa = ? AND ak.id_kelas <> ?
                          AND j2.hari = ? AND j2.jam_mulai < ? AND j2.jam_selesai > ?
                        LIMIT 1
                    ");
                    foreach ($jTargets as $jt) {
                        $stmtBentrok->execute([(int)$daftar['id_siswa'], $id_kelas_penempatan, $jt['hari'], $jt['jam_selesai'], $jt['jam_mulai']]);
                        if ($b = $stmtBentrok->fetch(PDO::FETCH_ASSOC)) {
                            throw new RuntimeException("Jadwal bentrok dengan kelas {$b['nama_kelas']} ({$b['hari']} " . substr($b['jam_mulai'], 0, 5) . "-" . substr($b['jam_selesai'], 0, 5) . ").");
                        }
                    }
                    $updateJadwalId = (int)$jTargets[0]['id_jadwal'];
                }

                $pdo->prepare("INSERT INTO anggota_kelas (id_kelas, id_siswa, tanggal_gabung) VALUES (?, ?, CURDATE())")
                    ->execute([$id_kelas_penempatan, (int)$daftar['id_siswa']]);
            }
            $updateKelasId = $id_kelas_penempatan;
            $pesanExtra = " & ditempatkan ke kelas {$kRow['nama_kelas']}";
        }

        $pdo->prepare("
            UPDATE pendaftaran
            SET status_pendaftaran = :sp,
                status_dokumen = :sd,
                alasan_penolakan_dokumen = :ap,
                id_kelas = :ik,
                id_jadwal = :ij,
                verified_by = :vb,
                verified_at = :va
            WHERE id_pendaftaran = :id
        ")->execute([
            ':sp' => $status_pendaftaran,
            ':sd' => $finalStatusDok,
            ':ap' => $finalAlasanDok,
            ':ik' => $updateKelasId,
            ':ij' => $updateJadwalId,
            ':vb' => $adminId > 0 ? $adminId : null,
            ':va' => date('Y-m-d H:i:s'),
            ':id' => $id_pendaftaran,
        ]);

        $notifMsg = "Pendaftaran {$daftar['nomor_registrasi']} ({$daftar['nama_paket']}) berstatus {$status_pendaftaran}; dokumen siswa aktif: {$finalStatusDok}.";
        if ($finalStatusDok === 'Ditolak' && $finalAlasanDok) {
            $notifMsg .= " Alasan penolakan dokumen: {$finalAlasanDok}";
        }
        notify_siswa(
            $pdo,
            (int)$daftar['id_siswa'],
            'Pembaruan Verifikasi Pendaftaran',
            $notifMsg,
            'pendaftaran',
            'pendaftaran',
            (int)$id_pendaftaran,
            'reg_verify_' . $id_pendaftaran . '_' . strtolower($status_pendaftaran) . '_' . date('YmdHi'),
            'portal_siswa/dashboard_siswa.php?menu=paket'
        );

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'perubahan_data',
            'Perubahan Status Pendaftaran',
            "Pendaftaran {$daftar['nomor_registrasi']} ({$daftar['nama_lengkap']}) diperbarui menjadi {$status_pendaftaran}.",
            'pendaftaran',
            (int)$id_pendaftaran,
            'adm_reg_verify_' . $id_pendaftaran . '_' . strtolower($status_pendaftaran) . '_' . date('YmdHi'),
            'modules/pendaftaran/index.php'
        );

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
