<?php
/**
 * Edit Pembayaran Action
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

$id_pembayaran = filter_var($_POST['id_pembayaran'] ?? null, FILTER_VALIDATE_INT);
$jumlah_bayar = (float)($_POST['jumlah_bayar'] ?? 0);
$tanggal_bayar = trim($_POST['tanggal_bayar'] ?? '');
$metode_pembayaran = trim($_POST['metode_pembayaran'] ?? '');
$status_pembayaran = trim($_POST['status_pembayaran'] ?? '');
$keterangan = trim($_POST['keterangan'] ?? '');

$metode_valid = ['Tunai', 'Transfer Bank', 'QRIS'];
$status_valid = ['Menunggu', 'Berhasil', 'Ditolak'];

$tanggal_obj = DateTime::createFromFormat('Y-m-d', $tanggal_bayar);
$tanggal_valid = $tanggal_obj && $tanggal_obj->format('Y-m-d') === $tanggal_bayar;

if (
    !$id_pembayaran ||
    $id_pembayaran <= 0 ||
    $jumlah_bayar <= 0 ||
    !$tanggal_valid ||
    !in_array($metode_pembayaran, $metode_valid, true) ||
    !in_array($status_pembayaran, $status_valid, true)
) {
    set_flash('danger', 'Data pembayaran tidak valid.');
    header('Location: ' . $redirect);
    exit;
}

try {
    $pdo->beginTransaction();

    $cek = $pdo->prepare("
        SELECT id_pembayaran, id_tagihan, id_pendaftaran, jenis_pembayaran, status_pembayaran
        FROM pembayaran
        WHERE id_pembayaran = :id
        LIMIT 1
        FOR UPDATE
    ");
    $cek->execute([':id' => $id_pembayaran]);
    $existing = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        throw new Exception('Data pembayaran tidak ditemukan.');
    }

    if ($existing['status_pembayaran'] === 'Berhasil') {
        throw new Exception('Transaksi yang sudah Berhasil diverifikasi tidak dapat diubah untuk menjaga konsistensi keuangan.');
    }

    $id_tagihan = !empty($existing['id_tagihan']) ? (int)$existing['id_tagihan'] : 0;
    $jenis_pembayaran = $existing['jenis_pembayaran'];

    if ($id_tagihan > 0) {
        $stmtTag = $pdo->prepare("
            SELECT id_tagihan, jenis_tagihan, nominal, status_tagihan
            FROM tagihan
            WHERE id_tagihan = :id_tagihan
            LIMIT 1
            FOR UPDATE
        ");
        $stmtTag->execute([':id_tagihan' => $id_tagihan]);
        $tagihan = $stmtTag->fetch(PDO::FETCH_ASSOC);

        if ($tagihan) {
            if (abs($jumlah_bayar - (float)$tagihan['nominal']) > 0.01) {
                throw new Exception(
                    'Nominal pembayaran harus sesuai dengan tagihan (' .
                    format_rupiah($tagihan['nominal']) . ').'
                );
            }
            $jenis_pembayaran = $tagihan['jenis_tagihan'];

            if ($status_pembayaran === 'Berhasil') {
                $stmtDup = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM pembayaran
                    WHERE id_tagihan = :id_tagihan
                      AND status_pembayaran = 'Berhasil'
                      AND id_pembayaran <> :id_pembayaran
                ");
                $stmtDup->execute([
                    ':id_tagihan' => $id_tagihan,
                    ':id_pembayaran' => $id_pembayaran
                ]);
                if ((int)$stmtDup->fetchColumn() > 0) {
                    throw new Exception('Tagihan ini sudah memiliki pembayaran Berhasil lain.');
                }
            }
        }
    }

    $verifier_id = in_array($status_pembayaran, ['Berhasil', 'Ditolak'], true) ? ((int)($_SESSION['user_id'] ?? 0) ?: null) : null;
    $verified_at = in_array($status_pembayaran, ['Berhasil', 'Ditolak'], true) ? date('Y-m-d H:i:s') : null;
    $alasan_tolak = ($status_pembayaran === 'Ditolak' && $keterangan !== '') ? $keterangan : null;

    $stmt = $pdo->prepare("
        UPDATE pembayaran SET
            jenis_pembayaran = :jenis_pembayaran,
            jumlah_bayar = :jumlah_bayar,
            tanggal_bayar = :tanggal_bayar,
            metode_pembayaran = :metode_pembayaran,
            status_pembayaran = :status_pembayaran,
            keterangan = :keterangan,
            alasan_penolakan = :alasan_penolakan,
            verified_by = :verified_by,
            verified_at = :verified_at
        WHERE id_pembayaran = :id_pembayaran
    ");

    $stmt->execute([
        ':jenis_pembayaran' => $jenis_pembayaran,
        ':jumlah_bayar' => $jumlah_bayar,
        ':tanggal_bayar' => $tanggal_bayar,
        ':metode_pembayaran' => $metode_pembayaran,
        ':status_pembayaran' => $status_pembayaran,
        ':keterangan' => $keterangan !== '' ? $keterangan : null,
        ':alasan_penolakan' => $alasan_tolak,
        ':verified_by' => $verifier_id,
        ':verified_at' => $verified_at,
        ':id_pembayaran' => $id_pembayaran
    ]);

    if ($id_tagihan > 0) {
        $status_tagihan_baru = 'Belum Dibayar';
        if ($status_pembayaran === 'Berhasil') {
            $status_tagihan_baru = 'Lunas';
        } elseif ($status_pembayaran === 'Menunggu') {
            $status_tagihan_baru = 'Menunggu Verifikasi';
        } else {
            $stmtAktifLain = $pdo->prepare("
                SELECT status_pembayaran
                FROM pembayaran
                WHERE id_tagihan = :id_tagihan
                  AND id_pembayaran <> :id_pembayaran
                  AND status_pembayaran IN ('Berhasil', 'Menunggu')
                ORDER BY FIELD(status_pembayaran, 'Berhasil', 'Menunggu')
                LIMIT 1
            ");
            $stmtAktifLain->execute([
                ':id_tagihan' => $id_tagihan,
                ':id_pembayaran' => $id_pembayaran
            ]);
            $lain = $stmtAktifLain->fetch(PDO::FETCH_ASSOC);
            if ($lain) {
                $status_tagihan_baru = ($lain['status_pembayaran'] === 'Berhasil')
                    ? 'Lunas'
                    : 'Menunggu Verifikasi';
            }
        }

        $pdo->prepare("
            UPDATE tagihan
            SET status_tagihan = :status_tagihan
            WHERE id_tagihan = :id_tagihan
        ")->execute([
            ':status_tagihan' => $status_tagihan_baru,
            ':id_tagihan' => $id_tagihan
        ]);
    }

    if ($status_pembayaran === 'Berhasil' && $jenis_pembayaran === 'Pendaftaran') {
        $pdo->prepare("
            UPDATE pendaftaran
            SET status_pendaftaran = 'Diterima'
            WHERE id_pendaftaran = :id_pendaftaran
              AND status_pendaftaran = 'Menunggu'
        ")->execute([':id_pendaftaran' => (int)$existing['id_pendaftaran']]);
    }

    $pdo->commit();
    if ($status_pembayaran === 'Berhasil' || ($existing['status_pembayaran'] ?? '') === 'Berhasil') {
        try {
            recalculate_rfm($pdo, 'Semua Waktu');
        } catch (Throwable $rfmEx) {
            error_log('RFM auto-sync after payment edit failed: ' . $rfmEx->getMessage());
        }
    }
    set_flash('success', 'Data pembayaran berhasil diperbarui.');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal memperbarui pembayaran: ' . $e->getMessage());
}

header('Location: ' . $redirect);
exit;
