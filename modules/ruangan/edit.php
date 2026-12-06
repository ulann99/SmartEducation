
<?php
/**
 * EDIT DATA RUANGAN
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('ruangan', 'manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/ruangan/index.php'));
    exit;
}

// VALIDASI CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . base_url('modules/ruangan/index.php'));
    exit;
}

// AMBIL DATA FORM
$id = filter_var($_POST['id_ruangan'] ?? null, FILTER_VALIDATE_INT);
$nama_ruangan = trim($_POST['nama_ruangan'] ?? '');
$kapasitas = filter_var($_POST['kapasitas'] ?? null, FILTER_VALIDATE_INT);
$lokasi = trim($_POST['lokasi'] ?? '');
$fasilitas = trim($_POST['fasilitas'] ?? '');
$status = $_POST['status_ruangan'] ?? '';

// VALIDASI INPUT
if (
    !$id ||
    $nama_ruangan === '' ||
    $lokasi === '' ||
    $kapasitas === false ||
    $kapasitas === null ||
    $kapasitas < 1 ||
    !in_array($status, ['Aktif', 'Non-Aktif'], true)
) {
    set_flash('danger', 'Data ruangan tidak valid. Periksa kembali isian Anda.');
    header('Location: ' . base_url('modules/ruangan/index.php'));
    exit;
}

// BATAS KARAKTER
if (mb_strlen($nama_ruangan) > 100 || mb_strlen($lokasi) > 150) {
    set_flash('danger', 'Nama ruangan maksimal 100 karakter dan lokasi maksimal 150 karakter.');
    header('Location: ' . base_url('modules/ruangan/index.php'));
    exit;
}

try {

    // PERIKSA DATA RUANGAN
    $cek = $pdo->prepare("
        SELECT id_ruangan
        FROM ruangan
        WHERE id_ruangan = ?
    ");

    $cek->execute([$id]);

    if (!$cek->fetch()) {
        set_flash('danger', 'Data ruangan tidak ditemukan.');
        header('Location: ' . base_url('modules/ruangan/index.php'));
        exit;
    }

    // Validasi kapasitas terhadap jumlah siswa pada kelas/jadwal yang memakai ruangan ini
    $stmtMaxTerisi = $pdo->prepare("
        SELECT k.nama_kelas, COUNT(ak.id_anggota) AS terisi
        FROM kelas k
        LEFT JOIN anggota_kelas ak ON ak.id_kelas = k.id_kelas
        LEFT JOIN jadwal j ON j.id_kelas = k.id_kelas AND j.status_jadwal = 'Aktif'
        WHERE (k.id_ruangan = :id1 OR j.id_ruangan = :id2)
          AND k.status_kelas = 'Aktif'
        GROUP BY k.id_kelas, k.nama_kelas
        HAVING terisi > :kapasitas
        LIMIT 1
    ");
    $stmtMaxTerisi->execute([
        ':id1'       => $id,
        ':id2'       => $id,
        ':kapasitas' => $kapasitas,
    ]);
    if ($overRow = $stmtMaxTerisi->fetch(PDO::FETCH_ASSOC)) {
        set_flash('danger', 'Kapasitas ruangan tidak boleh lebih kecil dari jumlah siswa aktif pada kelas ' . $overRow['nama_kelas'] . ' (' . (int)$overRow['terisi'] . ' siswa).');
        header('Location: ' . base_url('modules/ruangan/index.php'));
        exit;
    }

    // Cegah menonaktifkan ruangan yang masih dipakai pada jadwal aktif
    if ($status !== 'Aktif') {
        $stmtJadwalPakai = $pdo->prepare("
            SELECT COUNT(*) FROM jadwal
            WHERE id_ruangan = ? AND status_jadwal = 'Aktif'
        ");
        $stmtJadwalPakai->execute([$id]);
        if ((int)$stmtJadwalPakai->fetchColumn() > 0) {
            set_flash('danger', 'Ruangan tidak dapat dinonaktifkan karena masih digunakan pada jadwal aktif.');
            header('Location: ' . base_url('modules/ruangan/index.php'));
            exit;
        }
    }

    // UPDATE DATA
    $stmt = $pdo->prepare("
        UPDATE ruangan
        SET
            nama_ruangan = :nama,
            kapasitas = :kapasitas,
            lokasi = :lokasi,
            fasilitas = :fasilitas,
            status_ruangan = :status
        WHERE id_ruangan = :id
    ");

    $stmt->execute([
        ':nama' => $nama_ruangan,
        ':kapasitas' => $kapasitas,
        ':lokasi' => $lokasi,
        ':fasilitas' => $fasilitas !== '' ? $fasilitas : null,
        ':status' => $status,
        ':id' => $id
    ]);

    set_flash('success', 'Data ruangan berhasil diperbarui.');

} catch (PDOException $e) {

    set_flash('danger', 'Data ruangan gagal diperbarui. Periksa kembali data Anda.');
}

header('Location: ' . base_url('modules/ruangan/index.php'));
exit;
