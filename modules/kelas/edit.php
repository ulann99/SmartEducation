
<?php
/**
 * EDIT KELAS
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';
require_permission('kelas', 'manage');

$redirect = base_url('modules/kelas/index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirect");
    exit;
}

if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_kelas']) ||
    !hash_equals($_SESSION['csrf_kelas'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid.');
    header("Location: $redirect");
    exit;
}

$id = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT);
$nama = trim($_POST['nama_kelas'] ?? '');
$id_paket = !empty($_POST['id_paket']) ? (int)$_POST['id_paket'] : null;
$id_tutor = !empty($_POST['id_tutor']) ? (int)$_POST['id_tutor'] : null;
$id_ruangan = !empty($_POST['id_ruangan']) ? (int)$_POST['id_ruangan'] : null;
$max_siswa_in = filter_var($_POST['max_siswa'] ?? null, FILTER_VALIDATE_INT);
$status_kelas = trim((string)($_POST['status_kelas'] ?? 'Aktif'));

if (!$id || $nama === '' || mb_strlen($nama) > 100 || !in_array($status_kelas, ['Aktif', 'Selesai', 'Batal'], true)) {
    set_flash('danger', 'Data kelas tidak valid.');
    header("Location: $redirect");
    exit;
}

try {
    $pdo->beginTransaction();

    $cek = $pdo->prepare("SELECT * FROM kelas WHERE id_kelas = ? LIMIT 1 FOR UPDATE");
    $cek->execute([$id]);
    $kelasLama = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$kelasLama) {
        throw new Exception('Kelas tidak ditemukan.');
    }

    if ($id_paket === null) {
        throw new Exception('Paket belajar wajib dipilih untuk kelas.');
    }

    $cekPaket = $pdo->prepare("
        SELECT id_paket, nama_paket FROM paket_belajar
        WHERE id_paket = ? AND LOWER(status) = 'aktif'
    ");
    $cekPaket->execute([$id_paket]);
    if (!$cekPaket->fetch()) {
        throw new Exception('Paket belajar tidak tersedia atau tidak aktif.');
    }

    // Jika paket diubah, pastikan tidak ada anggota kelas yang belum mendaftar di paket baru
    if ((int)($kelasLama['id_paket'] ?? 0) !== $id_paket) {
        $cekAnggotaMismatch = $pdo->prepare("
            SELECT COUNT(*)
            FROM anggota_kelas ak
            WHERE ak.id_kelas = ?
              AND NOT EXISTS (
                  SELECT 1 FROM pendaftaran p2
                  WHERE p2.id_siswa = ak.id_siswa
                    AND p2.id_paket = ?
                    AND p2.status_pendaftaran = 'Diterima'
              )
        ");
        $cekAnggotaMismatch->execute([$id, $id_paket]);
        if ((int)$cekAnggotaMismatch->fetchColumn() > 0) {
            throw new Exception('Tidak dapat mengubah paket kelas karena masih terdapat siswa yang tidak terdaftar di paket tujuan.');
        }
    }

    if ($id_tutor !== null) {
        $cekTutor = $pdo->prepare("
            SELECT id_tutor, nama_tutor, status_tutor, hari_tersedia, jam_tersedia_mulai, jam_tersedia_selesai
            FROM tutor
            WHERE id_tutor = ? AND status_tutor = 'Aktif'
        ");
        $cekTutor->execute([$id_tutor]);
        $tutorRow = $cekTutor->fetch(PDO::FETCH_ASSOC);

        if (!$tutorRow) {
            throw new Exception('Tutor tidak tersedia atau tidak aktif.');
        }
    }

    $kapasitasRuang = null;
    if ($id_ruangan !== null) {
        $cekRuang = $pdo->prepare("
            SELECT id_ruangan, nama_ruangan, kapasitas FROM ruangan
            WHERE id_ruangan = ? AND status_ruangan = 'Aktif'
        ");
        $cekRuang->execute([$id_ruangan]);
        $ruangRow = $cekRuang->fetch(PDO::FETCH_ASSOC);

        if (!$ruangRow) {
            throw new Exception('Ruangan tidak tersedia atau tidak aktif.');
        }
        $kapasitasRuang = (int)$ruangRow['kapasitas'];
    }

    $stmtJml = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
    $stmtJml->execute([$id]);
    $jmlSiswa = (int)$stmtJml->fetchColumn();

    $max_siswa = ($max_siswa_in && $max_siswa_in > 0) ? $max_siswa_in : (int)$kelasLama['max_siswa'];
    if ($max_siswa < $jmlSiswa) {
        throw new Exception("Maksimal siswa ({$max_siswa}) tidak boleh lebih kecil dari jumlah anggota saat ini ({$jmlSiswa}).");
    }
    if ($kapasitasRuang !== null && $kapasitasRuang < $jmlSiswa) {
        throw new Exception("Kapasitas ruangan ({$kapasitasRuang}) tidak mencukupi jumlah anggota kelas saat ini ({$jmlSiswa}).");
    }
    if ($kapasitasRuang !== null && $max_siswa > $kapasitasRuang) {
        throw new Exception("Maksimal siswa ({$max_siswa}) tidak boleh melebihi kapasitas ruangan ({$kapasitasRuang}).");
    }

    // Periksa bentrok & ketersediaan jika kelas memiliki jadwal aktif
    $stmtJadwalAktif = $pdo->prepare("SELECT id_jadwal, hari, tanggal, jam_mulai, jam_selesai FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif'");
    $stmtJadwalAktif->execute([$id]);
    $jadwalAktifRows = $stmtJadwalAktif->fetchAll(PDO::FETCH_ASSOC);

    if ($status_kelas === 'Aktif' && !empty($jadwalAktifRows)) {
        if ($id_tutor === null || $id_ruangan === null) {
            throw new Exception('Kelas yang sudah memiliki jadwal aktif wajib memiliki Tutor dan Ruangan.');
        }
        foreach ($jadwalAktifRows as $ja) {
            $tAvailErr = jadwal_check_tutor_availability($tutorRow, $ja['hari'], $ja['jam_mulai'], $ja['jam_selesai']);
            if ($tAvailErr !== null) {
                throw new Exception($tAvailErr);
            }
            $jaTgl = !empty($ja['tanggal']) ? $ja['tanggal'] : null;

            $cekBT = $pdo->prepare("
                SELECT k2.nama_kelas, j2.tanggal
                FROM jadwal j2
                INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
                WHERE j2.status_jadwal = 'Aktif'
                  AND j2.id_kelas <> ?
                  AND j2.id_tutor = ?
                  AND (
                      (j2.tanggal IS NOT NULL AND ? IS NOT NULL AND j2.tanggal = ?)
                      OR ((j2.tanggal IS NULL OR ? IS NULL) AND j2.hari = ?)
                  )
                  AND j2.jam_mulai < ?
                  AND j2.jam_selesai > ?
                LIMIT 1
            ");
            $cekBT->execute([$id, $id_tutor, $jaTgl, $jaTgl, $jaTgl, $ja['hari'], $ja['jam_selesai'], $ja['jam_mulai']]);
            if ($bt = $cekBT->fetch(PDO::FETCH_ASSOC)) {
                $tglB = !empty($bt['tanggal']) ? " ({$bt['tanggal']})" : '';
                throw new Exception("Bentrok Tutor dengan kelas '{$bt['nama_kelas']}' pada {$ja['hari']}{$tglB} " . substr($ja['jam_mulai'], 0, 5) . ".");
            }

            $cekBR = $pdo->prepare("
                SELECT k2.nama_kelas, j2.tanggal
                FROM jadwal j2
                INNER JOIN kelas k2 ON k2.id_kelas = j2.id_kelas
                WHERE j2.status_jadwal = 'Aktif'
                  AND j2.id_kelas <> ?
                  AND j2.id_ruangan = ?
                  AND (
                      (j2.tanggal IS NOT NULL AND ? IS NOT NULL AND j2.tanggal = ?)
                      OR ((j2.tanggal IS NULL OR ? IS NULL) AND j2.hari = ?)
                  )
                  AND j2.jam_mulai < ?
                  AND j2.jam_selesai > ?
                LIMIT 1
            ");
            $cekBR->execute([$id, $id_ruangan, $jaTgl, $jaTgl, $jaTgl, $ja['hari'], $ja['jam_selesai'], $ja['jam_mulai']]);
            if ($br = $cekBR->fetch(PDO::FETCH_ASSOC)) {
                $tglB = !empty($br['tanggal']) ? " ({$br['tanggal']})" : '';
                throw new Exception("Bentrok Ruangan dengan kelas '{$br['nama_kelas']}' pada {$ja['hari']}{$tglB} " . substr($ja['jam_mulai'], 0, 5) . ".");
            }
        }
    }

    $stmt = $pdo->prepare("
        UPDATE kelas
        SET nama_kelas = :nama,
            id_paket = :paket,
            id_tutor = :tutor,
            id_ruangan = :ruangan,
            max_siswa = :max_siswa,
            status_kelas = :status_kelas
        WHERE id_kelas = :id
    ");

    $stmt->execute([
        ':nama' => $nama,
        ':paket' => $id_paket,
        ':tutor' => $id_tutor,
        ':ruangan' => $id_ruangan,
        ':max_siswa' => $max_siswa,
        ':status_kelas' => $status_kelas,
        ':id' => $id
    ]);

    // Sinkronkan jadwal aktif dengan perubahan tutor/ruangan/status kelas
    if ($status_kelas !== 'Aktif') {
        $pdo->prepare("UPDATE jadwal SET status_jadwal = 'Dibatalkan' WHERE id_kelas = ? AND status_jadwal = 'Aktif'")
            ->execute([$id]);
        $pdo->prepare("UPDATE kelas SET hari = NULL, jam_mulai = NULL, jam_selesai = NULL WHERE id_kelas = ?")
            ->execute([$id]);
        $pdo->prepare("UPDATE pendaftaran SET id_jadwal = NULL WHERE id_kelas = ?")
            ->execute([$id]);
    } elseif (!empty($jadwalAktifRows)) {
        $pdo->prepare("UPDATE jadwal SET id_tutor = ?, id_ruangan = ? WHERE id_kelas = ? AND status_jadwal = 'Aktif'")
            ->execute([$id_tutor, $id_ruangan, $id]);
    }

    $pdo->commit();
    set_flash('success', 'Data kelas berhasil diperbarui dan disinkronkan dengan jadwal.');

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal memperbarui kelas: ' . $e->getMessage());
}

header("Location: $redirect");
exit;
