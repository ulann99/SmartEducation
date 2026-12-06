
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
// 1. MENENTUKAN PERIODE ANALISIS
// ========================================

$periode = trim(
    $_POST['periode'] ??
    $_GET['periode'] ??
    'Semua Waktu'
);

$periode_valid = [
    'Semua Waktu',
    '3 Bulan Terakhir',
    '6 Bulan Terakhir',
    '1 Tahun Terakhir'
];

if (!in_array($periode, $periode_valid, true)) {
    $periode = 'Semua Waktu';
}


// ========================================
// 2. PROSES PERHITUNGAN RFM
// ========================================

try {
    $total_dianalisis = recalculate_rfm($pdo, $periode);

    set_flash(
        'success',
        'Analisis RFM berhasil diperbarui untuk periode "' .
        $periode .
        '". Total siswa dianalisis: ' .
        $total_dianalisis
    );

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
        urlencode($periode)
    )
);

exit;
