<?php
/**
 * KELOLA AKSI JADWAL (UBAH / BATALKAN JADWAL)
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';
require_permission('informasi_jadwal', 'manage');

$redirect = base_url('modules/jadwal/informasi.php');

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

        // Sinkronkan kelas agar tidak menampilkan jadwal yang sudah dibatalkan jika tidak ada jadwal aktif lain
        $cekAktifLain = $pdo->prepare("SELECT COUNT(*) FROM jadwal WHERE id_kelas = :id_kelas AND status_jadwal = 'Aktif'");
        $cekAktifLain->execute([':id_kelas' => $jadwal['id_kelas']]);
        if ((int)$cekAktifLain->fetchColumn() === 0) {
            $updKelas = $pdo->prepare("UPDATE kelas SET hari = NULL, jam_mulai = NULL, jam_selesai = NULL WHERE id_kelas = :id_kelas");
            $updKelas->execute([':id_kelas' => $jadwal['id_kelas']]);
        }

        $stmtKelasNama = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id_kelas = ?");
        $stmtKelasNama->execute([$jadwal['id_kelas']]);
        $namaKelasBatal = (string)($stmtKelasNama->fetchColumn() ?: 'Kelas');

        $stmtAnggotaBatal = $pdo->prepare("SELECT id_siswa FROM anggota_kelas WHERE id_kelas = ?");
        $stmtAnggotaBatal->execute([$jadwal['id_kelas']]);
        foreach ($stmtAnggotaBatal->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            notify_siswa(
                $pdo,
                (int)$sid,
                'Perubahan Jadwal Kelas',
                'Jadwal kelas ' . $namaKelasBatal . ' (' . $jadwal['hari'] . ' ' . substr((string)$jadwal['jam_mulai'], 0, 5) . '-' . substr((string)$jadwal['jam_selesai'], 0, 5) . ' WITA) telah dibatalkan oleh Admin.',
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
            'Jadwal kelas ' . $namaKelasBatal . ' (' . $jadwal['hari'] . ' ' . substr((string)$jadwal['jam_mulai'], 0, 5) . '-' . substr((string)$jadwal['jam_selesai'], 0, 5) . ') telah dibatalkan.',
            'jadwal',
            (int)$id_jadwal,
            'adm_jadwal_batal_' . $id_jadwal . '_' . date('YmdHi'),
            'modules/jadwal/informasi.php'
        );

        $pdo->commit();
        set_flash('success', 'Jadwal berhasil dibatalkan dan disinkronkan.');
        header('Location: ' . $redirect);
        exit;
    }

    if ($aksi === 'ubah') {
        $id_tutor = filter_var($_POST['id_tutor'] ?? null, FILTER_VALIDATE_INT);
        $id_ruangan = filter_var($_POST['id_ruangan'] ?? null, FILTER_VALIDATE_INT);
        $hari = trim($_POST['hari'] ?? '');
        $jam_mulai = trim($_POST['jam_mulai'] ?? '');
        $jam_selesai = trim($_POST['jam_selesai'] ?? '');

        $hari_valid = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        if (
            !$id_tutor || !$id_ruangan ||
            !in_array($hari, $hari_valid, true) ||
            !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_mulai) ||
            !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_selesai)
        ) {
            set_flash('danger', 'Input jadwal tidak valid. Periksa hari, jam, tutor, dan ruangan.');
            header('Location: ' . $redirect);
            exit;
        }

        if (strlen($jam_mulai) === 5) $jam_mulai .= ':00';
        if (strlen($jam_selesai) === 5) $jam_selesai .= ':00';

        if ($jam_mulai >= $jam_selesai) {
            set_flash('danger', 'Jam selesai harus lebih besar dari jam mulai.');
            header('Location: ' . $redirect);
            exit;
        }

        // Cek ketersediaan tutor
        $cekTutor = $pdo->prepare("SELECT nama_tutor, status_tutor FROM tutor WHERE id_tutor = ?");
        $cekTutor->execute([$id_tutor]);
        $tutorRow = $cekTutor->fetch(PDO::FETCH_ASSOC);
        if (!$tutorRow || $tutorRow['status_tutor'] !== 'Aktif') {
            set_flash('danger', 'Tutor tidak ditemukan atau sedang tidak aktif.');
            header('Location: ' . $redirect);
            exit;
        }

        // Cek ketersediaan dan kapasitas ruangan
        $cekRuang = $pdo->prepare("SELECT nama_ruangan, kapasitas, status_ruangan FROM ruangan WHERE id_ruangan = ?");
        $cekRuang->execute([$id_ruangan]);
        $ruangRow = $cekRuang->fetch(PDO::FETCH_ASSOC);
        if (!$ruangRow || $ruangRow['status_ruangan'] !== 'Aktif') {
            set_flash('danger', 'Ruangan tidak ditemukan atau sedang tidak aktif.');
            header('Location: ' . $redirect);
            exit;
        }

        $cekJmlSiswa = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
        $cekJmlSiswa->execute([$jadwal['id_kelas']]);
        $jmlSiswa = (int)$cekJmlSiswa->fetchColumn();
        if ((int)$ruangRow['kapasitas'] < $jmlSiswa) {
            set_flash('danger', "Kapasitas ruangan {$ruangRow['nama_ruangan']} ({$ruangRow['kapasitas']}) tidak mencukupi untuk {$jmlSiswa} siswa.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok tutor (jadwal aktif lain pada hari & rentang jam bertabrakan)
        $cekBentrokTutor = $pdo->prepare("
            SELECT k.nama_kelas
            FROM jadwal j
            INNER JOIN kelas k ON j.id_kelas = k.id_kelas
            WHERE j.status_jadwal = 'Aktif'
              AND j.id_jadwal <> :id_jadwal
              AND j.id_tutor = :id_tutor
              AND j.hari = :hari
              AND (:jam_mulai < j.jam_selesai AND :jam_selesai > j.jam_mulai)
            LIMIT 1
        ");
        $cekBentrokTutor->execute([
            ':id_jadwal' => $id_jadwal,
            ':id_tutor' => $id_tutor,
            ':hari' => $hari,
            ':jam_mulai' => $jam_mulai,
            ':jam_selesai' => $jam_selesai
        ]);
        if ($bentrok = $cekBentrokTutor->fetch(PDO::FETCH_ASSOC)) {
            set_flash('danger', "Bentrok Tutor: {$tutorRow['nama_tutor']} sudah mengajar kelas '{$bentrok['nama_kelas']}' pada {$hari} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok ruangan
        $cekBentrokRuang = $pdo->prepare("
            SELECT k.nama_kelas
            FROM jadwal j
            INNER JOIN kelas k ON j.id_kelas = k.id_kelas
            WHERE j.status_jadwal = 'Aktif'
              AND j.id_jadwal <> :id_jadwal
              AND j.id_ruangan = :id_ruangan
              AND j.hari = :hari
              AND (:jam_mulai < j.jam_selesai AND :jam_selesai > j.jam_mulai)
            LIMIT 1
        ");
        $cekBentrokRuang->execute([
            ':id_jadwal' => $id_jadwal,
            ':id_ruangan' => $id_ruangan,
            ':hari' => $hari,
            ':jam_mulai' => $jam_mulai,
            ':jam_selesai' => $jam_selesai
        ]);
        if ($bentrok = $cekBentrokRuang->fetch(PDO::FETCH_ASSOC)) {
            set_flash('danger', "Bentrok Ruangan: {$ruangRow['nama_ruangan']} sudah digunakan kelas '{$bentrok['nama_kelas']}' pada {$hari} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        // Cek bentrok siswa
        $cekBentrokSiswa = $pdo->prepare("
            SELECT COUNT(DISTINCT ak1.id_siswa) AS jumlah_bentrok
            FROM anggota_kelas ak1
            INNER JOIN anggota_kelas ak2 ON ak1.id_siswa = ak2.id_siswa
            INNER JOIN jadwal j2 ON ak2.id_kelas = j2.id_kelas
            WHERE ak1.id_kelas = :id_kelas
              AND j2.status_jadwal = 'Aktif'
              AND j2.id_jadwal <> :id_jadwal
              AND j2.hari = :hari
              AND (:jam_mulai < j2.jam_selesai AND :jam_selesai > j2.jam_mulai)
        ");
        $cekBentrokSiswa->execute([
            ':id_kelas' => $jadwal['id_kelas'],
            ':id_jadwal' => $id_jadwal,
            ':hari' => $hari,
            ':jam_mulai' => $jam_mulai,
            ':jam_selesai' => $jam_selesai
        ]);
        $jmlBentrokSiswa = (int)$cekBentrokSiswa->fetchColumn();
        if ($jmlBentrokSiswa > 0) {
            set_flash('danger', "Bentrok Siswa: Terdapat {$jmlBentrokSiswa} siswa yang mengikuti kelas lain pada {$hari} jam tersebut.");
            header('Location: ' . $redirect);
            exit;
        }

        $pdo->beginTransaction();

        $upd = $pdo->prepare("
            UPDATE jadwal
            SET id_tutor = :id_tutor,
                id_ruangan = :id_ruangan,
                hari = :hari,
                jam_mulai = :jam_mulai,
                jam_selesai = :jam_selesai
            WHERE id_jadwal = :id_jadwal
        ");
        $upd->execute([
            ':id_tutor' => $id_tutor,
            ':id_ruangan' => $id_ruangan,
            ':hari' => $hari,
            ':jam_mulai' => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
            ':id_jadwal' => $id_jadwal
        ]);

        // Sinkronkan ke tabel kelas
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
            ':id_tutor' => $id_tutor,
            ':id_ruangan' => $id_ruangan,
            ':hari' => $hari,
            ':jam_mulai' => $jam_mulai,
            ':jam_selesai' => $jam_selesai,
            ':id_kelas' => $jadwal['id_kelas']
        ]);

        // Beri notifikasi ke siswa pada kelas ini
        $stmtKelasNama = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id_kelas = ?");
        $stmtKelasNama->execute([$jadwal['id_kelas']]);
        $namaKelas = (string)($stmtKelasNama->fetchColumn() ?: 'Kelas');

        $stmtAnggota = $pdo->prepare("SELECT id_siswa FROM anggota_kelas WHERE id_kelas = ?");
        $stmtAnggota->execute([$jadwal['id_kelas']]);
        foreach ($stmtAnggota->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            notify_siswa(
                $pdo,
                (int)$sid,
                'Perubahan Jadwal Kelas',
                'Jadwal kelas ' . $namaKelas . ' diperbarui menjadi ' . $hari . ' ' . substr($jam_mulai, 0, 5) . '-' . substr($jam_selesai, 0, 5) . ' WITA bersama ' . $tutorRow['nama_tutor'] . ' di ' . $ruangRow['nama_ruangan'] . '.',
                'jadwal',
                'jadwal',
                (int)$id_jadwal,
                'jadwal_ubah_' . $id_jadwal . '_s' . (int)$sid . '_' . date('YmdHi'),
                'portal_siswa/dashboard_siswa.php?menu=jadwal'
            );
        }

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'jadwal',
            'Perubahan Jadwal & Kelas',
            'Jadwal kelas ' . $namaKelas . ' diperbarui menjadi ' . $hari . ' ' . substr($jam_mulai, 0, 5) . '-' . substr($jam_selesai, 0, 5) . ' WITA (' . $ruangRow['nama_ruangan'] . ').',
            'jadwal',
            (int)$id_jadwal,
            'adm_jadwal_ubah_' . $id_jadwal . '_' . date('YmdHi'),
            'modules/jadwal/informasi.php'
        );

        $pdo->commit();
        set_flash('success', 'Jadwal berhasil diperbarui dan disinkronkan ke kelas serta portal siswa.');
        header('Location: ' . $redirect);
        exit;
    }

    set_flash('danger', 'Aksi jadwal tidak dikenali.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Kelola jadwal error: ' . $e->getMessage());
    set_flash('danger', 'Terjadi kesalahan saat memproses jadwal.');
}

header('Location: ' . $redirect);
exit;
