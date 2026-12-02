<?php
/**
 * Delete Pembayaran Action
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_permission('pembayaran', 'manage');

$redirect = base_url('modules/pembayaran/index.php?tab=kelola');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Permintaan penghapusan tidak valid.');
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

$id_pembayaran = filter_var($_POST['id_pembayaran'] ?? null, FILTER_VALIDATE_INT);

if (!$id_pembayaran || $id_pembayaran <= 0) {
    set_flash('danger', 'ID pembayaran tidak valid.');
    header('Location: ' . $redirect);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_pembayaran, id_tagihan, status_pembayaran, bukti_pembayaran
        FROM pembayaran
        WHERE id_pembayaran = :id
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([':id' => $id_pembayaran]);
    $pembayaran = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pembayaran) {
        throw new Exception('Data pembayaran tidak ditemukan.');
    }

    if ($pembayaran['status_pembayaran'] === 'Berhasil') {
        throw new Exception('Pembayaran yang sudah Berhasil tidak dapat dihapus demi menjaga integritas riwayat transaksi.');
    }

    $id_tagihan = !empty($pembayaran['id_tagihan']) ? (int)$pembayaran['id_tagihan'] : 0;

    $hapus = $pdo->prepare("
        DELETE FROM pembayaran
        WHERE id_pembayaran = :id
    ");
    $hapus->execute([':id' => $id_pembayaran]);

    if ($id_tagihan > 0) {
        $stmtLain = $pdo->prepare("
            SELECT status_pembayaran
            FROM pembayaran
            WHERE id_tagihan = :id_tagihan
              AND status_pembayaran IN ('Berhasil', 'Menunggu')
            ORDER BY FIELD(status_pembayaran, 'Berhasil', 'Menunggu')
            LIMIT 1
        ");
        $stmtLain->execute([':id_tagihan' => $id_tagihan]);
        $lain = $stmtLain->fetch(PDO::FETCH_ASSOC);

        $status_tagihan_baru = 'Belum Dibayar';
        if ($lain) {
            $status_tagihan_baru = ($lain['status_pembayaran'] === 'Berhasil')
                ? 'Lunas'
                : 'Menunggu Verifikasi';
        }

        $pdo->prepare("
            UPDATE tagihan
            SET status_tagihan = :status_tagihan
            WHERE id_tagihan = :id_tagihan
              AND status_tagihan <> 'Dibatalkan'
        ")->execute([
            ':status_tagihan' => $status_tagihan_baru,
            ':id_tagihan' => $id_tagihan
        ]);
    }

    $pdo->commit();

    // Hapus file bukti jika memang tersimpan
    if (!empty($pembayaran['bukti_pembayaran'])) {
        $file_path = BASEPATH . '/assets/images/uploads/' . basename($pembayaran['bukti_pembayaran']);
        if (is_file($file_path)) {
            @unlink($file_path);
        }
    }

    set_flash('success', 'Data pembayaran berhasil dihapus dan status tagihan telah disinkronkan.');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal menghapus pembayaran: ' . $e->getMessage());
}

header('Location: ' . $redirect);
exit;
