<?php
/**
 * Shared Paket Belajar Query Helper
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__));
}

require_once __DIR__ . '/../config/helper.php';

/**
 * Normalisasi jenjang pendidikan resmi sistem (TK, SD, SMP, SMA).
 */
function normalize_jenjang_pendidikan($jenjang): string {
    $norm = strtoupper(trim((string)$jenjang));
    return in_array($norm, ['TK', 'SD', 'SMP', 'SMA'], true) ? $norm : '';
}

/**
 * Ambil jenjang pendidikan siswa langsung dari database (tabel siswa).
 */
function get_student_jenjang_from_db(PDO $pdo, int $id_siswa): string {
    if ($id_siswa <= 0) {
        return '';
    }
    $stmt = $pdo->prepare("SELECT jenjang FROM siswa WHERE id_siswa = :id_siswa LIMIT 1");
    $stmt->execute([':id_siswa' => $id_siswa]);
    return normalize_jenjang_pendidikan($stmt->fetchColumn() ?: '');
}

/**
 * Periksa apakah jenjang paket belajar cocok dengan jenjang pendidikan siswa.
 * Siswa TK hanya boleh TK, SD hanya SD, SMP hanya SMP, SMA hanya SMA.
 */
function is_paket_allowed_for_student_jenjang(string $studentJenjang, string $paketJenjang): bool {
    $normStudent = normalize_jenjang_pendidikan($studentJenjang);
    if ($normStudent === '') {
        return false;
    }
    $normPaket = strtoupper(trim($paketJenjang));
    return $normPaket === $normStudent;
}

/**
 * Ambil daftar paket belajar aktif yang sesuai dengan jenjang pendidikan siswa.
 */
