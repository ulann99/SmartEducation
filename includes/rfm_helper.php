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
