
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
// 2. FILTER TANGGAL PEMBAYARAN
// ========================================

$date_condition = '';

if ($periode === '3 Bulan Terakhir') {

    $date_condition = "
        AND pb.tanggal_bayar >= DATE_SUB(
            CURDATE(),
            INTERVAL 3 MONTH
        )
    ";

} elseif ($periode === '6 Bulan Terakhir') {

    $date_condition = "
        AND pb.tanggal_bayar >= DATE_SUB(
            CURDATE(),
            INTERVAL 6 MONTH
        )
    ";

} elseif ($periode === '1 Tahun Terakhir') {

    $date_condition = "
        AND pb.tanggal_bayar >= DATE_SUB(
            CURDATE(),
            INTERVAL 1 YEAR
        )
    ";

}


// ========================================
// 3. PROSES PERHITUNGAN RFM
// ========================================

try {

    // ========================================
    // MENGAMBIL DATA RFM SISWA
    // ========================================

    $sql = "

        SELECT
            s.id_siswa,
            s.nama_lengkap,

            -- RECENCY:
            -- Pembayaran terakhir yang berhasil
            -- dalam periode analisis terpilih.
            -- NULL jika tidak ada pembayaran.

            DATEDIFF(
                CURDATE(),
                riwayat.last_payment
            ) AS recency_days,

            -- FREQUENCY:
            -- Transaksi berhasil sesuai periode.

            COALESCE(
                periode.frequency_count,
                0
            ) AS frequency_count,

            -- MONETARY:
            -- Total pembayaran sesuai periode.

            COALESCE(
                periode.monetary_amount,
                0
            ) AS monetary_amount

        FROM siswa s


        -- ====================================
        -- SUBQUERY 1: RIWAYAT PEMBAYARAN
        -- SESUAI PERIODE ANALISIS
        -- ====================================

        LEFT JOIN (

            SELECT
                pd.id_siswa,

                MAX(pb.tanggal_bayar) AS last_payment

            FROM pendaftaran pd

            INNER JOIN pembayaran pb
                ON pd.id_pendaftaran = pb.id_pendaftaran

            WHERE pb.status_pembayaran = 'Berhasil'

            {$date_condition}

            GROUP BY pd.id_siswa

        ) riwayat

            ON s.id_siswa = riwayat.id_siswa


        -- ====================================
        -- SUBQUERY 2: TRANSAKSI SESUAI PERIODE
        -- ====================================

        LEFT JOIN (

            SELECT
                pd.id_siswa,

                COUNT(
                    pb.id_pembayaran
                ) AS frequency_count,

                COALESCE(
                    SUM(pb.jumlah_bayar),
                    0
                ) AS monetary_amount

            FROM pendaftaran pd

            INNER JOIN pembayaran pb
                ON pd.id_pendaftaran = pb.id_pendaftaran

            WHERE pb.status_pembayaran = 'Berhasil'

            {$date_condition}

            GROUP BY pd.id_siswa

        ) periode

            ON s.id_siswa = periode.id_siswa

        ORDER BY s.nama_lengkap ASC

    ";

    $stmt = $pdo->query($sql);

    $students_rfm = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // 4. MENYIAPKAN DATA MONETARY
    // ========================================

    /*
     * Hanya siswa dengan nominal pembayaran
     * positif yang digunakan untuk menentukan
     * batas kelompok Monetary.
     *
     * Siswa tanpa pembayaran mendapatkan skor 1.
     */

    $monetary_values = [];

    foreach ($students_rfm as $st) {

        $amount = (float) $st['monetary_amount'];

        if ($amount > 0) {

            $monetary_values[] = $amount;

        }

    }


    // ========================================
    // 5. MENENTUKAN BATAS KELOMPOK MONETARY
    // ========================================

    sort($monetary_values, SORT_NUMERIC);

    $jumlah_pembayar = count($monetary_values);

    $batas_monetary_1 = 0;

    $batas_monetary_2 = 0;

    if ($jumlah_pembayar >= 3) {

        /*
         * Membagi data menjadi tiga kelompok:
         *
         * Kelompok 1 = Sepertiga terbawah
         * Kelompok 2 = Sepertiga tengah
         * Kelompok 3 = Sepertiga teratas
         */

        $index_1 = (int) ceil(
            $jumlah_pembayar / 3
        ) - 1;

        $index_2 = (int) ceil(
            (2 * $jumlah_pembayar) / 3
        ) - 1;

        $batas_monetary_1 =
            $monetary_values[$index_1];

        $batas_monetary_2 =
            $monetary_values[$index_2];

    }


    // ========================================
    // 6. MEMULAI TRANSAKSI DATABASE
    // ========================================

    $pdo->beginTransaction();


    // ========================================
    // 7. MENGHAPUS HASIL ANALISIS PERIODE LAMA
    // ========================================

    $stmt_delete = $pdo->prepare("

        DELETE FROM analisis_rfm

        WHERE periode_analisis = :periode

    ");

    $stmt_delete->execute([

        ':periode' => $periode

    ]);


    // ========================================
    // 8. MENYIAPKAN QUERY PENYIMPANAN
    // ========================================

    $stmt_insert = $pdo->prepare("

        INSERT INTO analisis_rfm (

            id_siswa,
            periode_analisis,
            recency_days,
            frequency_count,
            monetary_amount,
            r_score,
            f_score,
            m_score,
            total_rfm_score,
            segmentasi,
            tanggal_analisis

        )

        VALUES (

            :id_siswa,
            :periode,
            :recency,
            :frequency,
            :monetary,
            :r_score,
            :f_score,
            :m_score,
            :total_score,
            :segmentasi,
            NOW()

        )

    ");


    // ========================================
    // 9. MENGHITUNG SKOR RFM SETIAP SISWA
    // ========================================

    foreach ($students_rfm as $st) {

        // RECENCY dapat bernilai NULL.

        $r_days = $st['recency_days'] !== null
            ? (int) $st['recency_days']
            : null;

        $f_count = (int) $st['frequency_count'];

        $m_amount = (float) $st['monetary_amount'];


        // ------------------------------------
        // RECENCY SCORE
        // ------------------------------------

        /*
         * Jika tidak ada pembayaran berhasil
         * dalam periode terpilih:
         * Recency NULL dan skor 1.
         *
         * Jika ada pembayaran dalam periode:
         * <= 30 hari = 3
         * <= 60 hari = 2
         * > 60 hari  = 1
         */

        if ($r_days === null) {

            $r_score = 1;

        } elseif ($r_days <= 30) {

            $r_score = 3;

        } elseif ($r_days <= 60) {

            $r_score = 2;

        } else {

            $r_score = 1;

        }


        // ------------------------------------
        // FREQUENCY SCORE
        // ------------------------------------

        /*
         * >= 4 transaksi = 3
         * 2-3 transaksi  = 2
         * 0-1 transaksi  = 1
         */

        if ($f_count >= 4) {

            $f_score = 3;

        } elseif ($f_count >= 2) {

            $f_score = 2;

        } else {

            $f_score = 1;

        }


        // ------------------------------------
        // MONETARY SCORE
        // ------------------------------------

        /*
         * Pembayaran 0 = skor 1.
         *
         * Jika pembayar positif kurang dari 3:
         * skor 2 untuk pembayar positif.
         *
         * Jika tersedia minimal 3 pembayar:
         * skor ditentukan berdasarkan distribusi
         * nominal pembayaran.
         */

        if ($m_amount <= 0) {

            $m_score = 1;

        } elseif ($jumlah_pembayar < 3) {

            $m_score = 2;

        } elseif ($m_amount <= $batas_monetary_1) {

            $m_score = 1;

        } elseif ($m_amount <= $batas_monetary_2) {

            $m_score = 2;

        } else {

            $m_score = 3;

        }


        // ------------------------------------
        // TOTAL SKOR RFM
        // ------------------------------------

        $total_rfm =
            $r_score +
            $f_score +
            $m_score;


        // ------------------------------------
        // SEGMENTASI SISWA
        // ------------------------------------

        if ($total_rfm >= 8) {

            $segment = 'Pembayar Rutin';

        } elseif ($total_rfm >= 5) {

            $segment = 'Perlu Pengingat';

        } else {

            $segment = 'Berisiko';

        }


        // ------------------------------------
        // MENYIMPAN HASIL ANALISIS
        // ------------------------------------

        $stmt_insert->execute([

            ':id_siswa' => $st['id_siswa'],

            ':periode' => $periode,

            ':recency' => $r_days,

            ':frequency' => $f_count,

            ':monetary' => $m_amount,

            ':r_score' => $r_score,

            ':f_score' => $f_score,

            ':m_score' => $m_score,

            ':total_score' => $total_rfm,

            ':segmentasi' => $segment

        ]);

    }


    // ========================================
    // 10. MENYIMPAN PERUBAHAN DATABASE
    // ========================================

    $pdo->commit();


    set_flash(

        'success',

        'Analisis RFM berhasil diperbarui untuk periode "' .
        $periode .
        '". Total siswa dianalisis: ' .
        count($students_rfm)

    );


} catch (Throwable $e) {


    // ========================================
    // ROLLBACK JIKA TERJADI KESALAHAN
    // ========================================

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
// 11. KEMBALI KE HALAMAN ANALISIS RFM
// ========================================

header(

    'Location: ' .

    base_url(

        'modules/rfm/index.php?periode=' .

        urlencode($periode)

    )

);

exit;
