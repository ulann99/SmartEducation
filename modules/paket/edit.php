
<?php
/**
 * EDIT PAKET BELAJAR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('paket', 'manage');

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Ambil data
$id = filter_var($_POST['id_paket'] ?? null, FILTER_VALIDATE_INT);
$nama_paket = trim($_POST['nama_paket'] ?? '');
$jenjang = trim($_POST['jenjang'] ?? '');
$harga = trim($_POST['harga'] ?? '');
$status = strtolower(trim($_POST['status'] ?? ''));
$deskripsi = trim($_POST['deskripsi'] ?? '');

// Validasi jenjang sesuai enum database
$jenjang_valid = ['TK', 'SD', 'SMP', 'SMA', 'Semua'];

if (
    !$id ||
    $nama_paket === '' ||
    !in_array($jenjang, $jenjang_valid, true) ||
    $harga === '' ||
    !is_numeric($harga) ||
    (float) $harga <= 0 ||
    !in_array($status, ['aktif', 'nonaktif'], true)
) {
    set_flash('danger', 'Data paket tidak valid. Periksa kembali isian Anda.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

// Validasi panjang nama
if (mb_strlen($nama_paket) > 100) {
    set_flash('danger', 'Nama paket maksimal 100 karakter.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

try {
    $pdo->beginTransaction();

    // Periksa apakah paket tersedia
    $cek = $pdo->prepare("
        SELECT id_paket, nama_paket, harga, status
        FROM paket_belajar
        WHERE id_paket = ?
        LIMIT 1
        FOR UPDATE
    ");

    $cek->execute([$id]);
    $paketLama = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$paketLama) {
        $pdo->rollBack();
        set_flash('danger', 'Paket belajar tidak ditemukan.');
        header('Location: ' . base_url('modules/paket/index.php'));
        exit;
    }

    // Update data paket
    $stmt = $pdo->prepare("
        UPDATE paket_belajar
        SET
            nama_paket = :nama,
            jenjang = :jenjang,
            harga = :harga,
            deskripsi = :deskripsi,
            status = :status
        WHERE id_paket = :id
    ");

    $stmt->execute([
        ':nama' => $nama_paket,
        ':jenjang' => $jenjang,
        ':harga' => $harga,
        ':deskripsi' => $deskripsi !== '' ? $deskripsi : null,
        ':status' => $status,
        ':id' => $id
    ]);

    $catatan = [];

    // Sinkronkan tagihan bulanan yang belum dibayar jika harga atau nama paket berubah
    if (abs((float)$paketLama['harga'] - (float)$harga) > 0.01 || $paketLama['nama_paket'] !== $nama_paket) {
        $stmtSyncTag = $pdo->prepare("
            UPDATE tagihan
            SET nominal = :harga,
                keterangan = CONCAT('Tagihan Bulanan (', periode_tagihan, ') - ', :nama_paket)
            WHERE id_paket = :id_paket
              AND jenis_tagihan = 'Bulanan'
              AND status_tagihan = 'Belum Dibayar'
        ");
        $stmtSyncTag->execute([
            ':harga'      => (float)$harga,
            ':nama_paket' => $nama_paket,
            ':id_paket'   => $id,
        ]);
        if ($stmtSyncTag->rowCount() > 0) {
            $catatan[] = $stmtSyncTag->rowCount() . ' tagihan bulanan belum dibayar ikut disinkronkan';
        }
    }

    // Sinkronkan jenis_program pada pendaftaran jika sifat paket berubah
    $progBaru = derive_program_by_paket($nama_paket);
    $pdo->prepare("
        UPDATE pendaftaran
        SET jenis_program = :program
        WHERE id_paket = :id_paket
          AND status_pendaftaran = 'Menunggu'
    ")->execute([
        ':program'  => $progBaru,
        ':id_paket' => $id,
    ]);

    if ($status === 'nonaktif') {
        $cekKelasAktif = $pdo->prepare("SELECT COUNT(*) FROM kelas WHERE id_paket = ? AND status_kelas = 'Aktif'");
        $cekKelasAktif->execute([$id]);
        $jmlKls = (int)$cekKelasAktif->fetchColumn();
        if ($jmlKls > 0) {
            $catatan[] = 'masih terdapat ' . $jmlKls . ' kelas aktif yang terhubung dengan paket ini';
        }
    }

    $pdo->commit();

    $msg = 'Paket belajar berhasil diperbarui.';
    if (!empty($catatan)) {
        $msg .= ' (' . implode('; ', $catatan) . ').';
    }
    set_flash('success', $msg);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Paket belajar gagal diperbarui. Silakan coba kembali.');
}

header('Location: ' . base_url('modules/paket/index.php'));
exit;
