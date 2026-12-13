<?php
/**
 * RFM Helper - Shared calculation logic
 * SMART EDUCATION PAREPARE
 */

if (!function_exists('rfm_preset_periods')) {
    /**
     * Daftar periode analisis standar yang tersedia.
     */
    function rfm_preset_periods(): array
    {
        return [
            'Semua Waktu',
            '3 Bulan Terakhir',
            '6 Bulan Terakhir',
            '1 Tahun Terakhir',
        ];
    }
}

if (!function_exists('rfm_parse_date_ymd')) {
    /**
     * Memvalidasi tanggal format YYYY-MM-DD secara ketat.
     */
    function rfm_parse_date_ymd(?string $dateStr): ?DateTimeImmutable
    {
        if ($dateStr === null) {
            return null;
        }
        $clean = trim($dateStr);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $clean);
        if (!$dt || $dt->format('Y-m-d') !== $clean) {
            return null;
        }
        return $dt;
    }
}

if (!function_exists('rfm_resolve_period')) {
    /**
     * Memvalidasi dan menyelesaikan periode analisis menjadi rentang tanggal eksplisit [start_date, end_date].
     * Transaksi di masa depan (> hari ini) tidak pernah diikutsertakan.
     *
     * @throws InvalidArgumentException jika rentang tanggal kustom tidak valid
     */
    function rfm_resolve_period(
        PDO $pdo,
        string $periode = 'Semua Waktu',
        ?string $tanggal_awal = null,
        ?string $tanggal_akhir = null
    ): array {
        $todayStr = (string)($pdo->query("SELECT CURDATE()")->fetchColumn() ?: date('Y-m-d'));
        $todayDt  = rfm_parse_date_ymd($todayStr) ?: new DateTimeImmutable(date('Y-m-d'));
        $todayStr = $todayDt->format('Y-m-d');

        $periode = trim($periode);

        // Tangani format key rentang kustom "YYYY-MM-DD s/d YYYY-MM-DD"
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+s\/d\s+(\d{4}-\d{2}-\d{2})$/', $periode, $m)) {
            $tanggal_awal  = $m[1];
            $tanggal_akhir = $m[2];
            $periode       = 'Rentang Tanggal';
        }

        if ($periode === 'Rentang Tanggal') {
            $startDt = rfm_parse_date_ymd($tanggal_awal);
            $endDt   = rfm_parse_date_ymd($tanggal_akhir);

            if (!$startDt || !$endDt) {
                throw new InvalidArgumentException('Tanggal awal dan tanggal akhir periode analisis harus valid (format YYYY-MM-DD).');
            }
            if ($startDt > $endDt) {
                throw new InvalidArgumentException('Tanggal awal periode analisis tidak boleh lebih besar dari tanggal akhir.');
            }
            if ($startDt > $todayDt) {
                throw new InvalidArgumentException('Tanggal awal periode analisis tidak boleh berada di masa depan.');
            }
            if ($endDt > $todayDt) {
                throw new InvalidArgumentException('Tanggal akhir periode analisis tidak boleh melebihi hari ini (' . $todayStr . ').');
            }

            $startStr = $startDt->format('Y-m-d');
            $endStr   = $endDt->format('Y-m-d');
            $key      = $startStr . ' s/d ' . $endStr;

            return [
                'periode_key' => $key,
                'mode'        => 'Rentang Tanggal',
                'start_date'  => $startStr,
                'end_date'    => $endStr,
                'today'       => $todayStr,
                'is_custom'   => true,
            ];
        }

        if (!in_array($periode, rfm_preset_periods(), true)) {
            $periode = 'Semua Waktu';
        }

        $endStr = $todayStr;
        if ($periode === '3 Bulan Terakhir') {
            $startStr = $todayDt->modify('-3 months')->format('Y-m-d');
        } elseif ($periode === '6 Bulan Terakhir') {
            $startStr = $todayDt->modify('-6 months')->format('Y-m-d');
        } elseif ($periode === '1 Tahun Terakhir') {
            $startStr = $todayDt->modify('-1 year')->format('Y-m-d');
        } else {
            $stmtMin = $pdo->prepare("
                SELECT MIN(tanggal_bayar)
                FROM pembayaran
                WHERE status_pembayaran = 'Berhasil'
                  AND tanggal_bayar <= :today
            ");
            $stmtMin->execute([':today' => $todayStr]);
            $minPay = $stmtMin->fetchColumn();
            $minDt  = rfm_parse_date_ymd($minPay ? (string)$minPay : null);
            $startStr = ($minDt && $minDt <= $todayDt) ? $minDt->format('Y-m-d') : $todayStr;
        }

        return [
            'periode_key' => $periode,
            'mode'        => $periode,
            'start_date'  => $startStr,
            'end_date'    => $endStr,
            'today'       => $todayStr,
            'is_custom'   => false,
        ];
    }
}

