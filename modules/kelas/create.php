
<?php
/**
 * TAMBAH KELAS
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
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

$nama = trim($_POST['nama_kelas'] ?? '');
$id_paket = !empty($_POST['id_paket']) ? (int)$_POST['id_paket'] : null;
$id_tutor = !empty($_POST['id_tutor']) ? (int)$_POST['id_tutor'] : null;
$id_ruangan = !empty($_POST['id_ruangan']) ? (int)$_POST['id_ruangan'] : null;
$max_siswa_in = filter_var($_POST['max_siswa'] ?? null, FILTER_VALIDATE_INT);

if ($nama === '' || mb_strlen($nama) > 100) {
    set_flash('danger', 'Nama kelas wajib diisi dan maksimal 100 karakter.');
    header("Location: $redirect");
    exit;
}

try {
    if ($id_paket === null) {
        throw new Exception('Paket belajar wajib dipilih agar kelas terhubung dengan paket dan jadwal.');
    }

    $cek = $pdo->prepare("
        SELECT id_paket, nama_paket FROM paket_belajar
        WHERE id_paket = ? AND LOWER(status) = 'aktif'
    ");
    $cek->execute([$id_paket]);
    $paketRow = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$paketRow) {
        throw new Exception('Paket belajar tidak tersedia atau tidak aktif.');
    }

    if ($id_tutor !== null) {
        $cek = $pdo->prepare("
            SELECT id_tutor FROM tutor
            WHERE id_tutor = ? AND status_tutor = 'Aktif'
        ");
        $cek->execute([$id_tutor]);

        if (!$cek->fetch()) {
            throw new Exception('Tutor tidak tersedia atau tidak aktif.');
        }
    }

    $kapasitasRuang = null;
    if ($id_ruangan !== null) {
        $cek = $pdo->prepare("
            SELECT id_ruangan, kapasitas FROM ruangan
            WHERE id_ruangan = ? AND status_ruangan = 'Aktif'
        ");
        $cek->execute([$id_ruangan]);
        $ruangRow = $cek->fetch(PDO::FETCH_ASSOC);

        if (!$ruangRow) {
            throw new Exception('Ruangan tidak tersedia atau tidak aktif.');
        }
        $kapasitasRuang = (int)$ruangRow['kapasitas'];
    }

    $max_siswa = ($max_siswa_in && $max_siswa_in > 0)
        ? $max_siswa_in
        : ($kapasitasRuang !== null ? $kapasitasRuang : (derive_program_by_paket($paketRow['nama_paket']) === 'Privat' ? 5 : 15));

    if ($kapasitasRuang !== null && $max_siswa > $kapasitasRuang) {
        throw new Exception("Maksimal siswa ({$max_siswa}) tidak boleh melebihi kapasitas ruangan ({$kapasitasRuang}).");
    }

    $pdo->beginTransaction();

    $kode_kelas = generate_entity_code($pdo, 'kelas');

    $stmt = $pdo->prepare("
        INSERT INTO kelas (kode_kelas, nama_kelas, id_paket, id_tutor, id_ruangan, max_siswa, status_kelas)
        VALUES (:kode, :nama, :paket, :tutor, :ruangan, :max_siswa, 'Aktif')
    ");

    $stmt->execute([
        ':kode' => $kode_kelas,
        ':nama' => $nama,
        ':paket' => $id_paket,
        ':tutor' => $id_tutor,
        ':ruangan' => $id_ruangan,
        ':max_siswa' => $max_siswa
    ]);

    $pdo->commit();

    set_flash('success', 'Kelas ' . $nama . ' (' . $kode_kelas . ') berhasil ditambahkan.');

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal menambahkan kelas: ' . $e->getMessage());
}

header("Location: $redirect");
exit;
