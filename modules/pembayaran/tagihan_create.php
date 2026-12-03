<?php
/**
 * Create Tagihan (Invoice) Action
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_permission('pembayaran', 'manage');

$redirect = base_url('modules/pembayaran/index.php?tab=tagihan');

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

$id_pendaftaran = filter_var($_POST['id_pendaftaran'] ?? null, FILTER_VALIDATE_INT);
$jenis_tagihan = trim($_POST['jenis_tagihan'] ?? '');
$periode_input = trim($_POST['periode_tagihan'] ?? '');
$jatuh_tempo = trim($_POST['jatuh_tempo'] ?? '');

if (!$id_pendaftaran || $id_pendaftaran <= 0 || !in_array($jenis_tagihan, ['Pendaftaran', 'Bulanan'], true)) {
    set_flash('danger', 'Data pendaftaran atau jenis tagihan tidak valid.');
    header('Location: ' . $redirect);
    exit;
}

if ($jenis_tagihan === 'Pendaftaran') {
    $periode_tagihan = 'PENDAFTARAN';
} else {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode_input)) {
        set_flash('danger', 'Periode tagihan bulanan wajib berformat YYYY-MM (contoh: 2026-12).');
        header('Location: ' . $redirect);
        exit;
    }
    $periode_tagihan = $periode_input;
}

if ($jatuh_tempo === '') {
    $jatuh_tempo = date('Y-m-d', strtotime('+14 days'));
} else {
    $dt = DateTime::createFromFormat('Y-m-d', $jatuh_tempo);
    if (!$dt || $dt->format('Y-m-d') !== $jatuh_tempo) {
        set_flash('danger', 'Format tanggal jatuh tempo tidak valid.');
        header('Location: ' . $redirect);
        exit;
    }
}

try {
    $pdo->beginTransaction();

    $stmtDaftar = $pdo->prepare("
        SELECT
            pd.id_pendaftaran,
            pd.id_siswa,
            pd.id_paket,
            pd.biaya_pendaftaran,
            pd.status_pendaftaran,
            s.nama_lengkap,
            s.status_siswa,
            pk.harga AS harga_paket
        FROM pendaftaran pd
        INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
        INNER JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
        WHERE pd.id_pendaftaran = :id
        LIMIT 1
        FOR UPDATE
    ");
    $stmtDaftar->execute([':id' => $id_pendaftaran]);
    $daftar = $stmtDaftar->fetch(PDO::FETCH_ASSOC);

    if (!$daftar) {
        throw new Exception('Data pendaftaran siswa tidak ditemukan.');
    }

    if (($daftar['status_pendaftaran'] ?? '') === 'Ditolak') {
        throw new Exception('Pendaftaran berstatus Ditolak tidak dapat dibuatkan tagihan.');
    }

    if (($daftar['status_siswa'] ?? '') !== 'Aktif') {
        throw new Exception('Siswa berstatus Nonaktif tidak dapat dibuatkan tagihan baru.');
    }

    // Pastikan belum ada tagihan pada pendaftaran, jenis, dan periode yang sama
    $stmtCekDup = $pdo->prepare("
        SELECT id_tagihan, kode_tagihan, status_tagihan
        FROM tagihan
        WHERE id_pendaftaran = :id_pendaftaran
          AND jenis_tagihan = :jenis
          AND periode_tagihan = :periode
        LIMIT 1
    ");
    $stmtCekDup->execute([
        ':id_pendaftaran' => $id_pendaftaran,
        ':jenis' => $jenis_tagihan,
        ':periode' => $periode_tagihan
    ]);
    $existing = $stmtCekDup->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        if ($existing['status_tagihan'] === 'Dibatalkan') {
            // Aktifkan ulang tagihan yang pernah dibatalkan agar tidak melanggar unique key
            $nominal = ($jenis_tagihan === 'Pendaftaran')
                ? (float)$daftar['biaya_pendaftaran']
                : (float)$daftar['harga_paket'];

            if ($nominal <= 0) {
                throw new Exception('Nominal tagihan tidak valid.');
            }

            $stmtReactivate = $pdo->prepare("
                UPDATE tagihan
                SET
                    id_siswa = :id_siswa,
                    id_paket = :id_paket,
                    nominal = :nominal,
                    jatuh_tempo = :jatuh_tempo,
                    status_tagihan = 'Belum Dibayar'
                WHERE id_tagihan = :id_tagihan
            ");
            $stmtReactivate->execute([
                ':id_siswa' => (int)$daftar['id_siswa'],
                ':id_paket' => (int)$daftar['id_paket'],
                ':nominal' => $nominal,
                ':jatuh_tempo' => $jatuh_tempo,
                ':id_tagihan' => (int)$existing['id_tagihan']
            ]);

            $pdo->commit();
            set_flash('success', 'Tagihan ' . $existing['kode_tagihan'] . ' berhasil diaktifkan kembali.');
            header('Location: ' . $redirect);
            exit;
        }

        throw new Exception(
            'Tagihan ' . $jenis_tagihan . ' periode ' . $periode_tagihan .
            ' untuk siswa ini sudah ada (' . $existing['kode_tagihan'] . ' - ' . $existing['status_tagihan'] . ').'
        );
    }

    $nominal = ($jenis_tagihan === 'Pendaftaran')
        ? (float)$daftar['biaya_pendaftaran']
        : (float)$daftar['harga_paket'];

    if ($nominal <= 0) {
        throw new Exception('Nominal paket/pendaftaran tidak valid.');
    }

    $kode_tagihan = 'INV-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $stmtInsert = $pdo->prepare("
        INSERT INTO tagihan (
            kode_tagihan,
            id_siswa,
            id_pendaftaran,
            id_paket,
            jenis_tagihan,
            periode_tagihan,
            nominal,
            jatuh_tempo,
            status_tagihan
        ) VALUES (
            :kode,
            :id_siswa,
            :id_pendaftaran,
            :id_paket,
            :jenis,
            :periode,
            :nominal,
            :jatuh_tempo,
            'Belum Dibayar'
        )
    ");
    $stmtInsert->execute([
        ':kode' => $kode_tagihan,
        ':id_siswa' => (int)$daftar['id_siswa'],
        ':id_pendaftaran' => (int)$daftar['id_pendaftaran'],
        ':id_paket' => (int)$daftar['id_paket'],
        ':jenis' => $jenis_tagihan,
        ':periode' => $periode_tagihan,
        ':nominal' => $nominal,
        ':jatuh_tempo' => $jatuh_tempo
    ]);
    $newTagId = (int)$pdo->lastInsertId();

    notify_siswa(
        $pdo,
        (int)$daftar['id_siswa'],
        'Tagihan Pembayaran Baru (' . $kode_tagihan . ')',
        "Tagihan {$jenis_tagihan} periode {$periode_tagihan} sebesar " . format_rupiah($nominal) . " jatuh tempo " . format_tanggal($jatuh_tempo) . " telah diterbitkan.",
        'pembayaran',
        'tagihan',
        $newTagId,
        'tagihan_new_' . $newTagId,
        'portal_siswa/dashboard_siswa.php?menu=tagihan'
    );

    $pdo->commit();
    set_flash(
        'success',
        'Tagihan ' . $kode_tagihan . ' untuk ' . $daftar['nama_lengkap'] .
        ' (' . format_rupiah($nominal) . ') berhasil dibuat.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', $e->getMessage());
}

header('Location: ' . $redirect);
exit;