function get_paket_tersedia_by_jenjang(PDO $pdo, string $jenjang): array {
    $normJenjang = normalize_jenjang_pendidikan($jenjang);
    if ($normJenjang === '') {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM paket_belajar
        WHERE LOWER(status) = 'aktif'
          AND UPPER(TRIM(jenjang)) = :jenjang
        ORDER BY nama_paket ASC, id_paket ASC
    ");
    $stmt->execute([':jenjang' => $normJenjang]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Ambil peta pilihan jadwal kelas aktif yang tersedia per paket khusus untuk jenjang tertentu.
 */
function get_jadwal_select_map_for_jenjang(PDO $pdo, string $jenjang): array {
    $normJenjang = normalize_jenjang_pendidikan($jenjang);
    if ($normJenjang === '') {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            j.id_jadwal, k.id_paket, k.nama_kelas, j.hari, j.jam_mulai, j.jam_selesai,
            t.nama_tutor, r.nama_ruangan, r.kapasitas, k.max_siswa,
            (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS terisi
        FROM kelas k
        INNER JOIN jadwal j
            ON j.id_jadwal = (
                SELECT ja.id_jadwal
                FROM jadwal ja
                WHERE ja.id_kelas = k.id_kelas
                  AND ja.status_jadwal = 'Aktif'
                ORDER BY (ja.tanggal IS NULL) ASC, ja.tanggal ASC, ja.id_jadwal ASC
                LIMIT 1
            )
        INNER JOIN paket_belajar pb ON pb.id_paket = k.id_paket
            AND LOWER(pb.status) = 'aktif'
            AND UPPER(TRIM(pb.jenjang)) = :jenjang
        LEFT JOIN tutor t ON t.id_tutor = j.id_tutor
        LEFT JOIN ruangan r ON r.id_ruangan = j.id_ruangan
        WHERE k.status_kelas = 'Aktif'
          AND (t.id_tutor IS NULL OR t.status_tutor = 'Aktif')
          AND (r.id_ruangan IS NULL OR r.status_ruangan = 'Aktif')
        ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC
    ");
    $stmt->execute([':jenjang' => $normJenjang]);

    $jadwalSelectMap = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $jr) {
        $pidJ = (int)$jr['id_paket'];
        $kapJ = (int)($jr['kapasitas'] ?? 0);
        $maxJ = (int)($jr['max_siswa'] ?? 0);
        if ($maxJ > 0 && ($kapJ <= 0 || $maxJ < $kapJ)) {
            $kapJ = $maxJ;
        }
        $sisaK = $kapJ > 0 ? max(0, $kapJ - (int)$jr['terisi']) : 99;
        $jadwalSelectMap[$pidJ][] = [
            'id_jadwal'    => (int)$jr['id_jadwal'],
            'nama_kelas'   => $jr['nama_kelas'],
            'hari'         => $jr['hari'],
            'jam'          => substr((string)$jr['jam_mulai'], 0, 5) . ' - ' . substr((string)$jr['jam_selesai'], 0, 5) . ' WITA',
            'nama_tutor'   => $jr['nama_tutor'] ?? '-',
            'nama_ruangan' => $jr['nama_ruangan'] ?? '-',
            'sisa_kuota'   => $sisaK,
        ];
    }

    return $jadwalSelectMap;
}

/**
 * Ambil peta kelas & jadwal aktif per id_paket langsung dari MySQL.
 */
function get_jadwal_by_paket_map(PDO $pdo): array {
    $jadwal_by_paket = [];
    $stmt = $pdo->query("
        SELECT
            k.id_paket,
            k.id_kelas,
            k.kode_kelas,
            k.nama_kelas,
            k.id_tutor,
            k.id_ruangan,
            j.id_jadwal,
            j.kode_jadwal,
            j.hari,
            j.jam_mulai,
            j.jam_selesai,
            j.status_jadwal,
            t.nama_tutor,
            t.status_tutor,
            r.nama_ruangan,
            r.kapasitas,
            r.status_ruangan,
            k.max_siswa,
            (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS terisi,
            (
                SELECT jx.status_jadwal
                FROM jadwal jx
                WHERE jx.id_kelas = k.id_kelas
                ORDER BY FIELD(jx.status_jadwal, 'Aktif', 'Selesai', 'Dibatalkan'), jx.id_jadwal DESC
                LIMIT 1
            ) AS latest_status_jadwal,
            (
                SELECT jx.keterangan
                FROM jadwal jx
                WHERE jx.id_kelas = k.id_kelas
                ORDER BY FIELD(jx.status_jadwal, 'Aktif', 'Selesai', 'Dibatalkan'), jx.id_jadwal DESC
                LIMIT 1
            ) AS latest_keterangan
        FROM kelas k
        LEFT JOIN jadwal j
            ON j.id_jadwal = (
                SELECT ja.id_jadwal
                FROM jadwal ja
                WHERE ja.id_kelas = k.id_kelas
                  AND ja.status_jadwal = 'Aktif'
                ORDER BY ja.id_jadwal ASC
                LIMIT 1
            )
        LEFT JOIN tutor t ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
        LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
        WHERE k.status_kelas = 'Aktif'
        ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC, k.id_kelas ASC
    ");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $jp) {
        $pid = (int)($jp['id_paket'] ?? 0);
        if ($pid > 0) {
            $jadwal_by_paket[$pid][] = $jp;
        }
    }
    return $jadwal_by_paket;
}

/**
 * Ambil detail pendaftaran & penempatan kelas/jadwal resmi yang sah untuk sekumpulan siswa.
 * Penempatan kelas, tutor, jadwal, dan ruangan HANYA dimuat apabila:
 * 1) status_pendaftaran = 'Diterima'
 * 2) kelas berstatus 'Aktif' dan memiliki id_paket yang sama dengan pendaftaran
 * 3) siswa benar-benar terdaftar sebagai anggota_kelas pada kelas tersebut
 */
function get_student_pendaftaran_details(PDO $pdo, array $studentIds): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT
            pd.id_pendaftaran,
            pd.nomor_registrasi,
            pd.id_siswa,
            pd.id_paket,
            k.id_kelas AS resolved_id_kelas,
            CASE
                WHEN pd.status_pendaftaran = 'Diterima' AND k.id_kelas IS NOT NULL THEN j.id_jadwal
                ELSE NULL
            END AS id_jadwal,
            pd.tanggal_pendaftaran,
            pd.periode,
            pd.jenis_program,
            pd.pilihan_hari,
            pd.pilihan_jam,
            pd.biaya_pendaftaran,
            pd.status_pendaftaran,
            pd.bukti_siswa_aktif,
            pd.status_dokumen,
            pd.alasan_penolakan_dokumen,
            pd.verified_by,
            pd.verified_at,
            pb.kode_paket,
            pb.nama_paket,
            pb.jenjang,
            pb.jenjang AS jenjang_paket,
            pb.harga,
            pb.durasi,
            pb.deskripsi,
            pb.fasilitas,
            pb.status AS status_paket,
            k.id_kelas AS id_kelas,
            k.nama_kelas,
            k.kode_kelas,
            j.id_jadwal AS active_id_jadwal,
            j.kode_jadwal,
            j.hari AS jadwal_hari,
            j.jam_mulai,
            j.jam_selesai,
            t.nama_tutor,
            r.nama_ruangan,
            r.lokasi
        FROM pendaftaran pd
        INNER JOIN paket_belajar pb ON pb.id_paket = pd.id_paket
        LEFT JOIN kelas k
            ON pd.status_pendaftaran = 'Diterima'
           AND k.id_kelas = COALESCE(
                (
                    SELECT k_p.id_kelas
                    FROM anggota_kelas ak_p
                    INNER JOIN kelas k_p ON k_p.id_kelas = ak_p.id_kelas
                    WHERE ak_p.id_siswa = pd.id_siswa
                      AND k_p.id_kelas = pd.id_kelas
                      AND k_p.id_paket = pd.id_paket
                      AND k_p.status_kelas = 'Aktif'
                    LIMIT 1
                ),
                (
                    SELECT k_m2.id_kelas
                    FROM anggota_kelas ak_m2
                    INNER JOIN kelas k_m2 ON k_m2.id_kelas = ak_m2.id_kelas
                    WHERE ak_m2.id_siswa = pd.id_siswa
                      AND k_m2.id_paket = pd.id_paket
                      AND k_m2.status_kelas = 'Aktif'
                    ORDER BY ak_m2.id_anggota DESC
                    LIMIT 1
                )
            )
        LEFT JOIN jadwal j
            ON pd.status_pendaftaran = 'Diterima'
           AND k.id_kelas IS NOT NULL
           AND j.id_jadwal = COALESCE(
                (
                    SELECT jp.id_jadwal
                    FROM jadwal jp
                    WHERE jp.id_jadwal = pd.id_jadwal
                      AND jp.id_kelas = k.id_kelas
                      AND jp.status_jadwal = 'Aktif'
                    LIMIT 1
                ),
                (
                    SELECT jk.id_jadwal
                    FROM jadwal jk
                    WHERE jk.id_kelas = k.id_kelas
                      AND jk.status_jadwal = 'Aktif'
                    ORDER BY jk.id_jadwal ASC
                    LIMIT 1
                )
            )
        LEFT JOIN tutor t
            ON pd.status_pendaftaran = 'Diterima'
           AND k.id_kelas IS NOT NULL
           AND t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
        LEFT JOIN ruangan r
            ON pd.status_pendaftaran = 'Diterima'
           AND k.id_kelas IS NOT NULL
           AND r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
        WHERE pd.id_siswa IN ($placeholders)
        ORDER BY
            FIELD(pd.status_pendaftaran, 'Diterima', 'Menunggu', 'Ditolak'),
            pd.id_pendaftaran DESC
    ");
    $stmt->execute($ids);

    $grouped = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $isDiterima = (($row['status_pendaftaran'] ?? '') === 'Diterima');
        if (!$isDiterima) {
            $row['resolved_id_kelas'] = null;
            $row['id_kelas']          = null;
            $row['kode_kelas']        = null;
            $row['nama_kelas']        = null;
            $row['id_jadwal']         = null;
            $row['active_id_jadwal']  = null;
            $row['kode_jadwal']       = null;
            $row['jadwal_hari']       = null;
            $row['jam_mulai']         = null;
            $row['jam_selesai']       = null;
            $row['nama_tutor']        = null;
            $row['nama_ruangan']      = null;
            $row['lokasi']            = null;
        }
        $row['is_resmi_diikuti']  = $isDiterima;
        $row['is_penempatan_sah'] = ($isDiterima && !empty($row['id_kelas']));
        $grouped[(int)$row['id_siswa']][] = $row;
    }

    return $grouped;
}

/**
 * Ambil paket yang sedang diikuti (HANYA status Diterima), paket menunggu, & riwayat paket belajar milik siswa tertentu.
 */
function get_student_paket_overview(PDO $pdo, int $id_siswa): array {
    if ($id_siswa <= 0) {
        return [
            'paket_diikuti'  => [],
            'paket_menunggu' => [],
            'riwayat_paket'  => [],
        ];
    }

    $grouped = get_student_pendaftaran_details($pdo, [$id_siswa]);
    $riwayat = $grouped[$id_siswa] ?? [];

    $diikuti = array_values(array_filter($riwayat, function ($row) {
        return ($row['status_pendaftaran'] ?? '') === 'Diterima';
    }));

    $menunggu = array_values(array_filter($riwayat, function ($row) {
        return ($row['status_pendaftaran'] ?? '') === 'Menunggu';
    }));

    return [
        'paket_diikuti'  => $diikuti,
        'paket_menunggu' => $menunggu,
        'riwayat_paket'  => $riwayat,
    ];
}

/**
 * Proses verifikasi status pendaftaran & sinkronisasi penempatan kelas (anggota_kelas + pendaftaran).
 * Harus dipanggil di dalam transaksi PDO aktif.
 */
function sync_pendaftaran_verifikasi(
    PDO $pdo,
    int $id_pendaftaran,
    string $status_pendaftaran,
    string $status_dokumen = '',
    string $alasan_penolakan_dokumen = '',
    ?int $id_kelas_penempatan = null,
    int $adminUid = 0,
    ?int $expected_id_siswa = null
): array {
    if ($id_pendaftaran <= 0 || !in_array($status_pendaftaran, ['Menunggu', 'Diterima', 'Ditolak'], true)) {
        throw new RuntimeException('Data verifikasi pendaftaran tidak valid.');
    }
    if ($status_dokumen !== '' && !in_array($status_dokumen, ['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'], true)) {
        throw new RuntimeException('Status dokumen siswa aktif tidak valid.');
    }
    if ($status_dokumen === 'Ditolak' && trim($alasan_penolakan_dokumen) === '') {
        throw new RuntimeException('Alasan penolakan dokumen wajib diisi apabila dokumen ditolak.');
    }

    $sqlLock = "
        SELECT pd.*, s.nama_lengkap, s.status_siswa, pk.nama_paket
        FROM pendaftaran pd
        INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
        INNER JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
        WHERE pd.id_pendaftaran = :id_pendaftaran
    ";
    $lockParams = [':id_pendaftaran' => $id_pendaftaran];
    if ($expected_id_siswa !== null && $expected_id_siswa > 0) {
        $sqlLock .= " AND pd.id_siswa = :id_siswa";
        $lockParams[':id_siswa'] = $expected_id_siswa;
    }
    $sqlLock .= " LIMIT 1 FOR UPDATE";

    $stmtD = $pdo->prepare($sqlLock);
    $stmtD->execute($lockParams);
    $daftar = $stmtD->fetch(PDO::FETCH_ASSOC);
    if (!$daftar) {
        throw new RuntimeException('Data pendaftaran siswa tidak ditemukan.');
    }

    $sid     = (int)$daftar['id_siswa'];
    $idPaket = (int)$daftar['id_paket'];

    $finalStatusDok = $status_dokumen !== '' ? $status_dokumen : ($daftar['status_dokumen'] ?: 'Belum Diunggah');
    if ($finalStatusDok === 'Belum Diunggah' && !empty($daftar['bukti_siswa_aktif'])) {
        $finalStatusDok = 'Menunggu Verifikasi';
    }
    $finalAlasanDok = ($finalStatusDok === 'Ditolak') ? trim($alasan_penolakan_dokumen) : null;

    $updateKelasId  = null;
    $updateJadwalId = null;
    $updateHari     = $daftar['pilihan_hari'];
    $updateJam      = $daftar['pilihan_jam'];
    $pesanExtra     = '';

    if ($status_pendaftaran === 'Diterima') {
        if ($id_kelas_penempatan && $id_kelas_penempatan > 0) {
            if (($daftar['status_siswa'] ?? 'Aktif') !== 'Aktif') {
                throw new RuntimeException('Siswa berstatus Nonaktif tidak dapat ditempatkan ke kelas.');
            }

            $stmtK = $pdo->prepare("
                SELECT k.id_kelas, k.nama_kelas, k.id_paket, k.max_siswa, k.status_kelas,
                       r.kapasitas AS kapasitas_ruangan
                FROM kelas k
                LEFT JOIN ruangan r ON r.id_ruangan = k.id_ruangan
                WHERE k.id_kelas = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmtK->execute([$id_kelas_penempatan]);
            $kRow = $stmtK->fetch(PDO::FETCH_ASSOC);
            if (!$kRow || ($kRow['status_kelas'] ?? '') !== 'Aktif') {
                throw new RuntimeException('Kelas penempatan tidak aktif atau tidak ditemukan.');
            }
            if ((int)$kRow['id_paket'] !== $idPaket) {
                throw new RuntimeException('Kelas tidak sesuai dengan paket belajar pendaftaran ini.');
            }

            // Jika sebelumnya ditempatkan pada kelas lain di paket yang sama dan tidak dipakai pendaftaran Diterima lain, bersihkan penempatan lama
            $oldKelasId = !empty($daftar['id_kelas']) ? (int)$daftar['id_kelas'] : 0;
            if ($oldKelasId > 0 && $oldKelasId !== $id_kelas_penempatan) {
                $stmtOtherK = $pdo->prepare("
                    SELECT COUNT(*) FROM pendaftaran
                    WHERE id_siswa = ? AND id_kelas = ? AND id_pendaftaran <> ? AND status_pendaftaran = 'Diterima'
                ");
                $stmtOtherK->execute([$sid, $oldKelasId, $id_pendaftaran]);
                if ((int)$stmtOtherK->fetchColumn() === 0) {
                    $pdo->prepare("DELETE FROM anggota_kelas WHERE id_siswa = ? AND id_kelas = ?")
                        ->execute([$sid, $oldKelasId]);
                }
            }

            $stmtJK = $pdo->prepare("SELECT id_jadwal, hari, tanggal, jam_mulai, jam_selesai FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif' ORDER BY (tanggal IS NULL) ASC, tanggal ASC, id_jadwal ASC");
            $stmtJK->execute([$id_kelas_penempatan]);
            $jTargets = $stmtJK->fetchAll(PDO::FETCH_ASSOC);

            $cekAk = $pdo->prepare("SELECT id_anggota FROM anggota_kelas WHERE id_kelas = ? AND id_siswa = ?");
            $cekAk->execute([$id_kelas_penempatan, $sid]);
            if (!$cekAk->fetch()) {
                $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
                $stmtCnt->execute([$id_kelas_penempatan]);
                $jml = (int)$stmtCnt->fetchColumn();
                $kap = (int)($kRow['kapasitas_ruangan'] ?? 0);
                $maxK = (int)($kRow['max_siswa'] ?? 0);
                if ($maxK > 0 && ($kap <= 0 || $maxK < $kap)) {
                    $kap = $maxK;
                }
                if ($kap > 0 && $jml >= $kap) {
                    throw new RuntimeException("Kapasitas kelas {$kRow['nama_kelas']} sudah penuh ({$jml}/{$kap} siswa).");
                }

                if (!empty($jTargets)) {
                    $stmtBentrok = $pdo->prepare("
                        SELECT k2.nama_kelas, j2.hari, j2.tanggal, j2.jam_mulai, j2.jam_selesai
                        FROM anggota_kelas ak
                        INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                        INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                        WHERE ak.id_siswa = ? AND ak.id_kelas <> ?
                          AND (
                              (j2.tanggal IS NOT NULL AND ? IS NOT NULL AND j2.tanggal = ?)
                              OR ((j2.tanggal IS NULL OR ? IS NULL) AND j2.hari = ?)
                          )
                          AND j2.jam_mulai < ? AND j2.jam_selesai > ?
                        LIMIT 1
                    ");
                    foreach ($jTargets as $jt) {
                        $jtTgl = !empty($jt['tanggal']) ? $jt['tanggal'] : null;
                        $stmtBentrok->execute([$sid, $id_kelas_penempatan, $jtTgl, $jtTgl, $jtTgl, $jt['hari'], $jt['jam_selesai'], $jt['jam_mulai']]);
                        if ($b = $stmtBentrok->fetch(PDO::FETCH_ASSOC)) {
                            $tglB = !empty($b['tanggal']) ? ' ' . $b['tanggal'] : '';
                            throw new RuntimeException("Jadwal bentrok dengan kelas {$b['nama_kelas']} ({$b['hari']}{$tglB} " . substr($b['jam_mulai'], 0, 5) . "-" . substr($b['jam_selesai'], 0, 5) . ").");
                        }
                    }
                }

                $pdo->prepare("INSERT INTO anggota_kelas (id_kelas, id_siswa, tanggal_gabung) VALUES (?, ?, CURDATE())")
                    ->execute([$id_kelas_penempatan, $sid]);
            }

            $updateKelasId = $id_kelas_penempatan;
            if (!empty($jTargets)) {
                $updateJadwalId = (int)$jTargets[0]['id_jadwal'];
                $updateHari     = $jTargets[0]['hari'];
                $updateJam      = $jTargets[0]['jam_mulai'];
            }
            $pesanExtra = " & ditempatkan ke kelas {$kRow['nama_kelas']}";
        } else {
            // Pertahankan penempatan kelas HANYA jika kelas valid untuk paket ini dan siswa memang anggota kelasnya
            $existingKelasId = !empty($daftar['id_kelas']) ? (int)$daftar['id_kelas'] : 0;
            if ($existingKelasId > 0) {
                $stmtValidK = $pdo->prepare("
                    SELECT k.id_kelas
                    FROM kelas k
                    INNER JOIN anggota_kelas ak ON ak.id_kelas = k.id_kelas AND ak.id_siswa = ?
                    WHERE k.id_kelas = ? AND k.id_paket = ? AND k.status_kelas = 'Aktif'
                    LIMIT 1
                ");
                $stmtValidK->execute([$sid, $existingKelasId, $idPaket]);
                if ($stmtValidK->fetchColumn()) {
                    $updateKelasId = $existingKelasId;
                    $stmtValidJ = $pdo->prepare("SELECT id_jadwal FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif' ORDER BY id_jadwal ASC LIMIT 1");
                    $stmtValidJ->execute([$existingKelasId]);
                    $updateJadwalId = $stmtValidJ->fetchColumn() ?: null;
                }
            }
        }
    } else {
        // Status Menunggu / Ditolak tidak boleh memiliki penempatan kelas/jadwal resmi
        $updateKelasId  = null;
        $updateJadwalId = null;

        // Lepas anggota_kelas terkait paket ini jika tidak ada pendaftaran Diterima lain untuk paket yang sama
        $stmtOtherAcc = $pdo->prepare("
            SELECT COUNT(*) FROM pendaftaran
            WHERE id_siswa = ? AND id_paket = ? AND id_pendaftaran <> ? AND status_pendaftaran = 'Diterima'
        ");
        $stmtOtherAcc->execute([$sid, $idPaket, $id_pendaftaran]);
        if ((int)$stmtOtherAcc->fetchColumn() === 0) {
            $pdo->prepare("
                DELETE ak FROM anggota_kelas ak
                INNER JOIN kelas k ON k.id_kelas = ak.id_kelas
                WHERE ak.id_siswa = ? AND k.id_paket = ?
            ")->execute([$sid, $idPaket]);
        }
    }

    $pdo->prepare("
        UPDATE pendaftaran
        SET status_pendaftaran = :sp,
            status_dokumen = :sd,
            alasan_penolakan_dokumen = :ap,
            id_kelas = :ik,
            id_jadwal = :ij,
            pilihan_hari = :ph,
            pilihan_jam = :pj,
            verified_by = :vb,
            verified_at = :va
        WHERE id_pendaftaran = :id
    ")->execute([
        ':sp' => $status_pendaftaran,
        ':sd' => $finalStatusDok,
        ':ap' => $finalAlasanDok,
        ':ik' => $updateKelasId,
        ':ij' => $updateJadwalId ? (int)$updateJadwalId : null,
        ':ph' => $updateHari,
        ':pj' => $updateJam,
        ':vb' => $adminUid > 0 ? $adminUid : null,
        ':va' => date('Y-m-d H:i:s'),
        ':id' => $id_pendaftaran,
    ]);

    $notifMsg = "Pendaftaran {$daftar['nomor_registrasi']} ({$daftar['nama_paket']}) berstatus {$status_pendaftaran}; dokumen siswa aktif: {$finalStatusDok}.";
    if ($pesanExtra !== '') {
        $notifMsg .= $pesanExtra . '.';
    }
    if ($finalStatusDok === 'Ditolak' && $finalAlasanDok) {
        $notifMsg .= " Alasan penolakan dokumen: {$finalAlasanDok}";
    }
    notify_siswa(
        $pdo,
        $sid,
        'Pembaruan Verifikasi Pendaftaran',
        $notifMsg,
        'pendaftaran',
        'pendaftaran',
        $id_pendaftaran,
        'reg_verify_' . $id_pendaftaran . '_' . strtolower($status_pendaftaran) . '_' . date('YmdHi'),
        'portal_siswa/dashboard_siswa.php?menu=paket'
    );

    notify_role_users(
        $pdo,
        ['admin', 'superadmin'],
        'perubahan_data',
        'Perubahan Status Pendaftaran',
        "Pendaftaran {$daftar['nomor_registrasi']} ({$daftar['nama_lengkap']}) diperbarui menjadi {$status_pendaftaran}{$pesanExtra}.",
        'pendaftaran',
        $id_pendaftaran,
        'adm_reg_verify_' . $id_pendaftaran . '_' . strtolower($status_pendaftaran) . '_' . date('YmdHi'),
        'modules/pendaftaran/index.php'
    );

    return [
        'daftar'             => $daftar,
        'status_pendaftaran' => $status_pendaftaran,
        'final_status_dok'   => $finalStatusDok,
        'pesan_extra'        => $pesanExtra,
    ];
}
