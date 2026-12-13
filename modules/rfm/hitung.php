
<?php
/**
 * ENGINE PERHITUNGAN ANALISIS RFM
 * SMART EDUCATION PAREPARE
 *
 * RECENCY:
 * Pembayaran terakhir yang berhasil dalam periode terpilih.
 * Jika tidak ada pembayaran pada periode tersebut, NULL.
 *
 * FREQUENCY:
 * Jumlah transaksi berhasil sesuai periode.
 *
 * MONETARY:
 * Total pembayaran berhasil sesuai periode.
 *
 * SEGMENTASI:
 * 8-9 = Pembayar Rutin
 * 5-7 = Perlu Pengingat
 * 3-4 = Berisiko
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/rfm_helper.php';

require_permission('rfm', 'manage');


// ========================================
// 1. MENENTUKAN & VALIDASI PERIODE ANALISIS
// ========================================

$periode = trim(
    $_POST['periode'] ??
    $_GET['periode'] ??
    'Semua Waktu'
);
$tanggal_awal = trim(
    $_POST['tanggal_awal'] ??
    $_GET['tanggal_awal'] ??
    ''
);
$tanggal_akhir = trim(
    $_POST['tanggal_akhir'] ??
    $_GET['tanggal_akhir'] ??
    ''
);

$redirect_periode = 'Semua Waktu';

// ========================================
// 2. PROSES PERHITUNGAN RFM
// ========================================

try {
    $resolved = rfm_resolve_period(
        $pdo,
        $periode,
        $tanggal_awal !== '' ? $tanggal_awal : null,
        $tanggal_akhir !== '' ? $tanggal_akhir : null
    );
    $redirect_periode = $resolved['periode_key'];

    $total_dianalisis = recalculate_rfm(
        $pdo,
        $periode,
        $tanggal_awal !== '' ? $tanggal_awal : null,
        $tanggal_akhir !== '' ? $tanggal_akhir : null
    );

    set_flash(
        'success',
        'Analisis RFM berhasil diperbarui untuk periode "' .
        $redirect_periode .
        '" (' . format_tanggal($resolved['start_date']) . ' s/d ' . format_tanggal($resolved['end_date']) . '). Total siswa dianalisis: ' .
        $total_dianalisis
    );

} catch (InvalidArgumentException $e) {
    set_flash('danger', $e->getMessage());
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    set_flash(
        'danger',
        'Gagal menghitung Analisis RFM: ' .
        $e->getMessage()
    );
}


// ========================================
// 3. KEMBALI KE HALAMAN ANALISIS RFM
// ========================================

header(
    'Location: ' .
    base_url(
        'modules/rfm/index.php?periode=' .
        urlencode($redirect_periode)
    )
);

exit;
