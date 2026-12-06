<?php
/**
 * Verify Pembayaran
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
$status_pembayaran = trim($_POST['status_pembayaran'] ?? '');
$keterangan = trim($_POST['keterangan'] ?? '');

if (
    !$id_pembayaran ||
    $id_pembayaran <= 0 ||
    !in_array($status_pembayaran, ['Berhasil', 'Ditolak'], true)
) {
    set_flash('danger', 'Data pembayaran atau status tidak valid.');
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
    $pembayaran = $cek->fetch(PDO::FETCH_ASSOC);

    if (!$pembayaran) {
        throw new Exception('Data pembayaran tidak ditemukan.');
    }

    if ($pembayaran['status_pembayaran'] !== 'Menunggu') {
        throw new Exception('Pembayaran ini sudah diproses sebelumnya.');
    }

    $id_tagihan = !empty($pembayaran['id_tagihan']) ? (int)$pembayaran['id_tagihan'] : 0;

    if ($id_tagihan > 0 && $status_pembayaran === 'Berhasil') {
        // Kunci tagihan dan cegah verifikasi ganda jika sudah lunas
        $stmtTag = $pdo->prepare("
            SELECT id_tagihan, status_tagihan
            FROM tagihan
            WHERE id_tagihan = :id_tagihan
            LIMIT 1
            FOR UPDATE
        ");
        $stmtTag->execute([':id_tagihan' => $id_tagihan]);
        $tagihan = $stmtTag->fetch(PDO::FETCH_ASSOC);

        if ($tagihan && $tagihan['status_tagihan'] === 'Lunas') {
            throw new Exception('Tagihan terkait sudah berstatus Lunas.');
        }

        $stmtOther = $pdo->prepare("
            SELECT COUNT(*)
            FROM pembayaran
            WHERE id_tagihan = :id_tagihan
              AND status_pembayaran = 'Berhasil'
              AND id_pembayaran <> :id_pembayaran
        ");
        $stmtOther->execute([
            ':id_tagihan' => $id_tagihan,
            ':id_pembayaran' => $id_pembayaran
        ]);
        if ((int)$stmtOther->fetchColumn() > 0) {
            throw new Exception('Sudah ada transaksi Berhasil lain untuk tagihan ini.');
        }
    }

    $verifier_id = (int)($_SESSION['user_id'] ?? 0) ?: null;
    $alasan_tolak = ($status_pembayaran === 'Ditolak' && $keterangan !== '') ? $keterangan : null;

    $stmt = $pdo->prepare("
        UPDATE pembayaran
        SET
            status_pembayaran = :status,
            keterangan = :keterangan,
            alasan_penolakan = :alasan_penolakan,
            verified_by = :verified_by,
            verified_at = NOW()
        WHERE id_pembayaran = :id
    ");

    $stmt->execute([
        ':status' => $status_pembayaran,
        ':keterangan' => $keterangan !== '' ? $keterangan : null,
        ':alasan_penolakan' => $alasan_tolak,
        ':verified_by' => $verifier_id,
        ':id' => $id_pembayaran
    ]);

    if ($id_tagihan > 0) {
        if ($status_pembayaran === 'Berhasil') {
            $pdo->prepare("
                UPDATE tagihan
                SET status_tagihan = 'Lunas'
                WHERE id_tagihan = :id_tagihan
            ")->execute([':id_tagihan' => $id_tagihan]);
        } else {
            // Cek jika ada transaksi Menunggu/Berhasil lain sebelum mengembalikan ke Belum Dibayar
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
            ")->execute([
                ':status_tagihan' => $status_tagihan_baru,
                ':id_tagihan' => $id_tagihan
            ]);
        }
    }

    // Jika jenis pembayaran Pendaftaran berhasil diverifikasi, aktifkan status pendaftaran
    if ($status_pembayaran === 'Berhasil' && ($pembayaran['jenis_pembayaran'] ?? '') === 'Pendaftaran') {
        $pdo->prepare("
            UPDATE pendaftaran
            SET status_pendaftaran = 'Diterima'
            WHERE id_pendaftaran = :id_pendaftaran
              AND status_pendaftaran = 'Menunggu'
        ")->execute([':id_pendaftaran' => (int)$pembayaran['id_pendaftaran']]);
    }

    // Kirim notifikasi status pembayaran ke siswa & admin/superadmin
    $stmtInfoPay = $pdo->prepare("
        SELECT COALESCE(pb.id_siswa, pd.id_siswa) AS id_siswa, pb.jumlah_bayar, s.nama_lengkap, t.kode_tagihan
        FROM pembayaran pb
        LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
        LEFT JOIN siswa s ON s.id_siswa = COALESCE(pb.id_siswa, pd.id_siswa)
        LEFT JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
        WHERE pb.id_pembayaran = :id
        LIMIT 1
    ");
    $stmtInfoPay->execute([':id' => $id_pembayaran]);
    $payInfo = $stmtInfoPay->fetch(PDO::FETCH_ASSOC);
    if ($payInfo && !empty($payInfo['id_siswa'])) {
        $kodeTag = !empty($payInfo['kode_tagihan']) ? " ({$payInfo['kode_tagihan']})" : '';
        notify_siswa(
            $pdo,
            (int)$payInfo['id_siswa'],
            'Status Pembayaran: ' . $status_pembayaran,
            "Pembayaran {$pembayaran['jenis_pembayaran']}{$kodeTag} sebesar " . format_rupiah($payInfo['jumlah_bayar']) . " telah diverifikasi dengan status {$status_pembayaran}." . ($keterangan !== '' ? " Catatan: {$keterangan}" : ''),
            'pembayaran',
            'pembayaran',
            (int)$id_pembayaran,
            'pay_verify_res_' . $id_pembayaran . '_' . strtolower($status_pembayaran),
            'portal_siswa/dashboard_siswa.php?menu=pembayaran'
        );
        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'pembayaran',
            'Verifikasi Pembayaran: ' . $status_pembayaran,
            "Pembayaran {$payInfo['nama_lengkap']}{$kodeTag} sebesar " . format_rupiah($payInfo['jumlah_bayar']) . " diverifikasi menjadi {$status_pembayaran}.",
            'pembayaran',
            (int)$id_pembayaran,
            'adm_pay_verify_' . $id_pembayaran . '_' . strtolower($status_pembayaran),
            'modules/pembayaran/index.php?tab=riwayat'
        );
    }

    $pdo->commit();

    if ($status_pembayaran === 'Berhasil') {
        try {
            recalculate_rfm($pdo, 'Semua Waktu');
        } catch (Throwable $rfmEx) {
            error_log('RFM auto-sync after payment verify failed: ' . $rfmEx->getMessage());
        }
    }

    set_flash(
        'success',
        'Status pembayaran berhasil diverifikasi menjadi ' . $status_pembayaran . '.'
    );

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal memverifikasi pembayaran: ' . $e->getMessage());
}

header('Location: ' . $redirect);
exit;
