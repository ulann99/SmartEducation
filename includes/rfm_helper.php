<?php
/**
 * RFM Helper - Shared calculation logic
 * SMART EDUCATION PAREPARE
 */

if (!function_exists('recalculate_rfm')) {
    /**
     * Menghitung ulang dan menyimpan hasil analisis RFM ke tabel analisis_rfm
     * untuk periode tertentu (hanya menghitung pembayaran berstatus 'Berhasil').
     *
     * @param PDO    $pdo
     * @param string $periode ('Semua Waktu' | '3 Bulan Terakhir' | '6 Bulan Terakhir' | '1 Tahun Terakhir')
     * @return int Jumlah siswa yang diproses
     */
    function recalculate_rfm(PDO $pdo, string $periode = 'Semua Waktu'): int
    {
        $periode_valid = [
            'Semua Waktu',
            '3 Bulan Terakhir',
            '6 Bulan Terakhir',
            '1 Tahun Terakhir',
        ];

        if (!in_array($periode, $periode_valid, true)) {
            $periode = 'Semua Waktu';
        }

        $date_condition = '';
        if ($periode === '3 Bulan Terakhir') {
            $date_condition = " AND pb.tanggal_bayar >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH) ";
        } elseif ($periode === '6 Bulan Terakhir') {
            $date_condition = " AND pb.tanggal_bayar >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) ";
        } elseif ($periode === '1 Tahun Terakhir') {
            $date_condition = " AND pb.tanggal_bayar >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR) ";
        }

        $sql = "
            SELECT
                s.id_siswa,
                s.nama_lengkap,
                DATEDIFF(CURDATE(), riwayat.last_payment) AS recency_days,
                COALESCE(periode.frequency_count, 0) AS frequency_count,
                COALESCE(periode.monetary_amount, 0) AS monetary_amount
            FROM siswa s
            LEFT JOIN (
                SELECT
                    COALESCE(pd.id_siswa, pb.id_siswa) AS id_siswa,
                    MAX(pb.tanggal_bayar) AS last_payment
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                WHERE pb.status_pembayaran = 'Berhasil'
                {$date_condition}
                GROUP BY COALESCE(pd.id_siswa, pb.id_siswa)
            ) riwayat ON s.id_siswa = riwayat.id_siswa
            LEFT JOIN (
                SELECT
                    COALESCE(pd.id_siswa, pb.id_siswa) AS id_siswa,
                    COUNT(pb.id_pembayaran) AS frequency_count,
                    COALESCE(SUM(pb.jumlah_bayar), 0) AS monetary_amount
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                WHERE pb.status_pembayaran = 'Berhasil'
                {$date_condition}
                GROUP BY COALESCE(pd.id_siswa, pb.id_siswa)
            ) periode ON s.id_siswa = periode.id_siswa
            ORDER BY s.nama_lengkap ASC
        ";

        $students_rfm = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $monetary_values = [];
        foreach ($students_rfm as $st) {
            $amount = (float)$st['monetary_amount'];
            if ($amount > 0) {
                $monetary_values[] = $amount;
            }
        }

        sort($monetary_values, SORT_NUMERIC);
        $jumlah_pembayar  = count($monetary_values);
        $batas_monetary_1 = 0;
        $batas_monetary_2 = 0;

        if ($jumlah_pembayar >= 3) {
            $index_1          = (int)ceil($jumlah_pembayar / 3) - 1;
            $index_2          = (int)ceil((2 * $jumlah_pembayar) / 3) - 1;
            $batas_monetary_1 = $monetary_values[$index_1];
            $batas_monetary_2 = $monetary_values[$index_2];
        }

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stmt_delete = $pdo->prepare("
                DELETE FROM analisis_rfm
                WHERE periode_analisis = :periode
            ");
            $stmt_delete->execute([':periode' => $periode]);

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
                ) VALUES (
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

            foreach ($students_rfm as $st) {
                $r_days   = $st['recency_days'] !== null ? (int)$st['recency_days'] : null;
                $f_count  = (int)$st['frequency_count'];
                $m_amount = (float)$st['monetary_amount'];

                if ($r_days === null) {
                    $r_score = 1;
                } elseif ($r_days <= 30) {
                    $r_score = 3;
                } elseif ($r_days <= 60) {
                    $r_score = 2;
                } else {
                    $r_score = 1;
                }

                if ($f_count >= 4) {
                    $f_score = 3;
                } elseif ($f_count >= 2) {
                    $f_score = 2;
                } else {
                    $f_score = 1;
                }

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

                $total_rfm = $r_score + $f_score + $m_score;

                if ($total_rfm >= 8) {
                    $segment = 'Pembayar Rutin';
                } elseif ($total_rfm >= 5) {
                    $segment = 'Perlu Pengingat';
                } else {
                    $segment = 'Berisiko';
                }

                $stmt_insert->execute([
                    ':id_siswa'    => (int)$st['id_siswa'],
                    ':periode'     => $periode,
                    ':recency'     => $r_days,
                    ':frequency'   => $f_count,
                    ':monetary'    => $m_amount,
                    ':r_score'     => $r_score,
                    ':f_score'     => $f_score,
                    ':m_score'     => $m_score,
                    ':total_score' => $total_rfm,
                    ':segmentasi'  => $segment,
                ]);
            }

            if ($ownTx) {
                $pdo->commit();
            }

            return count($students_rfm);
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
