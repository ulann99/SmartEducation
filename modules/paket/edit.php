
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
$durasi = trim($_POST['durasi'] ?? '1 Bulan');
$status = strtolower(trim($_POST['status'] ?? ''));
$deskripsi = trim($_POST['deskripsi'] ?? '');
$fasilitas = trim($_POST['fasilitas'] ?? '');

// Validasi jenjang sesuai enum database
$jenjang_valid = ['TK', 'SD', 'SMP', 'SMA', 'Semua'];

if (
    !$id ||
    $nama_paket === '' ||
    !in_array($jenjang, $jenjang_valid, true) ||
    $harga === '' ||
    !is_numeric($harga) ||
    (float) $harga <= 0 ||
    $durasi === '' ||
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
if (mb_strlen($durasi) > 50) {
    set_flash('danger', 'Durasi paket maksimal 50 karakter.');
    header('Location: ' . base_url('modules/paket/index.php'));
    exit;
}

try {
    $pdo->beginTransaction();

    // Periksa apakah paket tersedia
    $cek = $pdo->prepare("
        SELECT id_paket, nama_paket, harga, durasi, status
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
            durasi = :durasi,
            deskripsi = :deskripsi,
            fasilitas = :fasilitas,
            status = :status
        WHERE id_paket = :id
    ");

    $stmt->execute([
        ':nama' => $nama_paket,
        ':jenjang' => $jenjang,
        ':harga' => $harga,
        ':durasi' => $durasi,
        ':deskripsi' => $deskripsi !== '' ? $deskripsi : null,
        ':fasilitas' => $fasilitas !== '' ? $fasilitas : null,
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

    notify_role_users(
        $pdo,
        ['admin', 'superadmin'],
        'perubahan_data',
        'Perubahan Data Paket Belajar',
        "Paket belajar {$nama_paket} ({$jenjang}) diperbarui: " . format_rupiah($harga) . " / {$durasi}, status " . ($status === 'aktif' ? 'Aktif' : 'Tidak Aktif') . ".",
        'paket_belajar',
        (int)$id,
        'adm_paket_edit_' . $id . '_' . date('YmdHi'),
        'modules/paket/index.php'
    );

    if (
        abs((float)$paketLama['harga'] - (float)$harga) > 0.01 ||
        $paketLama['nama_paket'] !== $nama_paket ||
        $paketLama['status'] !== $status ||
        ($paketLama['durasi'] ?? '') !== $durasi
    ) {
        $stmtSiswaPaket = $pdo->prepare("
            SELECT DISTINCT id_siswa
            FROM pendaftaran
            WHERE id_paket = ?
              AND status_pendaftaran <> 'Ditolak'
        ");
        $stmtSiswaPaket->execute([$id]);
        foreach ($stmtSiswaPaket->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            notify_siswa(
                $pdo,
                (int)$sid,
                'Pembaruan Informasi Paket Belajar',
                "Paket {$nama_paket} telah diperbarui (" . format_rupiah($harga) . " / {$durasi}, status: " . ($status === 'aktif' ? 'Aktif' : 'Tidak Aktif') . ").",
                'paket',
                'paket_belajar',
                (int)$id,
                'siswa_paket_upd_' . $id . '_s' . (int)$sid . '_' . date('YmdHi'),
                'portal_siswa/dashboard_siswa.php?menu=paket'
            );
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
