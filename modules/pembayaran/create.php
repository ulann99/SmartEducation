<?php
/**
 * Create Pembayaran Action
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/rfm_helper.php';
require_permission('pembayaran', 'manage');

$redirect = base_url('modules/pembayaran/index.php?tab=kelola');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

$csrf_token = $_POST['csrf_token'] ?? '';
if (
    empty($_SESSION['csrf_pembayaran']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_pembayaran'], $csrf_token)
) {
    set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
    header('Location: ' . $redirect);
    exit;
}

$id_tagihan = filter_var($_POST['id_tagihan'] ?? null, FILTER_VALIDATE_INT);
$jumlah_bayar = (float)($_POST['jumlah_bayar'] ?? 0);
$tanggal_bayar = trim($_POST['tanggal_bayar'] ?? date('Y-m-d'));
$metode_pembayaran = trim($_POST['metode_pembayaran'] ?? 'Tunai');
$status_pembayaran = trim($_POST['status_pembayaran'] ?? 'Menunggu');
$keterangan = trim($_POST['keterangan'] ?? '');

$metode_valid = ['Tunai', 'Transfer Bank', 'QRIS'];
$status_valid = ['Menunggu', 'Berhasil', 'Ditolak'];

$tanggal_obj = DateTime::createFromFormat('Y-m-d', $tanggal_bayar);
$tanggal_valid = $tanggal_obj && $tanggal_obj->format('Y-m-d') === $tanggal_bayar;

if (
    !$id_tagihan ||
    $id_tagihan <= 0 ||
    $jumlah_bayar <= 0 ||
    !$tanggal_valid ||
    !in_array($metode_pembayaran, $metode_valid, true) ||
    !in_array($status_pembayaran, $status_valid, true)
) {
    set_flash('danger', 'Data pembayaran tidak valid. Pilih tagihan dan isi formulir dengan benar.');
    header('Location: ' . $redirect);
    exit;
}

$bukti_filename = null;

if (
    isset($_FILES['bukti_pembayaran']) &&
    $_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if ($_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_OK) {
        set_flash('danger', 'Upload bukti pembayaran gagal.');
        header('Location: ' . $redirect);
        exit;
    }

    $upload = upload_image($_FILES['bukti_pembayaran'], 'uploads');

    if (!$upload['success']) {
        set_flash('danger', $upload['message']);
        header('Location: ' . $redirect);
        exit;
    }

    $bukti_filename = $upload['filename'];
}

try {
    $pdo->beginTransaction();

    // Kunci data tagihan untuk mencegah pembayaran ganda
    $stmtTagihan = $pdo->prepare("
        SELECT
            t.id_tagihan,
            t.kode_tagihan,
            t.id_siswa,
            t.id_pendaftaran,
            t.jenis_tagihan,
            t.periode_tagihan,
            t.nominal,
            t.status_tagihan
        FROM tagihan t
        WHERE t.id_tagihan = :id_tagihan
        LIMIT 1
        FOR UPDATE
    ");
    $stmtTagihan->execute([':id_tagihan' => $id_tagihan]);
    $tagihan = $stmtTagihan->fetch(PDO::FETCH_ASSOC);

    if (!$tagihan) {
        throw new Exception('Data tagihan tidak ditemukan.');
    }

    if ($tagihan['status_tagihan'] !== 'Belum Dibayar') {
        throw new Exception(
            'Tagihan ' . $tagihan['kode_tagihan'] . ' berstatus "' .
            $tagihan['status_tagihan'] . '" sehingga tidak dapat dibayar ulang.'
        );
    }

    // Pastikan belum ada transaksi aktif/berhasil untuk tagihan ini
    $stmtDup = $pdo->prepare("
        SELECT id_pembayaran, status_pembayaran
        FROM pembayaran
        WHERE id_tagihan = :id_tagihan
          AND status_pembayaran IN ('Menunggu', 'Berhasil')
        LIMIT 1
    ");
    $stmtDup->execute([':id_tagihan' => $id_tagihan]);
    if ($stmtDup->fetch(PDO::FETCH_ASSOC)) {
        throw new Exception('Sudah terdapat transaksi pembayaran aktif/lunas untuk tagihan ini.');
    }

    // Pastikan nominal sesuai dengan tagihan
    if (abs($jumlah_bayar - (float)$tagihan['nominal']) > 0.01) {
        throw new Exception(
            'Nominal pembayaran (' . format_rupiah($jumlah_bayar) . ') harus sesuai dengan nominal tagihan (' .
            format_rupiah($tagihan['nominal']) . ').'
        );
    }

    $id_pendaftaran = (int)$tagihan['id_pendaftaran'];
    $id_siswa = (int)$tagihan['id_siswa'];
    $jenis_pembayaran = $tagihan['jenis_tagihan'];
    $kode_pembayaran = generate_entity_code($pdo, 'pembayaran');
    $verifier_id = in_array($status_pembayaran, ['Berhasil', 'Ditolak'], true) ? ((int)($_SESSION['user_id'] ?? 0) ?: null) : null;
    $verified_at = in_array($status_pembayaran, ['Berhasil', 'Ditolak'], true) ? date('Y-m-d H:i:s') : null;
    $alasan_tolak = ($status_pembayaran === 'Ditolak' && $keterangan !== '') ? $keterangan : null;

    $stmt = $pdo->prepare("
        INSERT INTO pembayaran (
            kode_pembayaran,
            id_tagihan,
            id_pendaftaran,
            id_siswa,
            jenis_pembayaran,
            jumlah_bayar,
            tanggal_bayar,
            metode_pembayaran,
            bukti_pembayaran,
            status_pembayaran,
            keterangan,
            alasan_penolakan,
            verified_by,
            verified_at
        ) VALUES (
            :kode_pembayaran,
            :id_tagihan,
            :id_pendaftaran,
            :id_siswa,
            :jenis_pembayaran,
            :jumlah_bayar,
            :tanggal_bayar,
            :metode_pembayaran,
            :bukti_pembayaran,
            :status_pembayaran,
            :keterangan,
            :alasan_penolakan,
            :verified_by,
            :verified_at
        )
    ");

    $stmt->execute([
        ':kode_pembayaran'   => $kode_pembayaran,
        ':id_tagihan'        => $id_tagihan,
        ':id_pendaftaran'    => $id_pendaftaran,
        ':id_siswa'          => $id_siswa,
        ':jenis_pembayaran'  => $jenis_pembayaran,
        ':jumlah_bayar'      => (float)$tagihan['nominal'],
        ':tanggal_bayar'     => $tanggal_bayar,
        ':metode_pembayaran' => $metode_pembayaran,
        ':bukti_pembayaran'  => $bukti_filename,
        ':status_pembayaran' => $status_pembayaran,
        ':keterangan'        => $keterangan !== '' ? $keterangan : null,
        ':alasan_penolakan'  => $alasan_tolak,
        ':verified_by'       => $verifier_id,
        ':verified_at'       => $verified_at
    ]);

    // Perbarui status tagihan sesuai status transaksi
    $status_tagihan_baru = 'Belum Dibayar';
    if ($status_pembayaran === 'Berhasil') {
        $status_tagihan_baru = 'Lunas';
    } elseif ($status_pembayaran === 'Menunggu') {
        $status_tagihan_baru = 'Menunggu Verifikasi';
    }

    $stmtUpdTagihan = $pdo->prepare("
        UPDATE tagihan
        SET status_tagihan = :status_tagihan
        WHERE id_tagihan = :id_tagihan
    ");
    $stmtUpdTagihan->execute([
        ':status_tagihan' => $status_tagihan_baru,
        ':id_tagihan' => $id_tagihan
    ]);

    // Jika pembayaran Pendaftaran berhasil, perbarui status pendaftaran menjadi Diterima
    if ($jenis_pembayaran === 'Pendaftaran' && $status_pembayaran === 'Berhasil') {
        $stmtUpdDaftar = $pdo->prepare("
            UPDATE pendaftaran
            SET status_pendaftaran = 'Diterima'
            WHERE id_pendaftaran = :id_pendaftaran
              AND status_pendaftaran = 'Menunggu'
        ");
        $stmtUpdDaftar->execute([':id_pendaftaran' => $id_pendaftaran]);
    }

    $newPayId = (int)$pdo->lastInsertId();
    notify_siswa(
        $pdo,
        $id_siswa,
        'Informasi Pembayaran (' . $status_pembayaran . ')',
        "Pembayaran {$jenis_pembayaran} untuk tagihan {$tagihan['kode_tagihan']} sebesar " . format_rupiah($tagihan['nominal']) . " ({$metode_pembayaran}) tercatat dengan status {$status_pembayaran}.",
        'pembayaran',
        'pembayaran',
        $newPayId,
        'pay_create_siswa_' . $newPayId,
        'portal_siswa/dashboard_siswa.php?menu=pembayaran'
    );
    if ($status_pembayaran === 'Menunggu') {
        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'verifikasi_pembayaran',
            'Pembayaran Perlu Diverifikasi',
            "Transaksi pembayaran tagihan {$tagihan['kode_tagihan']} sebesar " . format_rupiah($tagihan['nominal']) . " menunggu verifikasi.",
            'pembayaran',
            $newPayId,
            'pay_verify_' . $newPayId,
            'modules/pembayaran/index.php?tab=kelola'
        );
    }

    $pdo->commit();
    if ($status_pembayaran === 'Berhasil') {
        try {
            recalculate_rfm($pdo, 'Semua Waktu');
        } catch (Throwable $rfmEx) {
            error_log('RFM auto-sync after payment create failed: ' . $rfmEx->getMessage());
        }
    }
    set_flash('success', 'Data pembayaran untuk tagihan ' . $tagihan['kode_tagihan'] . ' berhasil dicatat.');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($bukti_filename !== null) {
        $path = BASEPATH . '/assets/images/uploads/' . basename($bukti_filename);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    set_flash('danger', 'Gagal menambahkan pembayaran: ' . $e->getMessage());
}

header('Location: ' . $redirect);
exit;
