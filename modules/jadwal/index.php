<?php
/**
 * Penjadwalan Otomatis Satu Bulan Penuh (CSP + Backtracking)
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));

require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';
require_once __DIR__ . '/csp_solver.php';

require_permission('penjadwalan', 'monitor');

$current_page = 'penjadwalan';
$page_title = 'Penjadwalan Otomatis CSP';

$can_manage_jadwal = has_permission('penjadwalan', 'manage');
if (empty($_SESSION['csrf_jadwal_csp'])) {
    $_SESSION['csrf_jadwal_csp'] = bin2hex(random_bytes(32));
}

$monthsId = jadwal_indonesian_months();
$currentYear = (int)date('Y');
$currentMonth = (int)date('n');

// Tentukan bulan, tahun, dan mode dari GET/POST/Session
$previewData = $_SESSION['csp_preview'] ?? null;

$selYear = isset($_REQUEST['tahun']) ? (int)$_REQUEST['tahun']
    : (isset($previewData['year']) ? (int)$previewData['year'] : $currentYear);
$selMonth = isset($_REQUEST['bulan']) ? (int)$_REQUEST['bulan']
    : (isset($previewData['month']) ? (int)$previewData['month'] : $currentMonth);

$selYear = max(2020, min(2100, $selYear));
$selMonth = max(1, min(12, $selMonth));
$selPeriode = sprintf('%04d-%02d', $selYear, $selMonth);

$selMode = (string)($_REQUEST['preserve_mode'] ?? ($previewData['preserve_mode'] ?? 'only_unscheduled'));
if (!in_array($selMode, ['only_unscheduled', 'keep_manual', 'replace_month'], true)) {
    $selMode = 'only_unscheduled';
}

$monthName = $monthsId[$selMonth] ?? '';
$monthStart = $selPeriode . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));

/**
 * Helper: hitung jadwal yang sudah tersimpan pada bulan terpilih + jadwal lama tanpa tanggal.
 */
$fetchMonthDbStats = static function (PDO $pdo, string $mStart, string $mEnd): array {
    $st = $pdo->prepare("
        SELECT
            COUNT(*) AS total_aktif,
            SUM(CASE WHEN metode_pembuatan = 'CSP_Backtracking' THEN 1 ELSE 0 END) AS total_csp,
            SUM(CASE WHEN metode_pembuatan <> 'CSP_Backtracking' THEN 1 ELSE 0 END) AS total_manual
        FROM jadwal
        WHERE status_jadwal = 'Aktif'
          AND tanggal BETWEEN :m_start AND :m_end
    ");
    $st->execute([':m_start' => $mStart, ':m_end' => $mEnd]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $legacyNull = (int)$pdo->query("
        SELECT COUNT(*) FROM jadwal WHERE status_jadwal = 'Aktif' AND tanggal IS NULL
    ")->fetchColumn();

    return [
        'total_aktif'  => (int)($row['total_aktif'] ?? 0),
        'total_csp'    => (int)($row['total_csp'] ?? 0),
        'total_manual' => (int)($row['total_manual'] ?? 0),
        'legacy_null'  => $legacyNull,
    ];
};

$monthStats = $fetchMonthDbStats($pdo, $monthStart, $monthEnd);

// =====================================
// AKSI 1: GENERATE PRATINJAU CSP (TIDAK LANGSUNG TIMPA DB)
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_preview'])) {
    require_permission('penjadwalan', 'manage');

    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($_SESSION['csrf_jadwal_csp'], $csrf_post)) {
        set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
        header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $selMonth . '&tahun=' . $selYear));
        exit;
    }

    $solver = new CSPSolver($pdo, $selYear, $selMonth, ['preserve_mode' => $selMode]);
    $startTime = microtime(true);
    $result = $solver->solve();
    $result['execution_time'] = round((microtime(true) - $startTime) * 1000, 2);
    $result['saved_to_db'] = false;

    $_SESSION['csp_preview'] = $result;
    $previewData = $result;

    if (!empty($result['success'])) {
        if (!empty($result['all_scheduled'])) {
            set_flash('info', "Pratinjau jadwal {$monthName} {$selYear} siap (" . count($result['solution']) . " kelas, " . count($result['monthly_sessions']) . " sesi). Periksa kalender lalu klik Simpan Jadwal ke Database.");
        } else {
            set_flash('warning', "Pratinjau menghasilkan jadwal untuk " . count($result['solution']) . " kelas, namun " . count($result['failed_classes']) . " kelas belum dapat dijadwalkan.");
        }
    } else {
        set_flash('warning', $result['message'] ?? 'Belum ada jadwal yang berhasil dibentuk pada pratinjau.');
    }

    header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $selMonth . '&tahun=' . $selYear . '&preserve_mode=' . urlencode($selMode)));
    exit;
}

// =====================================
// AKSI 2: BATALKAN PRATINJAU
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_preview'])) {
    require_permission('penjadwalan', 'manage');
    unset($_SESSION['csp_preview']);
    header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $selMonth . '&tahun=' . $selYear));
    exit;
}

