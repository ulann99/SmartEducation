<?php
/**
 * KELOLA AKSI JADWAL (UBAH MANUAL VALIDASI PENUH / BATALKAN JADWAL)
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';
require_permission('informasi_jadwal', 'manage');

$retBulan = filter_var($_POST['return_bulan'] ?? null, FILTER_VALIDATE_INT);
$retTahun = filter_var($_POST['return_tahun'] ?? null, FILTER_VALIDATE_INT);
$qs = ($retBulan && $retTahun) ? ('?bulan=' . (int)$retBulan . '&tahun=' . (int)$retTahun) : '';
$redirect = base_url('modules/jadwal/informasi.php' . $qs);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_jadwal']) ||
    !hash_equals($_SESSION['csrf_jadwal'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan muat ulang halaman.');
    header('Location: ' . $redirect);
    exit;
}

$aksi = $_POST['aksi'] ?? '';
$id_jadwal = filter_var($_POST['id_jadwal'] ?? null, FILTER_VALIDATE_INT);

if (!$id_jadwal || $id_jadwal <= 0) {
    set_flash('danger', 'ID jadwal tidak valid.');
    header('Location: ' . $redirect);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM jadwal WHERE id_jadwal = :id LIMIT 1");
    $stmt->execute([':id' => $id_jadwal]);
    $jadwal = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$jadwal) {
        set_flash('danger', 'Data jadwal tidak ditemukan.');
        header('Location: ' . $redirect);
        exit;
    }

    if ($aksi === 'batalkan') {
        $pdo->beginTransaction();

        $upd = $pdo->prepare("UPDATE jadwal SET status_jadwal = 'Dibatalkan' WHERE id_jadwal = :id");
        $upd->execute([':id' => $id_jadwal]);

        $cekAktifLain = $pdo->prepare("SELECT COUNT(*) FROM jadwal WHERE id_kelas = :id_kelas AND status_jadwal = 'Aktif'");
        $cekAktifLain->execute([':id_kelas' => $jadwal['id_kelas']]);
        if ((int)$cekAktifLain->fetchColumn() === 0) {
            $updKelas = $pdo->prepare("UPDATE kelas SET hari = NULL, jam_mulai = NULL, jam_selesai = NULL WHERE id_kelas = :id_kelas");
            $updKelas->execute([':id_kelas' => $jadwal['id_kelas']]);
        }
        $pdo->prepare("UPDATE pendaftaran SET id_jadwal = NULL WHERE id_jadwal = :id_jadwal")
            ->execute([':id_jadwal' => $id_jadwal]);

        $stmtKelasNama = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id_kelas = ?");
        $stmtKelasNama->execute([$jadwal['id_kelas']]);
        $namaKelasBatal = (string)($stmtKelasNama->fetchColumn() ?: 'Kelas');

        $tglLabel = !empty($jadwal['tanggal']) ? format_tanggal($jadwal['tanggal'], true) : $jadwal['hari'];
        $stmtAnggotaBatal = $pdo->prepare("SELECT id_siswa FROM anggota_kelas WHERE id_kelas = ?");
        $stmtAnggotaBatal->execute([$jadwal['id_kelas']]);
        foreach ($stmtAnggotaBatal->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            notify_siswa(
                $pdo,
                (int)$sid,
                'Perubahan Jadwal Kelas',
                'Jadwal kelas ' . $namaKelasBatal . ' (' . $tglLabel . ' ' . substr((string)$jadwal['jam_mulai'], 0, 5) . '-' . substr((string)$jadwal['jam_selesai'], 0, 5) . ' WITA) telah dibatalkan oleh Admin.',
                'jadwal',
                'jadwal',
                (int)$id_jadwal,
                'jadwal_batal_' . $id_jadwal . '_s' . (int)$sid . '_' . date('YmdHi'),
                'portal_siswa/dashboard_siswa.php?menu=jadwal'
            );
        }

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'jadwal',
            'Jadwal Kelas Dibatalkan',
            'Jadwal kelas ' . $namaKelasBatal . ' (' . $tglLabel . ' ' . substr((string)$jadwal['jam_mulai'], 0, 5) . '-' . substr((string)$jadwal['jam_selesai'], 0, 5) . ') telah dibatalkan.',
            'jadwal',
            (int)$id_jadwal,
            'adm_jadwal_batal_' . $id_jadwal . '_' . date('YmdHi'),
            'modules/jadwal/informasi.php' . $qs
        );

        $pdo->commit();
        set_flash('success', 'Jadwal berhasil dibatalkan dan disinkronkan.');
        header('Location: ' . $redirect);
        exit;
    }

    if ($aksi === 'ubah') {
        if (($jadwal['status_jadwal'] ?? '') !== 'Aktif') {
            set_flash('danger', 'Jadwal yang berstatus ' . ($jadwal['status_jadwal'] ?? 'Nonaktif') . ' tidak dapat diubah langsung. Jalankan Penjadwalan Otomatis (CSP) untuk membuat jadwal baru yang tervalidasi.');
            header('Location: ' . $redirect);
            exit;
        }

        // Pastikan kelas masih Aktif
        $stmtKlsCek = $pdo->prepare("SELECT id_kelas, nama_kelas, max_siswa, status_kelas FROM kelas WHERE id_kelas = ? LIMIT 1");
        $stmtKlsCek->execute([$jadwal['id_kelas']]);
        $kelasRow = $stmtKlsCek->fetch(PDO::FETCH_ASSOC);
        if (!$kelasRow || ($kelasRow['status_kelas'] ?? '') !== 'Aktif') {
            set_flash('danger', 'Kelas terkait sudah dibatalkan atau tidak aktif.');
            header('Location: ' . $redirect);
            exit;
        }

        $id_tutor = filter_var($_POST['id_tutor'] ?? null, FILTER_VALIDATE_INT);
        $id_ruangan = filter_var($_POST['id_ruangan'] ?? null, FILTER_VALIDATE_INT);
        $tanggalIn = trim((string)($_POST['tanggal'] ?? ''));
        $hari = trim((string)($_POST['hari'] ?? ''));
        $sesiSlot = trim((string)($_POST['sesi_slot'] ?? ''));

        if ($sesiSlot !== '' && preg_match('/^(\d{2}:\d{2}(?::\d{2})?)-(\d{2}:\d{2}(?::\d{2})?)$/', $sesiSlot, $mSlot)) {
            $jam_mulai = jadwal_normalize_time($mSlot[1]);
            $jam_selesai = jadwal_normalize_time($mSlot[2]);
        } else {
            $jam_mulai = jadwal_normalize_time($_POST['jam_mulai'] ?? '');
            $jam_selesai = jadwal_normalize_time($_POST['jam_selesai'] ?? '');
        }

        $tanggalFinal = null;
        $periodeFinal = $jadwal['periode'] ?? null;
        if ($tanggalIn !== '') {
            $hariFromDate = indonesian_day_from_date($tanggalIn);
            if ($hariFromDate === null) {
                set_flash('danger', 'Format tanggal jadwal tidak valid.');
                header('Location: ' . $redirect);
                exit;
            }
            $tanggalFinal = $tanggalIn;
            $hari = $hariFromDate;
            $periodeFinal = substr($tanggalFinal, 0, 7);
        } elseif (!empty($jadwal['tanggal'])) {
            // Jika sebelumnya bertanggal dan admin tidak mengirimkan tanggal, pertahankan jika hari sama
            if ($hari === ($jadwal['hari'] ?? '')) {
                $tanggalFinal = $jadwal['tanggal'];
                $periodeFinal = substr($tanggalFinal, 0, 7);
            }
        }

        if (!$id_tutor || !$id_ruangan || $jam_mulai === '' || $jam_selesai === '') {
            set_flash('danger', 'Input jadwal tidak valid. Periksa tanggal/hari, sesi waktu, tutor, dan ruangan.');
            header('Location: ' . $redirect);
            exit;
        }

        if ($hari === 'Minggu') {
            set_flash('danger', 'Hari Minggu tidak ada kegiatan pembelajaran.');
            header('Location: ' . $redirect);
            exit;
        }

        if (!jadwal_is_valid_operational_slot($hari, $jam_mulai, $jam_selesai)) {
            $validTxt = ($hari === 'Senin' || $hari === 'Rabu' || $hari === 'Jumat')
                ? '14.00–15.00, 15.00–16.00, atau 16.00–17.00 WITA'
                : '10.00–11.00, 11.00–12.00, 14.00–15.00, 15.00–16.00, atau 16.00–17.00 WITA';
            set_flash('danger', "Sesi waktu di luar ketentuan resmi untuk hari {$hari}. Pilih sesi: {$validTxt}.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek ketersediaan tutor (status & hari/jam tersedia)
        $cekTutor = $pdo->prepare("
            SELECT id_tutor, nama_tutor, status_tutor, hari_tersedia, jam_tersedia_mulai, jam_tersedia_selesai
            FROM tutor WHERE id_tutor = ? LIMIT 1
        ");
        $cekTutor->execute([$id_tutor]);
        $tutorRow = $cekTutor->fetch(PDO::FETCH_ASSOC);
        if (!$tutorRow) {
            set_flash('danger', 'Tutor tidak ditemukan.');
            header('Location: ' . $redirect);
            exit;
        }
        $tutorErr = jadwal_check_tutor_availability($tutorRow, $hari, $jam_mulai, $jam_selesai);
        if ($tutorErr !== null) {
            set_flash('danger', $tutorErr);
            header('Location: ' . $redirect);
            exit;
        }

        // Cek ruangan & kapasitas vs siswa aktif
        $cekRuang = $pdo->prepare("SELECT nama_ruangan, kapasitas, status_ruangan FROM ruangan WHERE id_ruangan = ? LIMIT 1");
        $cekRuang->execute([$id_ruangan]);
        $ruangRow = $cekRuang->fetch(PDO::FETCH_ASSOC);
        if (!$ruangRow || $ruangRow['status_ruangan'] !== 'Aktif') {
            set_flash('danger', 'Ruangan tidak ditemukan atau sedang tidak aktif.');
            header('Location: ' . $redirect);
            exit;
        }

        $stmtSiswaKelas = $pdo->prepare("
            SELECT s.id_siswa, s.nama_lengkap, s.jenjang,
                   s.jam_sekolah_mulai, s.jam_pulang_sekolah, s.jam_pulang_jumat,
                   s.sekolah_sabtu, s.jam_pulang_sabtu, s.jeda_perjalanan_menit, s.jadwal_sekolah_json
            FROM anggota_kelas ak
            INNER JOIN siswa s ON s.id_siswa = ak.id_siswa
            WHERE ak.id_kelas = ? AND s.status_siswa = 'Aktif'
        ");
        $stmtSiswaKelas->execute([$jadwal['id_kelas']]);
        $siswaList = $stmtSiswaKelas->fetchAll(PDO::FETCH_ASSOC);
        $jmlSiswa = count($siswaList);

        if ((int)$ruangRow['kapasitas'] < $jmlSiswa) {
            set_flash('danger', "Kapasitas ruangan {$ruangRow['nama_ruangan']} ({$ruangRow['kapasitas']}) tidak mencukupi untuk {$jmlSiswa} siswa aktif.");
            header('Location: ' . $redirect);
            exit;
        }
        $maxSiswaKelas = (int)($kelasRow['max_siswa'] ?? 0);
        if ($maxSiswaKelas > 0 && $jmlSiswa > $maxSiswaKelas) {
            set_flash('danger', "Jumlah siswa aktif kelas ({$jmlSiswa}) melebihi batas maksimal kelas ({$maxSiswaKelas}).");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok jam sekolah & jeda perjalanan setiap siswa aktif
        foreach ($siswaList as $stu) {
            $schoolErr = jadwal_check_student_school_conflict($stu, $hari, $jam_mulai, $jam_selesai);
            if ($schoolErr !== null) {
                set_flash('danger', $schoolErr);
                header('Location: ' . $redirect);
                exit;
            }
        }

        // Cek bentrok tutor (sadar tanggal)
        $cekBentrokTutor = $pdo->prepare("
            SELECT k.nama_kelas, j.tanggal, j.hari
            FROM jadwal j
            INNER JOIN kelas k ON j.id_kelas = k.id_kelas
            WHERE j.status_jadwal = 'Aktif'
              AND j.id_jadwal <> :id_jadwal
              AND j.id_tutor = :id_tutor
              AND (
                  (j.tanggal IS NOT NULL AND :tgl1 IS NOT NULL AND j.tanggal = :tgl2)
                  OR ((j.tanggal IS NULL OR :tgl3 IS NULL) AND j.hari = :hari)
              )
              AND (:jam_mulai < j.jam_selesai AND :jam_selesai > j.jam_mulai)
            LIMIT 1
        ");
        $cekBentrokTutor->execute([
            ':id_jadwal'   => $id_jadwal,
            ':id_tutor'    => $id_tutor,
            ':tgl1'        => $tanggalFinal,
            ':tgl2'        => $tanggalFinal,
            ':tgl3'        => $tanggalFinal,
            ':hari'        => $hari,
            ':jam_mulai'   => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
        ]);
        if ($bentrok = $cekBentrokTutor->fetch(PDO::FETCH_ASSOC)) {
            $tglInf = !empty($bentrok['tanggal']) ? " ({$bentrok['tanggal']})" : '';
            set_flash('danger', "Bentrok Tutor: {$tutorRow['nama_tutor']} sudah mengajar kelas '{$bentrok['nama_kelas']}' pada {$hari}{$tglInf} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok ruangan (sadar tanggal)
        $cekBentrokRuang = $pdo->prepare("
            SELECT k.nama_kelas, j.tanggal, j.hari
            FROM jadwal j
            INNER JOIN kelas k ON j.id_kelas = k.id_kelas
            WHERE j.status_jadwal = 'Aktif'
              AND j.id_jadwal <> :id_jadwal
              AND j.id_ruangan = :id_ruangan
              AND (
                  (j.tanggal IS NOT NULL AND :tgl1 IS NOT NULL AND j.tanggal = :tgl2)
                  OR ((j.tanggal IS NULL OR :tgl3 IS NULL) AND j.hari = :hari)
              )
              AND (:jam_mulai < j.jam_selesai AND :jam_selesai > j.jam_mulai)
            LIMIT 1
        ");
        $cekBentrokRuang->execute([
            ':id_jadwal'   => $id_jadwal,
            ':id_ruangan'  => $id_ruangan,
            ':tgl1'        => $tanggalFinal,
            ':tgl2'        => $tanggalFinal,
            ':tgl3'        => $tanggalFinal,
            ':hari'        => $hari,
            ':jam_mulai'   => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
        ]);
        if ($bentrok = $cekBentrokRuang->fetch(PDO::FETCH_ASSOC)) {
            $tglInf = !empty($bentrok['tanggal']) ? " ({$bentrok['tanggal']})" : '';
            set_flash('danger', "Bentrok Ruangan: {$ruangRow['nama_ruangan']} sudah digunakan kelas '{$bentrok['nama_kelas']}' pada {$hari}{$tglInf} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok siswa (sadar tanggal)
        $cekBentrokSiswa = $pdo->prepare("
            SELECT s.nama_lengkap, k2.nama_kelas, j2.tanggal
            FROM anggota_kelas ak1
            INNER JOIN siswa s ON s.id_siswa = ak1.id_siswa AND s.status_siswa = 'Aktif'
            INNER JOIN anggota_kelas ak2 ON ak1.id_siswa = ak2.id_siswa
            INNER JOIN jadwal j2 ON ak2.id_kelas = j2.id_kelas
            INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
            WHERE ak1.id_kelas = :id_kelas
              AND j2.status_jadwal = 'Aktif'
              AND j2.id_jadwal <> :id_jadwal
              AND (
                  (j2.tanggal IS NOT NULL AND :tgl1 IS NOT NULL AND j2.tanggal = :tgl2)
                  OR ((j2.tanggal IS NULL OR :tgl3 IS NULL) AND j2.hari = :hari)
              )
              AND (:jam_mulai < j2.jam_selesai AND :jam_selesai > j2.jam_mulai)
            LIMIT 1
        ");
        $cekBentrokSiswa->execute([
            ':id_kelas'    => $jadwal['id_kelas'],
            ':id_jadwal'   => $id_jadwal,
            ':tgl1'        => $tanggalFinal,
            ':tgl2'        => $tanggalFinal,
            ':tgl3'        => $tanggalFinal,
            ':hari'        => $hari,
            ':jam_mulai'   => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
        ]);
        if ($bs = $cekBentrokSiswa->fetch(PDO::FETCH_ASSOC)) {
            $tglInf = !empty($bs['tanggal']) ? " ({$bs['tanggal']})" : '';
            set_flash('danger', "Bentrok Siswa: {$bs['nama_lengkap']} sudah mengikuti kelas '{$bs['nama_kelas']}' pada {$hari}{$tglInf} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        $pdo->beginTransaction();

        $upd = $pdo->prepare("
            UPDATE jadwal
            SET id_tutor = :id_tutor,
                id_ruangan = :id_ruangan,
                hari = :hari,
                tanggal = :tanggal,
                periode = :periode,
                jam_mulai = :jam_mulai,
                jam_selesai = :jam_selesai,
                metode_pembuatan = 'Manual'
            WHERE id_jadwal = :id_jadwal
        ");
        $upd->execute([
            ':id_tutor'    => $id_tutor,
            ':id_ruangan'  => $id_ruangan,
            ':hari'        => $hari,
            ':tanggal'     => $tanggalFinal,
            ':periode'     => $periodeFinal,
            ':jam_mulai'   => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
            ':id_jadwal'   => $id_jadwal,
        ]);

        // Sinkronkan ringkasan di tabel kelas & pendaftaran terkait
        $updKelas = $pdo->prepare("
            UPDATE kelas
            SET id_tutor = :id_tutor,
                id_ruangan = :id_ruangan,
                hari = :hari,
                jam_mulai = :jam_mulai,
                jam_selesai = :jam_selesai
            WHERE id_kelas = :id_kelas
        ");
        $updKelas->execute([
            ':id_tutor'    => $id_tutor,
            ':id_ruangan'  => $id_ruangan,
            ':hari'        => $hari,
            ':jam_mulai'   => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
            ':id_kelas'    => $jadwal['id_kelas'],
        ]);

        $pdo->prepare("
            UPDATE pendaftaran
            SET pilihan_hari = :hari,
                pilihan_jam = :jam_mulai
            WHERE id_jadwal = :id_jadwal
        ")->execute([
            ':hari'      => $hari,
            ':jam_mulai' => $jam_mulai,
            ':id_jadwal' => $id_jadwal,
        ]);

        $namaKelas = $kelasRow['nama_kelas'] ?? 'Kelas';
        $tglDesc = $tanggalFinal ? format_tanggal($tanggalFinal, true) : $hari;

        foreach ($siswaList as $stu) {
            notify_siswa(
                $pdo,
                (int)$stu['id_siswa'],
                'Perubahan Jadwal Kelas',
                'Jadwal kelas ' . $namaKelas . ' diperbarui menjadi ' . $tglDesc . ' ' . substr($jam_mulai, 0, 5) . '-' . substr($jam_selesai, 0, 5) . ' WITA bersama ' . $tutorRow['nama_tutor'] . ' di ' . $ruangRow['nama_ruangan'] . '.',
                'jadwal',
                'jadwal',
                (int)$id_jadwal,
                'jadwal_ubah_' . $id_jadwal . '_s' . (int)$stu['id_siswa'] . '_' . date('YmdHi'),
                'portal_siswa/dashboard_siswa.php?menu=jadwal'
            );
        }

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'jadwal',
            'Perubahan Jadwal & Kelas',
            'Jadwal kelas ' . $namaKelas . ' diperbarui menjadi ' . $tglDesc . ' ' . substr($jam_mulai, 0, 5) . '-' . substr($jam_selesai, 0, 5) . ' WITA (' . $ruangRow['nama_ruangan'] . ').',
            'jadwal',
            (int)$id_jadwal,
            'adm_jadwal_ubah_' . $id_jadwal . '_' . date('YmdHi'),
            'modules/jadwal/informasi.php' . $qs
        );

        $pdo->commit();
        if ($tanggalFinal && !$retBulan && !$retTahun) {
            $redirect = base_url('modules/jadwal/informasi.php?bulan=' . (int)date('n', strtotime($tanggalFinal)) . '&tahun=' . (int)date('Y', strtotime($tanggalFinal)));
        }
        set_flash('success', 'Jadwal berhasil diperbarui (tervalidasi anti-bentrok & jam sekolah) dan disinkronkan.');
        header('Location: ' . $redirect);
        exit;
    }

    set_flash('danger', 'Aksi jadwal tidak dikenali.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Kelola jadwal error: ' . $e->getMessage());
    set_flash('danger', 'Terjadi kesalahan saat memproses jadwal: ' . $e->getMessage());
}

header('Location: ' . $redirect);
exit;