if (!function_exists('rfm_normalize_period_key')) {
    /**
     * Memvalidasi string key periode yang disimpan di database (preset atau "YYYY-MM-DD s/d YYYY-MM-DD").
     */
    function rfm_normalize_period_key(?string $periode): string
    {
        $clean = trim((string)($periode ?? ''));
        if (in_array($clean, rfm_preset_periods(), true)) {
            return $clean;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+s\/d\s+(\d{4}-\d{2}-\d{2})$/', $clean, $m)) {
            $s = rfm_parse_date_ymd($m[1]);
            $e = rfm_parse_date_ymd($m[2]);
            if ($s && $e && $s <= $e) {
                return $s->format('Y-m-d') . ' s/d ' . $e->format('Y-m-d');
            }
        }
        return 'Semua Waktu';
    }
}

if (!function_exists('rfm_score_recency')) {
    /**
     * Menghitung skor Recency (1-3):
     * 0-30 hari => 3, 31-60 hari => 2, > 60 hari atau belum pernah membayar (null) => 1.
     */
    function rfm_score_recency(?int $recencyDays): int
    {
        if ($recencyDays === null) {
            return 1;
        }
        $days = max(0, $recencyDays);
        if ($days <= 30) {
            return 3;
        }
        if ($days <= 60) {
            return 2;
        }
        return 1;
    }
}

if (!function_exists('rfm_score_frequency')) {
    /**
     * Menghitung skor Frequency (1-3):
     * >= 4 transaksi => 3, 2-3 transaksi => 2, 0-1 transaksi => 1.
     */
    function rfm_score_frequency(int $frequencyCount): int
    {
        if ($frequencyCount >= 4) {
            return 3;
        }
        if ($frequencyCount >= 2) {
            return 2;
        }
        return 1;
    }
}

if (!function_exists('rfm_calculate_monetary_scores')) {
    /**
     * Menghitung skor Monetary (1-3) menggunakan metode Tertile (Midpoint-Rank Tertile).
     *
     * Aturan:
     * - Siswa tanpa pembayaran (nominal <= 0) selalu mendapat skor 1.
     * - Hanya siswa pembayar (nominal > 0) dalam periode yang sama yang membentuk distribusi Tertile.
     * - Jika jumlah pembayar < 3 atau seluruh pembayar memiliki nominal yang sama (min == max):
     *   - 1 pembayar atau semua bernominal sama => skor 2 (menengah/seragam, skor valid 1-3).
     *   - 2 pembayar bernominal berbeda => nominal lebih kecil skor 1, lebih besar skor 3.
     * - Untuk >= 3 pembayar dengan variasi nominal:
     *   Nilai kembar (ties) dikelompokkan pada rentang indeks [L, R] dan dinilai dengan posisi
     *   tengah peringkat p = (L + R + 1) / (2N):
     *     - p <= 1/3  (3*(L+R+1) <= 2*N) => skor 1 (Tertile terendah)
     *     - 1/3 < p < 2/3                => skor 2 (Tertile menengah)
     *     - p >= 2/3 (3*(L+R+1) >= 4*N)  => skor 3 (Tertile tertinggi)
     *
     * @param array<int|string, float|int|string> $monetaryByStudent
     * @return array<int|string, int>
     */
    function rfm_calculate_monetary_scores(array $monetaryByStudent): array
    {
        $scores = [];
        $payingAmounts = [];

        foreach ($monetaryByStudent as $key => $rawAmount) {
            $amount = round((float)$rawAmount, 2);
            if ($amount <= 0.0) {
                $scores[$key] = 1;
            } else {
                $payingAmounts[$key] = $amount;
            }
        }

        $n = count($payingAmounts);
        if ($n === 0) {
            return $scores;
        }

        $sorted = array_values($payingAmounts);
        sort($sorted, SORT_NUMERIC);

        $minVal = $sorted[0];
        $maxVal = $sorted[$n - 1];

        // Kasus 1 pembayar atau seluruh pembayar memiliki nominal identik
        if ($n === 1 || abs($maxVal - $minVal) < 0.005) {
            foreach ($payingAmounts as $key => $_) {
                $scores[$key] = 2;
            }
            return $scores;
        }

        // Bangun peta skor per nilai nominal unik dengan midpoint-rank tertile
        $scoreByAmountKey = [];
        $i = 0;
        while ($i < $n) {
            $val = $sorted[$i];
            $valKey = number_format($val, 2, '.', '');
            $j = $i;
            while ($j + 1 < $n && number_format($sorted[$j + 1], 2, '.', '') === $valKey) {
                $j++;
            }

            // L = $i, R = $j (0-based)
            $numerator = 3 * ($i + $j + 1);
            if ($numerator <= 2 * $n) {
                $scoreByAmountKey[$valKey] = 1;
            } elseif ($numerator < 4 * $n) {
                $scoreByAmountKey[$valKey] = 2;
            } else {
                $scoreByAmountKey[$valKey] = 3;
            }

            $i = $j + 1;
        }

        foreach ($payingAmounts as $key => $amount) {
            $valKey = number_format($amount, 2, '.', '');
            $scores[$key] = $scoreByAmountKey[$valKey] ?? 1;
        }

        return $scores;
    }
}