// =====================================
// AKSI 3: SIMPAN HASIL PRATINJAU KE DATABASE (DENGAN KONFIRMASI)
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_csp'])) {
    require_permission('penjadwalan', 'manage');

    $csrf_post = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_post) || !hash_equals($_SESSION['csrf_jadwal_csp'], $csrf_post)) {
        set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
        header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $selMonth . '&tahun=' . $selYear));
        exit;
    }

    $preview = $_SESSION['csp_preview'] ?? null;
    if (empty($preview) || empty($preview['monthly_sessions']) || empty($preview['solution'])) {
        set_flash('warning', 'Belum ada pratinjau jadwal yang siap disimpan. Silakan jalankan Generate Jadwal terlebih dahulu.');
        header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $selMonth . '&tahun=' . $selYear));
        exit;
    }

    $saveYear = (int)$preview['year'];
    $saveMonth = (int)$preview['month'];
    $savePeriode = sprintf('%04d-%02d', $saveYear, $saveMonth);
    $saveMode = (string)($preview['preserve_mode'] ?? 'only_unscheduled');
    $saveStart = $savePeriode . '-01';
    $saveEnd = date('Y-m-t', strtotime($saveStart));
    $saveMonthName = $monthsId[$saveMonth] ?? '';

    $currentStats = $fetchMonthDbStats($pdo, $saveStart, $saveEnd);
    $replaceLegacy = (($_POST['replace_legacy'] ?? '') === '1');
    $confirmed = (($_POST['confirm_overwrite'] ?? '') === '1');

    $willReplaceMonth = ($saveMode === 'replace_month' && $currentStats['total_aktif'] > 0)
        || ($saveMode === 'keep_manual' && $currentStats['total_csp'] > 0);
    $willReplaceLegacy = ($replaceLegacy && $currentStats['legacy_null'] > 0);

    if (($willReplaceMonth || $willReplaceLegacy) && !$confirmed) {
        set_flash('warning', "Konfirmasi diperlukan sebelum memperbarui atau mengganti jadwal yang sudah ada pada {$saveMonthName} {$saveYear}.");
        header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $saveMonth . '&tahun=' . $saveYear . '&preserve_mode=' . urlencode($saveMode)));
        exit;
    }

    try {
        // Re-validasi solusi dengan state DB saat ini
        $recheckSolver = new CSPSolver($pdo, $saveYear, $saveMonth, ['preserve_mode' => $saveMode]);
        $validation = $recheckSolver->validateSolution($preview['solution']);
        if (!$validation['valid']) {
            throw new RuntimeException('Validasi ulang gagal sebelum simpan: ' . implode(' ', $validation['errors']));
        }

        $pdo->beginTransaction();

        // 1. Bersihkan jadwal lama di bulan target sesuai mode yang dikonfirmasi
        if ($saveMode === 'replace_month') {
            $stmtIds = $pdo->prepare("SELECT id_jadwal FROM jadwal WHERE tanggal BETWEEN :ms AND :me FOR UPDATE");
            $stmtIds->execute([':ms' => $saveStart, ':me' => $saveEnd]);
            $delIds = $stmtIds->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($delIds)) {
                $inPlaceholders = implode(',', array_fill(0, count($delIds), '?'));
                $pdo->prepare("UPDATE pendaftaran SET id_jadwal = NULL WHERE id_jadwal IN ({$inPlaceholders})")->execute($delIds);
                $pdo->prepare("DELETE FROM jadwal WHERE id_jadwal IN ({$inPlaceholders})")->execute($delIds);
            }
        } elseif ($saveMode === 'keep_manual') {
            $stmtIds = $pdo->prepare("
                SELECT id_jadwal FROM jadwal
                WHERE tanggal BETWEEN :ms AND :me
                  AND metode_pembuatan = 'CSP_Backtracking'
                FOR UPDATE
            ");
            $stmtIds->execute([':ms' => $saveStart, ':me' => $saveEnd]);
            $delIds = $stmtIds->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($delIds)) {
                $inPlaceholders = implode(',', array_fill(0, count($delIds), '?'));
                $pdo->prepare("UPDATE pendaftaran SET id_jadwal = NULL WHERE id_jadwal IN ({$inPlaceholders})")->execute($delIds);
                $pdo->prepare("DELETE FROM jadwal WHERE id_jadwal IN ({$inPlaceholders})")->execute($delIds);
            }
        }
        // Catatan: mode 'only_unscheduled' tidak menghapus jadwal yang sudah ada sama sekali!

        // Opsional migrasi: jika admin mengonfirmasi pembersihan jadwal lama tanpa tanggal (tanggal IS NULL) untuk kelas yang kini dijadwalkan bulanan
        if ($willReplaceLegacy) {
            $scheduledClassIds = array_values(array_unique(array_map(static fn($r) => (int)$r['id_kelas'], $preview['solution'])));
            if (!empty($scheduledClassIds)) {
                $cPlace = implode(',', array_fill(0, count($scheduledClassIds), '?'));
                $stmtLegIds = $pdo->prepare("SELECT id_jadwal FROM jadwal WHERE tanggal IS NULL AND id_kelas IN ({$cPlace}) FOR UPDATE");
                $stmtLegIds->execute($scheduledClassIds);
                $legIds = $stmtLegIds->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($legIds)) {
                    $lPlace = implode(',', array_fill(0, count($legIds), '?'));
                    $pdo->prepare("UPDATE pendaftaran SET id_jadwal = NULL WHERE id_jadwal IN ({$lPlace})")->execute($legIds);
                    $pdo->prepare("DELETE FROM jadwal WHERE id_jadwal IN ({$lPlace})")->execute($legIds);
                }
            }
        }

        // Siapkan nomor awal kode_jadwal berurutan agar cepat & unik
        $maxCodeNum = (int)$pdo->query("
            SELECT COALESCE(MAX(CAST(SUBSTRING(kode_jadwal, 4) AS UNSIGNED)), 0)
            FROM jadwal
            WHERE kode_jadwal REGEXP '^JDW[0-9]+$'
        ")->fetchColumn();
        $stmtCheckCode = $pdo->prepare("SELECT 1 FROM jadwal WHERE kode_jadwal = :c LIMIT 1");
        $nextKodeJadwal = static function () use (&$maxCodeNum, $stmtCheckCode): string {
            do {
                $maxCodeNum++;
                $code = 'JDW' . str_pad((string)$maxCodeNum, 3, '0', STR_PAD_LEFT);
                $stmtCheckCode->execute([':c' => $code]);
            } while ($stmtCheckCode->fetchColumn());
            return $code;
        };

        // Cek lagi agar tidak ada duplikat (id_kelas, tanggal, jam_mulai) pada DB
        $stmtDupSession = $pdo->prepare("
            SELECT COUNT(*) FROM jadwal
            WHERE id_kelas = :idk AND tanggal = :tgl AND jam_mulai = :jm AND status_jadwal = 'Aktif'
        ");

        $stmtInsertJadwal = $pdo->prepare("
            INSERT INTO jadwal (
                kode_jadwal, id_kelas, id_tutor, id_ruangan, hari, tanggal, periode,
                jam_mulai, jam_selesai, status_jadwal, keterangan, metode_pembuatan
            ) VALUES (
                :kode_jadwal, :id_kelas, :id_tutor, :id_ruangan, :hari, :tanggal, :periode,
                :jam_mulai, :jam_selesai, 'Aktif', :keterangan, 'CSP_Backtracking'
            )
        ");

        $firstJadwalByClass = [];
        $sessionCountByClass = [];
        $insertedCount = 0;

        foreach ($preview['monthly_sessions'] as $sess) {
            $kid = (int)$sess['id_kelas'];
            $stmtDupSession->execute([
                ':idk' => $kid,
                ':tgl' => $sess['tanggal'],
                ':jm'  => $sess['jam_mulai'],
            ]);
            if ((int)$stmtDupSession->fetchColumn() > 0) {
                continue;
            }

            $kodeJadwal = $nextKodeJadwal();
            $stmtInsertJadwal->execute([
                ':kode_jadwal' => $kodeJadwal,
                ':id_kelas'    => $kid,
                ':id_tutor'    => (int)$sess['id_tutor'],
                ':id_ruangan'  => (int)$sess['id_ruangan'],
                ':hari'        => $sess['hari'],
                ':tanggal'     => $sess['tanggal'],
                ':periode'     => $savePeriode,
                ':jam_mulai'   => $sess['jam_mulai'],
                ':jam_selesai' => $sess['jam_selesai'],
                ':keterangan'  => "Jadwal Bulanan {$saveMonthName} {$saveYear} (CSP Backtracking)",
            ]);
            $newId = (int)$pdo->lastInsertId();
            $insertedCount++;

            if (!isset($firstJadwalByClass[$kid])) {
                $firstJadwalByClass[$kid] = $newId;
            }
            $sessionCountByClass[$kid] = ($sessionCountByClass[$kid] ?? 0) + 1;
        }

        // Sinkronkan tabel kelas, pendaftaran & kirim notifikasi ringkas ke siswa per kelas
        $stmtUpdateKelas = $pdo->prepare("
            UPDATE kelas SET
                hari = :hari,
                jam_mulai = :jam_mulai,
                jam_selesai = :jam_selesai,
                id_ruangan = :id_ruangan,
                id_tutor = :id_tutor
            WHERE id_kelas = :id_kelas
        ");
        $stmtSyncPendaftaran = $pdo->prepare("
            UPDATE pendaftaran pd
            INNER JOIN anggota_kelas ak
                ON ak.id_siswa = pd.id_siswa
               AND ak.id_kelas = :id_kelas_ak
            SET pd.id_kelas = :id_kelas,
                pd.id_jadwal = :id_jadwal,
                pd.pilihan_hari = :hari,
                pd.pilihan_jam = :jam_mulai
            WHERE pd.id_paket = :id_paket
              AND pd.status_pendaftaran = 'Diterima'
              AND (pd.id_kelas IS NULL OR pd.id_kelas = :id_kelas_match)
        ");
        $stmtAnggota = $pdo->prepare("
            SELECT ak.id_siswa
            FROM anggota_kelas ak
            INNER JOIN siswa s ON s.id_siswa = ak.id_siswa AND s.status_siswa = 'Aktif'
            WHERE ak.id_kelas = :id_kelas
        ");

        foreach ($preview['solution'] as $sol) {
            $kid = (int)$sol['id_kelas'];
            $repId = $firstJadwalByClass[$kid] ?? null;

            $stmtUpdateKelas->execute([
                ':hari'        => $sol['hari'],
                ':jam_mulai'   => $sol['jam_mulai'],
                ':jam_selesai' => $sol['jam_selesai'],
                ':id_ruangan'  => (int)$sol['id_ruangan'],
                ':id_tutor'    => (int)$sol['id_tutor'],
                ':id_kelas'    => $kid,
            ]);

            if (!empty($sol['id_paket']) && $repId) {
                $stmtSyncPendaftaran->execute([
                    ':id_kelas_ak'    => $kid,
                    ':id_kelas'       => $kid,
                    ':id_jadwal'      => $repId,
                    ':hari'           => $sol['hari'],
                    ':jam_mulai'      => $sol['jam_mulai'],
                    ':id_paket'       => (int)$sol['id_paket'],
                    ':id_kelas_match' => $kid,
                ]);
            }

            if ($repId && ($sessionCountByClass[$kid] ?? 0) > 0) {
                $stmtAnggota->execute([':id_kelas' => $kid]);
                $jmlSesi = $sessionCountByClass[$kid];
                foreach ($stmtAnggota->fetchAll(PDO::FETCH_COLUMN) as $aid) {
                    notify_siswa(
                        $pdo,
                        (int)$aid,
                        "Jadwal {$saveMonthName} {$saveYear} Ditetapkan",
                        "Jadwal kelas {$sol['nama_kelas']} bulan {$saveMonthName} {$saveYear} ({$jmlSesi} sesi setiap {$sol['hari']} " . substr((string)$sol['jam_mulai'], 0, 5) . "–" . substr((string)$sol['jam_selesai'], 0, 5) . " WITA bersama {$sol['nama_tutor']} di {$sol['nama_ruangan']}) telah tersedia.",
                        'jadwal',
                        'jadwal',
                        $repId,
                        'jadwal_bln_' . $savePeriode . '_k' . $kid . '_s' . (int)$aid . '_' . date('YmdHis'),
                        'portal_siswa/dashboard_siswa.php?menu=jadwal&bulan=' . $saveMonth . '&tahun=' . $saveYear
                    );
                }
            }
        }

        // Audit konflik tanggal-aware di dalam transaksi sebelum commit
        $postConflicts = audit_jadwal_conflicts($pdo);
        if (!empty($postConflicts)) {
            throw new RuntimeException('Audit konflik mendeteksi bentrok: ' . $postConflicts[0]['detail']);
        }

        notify_role_users(
            $pdo,
            ['admin', 'superadmin'],
            'jadwal',
            "Jadwal Bulanan {$saveMonthName} {$saveYear} Disimpan",
            "Berhasil menyimpan {$insertedCount} sesi jadwal CSP Backtracking untuk {$saveMonthName} {$saveYear}.",
            'jadwal',
            0,
            'adm_jadwal_bln_' . $savePeriode . '_' . date('YmdHis'),
            'modules/jadwal/informasi.php?bulan=' . $saveMonth . '&tahun=' . $saveYear
        );

        $pdo->commit();

        $_SESSION['csp_preview']['saved_to_db'] = true;
        $_SESSION['csp_preview']['saved_sessions'] = $insertedCount;

        set_flash('success', "Berhasil menyimpan {$insertedCount} sesi pembelajaran bulan {$saveMonthName} {$saveYear} ke database resmi tanpa bentrok.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal menyimpan jadwal ke database: ' . $e->getMessage());
    }

    header('Location: ' . base_url('modules/jadwal/index.php?bulan=' . $saveMonth . '&tahun=' . $saveYear . '&preserve_mode=' . urlencode($saveMode)));
    exit;
}

// =====================================
// DATA UNTUK TAMPILAN KALENDER & RINGKASAN
// =====================================
$monthStats = $fetchMonthDbStats($pdo, $monthStart, $monthEnd);

// Muat jadwal tersimpan dari DB untuk bulan terpilih (termasuk yang manual/diubah manual)
$stmtDbMonth = $pdo->prepare("
    SELECT
        j.id_jadwal, j.kode_jadwal, j.id_kelas, j.id_tutor, j.id_ruangan,
        j.hari, j.tanggal, j.periode, j.jam_mulai, j.jam_selesai,
        j.status_jadwal, j.metode_pembuatan,
        k.kode_kelas, k.nama_kelas, k.status_kelas,
        p.kode_paket, p.nama_paket, p.jenjang AS jenjang_paket,
        t.nama_tutor,
        r.nama_ruangan, r.lokasi, r.kapasitas AS kapasitas,
        (SELECT COUNT(*) FROM anggota_kelas ak INNER JOIN siswa s ON s.id_siswa = ak.id_siswa WHERE ak.id_kelas = k.id_kelas AND s.status_siswa = 'Aktif') AS total_siswa,
        (SELECT GROUP_CONCAT(s2.nama_lengkap ORDER BY s2.nama_lengkap ASC SEPARATOR ', ') FROM anggota_kelas ak2 INNER JOIN siswa s2 ON s2.id_siswa = ak2.id_siswa AND s2.status_siswa = 'Aktif' WHERE ak2.id_kelas = k.id_kelas) AS daftar_siswa_kelas
    FROM jadwal j
    INNER JOIN kelas k ON k.id_kelas = j.id_kelas
    LEFT JOIN paket_belajar p ON p.id_paket = k.id_paket
    INNER JOIN tutor t ON t.id_tutor = j.id_tutor
    INNER JOIN ruangan r ON r.id_ruangan = j.id_ruangan
    WHERE j.status_jadwal = 'Aktif'
      AND j.tanggal BETWEEN :ms AND :me
    ORDER BY j.tanggal ASC, j.jam_mulai ASC, k.nama_kelas ASC
");
$stmtDbMonth->execute([':ms' => $monthStart, ':me' => $monthEnd]);
$dbMonthSessions = $stmtDbMonth->fetchAll(PDO::FETCH_ASSOC);

// Cek apakah preview sesuai dengan bulan yang sedang dipilih
$hasMatchingPreview = !empty($previewData) && ((string)($previewData['periode'] ?? '') === $selPeriode);

// Gabungkan event pratinjau kalender (fixed yang dipertahankan + sesi usulan) apabila preview belum disimpan
$calendarPreviewRows = [];
if ($hasMatchingPreview && empty($previewData['saved_to_db'])) {
    if ($selMode === 'only_unscheduled') {
        $calendarPreviewRows = $dbMonthSessions;
    } elseif ($selMode === 'keep_manual') {
        foreach ($dbMonthSessions as $row) {
            if (($row['metode_pembuatan'] ?? '') === 'Manual') {
                $calendarPreviewRows[] = $row;
            }
        }
    }
    foreach ($previewData['monthly_sessions'] ?? [] as $ms) {
        $calendarPreviewRows[] = [
            'id_jadwal'          => 0,
            'kode_jadwal'        => 'PRATINJAU',
            'id_kelas'           => (int)$ms['id_kelas'],
            'hari'               => $ms['hari'],
            'tanggal'            => $ms['tanggal'],
            'jam_mulai'          => $ms['jam_mulai'],
            'jam_selesai'        => $ms['jam_selesai'],
            'nama_kelas'         => $ms['nama_kelas'],
            'kode_kelas'         => $ms['kode_kelas'] ?? '',
            'nama_paket'         => $ms['nama_paket'] ?? '-',
            'jenjang_paket'      => $ms['jenjang'] ?? 'Semua',
            'nama_tutor'         => $ms['nama_tutor'],
            'nama_ruangan'       => $ms['nama_ruangan'],
            'lokasi'             => '',
            'total_siswa'        => (int)$ms['total_siswa'],
            'kapasitas'          => (int)$ms['kapasitas_ruangan'],
            'status_jadwal'      => 'Aktif',
            'metode_pembuatan'   => 'CSP_Backtracking',
            'daftar_siswa_kelas' => implode(', ', $ms['siswa_names'] ?? []),
        ];
    }
}

// URL navigasi bulan kalender
$prevDt = new DateTime("{$selYear}-{$selMonth}-01");
$prevDt->modify('-1 month');
$nextDt = new DateTime("{$selYear}-{$selMonth}-01");
$nextDt->modify('+1 month');
$prevCalUrl = base_url('modules/jadwal/index.php?bulan=' . (int)$prevDt->format('n') . '&tahun=' . (int)$prevDt->format('Y') . '&preserve_mode=' . urlencode($selMode));
$nextCalUrl = base_url('modules/jadwal/index.php?bulan=' . (int)$nextDt->format('n') . '&tahun=' . (int)$nextDt->format('Y') . '&preserve_mode=' . urlencode($selMode));

// Hitung kelas batal / nonaktif dan aktif belum terjadwal pada bulan terpilih
$stmtBatal = $pdo->query("
    SELECT k.kode_kelas, k.nama_kelas, k.status_kelas, p.nama_paket
    FROM kelas k
    LEFT JOIN paket_belajar p ON p.id_paket = k.id_paket
    WHERE k.status_kelas <> 'Aktif'
    ORDER BY k.id_kelas ASC
");
$cancelledClassesDb = $stmtBatal->fetchAll(PDO::FETCH_ASSOC);

$stmtUnschedMonth = $pdo->prepare("
    SELECT k.id_kelas, k.kode_kelas, k.nama_kelas, p.nama_paket, p.jenjang
    FROM kelas k
    LEFT JOIN paket_belajar p ON p.id_paket = k.id_paket
    WHERE k.status_kelas = 'Aktif'
      AND NOT EXISTS (
          SELECT 1 FROM jadwal j
          WHERE j.id_kelas = k.id_kelas
            AND j.status_jadwal = 'Aktif'
            AND j.tanggal BETWEEN :ms AND :me
      )
    ORDER BY k.nama_kelas ASC
");
$stmtUnschedMonth->execute([':ms' => $monthStart, ':me' => $monthEnd]);
$unscheduledMonthClasses = $stmtUnschedMonth->fetchAll(PDO::FETCH_ASSOC);

// Template
require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';
?>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 22px;
}
.page-header h1 {
    color: #173B38;
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 4px;
}
.page-header p {
    color: #718582;
    font-size: 13px;
    margin-bottom: 0;
}
.btn-mint, .btn-dark-mint {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    border: 1px solid transparent;
    cursor: pointer;
    transition: all .2s ease;
    white-space: nowrap;
}
.btn-mint {
    background: #269889;
    color: #FFFFFF;
    border-color: #269889;
}
.btn-mint:hover {
    background: #1D786D;
    border-color: #1D786D;
    color: #FFFFFF;
}
.btn-dark-mint {
    background: #173F3A;
    color: #FFFFFF;
    border-color: #173F3A;
}
.btn-dark-mint:hover {
    background: #245D54;
    border-color: #245D54;
    color: #FFFFFF;
}
.constraint-card {
    height: 100%;
    background: #FFFFFF;
    border: 1px solid #E1EFEB;
    border-radius: 13px;
    padding: 16px;
    box-shadow: 0 3px 12px rgba(23, 59, 56, .04);
}
.constraint-card h6 {
    color: #173B38;
    font-size: 13px;
    font-weight: 700;
}
.constraint-card p {
    color: #6B7F7B;
    font-size: 11.5px;
    line-height: 1.6;
}
.card {
    border: 1px solid #E1EFEB !important;
    border-radius: 14px !important;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(23, 59, 56, .04) !important;
}
.bg-mint-soft { background: #E8F7F4 !important; }
.text-mint { color: #269889 !important; }
.badge-mint {
    background: #D8F5EF;
    color: #176B60;
    border: 1px solid #C5EBE3;
    padding: 5px 10px;
    border-radius: 7px;
    font-weight: 600;
}
.slot-pill {
    display: inline-block;
    padding: 4px 9px;
    border-radius: 7px;
    background: #EFFBF8;
    border: 1px solid #C7EAE2;
    color: #17594F;
    font-size: 11px;
    font-weight: 600;
    margin: 2px;
}
</style>

<div class="page-header">
    <div>
        <h1><i class="bi bi-cpu me-2 text-mint"></i>Penjadwalan Otomatis Satu Bulan Penuh (CSP + Backtracking)</h1>
        <p>Buat jadwal kelas kalender penuh (tanggal 1 hingga akhir bulan) tanpa bentrok tutor, ruangan, siswa, maupun jam sekolah.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= base_url('modules/jadwal/informasi.php?bulan=' . $selMonth . '&tahun=' . $selYear); ?>" class="btn btn-dark-mint">
            <i class="bi bi-calendar3"></i> Kelola &amp; Kalender Jadwal Resmi
        </a>
    </div>
</div>

<!-- KETENTUAN JAM OPERASIONAL & KENDALA CSP -->
<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="constraint-card">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-clock-history text-mint fs-5"></i>
                <h6 class="mb-0">Ketentuan Hari &amp; Jam Pembelajaran Resmi</h6>
            </div>
            <div class="mb-2">
                <div class="small fw-semibold text-dark mb-1">Senin, Rabu, Jumat (3 Sesi/Hari):</div>
                <span class="slot-pill">14.00–15.00</span>
                <span class="slot-pill">15.00–16.00</span>
                <span class="slot-pill">16.00–17.00</span>
            </div>
            <div class="mb-2">
                <div class="small fw-semibold text-dark mb-1">Selasa, Kamis, Sabtu (5 Sesi/Hari):</div>
                <span class="slot-pill">10.00–11.00</span>
                <span class="slot-pill">11.00–12.00</span>
                <span class="slot-pill">14.00–15.00</span>
                <span class="slot-pill">15.00–16.00</span>
                <span class="slot-pill">16.00–17.00</span>
            </div>
            <div class="small text-danger fw-semibold">
                <i class="bi bi-moon-stars me-1"></i>Hari Minggu: Tidak ada kegiatan pembelajaran.
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="row g-3 h-100">
            <div class="col-md-6">
                <div class="constraint-card">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-shield-check text-mint fs-5"></i>
                        <h6 class="mb-0">Anti Bentrok Tutor, Ruangan &amp; Siswa</h6>
                    </div>
                    <p class="mb-0">Tutor, ruangan, dan siswa tidak dapat terjadwal pada hari/jam bertabrakan, dengan kapasitas ruangan &ge; jumlah siswa aktif.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="constraint-card">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-backpack2 text-mint fs-5"></i>
                        <h6 class="mb-0">Jam Sekolah &amp; Jeda Perjalanan Siswa</h6>
                    </div>
                    <p class="mb-0">Memeriksa jam pulang sekolah individual tiap siswa + jeda perjalanan dari sekolah ke tempat les. Backtracking otomatis mencari sesi alternatif.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="constraint-card">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-person-check text-mint fs-5"></i>
                        <h6 class="mb-0">Ketersediaan Tutor &amp; Status Aktif</h6>
                    </div>
                    <p class="mb-0">Mengikuti hari &amp; rentang jam tersedia masing-masing tutor serta mengecualikan kelas atau siswa yang dibatalkan/nonaktif.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="constraint-card">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-database-check text-mint fs-5"></i>
                        <h6 class="mb-0">Pratinjau Aman Sebelum Simpan</h6>
                    </div>
                    <p class="mb-0">Jadwal dapat ditinjau dulu dalam kalender bulanan penuh. Jadwal sebelumnya tidak dihapus atau digandakan tanpa konfirmasi Admin.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- FORM PEMILIHAN BULAN, TAHUN & GENERATOR CSP -->
<div class="card mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-sliders me-2 text-mint"></i>Pengaturan Periode Penjadwalan Bulanan</h5>
        <span class="badge-mint">
            Periode Terpilih: <?= htmlspecialchars($monthName . ' ' . $selYear, ENT_QUOTES, 'UTF-8'); ?>
            (<?= (int)$monthStats['total_aktif']; ?> sesi tersimpan)
        </span>
    </div>
    <div class="card-body">
        <?php if ($monthStats['total_aktif'] > 0): ?>
            <div class="alert alert-info border-0 mb-3 small">
                <i class="bi bi-info-circle-fill me-1"></i>
                Bulan <strong><?= htmlspecialchars($monthName . ' ' . $selYear); ?></strong> sudah memiliki
                <strong><?= (int)$monthStats['total_aktif']; ?> sesi</strong> jadwal aktif di database
                (<?= (int)$monthStats['total_csp']; ?> CSP, <?= (int)$monthStats['total_manual']; ?> Manual).
                Pilih mode <em>Jadwalkan Kelas Belum Terjadwal</em> jika ingin menjaga jadwal yang sudah ada tanpa menimpanya.
            </div>
        <?php endif; ?>

        <?php if ($monthStats['legacy_null'] > 0): ?>
            <div class="alert alert-warning border-0 mb-3 small">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Terdapat <strong><?= (int)$monthStats['legacy_null']; ?> jadwal mingguan lama</strong> tanpa tanggal kalender spesifik.
                Anda dapat mengonfirmasi pembersihan/migrasi jadwal lama tersebut saat menyimpan jadwal bulanan.
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="row g-3 align-items-end">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal_csp'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="generate_preview" value="1">

            <div class="col-md-3">
                <label class="form-label fw-semibold small">Bulan</label>
                <select name="bulan" class="form-select" required>
                    <?php foreach ($monthsId as $mNum => $mLabel): ?>
                        <option value="<?= (int)$mNum; ?>" <?= ($selMonth === (int)$mNum) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($mLabel, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold small">Tahun</label>
                <select name="tahun" class="form-select" required>
                    <?php for ($y = $currentYear - 1; $y <= $currentYear + 2; $y++): ?>
                        <option value="<?= $y; ?>" <?= ($selYear === $y) ? 'selected' : ''; ?>><?= $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold small">Kebijakan Terhadap Jadwal Bulan Ini</label>
                <select name="preserve_mode" class="form-select">
                    <option value="only_unscheduled" <?= ($selMode === 'only_unscheduled') ? 'selected' : ''; ?>>
                        Hanya Kelas Belum Terjadwal (Jaga Jadwal Ada)
                    </option>
                    <option value="keep_manual" <?= ($selMode === 'keep_manual') ? 'selected' : ''; ?>>
                        Jaga Jadwal Manual, Susun Ulang Jadwal CSP
                    </option>
                    <option value="replace_month" <?= ($selMode === 'replace_month') ? 'selected' : ''; ?>>
                        Susun Ulang Penuh Bulan Ini (Dengan Konfirmasi)
                    </option>
                </select>
            </div>

            <div class="col-md-3 d-grid">
                <?php if ($can_manage_jadwal): ?>
                <button type="submit" class="btn btn-mint">
                    <i class="bi bi-play-circle-fill"></i> Generate Jadwal (Pratinjau)
                </button>
                <?php else: ?>
                <a href="?bulan=<?= $selMonth; ?>&tahun=<?= $selYear; ?>" class="btn btn-outline-secondary">Lihat Bulan</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- HASIL PRATINJAU CSP (BELUM DISIMPAN KE DB ATAU BARU SAJA DISIMPAN) -->
<?php if ($hasMatchingPreview): ?>
    <?php
    $isSaved = !empty($previewData['saved_to_db']);
    $solList = $previewData['solution'] ?? [];
    $monthlyList = $previewData['monthly_sessions'] ?? [];
    $failedList = $previewData['failed_classes'] ?? [];
    $excludedList = $previewData['excluded_classes'] ?? [];
    ?>

    <div class="alert <?= $isSaved ? 'alert-success' : (!empty($failedList) ? 'alert-warning' : 'alert-primary'); ?> border-0 shadow-sm mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div>
                <h6 class="fw-bold mb-1">
                    <?php if ($isSaved): ?>
                        <i class="bi bi-check-circle-fill me-1"></i> Jadwal Bulan <?= htmlspecialchars($monthName . ' ' . $selYear); ?> Telah Tersimpan di Database
                    <?php else: ?>
                        <i class="bi bi-eye-fill me-1"></i> Pratinjau Hasil CSP Backtracking — <?= htmlspecialchars($monthName . ' ' . $selYear); ?>
                    <?php endif; ?>
                </h6>
                <div class="small">
                    <?= htmlspecialchars((string)($previewData['message'] ?? '')); ?>
                    (Iterasi: <strong><?= (int)($previewData['steps'] ?? 0); ?></strong>,
                    Backtrack: <strong><?= (int)($previewData['backtracks'] ?? 0); ?></strong>,
                    Waktu: <strong><?= htmlspecialchars((string)($previewData['execution_time'] ?? 0)); ?> ms</strong>)
                </div>
            </div>

            <?php if (!$isSaved && $can_manage_jadwal && !empty($monthlyList)): ?>
                <?php
                $needReplaceMonth = ($selMode === 'replace_month' && $monthStats['total_aktif'] > 0)
                    || ($selMode === 'keep_manual' && $monthStats['total_csp'] > 0);
                $confirmMsg = $needReplaceMonth
                    ? "Simpan " . count($monthlyList) . " sesi jadwal ke database untuk {$monthName} {$selYear}? Jadwal CSP yang ada di bulan tersebut akan diganti sesuai kebijakan terpilih."
                    : "Simpan " . count($monthlyList) . " sesi jadwal baru ke database resmi untuk {$monthName} {$selYear}?";
                ?>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form method="POST"
                          action=""
                          class="d-flex flex-wrap align-items-center gap-2"
                          data-confirm="<?= htmlspecialchars($confirmMsg, ENT_QUOTES, 'UTF-8'); ?>"
                          data-confirm-title="Konfirmasi Simpan Jadwal Bulanan"
                          data-confirm-ok="Ya, Simpan ke Database"
                          data-confirm-icon="question">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal_csp'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="save_csp" value="1">
                        <input type="hidden" name="bulan" value="<?= $selMonth; ?>">
                        <input type="hidden" name="tahun" value="<?= $selYear; ?>">
                        <input type="hidden" name="preserve_mode" value="<?= htmlspecialchars($selMode, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="confirm_overwrite" value="1">
                        <?php if ($monthStats['legacy_null'] > 0): ?>
                            <label class="form-check form-check-inline mb-0 small bg-white px-2 py-1 rounded border">
                                <input class="form-check-input" type="checkbox" name="replace_legacy" value="1">
                                <span class="form-check-label">Ganti jadwal lama tanpa tanggal (<?= (int)$monthStats['legacy_null']; ?>)</span>
                            </label>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-success fw-semibold">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i> Simpan Jadwal ke Database
                        </button>
                    </form>

                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_jadwal_csp'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="clear_preview" value="1">
                        <input type="hidden" name="bulan" value="<?= $selMonth; ?>">
                        <input type="hidden" name="tahun" value="<?= $selYear; ?>">
                        <button type="submit" class="btn btn-outline-secondary btn-sm">Tutup Pratinjau</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- KALENDER PRATINJAU (JIKA BELUM DISIMPAN) -->
    <?php if (!$isSaved && !empty($calendarPreviewRows)): ?>
        <?= jadwal_render_monthly_calendar($selYear, $selMonth, $calendarPreviewRows, [
            'title'        => "Pratinjau Kalender Bulanan — {$monthName} {$selYear}",
            'subtitle'     => 'Pratinjau sebelum disimpan ke database. Klik sesi manapun untuk memeriksa detail kelas, siswa, tutor, dan ruangan.',
            'can_manage'   => false,
            'modal_prefix' => 'cspPreviewCal',
        ]); ?>
    <?php endif; ?>

    <!-- TABEL KELAS BERHASIL & GAGAL -->
    <div class="row g-4 mb-4">
        <div class="col-lg-<?= !empty($failedList) ? '7' : '12'; ?>">
            <div class="card h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-check2-all text-success me-2"></i>Kelas Berhasil Dijadwalkan (<?= count($solList); ?> Kelas &bull; <?= count($monthlyList); ?> Sesi Bulanan)
                    </h6>
                </div>
                <?php if (!empty($solList)): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kelas &amp; Jenjang</th>
                                <th>Tutor</th>
                                <th>Ruangan</th>
                                <th>Hari &amp; Sesi</th>
                                <th>Jumlah Tanggal</th>
                                <th>Siswa</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($solList as $idx => $s): ?>
                                <?php $themeS = jadwal_jenjang_theme($s['jenjang'] ?? 'Semua'); ?>
                                <tr>
                                    <td><?= $idx + 1; ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($s['nama_kelas']); ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($s['nama_paket'] ?? '-'); ?></small>
                                        <span class="badge ms-1" style="<?= $themeS['badge']; ?>font-size:10px;"><?= htmlspecialchars($themeS['label']); ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($s['nama_tutor']); ?></td>
                                    <td><?= htmlspecialchars($s['nama_ruangan']); ?></td>
                                    <td>
                                        <span class="badge bg-mint-soft text-dark border"><?= htmlspecialchars($s['hari']); ?></span>
                                        <div class="small fw-semibold mt-1"><?= substr($s['jam_mulai'], 0, 5) . '–' . substr($s['jam_selesai'], 0, 5); ?> WITA</div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= (int)($s['session_count'] ?? count($s['dates'] ?? [])); ?>x / bulan</span>
                                    </td>
                                    <td><?= (int)$s['total_siswa']; ?> / <?= (int)$s['kapasitas_ruangan']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="card-body text-center text-muted py-4">Tidak ada kelas yang berhasil dijadwalkan pada kombinasi kendala saat ini.</div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($failedList)): ?>
        <div class="col-lg-5">
            <div class="card h-100 border-danger-subtle">
                <div class="card-header bg-danger-subtle text-danger py-3">
                    <h6 class="mb-0 fw-bold">
                        <i class="bi bi-exclamation-octagon-fill me-2"></i>Kelas Belum Berhasil Dijadwalkan (<?= count($failedList); ?>)
                    </h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Kelas</th>
                                <th>Tutor</th>
                                <th>Alasan Kegagalan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($failedList as $fc): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($fc['nama_kelas'] ?? '-'); ?></div>
                                        <small class="text-muted"><?= (int)($fc['total_siswa'] ?? 0); ?> siswa</small>
                                    </td>
                                    <td><?= htmlspecialchars($fc['nama_tutor'] ?? '-'); ?></td>
                                    <td class="text-danger small fw-medium"><?= htmlspecialchars($fc['alasan'] ?? 'Kendala tidak terpenuhi.'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($excludedList)): ?>
        <div class="card mb-4">
            <div class="card-body py-2 px-3 small text-muted">
                <strong>Kelas Dibatalkan / Nonaktif (Dikecualikan Otomatis):</strong>
                <?php
                $exLabels = array_map(static fn($e) => ($e['nama_kelas'] ?? '') . ' [' . ($e['status_kelas'] ?? '') . ']', $excludedList);
                echo htmlspecialchars(implode(', ', $exLabels), ENT_QUOTES, 'UTF-8');
                ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- KALENDER BULANAN RESMI TERSIMPAN DI DATABASE -->
<?php
echo jadwal_render_monthly_calendar($selYear, $selMonth, $dbMonthSessions, [
    'title'        => "Jadwal Resmi Tersimpan di Database — {$monthName} {$selYear}",
    'subtitle'     => 'Data real-time dari tabel jadwal. Seluruh Admin melihat jadwal yang sama; klik jadwal untuk detail.',
    'prev_url'     => $prevCalUrl,
    'next_url'     => $nextCalUrl,
    'can_manage'   => has_permission('informasi_jadwal', 'manage'),
    'edit_url'     => base_url('modules/jadwal/informasi.php?bulan=' . $selMonth . '&tahun=' . $selYear),
    'modal_prefix' => 'cspDbCal',
]);
?>

<!-- STATUS KELAS BELUM TERJADWAL & KELAS DIBATALKAN -->
<div class="row g-4">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-hourglass-split text-warning me-2"></i>Kelas Aktif Belum Terjadwal (<?= htmlspecialchars($monthName . ' ' . $selYear); ?>)</h6>
                <span class="badge bg-warning-subtle text-dark"><?= count($unscheduledMonthClasses); ?> Kelas</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($unscheduledMonthClasses)): ?>
                    <div class="p-3 small text-success"><i class="bi bi-check-circle me-1"></i>Seluruh kelas aktif telah memiliki jadwal pada bulan ini.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($unscheduledMonthClasses as $uc): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><strong><?= htmlspecialchars($uc['nama_kelas']); ?></strong> <span class="text-muted">(<?= htmlspecialchars($uc['nama_paket'] ?? '-'); ?>)</span></span>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($uc['jenjang'] ?? '-'); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-slash-circle text-danger me-2"></i>Kelas Dibatalkan / Selesai (Tidak Dijadwalkan)</h6>
                <span class="badge bg-danger-subtle text-danger"><?= count($cancelledClassesDb); ?> Kelas</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($cancelledClassesDb)): ?>
                    <div class="p-3 small text-muted">Tidak ada kelas berstatus Batal atau Selesai.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($cancelledClassesDb as $cc): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><strong><?= htmlspecialchars($cc['nama_kelas']); ?></strong> <span class="text-muted">(<?= htmlspecialchars($cc['nama_paket'] ?? '-'); ?>)</span></span>
                                <span class="badge bg-danger-subtle text-danger"><?= htmlspecialchars($cc['status_kelas']); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
require_once BASEPATH . '/includes/footer.php';
?>