if (!function_exists('rfm_determine_segment')) {
    /**
     * Menentukan segmentasi siswa berdasarkan Total Skor RFM (rentang 3-9):
     * 8-9 => Pembayar Rutin, 5-7 => Perlu Pengingat, 3-4 => Berisiko.
     */
    function rfm_determine_segment(int $totalScore): string
    {
        if ($totalScore >= 8) {
            return 'Pembayar Rutin';
        }
        if ($totalScore >= 5) {
            return 'Perlu Pengingat';
        }
        return 'Berisiko';
    }
}

if (!function_exists('recalculate_rfm')) {
    /**
     * Menghitung ulang dan menyimpan hasil analisis RFM ke tabel analisis_rfm
     * untuk periode tertentu (hanya menghitung pembayaran berstatus 'Berhasil').
     *
     * @param PDO         $pdo
     * @param string      $periode       ('Semua Waktu' | '3 Bulan Terakhir' | '6 Bulan Terakhir' | '1 Tahun Terakhir' | 'Rentang Tanggal' | 'YYYY-MM-DD s/d YYYY-MM-DD')
     * @param string|null $tanggal_awal  Tanggal awal opsional (wajib jika $periode === 'Rentang Tanggal')
     * @param string|null $tanggal_akhir Tanggal akhir opsional (wajib jika $periode === 'Rentang Tanggal')
     * @return int Jumlah siswa yang diproses
     */
    function recalculate_rfm(
        PDO $pdo,
        string $periode = 'Semua Waktu',
        ?string $tanggal_awal = null,
        ?string $tanggal_akhir = null
    ): int {
        $resolved = rfm_resolve_period($pdo, $periode, $tanggal_awal, $tanggal_akhir);
        $periodeKey = $resolved['periode_key'];
        $startDate  = $resolved['start_date'];
        $endDate    = $resolved['end_date'];
        $todayDate  = $resolved['today'];

        // Pastikan seluruh komponen R, F, M memakai periode yang sama dan tidak menghitung transaksi masa depan
        $effectiveEndDate = ($endDate <= $todayDate) ? $endDate : $todayDate;

        $sql = "
            SELECT
                s.id_siswa,
                s.nama_lengkap,
                DATEDIFF(:end_ref, agg.last_payment) AS recency_days,
                COALESCE(agg.frequency_count, 0) AS frequency_count,
                COALESCE(agg.monetary_amount, 0) AS monetary_amount
            FROM siswa s
            LEFT JOIN (
                SELECT
                    COALESCE(NULLIF(pb.id_siswa, 0), pd.id_siswa) AS id_siswa,
                    MAX(pb.tanggal_bayar) AS last_payment,
                    COUNT(DISTINCT pb.id_pembayaran) AS frequency_count,
                    COALESCE(SUM(pb.jumlah_bayar), 0) AS monetary_amount
                FROM pembayaran pb
                LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
                WHERE pb.status_pembayaran = 'Berhasil'
                  AND pb.tanggal_bayar >= :start_date
                  AND pb.tanggal_bayar <= :end_date
                  AND pb.tanggal_bayar <= :today_date
                GROUP BY COALESCE(NULLIF(pb.id_siswa, 0), pd.id_siswa)
            ) agg ON s.id_siswa = agg.id_siswa
            ORDER BY s.nama_lengkap ASC
        ";

        $stmtFetch = $pdo->prepare($sql);
        $stmtFetch->execute([
            ':end_ref'    => $effectiveEndDate,
            ':start_date' => $startDate,
            ':end_date'   => $effectiveEndDate,
            ':today_date' => $todayDate,
        ]);
        $students_rfm = $stmtFetch->fetchAll(PDO::FETCH_ASSOC);

        $monetaryMap = [];
        foreach ($students_rfm as $st) {
            $monetaryMap[(int)$st['id_siswa']] = (float)$st['monetary_amount'];
        }
        $monetaryScores = rfm_calculate_monetary_scores($monetaryMap);

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stmt_delete = $pdo->prepare("
                DELETE FROM analisis_rfm
                WHERE periode_analisis = :periode
            ");
            $stmt_delete->execute([':periode' => $periodeKey]);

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
                $sid      = (int)$st['id_siswa'];
                $r_days   = $st['recency_days'] !== null ? max(0, (int)$st['recency_days']) : null;
                $f_count  = max(0, (int)$st['frequency_count']);
                $m_amount = max(0.0, round((float)$st['monetary_amount'], 2));

                $r_score   = rfm_score_recency($r_days);
                $f_score   = rfm_score_frequency($f_count);
                $m_score   = $monetaryScores[$sid] ?? 1;
                $total_rfm = $r_score + $f_score + $m_score;
                $segment   = rfm_determine_segment($total_rfm);

                $stmt_insert->execute([
                    ':id_siswa'    => $sid,
                    ':periode'     => $periodeKey,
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

if (!function_exists('rfm_sync_all_periods')) {
    /**
     * Menyinkronkan ulang 'Semua Waktu' serta seluruh periode standar yang sudah ada
     * di tabel analisis_rfm ketika terjadi perubahan data pembayaran.
     */
    function rfm_sync_all_periods(PDO $pdo): void
    {
        $periodsToSync = ['Semua Waktu'];
        $existing = $pdo->query("SELECT DISTINCT periode_analisis FROM analisis_rfm")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($existing as $p) {
            $pStr = trim((string)$p);
            if (in_array($pStr, rfm_preset_periods(), true) && !in_array($pStr, $periodsToSync, true)) {
                $periodsToSync[] = $pStr;
            }
        }
        foreach ($periodsToSync as $per) {
            recalculate_rfm($pdo, $per);
        }
    }
}

if (!function_exists('rfm_record_action')) {
    /**
     * Menyimpan riwayat tindakan Admin pada segmentasi RFM ke tabel rfm_tindak_lanjut.
     * Tidak pernah mengubah skor RFM di analisis_rfm.
     */
    function rfm_record_action(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare("
            INSERT INTO rfm_tindak_lanjut (
                id_siswa,
                id_admin,
                id_pendaftaran,
                id_paket_terkait,
                periode_analisis,
                segmen_saat_tindakan,
                kategori_tindakan,
                tanggal_tindakan,
                jenis_tindakan,
                status_tindakan,
                hasil_komunikasi,
                catatan,
                jumlah_tagihan_saat_itu,
                total_nominal_saat_itu,
                id_notifikasi
            ) VALUES (
                :id_siswa,
                :id_admin,
                :id_pendaftaran,
                :id_paket_terkait,
                :periode_analisis,
                :segmen_saat_tindakan,
                :kategori_tindakan,
                :tanggal_tindakan,
                :jenis_tindakan,
                :status_tindakan,
                :hasil_komunikasi,
                :catatan,
                :jumlah_tagihan_saat_itu,
                :total_nominal_saat_itu,
                :id_notifikasi
            )
        ");

        $stmt->execute([
            ':id_siswa'                => (int)$data['id_siswa'],
            ':id_admin'                => !empty($data['id_admin']) ? (int)$data['id_admin'] : null,
            ':id_pendaftaran'          => !empty($data['id_pendaftaran']) ? (int)$data['id_pendaftaran'] : null,
            ':id_paket_terkait'        => !empty($data['id_paket_terkait']) ? (int)$data['id_paket_terkait'] : null,
            ':periode_analisis'        => (string)($data['periode_analisis'] ?? 'Semua Waktu'),
            ':segmen_saat_tindakan'    => (string)($data['segmen_saat_tindakan'] ?? '-'),
            ':kategori_tindakan'       => (string)$data['kategori_tindakan'],
            ':tanggal_tindakan'        => (string)($data['tanggal_tindakan'] ?? date('Y-m-d H:i:s')),
            ':jenis_tindakan'          => mb_substr(trim((string)$data['jenis_tindakan']), 0, 150),
            ':status_tindakan'         => mb_substr(trim((string)$data['status_tindakan']), 0, 50),
            ':hasil_komunikasi'        => isset($data['hasil_komunikasi']) && trim((string)$data['hasil_komunikasi']) !== '' ? trim((string)$data['hasil_komunikasi']) : null,
            ':catatan'                 => isset($data['catatan']) && trim((string)$data['catatan']) !== '' ? trim((string)$data['catatan']) : null,
            ':jumlah_tagihan_saat_itu' => (int)($data['jumlah_tagihan_saat_itu'] ?? 0),
            ':total_nominal_saat_itu'  => (float)($data['total_nominal_saat_itu'] ?? 0),
            ':id_notifikasi'           => !empty($data['id_notifikasi']) ? (int)$data['id_notifikasi'] : null,
        ]);

        return (int)$pdo->lastInsertId();
    }
}

if (!function_exists('rfm_update_action_status')) {
    /**
     * Memperbarui status dan hasil komunikasi/catatan pada tindakan RFM yang sudah tercatat.
     */
    function rfm_update_action_status(
        PDO $pdo,
        int $id_tindak_lanjut,
        string $status_tindakan,
        ?string $hasil_komunikasi = null,
        ?string $catatan = null,
        ?int $id_admin = null
    ): bool {
        $stmt = $pdo->prepare("
            UPDATE rfm_tindak_lanjut
            SET
                status_tindakan = :status_tindakan,
                hasil_komunikasi = COALESCE(NULLIF(:hasil_komunikasi, ''), hasil_komunikasi),
                catatan = CASE WHEN :catatan_set = 1 THEN :catatan ELSE catatan END,
                id_admin = COALESCE(:id_admin, id_admin)
            WHERE id_tindak_lanjut = :id_tl
        ");

        $catClean = $catatan !== null ? trim($catatan) : '';
        $stmt->execute([
            ':status_tindakan'  => mb_substr(trim($status_tindakan), 0, 50),
            ':hasil_komunikasi' => $hasil_komunikasi !== null ? trim($hasil_komunikasi) : '',
            ':catatan_set'      => $catClean !== '' ? 1 : 0,
            ':catatan'          => $catClean !== '' ? $catClean : null,
            ':id_admin'         => $id_admin ?: null,
            ':id_tl'            => $id_tindak_lanjut,
        ]);

        return $stmt->rowCount() > 0;
    }
}

if (!function_exists('rfm_get_student_actions_map')) {
    /**
     * Mengambil riwayat seluruh tindakan Admin untuk sekumpulan siswa dari rfm_tindak_lanjut.
     */
    function rfm_get_student_actions_map(PDO $pdo, array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT
                tl.*,
                COALESCE(u.nama_lengkap, u.username, 'Admin') AS nama_admin,
                pk.nama_paket AS nama_paket_terkait,
                pk.jenjang AS jenjang_paket_terkait
            FROM rfm_tindak_lanjut tl
            LEFT JOIN users u ON u.id = tl.id_admin
            LEFT JOIN paket_belajar pk ON pk.id_paket = tl.id_paket_terkait
            WHERE tl.id_siswa IN ($placeholders)
            ORDER BY tl.tanggal_tindakan DESC, tl.id_tindak_lanjut DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($ids);

        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $sid = (int)$row['id_siswa'];
            $grouped[$sid][] = $row;
        }

        return $grouped;
    }
}

if (!function_exists('rfm_get_student_evaluations_map')) {
    /**
     * Evaluasi hasil tindakan RFM per siswa berdasarkan data pembayaran & pendaftaran nyata di database:
     * 1. Apakah siswa kembali melakukan pembayaran setelah diberikan pengingat / tindak lanjut.
     * 2. Apakah siswa melanjutkan paket belajarnya.
     * 3. Ringkasan status tindak lanjut terbaru.
     */
    function rfm_get_student_evaluations_map(PDO $pdo, array $studentIds, array $actionsByStudent): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // Ambil status siswa & pendaftaran aktif/terbaru
        $stmtReg = $pdo->prepare("
            SELECT
                s.id_siswa,
                s.status_siswa,
                pd.id_pendaftaran,
                pd.nomor_registrasi,
                pd.id_paket,
                pd.status_pendaftaran,
                pd.tanggal_pendaftaran,
                pd.created_at AS reg_created_at,
                pk.nama_paket,
                pk.jenjang AS jenjang_paket
            FROM siswa s
            LEFT JOIN pendaftaran pd ON pd.id_siswa = s.id_siswa
            LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
            WHERE s.id_siswa IN ($placeholders)
            ORDER BY s.id_siswa ASC, pd.id_pendaftaran DESC
        ");
        $stmtReg->execute($ids);
        $regsByStudent = [];
        $siswaStatusMap = [];
        foreach ($stmtReg->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sid = (int)$r['id_siswa'];
            $siswaStatusMap[$sid] = $r['status_siswa'] ?? 'Aktif';
            if (!empty($r['id_pendaftaran'])) {
                $regsByStudent[$sid][] = $r;
            }
        }

        // Ambil seluruh pembayaran berhasil untuk siswa terkait
        $stmtPay = $pdo->prepare("
            SELECT
                pb.id_pembayaran,
                COALESCE(pb.id_siswa, pd.id_siswa) AS id_siswa,
                pb.jumlah_bayar,
                pb.tanggal_bayar,
                pb.metode_pembayaran,
                pb.jenis_pembayaran,
                pb.verified_at,
                pb.created_at
            FROM pembayaran pb
            LEFT JOIN pendaftaran pd ON pd.id_pendaftaran = pb.id_pendaftaran
            WHERE pb.status_pembayaran = 'Berhasil'
              AND COALESCE(pb.id_siswa, pd.id_siswa) IN ($placeholders)
            ORDER BY pb.tanggal_bayar DESC, pb.id_pembayaran DESC
        ");
        $stmtPay->execute($ids);
        $paysByStudent = [];
        foreach ($stmtPay->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $sid = (int)$p['id_siswa'];
            $paysByStudent[$sid][] = $p;
        }

        $evaluations = [];
        foreach ($ids as $sid) {
            $actions = $actionsByStudent[$sid] ?? [];
            $regs = $regsByStudent[$sid] ?? [];
            $pays = $paysByStudent[$sid] ?? [];
            $statusSiswa = $siswaStatusMap[$sid] ?? 'Aktif';

            $totalActions = count($actions);
            $latestAction = $actions[0] ?? null;
            $earliestAction = $totalActions > 0 ? $actions[$totalActions - 1] : null;
            $belumSelesaiCount = 0;
            $sudahDitawarkan = false;
            $latestPenawaranStatus = null;

            foreach ($actions as $act) {
                if (($act['status_tindakan'] ?? '') === 'Belum Selesai') {
                    $belumSelesaiCount++;
                }
                if (($act['kategori_tindakan'] ?? '') === 'penawaran_perpanjangan') {
                    $sudahDitawarkan = true;
                    if ($latestPenawaranStatus === null) {
                        $latestPenawaranStatus = $act['status_tindakan'];
                    }
                }
            }

            // Evaluasi 1: Pembayaran kembali setelah tindakan (pengingat atau tindak lanjut)
            $bayarKembaliCount = 0;
            $bayarKembaliTotal = 0.0;
            $bayarKembaliTerakhir = null;

            if ($earliestAction) {
                $actionTs = strtotime((string)$earliestAction['tanggal_tindakan']);
                $actionDate = date('Y-m-d', $actionTs);

                foreach ($pays as $pay) {
                    $payCreatedTs = !empty($pay['created_at']) ? strtotime((string)$pay['created_at']) : 0;
                    $payDate = (string)($pay['tanggal_bayar'] ?? '');
                    if (($payCreatedTs > 0 && $payCreatedTs >= $actionTs) || ($payDate !== '' && $payDate > $actionDate)) {
                        $bayarKembaliCount++;
                        $bayarKembaliTotal += (float)$pay['jumlah_bayar'];
                        if ($bayarKembaliTerakhir === null) {
                            $bayarKembaliTerakhir = $pay;
                        }
                    }
                }
            }

            // Evaluasi 2: Kelanjutan paket belajar
            $paketAktifList = [];
            $paketBaruSetelahTindakan = null;
            $firstTs = $earliestAction ? strtotime((string)$earliestAction['tanggal_tindakan']) : 0;

            foreach ($regs as $rg) {
                if (($rg['status_pendaftaran'] ?? '') === 'Diterima') {
                    $paketAktifList[] = $rg['nama_paket'];
                }
                if ($firstTs > 0 && in_array($rg['status_pendaftaran'] ?? '', ['Diterima', 'Menunggu'], true)) {
                    $regTs = !empty($rg['reg_created_at']) ? strtotime((string)$rg['reg_created_at']) : 0;
                    if ($regTs >= $firstTs && $paketBaruSetelahTindakan === null) {
                        $paketBaruSetelahTindakan = $rg;
                    }
                }
            }

            if ($paketBaruSetelahTindakan !== null || $latestPenawaranStatus === 'Melanjutkan') {
                $statusKelanjutan = 'Melanjutkan Paket';
                $badgeKelanjutan = 'success';
                $detailKelanjutan = $paketBaruSetelahTindakan
                    ? ('Daftar paket ' . $paketBaruSetelahTindakan['nama_paket'] . ' (' . $paketBaruSetelahTindakan['nomor_registrasi'] . ')')
                    : 'Dikonfirmasi melanjutkan paket belajar';
            } elseif ($latestPenawaranStatus === 'Tidak Melanjutkan' || $statusSiswa !== 'Aktif') {
                $statusKelanjutan = 'Tidak Melanjutkan';
                $badgeKelanjutan = 'danger';
                $detailKelanjutan = $statusSiswa !== 'Aktif' ? 'Status siswa Nonaktif' : 'Siswa/orang tua memilih tidak melanjutkan';
            } elseif (!empty($paketAktifList)) {
                $statusKelanjutan = 'Aktif Belajar';
                $badgeKelanjutan = 'info';
                $detailKelanjutan = 'Aktif pada paket: ' . implode(', ', array_unique($paketAktifList));
            } else {
                $statusKelanjutan = 'Belum Konfirmasi';
                $badgeKelanjutan = 'warning';
                $detailKelanjutan = 'Belum ada paket aktif yang terkonfirmasi';
            }

            $evaluations[$sid] = [
                'total_actions'            => $totalActions,
                'belum_selesai_count'      => $belumSelesaiCount,
                'sudah_ditawarkan'         => $sudahDitawarkan,
                'latest_penawaran_status'  => $latestPenawaranStatus,
                'latest_action'            => $latestAction,
                'has_paid_after_action'    => $bayarKembaliCount > 0,
                'bayar_kembali_count'      => $bayarKembaliCount,
                'bayar_kembali_total'      => $bayarKembaliTotal,
                'bayar_kembali_terakhir'   => $bayarKembaliTerakhir,
                'status_kelanjutan'        => $statusKelanjutan,
                'badge_kelanjutan'         => $badgeKelanjutan,
                'detail_kelanjutan'        => $detailKelanjutan,
            ];
        }

        return $evaluations;
    }
}
