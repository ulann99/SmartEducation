<?php
/**
 * CSP Solver dengan Algoritma Backtracking untuk Penjadwalan Satu Bulan Penuh
 * SMART EDUCATION PAREPARE
 *
 * Constraint Satisfaction Problem (CSP):
 * - Variables: Kelas bimbingan belajar berstatus Aktif yang memenuhi prasyarat
 * - Domain: Kombinasi (Hari Operasional, Sesi Jam Resmi, Ruangan Aktif)
 *   - Senin, Rabu, Jumat : 14:00-15:00, 15:00-16:00, 16:00-17:00
 *   - Selasa, Kamis, Sabtu: 10:00-11:00, 11:00-12:00, 14:00-15:00, 15:00-16:00, 16:00-17:00
 *   - Minggu             : Libur (tidak ada kegiatan pembelajaran)
 * - Constraints:
 *   1. Tutor tidak mengajar dua kelas pada waktu bersamaan & sesuai ketersediaan waktunya
 *   2. Ruangan tidak digunakan dua kelas secara bersamaan
 *   3. Siswa tidak mengikuti dua kelas pada waktu bersamaan
 *   4. Kapasitas ruangan >= jumlah siswa aktif terdaftar di kelas (dan <= max_siswa)
 *   5. Jadwal tidak bertabrakan dengan jam sekolah reguler masing-masing siswa + jeda perjalanan
 *   6. Kelas dan siswa yang dibatalkan / nonaktif tidak diikutsertakan
 */

require_once dirname(__DIR__, 2) . '/includes/jadwal_calendar_helper.php';

class CSPSolver {
    private $pdo;
    private $year;
    private $month;
    private $periode;
    private $preserveMode; // 'replace_month' | 'keep_manual' | 'only_unscheduled'
    private $days = [];
    private $datesByDay = [];

    private $rooms = [];
    private $roomById = [];
    private $classes = [];
    private $classById = [];
    private $fixedSchedules = [];
    private $existingMonthClassIds = [];
    private $excludedCancelledClasses = [];
    private $precheckFailedClasses = [];
    private $failedClasses = [];
    private $conflictLog = [];
    private $stepsExplored = 0;
    private $backtrackCount = 0;
    private $maxSteps = 150000;
    private $limitReached = false;

    public function __construct($pdo, ?int $year = null, ?int $month = null, array $options = []) {
        $this->pdo = $pdo;
        $this->year = ($year !== null && $year >= 2020 && $year <= 2100) ? $year : (int)date('Y');
        $this->month = ($month !== null && $month >= 1 && $month <= 12) ? $month : (int)date('n');
        $this->periode = sprintf('%04d-%02d', $this->year, $this->month);

        $mode = (string)($options['preserve_mode'] ?? 'replace_month');
        $this->preserveMode = in_array($mode, ['replace_month', 'keep_manual', 'only_unscheduled'], true)
            ? $mode
            : 'replace_month';

        $this->days = jadwal_operational_days();
        foreach ($this->days as $d) {
            $this->datesByDay[$d] = jadwal_dates_for_weekday_in_month($this->year, $this->month, $d);
        }

        $this->loadData();
    }

    private function loadData(): void {
        $this->rooms = [];
        $this->roomById = [];
        $this->classes = [];
        $this->classById = [];
        $this->fixedSchedules = [];
        $this->existingMonthClassIds = [];
        $this->excludedCancelledClasses = [];
        $this->precheckFailedClasses = [];
        $this->failedClasses = [];

        // 1. Ruangan aktif (urut kapasitas ASC untuk best-fit)
        $stmt_r = $this->pdo->query("
            SELECT * FROM ruangan
            WHERE status_ruangan = 'Aktif'
            ORDER BY kapasitas ASC, id_ruangan ASC
        ");
        $this->rooms = $stmt_r->fetchAll(PDO::FETCH_ASSOC);
        foreach ($this->rooms as $r) {
            $this->roomById[(int)$r['id_ruangan']] = $r;
        }

        $maxRoomCap = 0;
        foreach ($this->rooms as $rm) {
            if ((int)$rm['kapasitas'] > $maxRoomCap) {
                $maxRoomCap = (int)$rm['kapasitas'];
            }
        }

        // 2. Muat jadwal aktif yang sudah ada pada bulan target (tanggal dalam bulan ini)
        $monthStart = sprintf('%04d-%02d-01', $this->year, $this->month);
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $stmtMonthJ = $this->pdo->prepare("
            SELECT j.*, k.nama_kelas
            FROM jadwal j
            INNER JOIN kelas k ON k.id_kelas = j.id_kelas
            WHERE j.status_jadwal = 'Aktif'
              AND j.tanggal BETWEEN :m_start AND :m_end
            ORDER BY j.tanggal ASC, j.jam_mulai ASC
        ");
        $stmtMonthJ->execute([':m_start' => $monthStart, ':m_end' => $monthEnd]);
        $monthActiveRows = $stmtMonthJ->fetchAll(PDO::FETCH_ASSOC);

        // Siapkan daftar siswa per kelas untuk fixedSchedules jika diperlukan
        $fixedCandidateRows = [];
        foreach ($monthActiveRows as $mj) {
            $kid = (int)$mj['id_kelas'];
            $this->existingMonthClassIds[$kid] = true;
            if ($this->preserveMode === 'only_unscheduled') {
                $fixedCandidateRows[] = $mj;
            } elseif ($this->preserveMode === 'keep_manual' && ($mj['metode_pembuatan'] ?? '') === 'Manual') {
                $fixedCandidateRows[] = $mj;
            }
        }

        foreach ($fixedCandidateRows as $fj) {
            $fj['siswa_ids'] = $this->fetchActiveStudentIdsForClass((int)$fj['id_kelas'], null);
            $this->fixedSchedules[] = $fj;
        }

        // 3. Muat seluruh kelas (pisahkan kelas Aktif vs Batal/Selesai)
        $stmt_c = $this->pdo->query("
            SELECT k.*,
                   p.nama_paket, p.jenjang, p.status AS status_paket,
                   t.nama_tutor, t.status_tutor, t.hari_tersedia, t.jam_tersedia_mulai, t.jam_tersedia_selesai
            FROM kelas k
            LEFT JOIN paket_belajar p ON k.id_paket = p.id_paket
            LEFT JOIN tutor t ON k.id_tutor = t.id_tutor
            ORDER BY k.id_kelas ASC
        ");
        $all_classes = $stmt_c->fetchAll(PDO::FETCH_ASSOC);

        $stmt_s = $this->pdo->prepare("
            SELECT DISTINCT
                s.id_siswa,
                s.kode_siswa,
                s.nama_lengkap,
                s.jenjang,
                s.sekolah_asal,
                s.jam_sekolah_mulai,
                s.jam_pulang_sekolah,
                s.jam_pulang_jumat,
                s.sekolah_sabtu,
                s.jam_pulang_sabtu,
                s.jeda_perjalanan_menit,
                s.jadwal_sekolah_json
            FROM anggota_kelas ak
            INNER JOIN siswa s ON s.id_siswa = ak.id_siswa AND s.status_siswa = 'Aktif'
            WHERE ak.id_kelas = :id_kelas
              AND (
                  :id_paket_null IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd
                      WHERE pd.id_siswa = ak.id_siswa
                        AND pd.id_paket = :id_paket
                        AND pd.status_pendaftaran = 'Diterima'
                  )
              )
            ORDER BY s.nama_lengkap ASC
        ");

        $schedulableRaw = [];
        foreach ($all_classes as $cls) {
            $kid = (int)$cls['id_kelas'];
            $statusKelas = (string)($cls['status_kelas'] ?? 'Aktif');

            // Kelas yang dibatalkan / selesai tidak ikut dijadwalkan
            if ($statusKelas !== 'Aktif') {
                $this->excludedCancelledClasses[] = [
                    'id_kelas'     => $kid,
                    'kode_kelas'   => $cls['kode_kelas'] ?? '',
                    'nama_kelas'   => $cls['nama_kelas'],
                    'jenjang'      => $cls['jenjang'] ?? '-',
                    'status_kelas' => $statusKelas,
                    'alasan'       => "Kelas berstatus '{$statusKelas}' sehingga tidak diikutsertakan dalam penjadwalan.",
                ];
                continue;
            }

            if ($this->preserveMode === 'only_unscheduled' && isset($this->existingMonthClassIds[$kid])) {
                continue;
            }

            if (empty($cls['id_paket']) || empty($cls['nama_paket'])) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord($cls, 0, 'Prasyarat Paket', "Kelas '{$cls['nama_kelas']}' belum terhubung dengan paket belajar.");
                continue;
            }
            if (strtolower((string)($cls['status_paket'] ?? '')) !== 'aktif') {
                $this->precheckFailedClasses[] = $this->makeFailedRecord($cls, 0, 'Paket Nonaktif', "Paket '{$cls['nama_paket']}' untuk kelas '{$cls['nama_kelas']}' berstatus nonaktif.");
                continue;
            }
            if (empty($cls['id_tutor']) || empty($cls['nama_tutor'])) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord($cls, 0, 'Tutor Kosong', "Kelas '{$cls['nama_kelas']}' belum memiliki tutor pengajar.");
                continue;
            }
            if (($cls['status_tutor'] ?? '') !== 'Aktif') {
                $this->precheckFailedClasses[] = $this->makeFailedRecord($cls, 0, 'Tutor Tidak Aktif', "Tutor '{$cls['nama_tutor']}' berstatus {$cls['status_tutor']}.");
                continue;
            }
            if (empty($this->rooms)) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord($cls, 0, 'Ruangan Kosong', 'Tidak ada ruangan belajar berstatus Aktif di database.');
                continue;
            }

            $idPaketVal = (int)$cls['id_paket'];
            $stmt_s->execute([
                ':id_kelas'      => $kid,
                ':id_paket_null' => $idPaketVal,
                ':id_paket'      => $idPaketVal,
            ]);
            $students = $stmt_s->fetchAll(PDO::FETCH_ASSOC);
            $student_ids = array_map(fn($s) => (int)$s['id_siswa'], $students);
            $totalSiswa = count($students);

            $maxSiswa = (int)($cls['max_siswa'] ?? 0);
            if ($maxSiswa > 0 && $totalSiswa > $maxSiswa) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord(
                    $cls,
                    $totalSiswa,
                    'Melebihi Maksimal Kelas',
                    "Jumlah siswa aktif ({$totalSiswa}) melebihi batas maksimal kelas ({$maxSiswa})."
                );
                continue;
            }
            if ($totalSiswa > $maxRoomCap) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord(
                    $cls,
                    $totalSiswa,
                    'Kapasitas Ruangan',
                    "Jumlah siswa aktif ({$totalSiswa}) melebihi kapasitas ruangan terbesar ({$maxRoomCap})."
                );
                continue;
            }

            $cls['id_kelas'] = $kid;
            $cls['id_paket'] = $idPaketVal;
            $cls['id_tutor'] = (int)$cls['id_tutor'];
            $cls['id_ruangan'] = !empty($cls['id_ruangan']) ? (int)$cls['id_ruangan'] : null;
            $cls['students'] = $students;
            $cls['siswa_ids'] = $student_ids;
            $cls['daftar_siswa_kelas'] = implode(', ', array_map(fn($s) => $s['nama_lengkap'], $students));
            $cls['total_siswa'] = $totalSiswa;
            $cls['jenis_program'] = function_exists('derive_program_by_paket')
                ? derive_program_by_paket($cls['nama_paket'])
                : ((stripos((string)$cls['nama_paket'], 'privat') !== false) ? 'Privat' : 'Reguler');
            $cls['tutor_info'] = [
                'id_tutor'             => (int)$cls['id_tutor'],
                'nama_tutor'           => $cls['nama_tutor'],
                'status_tutor'         => $cls['status_tutor'],
                'hari_tersedia'        => $cls['hari_tersedia'] ?? 'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu',
                'jam_tersedia_mulai'   => $cls['jam_tersedia_mulai'] ?? '10:00:00',
                'jam_tersedia_selesai' => $cls['jam_tersedia_selesai'] ?? '17:00:00',
            ];

            // Bangun domain unary valid (hari, slot, ruangan) dengan pruning jam sekolah + jeda perjalanan + tutor + ruangan + fixed
            $domainBuild = $this->buildUnaryValidDomain($cls);
            $cls['candidates'] = $domainBuild['candidates'];
            $cls['domain_size'] = count($domainBuild['candidates']);

            if ($cls['domain_size'] === 0) {
                $this->precheckFailedClasses[] = $this->makeFailedRecord(
                    $cls,
                    $totalSiswa,
                    $domainBuild['primary_category'],
                    $domainBuild['summary_reason']
                );
                continue;
            }

            $cls['degree'] = 0;
            $schedulableRaw[] = $cls;
        }

        // Hitung Degree Heuristic antar kelas (berbagi tutor atau berbagi siswa)
        $n = count($schedulableRaw);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $sameTutor = ($schedulableRaw[$i]['id_tutor'] === $schedulableRaw[$j]['id_tutor']);
                $sharedStudent = !empty(array_intersect($schedulableRaw[$i]['siswa_ids'], $schedulableRaw[$j]['siswa_ids']));
                if ($sameTutor || $sharedStudent) {
                    $schedulableRaw[$i]['degree']++;
                    $schedulableRaw[$j]['degree']++;
                }
            }
        }

        // Variable ordering: MRV (domain_size ASC) -> Degree DESC -> total_siswa DESC -> id_kelas ASC
        usort($schedulableRaw, function ($a, $b) {
            if ($a['domain_size'] !== $b['domain_size']) {
                return $a['domain_size'] <=> $b['domain_size'];
            }
            if ($a['degree'] !== $b['degree']) {
                return $b['degree'] <=> $a['degree'];
            }
            if ($a['total_siswa'] !== $b['total_siswa']) {
                return $b['total_siswa'] <=> $a['total_siswa'];
            }
            return $a['id_kelas'] <=> $b['id_kelas'];
        });

        $this->classes = $schedulableRaw;
        foreach ($this->classes as $c) {
            $this->classById[$c['id_kelas']] = $c;
        }
    }

    private function fetchActiveStudentIdsForClass(int $idKelas, ?int $idPaket): array {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT ak.id_siswa
            FROM anggota_kelas ak
            INNER JOIN siswa s ON s.id_siswa = ak.id_siswa AND s.status_siswa = 'Aktif'
            WHERE ak.id_kelas = :id_kelas
              AND (
                  :id_paket_null IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM pendaftaran pd
                      WHERE pd.id_siswa = ak.id_siswa
                        AND pd.id_paket = :id_paket
                        AND pd.status_pendaftaran = 'Diterima'
                  )
              )
        ");
        $stmt->execute([
            ':id_kelas'      => $idKelas,
            ':id_paket_null' => $idPaket,
            ':id_paket'      => $idPaket,
        ]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function makeFailedRecord(array $cls, int $totalSiswa, string $kategori, string $alasan): array {
        return [
            'id_kelas'    => (int)($cls['id_kelas'] ?? 0),
            'kode_kelas'  => (string)($cls['kode_kelas'] ?? ''),
            'nama_kelas'  => (string)($cls['nama_kelas'] ?? '-'),
            'nama_paket'  => (string)($cls['nama_paket'] ?? '-'),
            'jenjang'     => (string)($cls['jenjang'] ?? '-'),
            'nama_tutor'  => (string)($cls['nama_tutor'] ?? '-'),
            'total_siswa' => $totalSiswa,
            'kategori'    => $kategori,
            'alasan'      => $alasan,
        ];
    }

    /**
     * Bangun kandidat domain unary yang lolos:
     * 1) Hari & sesi waktu operasional resmi (tanpa Minggu)
     * 2) Ketersediaan hari & jam tutor
     * 3) Jam sekolah reguler & jeda perjalanan seluruh siswa aktif di kelas
     * 4) Kapasitas ruangan aktif >= jumlah siswa
     * 5) Bebas bentrok terhadap jadwal tetap (fixedSchedules) pada tanggal-tanggal bulan target
     */
    private function buildUnaryValidDomain(array $cls): array {
        $candidates = [];
        $sampleFailReasons = [];
        $schoolFailCount = 0;
        $tutorFailCount = 0;
        $fixedFailCount = 0;
        $totalSlotsChecked = 0;

        // Urutkan ruangan: prioritaskan ruangan pilihan kelas jika valid & cukup, lalu kapasitas ASC (best-fit)
        $orderedRooms = [];
        foreach ($this->rooms as $rm) {
            if ((int)$rm['kapasitas'] >= (int)$cls['total_siswa']) {
                $orderedRooms[] = $rm;
            }
        }
        $prefRoomId = !empty($cls['id_ruangan']) ? (int)$cls['id_ruangan'] : 0;
        if ($prefRoomId > 0) {
            usort($orderedRooms, function ($r1, $r2) use ($prefRoomId) {
                $p1 = ((int)$r1['id_ruangan'] === $prefRoomId) ? 0 : 1;
                $p2 = ((int)$r2['id_ruangan'] === $prefRoomId) ? 0 : 1;
                if ($p1 !== $p2) return $p1 <=> $p2;
                return (int)$r1['kapasitas'] <=> (int)$r2['kapasitas'];
            });
        }

        // Rotasi urutan hari agar sebaran antar kelas lebih merata di kalender bulanan
        $numDays = count($this->days);
        $offset = ((int)$cls['id_kelas']) % $numDays;
        $orderedDays = [];
        for ($d = 0; $d < $numDays; $d++) {
            $orderedDays[] = $this->days[($offset + $d) % $numDays];
        }

        foreach ($orderedDays as $day) {
            $datesForDay = $this->datesByDay[$day] ?? [];
            if (empty($datesForDay)) {
                continue; // Hari ini tidak muncul di bulan ini
            }

            $daySlots = jadwal_slots_by_day($day);
            foreach ($daySlots as $slot) {
                $totalSlotsChecked++;

                // Cek ketersediaan tutor pada hari & sesi ini
                $tutorErr = jadwal_check_tutor_availability($cls['tutor_info'], $day, $slot['mulai'], $slot['selesai']);
                if ($tutorErr !== null) {
                    $tutorFailCount++;
                    if (count($sampleFailReasons) < 6) {
                        $sampleFailReasons[] = "{$day} {$slot['label']}: {$tutorErr}";
                    }
                    continue;
                }

                // Cek jam sekolah reguler + jeda perjalanan seluruh siswa kelas ini
                $schoolErr = null;
                foreach ($cls['students'] as $stu) {
                    $err = jadwal_check_student_school_conflict($stu, $day, $slot['mulai'], $slot['selesai']);
                    if ($err !== null) {
                        $schoolErr = $err;
                        break;
                    }
                }
                if ($schoolErr !== null) {
                    $schoolFailCount++;
                    if (count($sampleFailReasons) < 6) {
                        $sampleFailReasons[] = "{$day} {$slot['label']}: {$schoolErr}";
                    }
                    continue;
                }

                // Untuk setiap ruangan yang muat, cek fixed schedules pada bulan ini
                foreach ($orderedRooms as $room) {
                    $fixedErr = $this->checkFixedScheduleConflict($cls, $day, $slot['mulai'], $slot['selesai'], (int)$room['id_ruangan'], $datesForDay);
                    if ($fixedErr !== null) {
                        $fixedFailCount++;
                        if (count($sampleFailReasons) < 6) {
                            $sampleFailReasons[] = "{$day} {$slot['label']} ({$room['nama_ruangan']}): {$fixedErr}";
                        }
                        continue;
                    }

                    $candidates[] = [
                        'hari'      => $day,
                        'slot_data' => $slot,
                        'ruangan'   => $room,
                    ];
                }
            }
        }

        // Susun ringkasan alasan jika domain kosong
        $primaryCategory = 'Tidak Ada Slot Valid';
        $summaryReason = '';
        if (empty($candidates)) {
            if ($schoolFailCount > 0 && $schoolFailCount >= $tutorFailCount) {
                $primaryCategory = 'Jam Sekolah & Jeda Perjalanan';
                $summaryReason = "Seluruh sesi operasional bentrok dengan jam sekolah/jeda perjalanan siswa atau ketersediaan tutor. Contoh: " . implode(' | ', array_slice($sampleFailReasons, 0, 3));
            } elseif ($tutorFailCount >= $totalSlotsChecked) {
                $primaryCategory = 'Ketersediaan Tutor';
                $summaryReason = "Tutor '{$cls['nama_tutor']}' tidak memiliki ketersediaan waktu yang cocok dengan sesi operasional kelas. Contoh: " . implode(' | ', array_slice($sampleFailReasons, 0, 2));
            } elseif ($fixedFailCount > 0) {
                $primaryCategory = 'Bentrok Jadwal Tetap';
                $summaryReason = "Seluruh kombinasi hari, sesi, dan ruangan bentrok dengan jadwal tetap yang sudah tersimpan. Contoh: " . implode(' | ', array_slice($sampleFailReasons, 0, 2));
            } else {
                $summaryReason = !empty($sampleFailReasons)
                    ? implode(' | ', array_slice($sampleFailReasons, 0, 3))
                    : 'Tidak ditemukan kombinasi hari, sesi, dan ruangan yang memenuhi kendala.';
            }
        }

        return [
            'candidates'       => $candidates,
            'primary_category' => $primaryCategory,
            'summary_reason'   => $summaryReason,
        ];
    }

    private function checkFixedScheduleConflict(array $cls, string $day, string $mulai, string $selesai, int $roomId, array $datesForDay): ?string {
        if (empty($this->fixedSchedules)) {
            return null;
        }
        $dateLookup = array_flip($datesForDay);

        foreach ($this->fixedSchedules as $fs) {
            $fsTgl = trim((string)($fs['tanggal'] ?? ''));
            if ($fsTgl !== '' && $fsTgl !== '0000-00-00') {
                if (!isset($dateLookup[$fsTgl])) {
                    continue;
                }
            } elseif ((string)$fs['hari'] !== $day) {
                continue;
            }

            if (!($mulai < $fs['jam_selesai'] && $selesai > $fs['jam_mulai'])) {
                continue;
            }

            if ((int)$cls['id_tutor'] === (int)$fs['id_tutor']) {
                return "Bentrok Tutor dengan jadwal tetap '{$fs['nama_kelas']}' ({$fsTgl}).";
            }
            if ($roomId === (int)$fs['id_ruangan']) {
                return "Bentrok Ruangan dengan jadwal tetap '{$fs['nama_kelas']}' ({$fsTgl}).";
            }
            if (!empty($cls['siswa_ids']) && !empty($fs['siswa_ids']) && !empty(array_intersect($cls['siswa_ids'], $fs['siswa_ids']))) {
                return "Bentrok Siswa dengan jadwal tetap '{$fs['nama_kelas']}' ({$fsTgl}).";
            }
        }
        return null;
    }

    public function getYear(): int { return $this->year; }
    public function getMonth(): int { return $this->month; }
    public function getPeriode(): string { return $this->periode; }
    public function getClasses(): array { return $this->classes; }
    public function getRooms(): array { return $this->rooms; }
    public function getDays(): array { return $this->days; }
    public function getExcludedCancelledClasses(): array { return $this->excludedCancelledClasses; }
    public function getUnschedulableReasons(): array {
        return array_map(fn($f) => "{$f['nama_kelas']}: {$f['alasan']}", $this->precheckFailedClasses);
    }

    /**
     * Periksa konsistensi kandidat $domain untuk $class terhadap $assignment saat ini.
     */
    private function isConsistent(array $class, array $domain, array $assignment, ?string &$conflictReason = null): bool {
        $c_tutor = (int)$class['id_tutor'];
        $c_students = $class['siswa_ids'];
        $d_day = $domain['hari'];
        $d_mulai = $domain['slot_data']['mulai'];
        $d_selesai = $domain['slot_data']['selesai'];
        $d_room = $domain['ruangan'];

        // Periksa bentrok dengan kelas yang sudah ditugaskan pada cabang backtracking
        foreach ($assignment as $assigned_class_id => $assigned_domain) {
            $assigned_class = $this->classById[(int)$assigned_class_id] ?? null;
            if (!$assigned_class) continue;

            if ($d_day !== $assigned_domain['hari']) {
                continue;
            }
            $a_mulai = $assigned_domain['slot_data']['mulai'];
            $a_selesai = $assigned_domain['slot_data']['selesai'];
            if (!($d_mulai < $a_selesai && $d_selesai > $a_mulai)) {
                continue;
            }

            if ($c_tutor === (int)$assigned_class['id_tutor']) {
                $conflictReason = "Bentrok Tutor: {$class['nama_tutor']} sudah mengajar '{$assigned_class['nama_kelas']}' pada {$d_day} {$domain['slot_data']['label']}.";
                return false;
            }
            if ((int)$d_room['id_ruangan'] === (int)$assigned_domain['ruangan']['id_ruangan']) {
                $conflictReason = "Bentrok Ruangan: {$d_room['nama_ruangan']} sudah dipakai '{$assigned_class['nama_kelas']}' pada {$d_day} {$domain['slot_data']['label']}.";
                return false;
            }
            if (!empty($c_students) && !empty($assigned_class['siswa_ids'])) {
                $intersect = array_intersect($c_students, $assigned_class['siswa_ids']);
                if (!empty($intersect)) {
                    $conflictReason = "Bentrok Siswa: " . count($intersect) . " siswa terdaftar bersamaan di '{$assigned_class['nama_kelas']}' pada {$d_day} {$domain['slot_data']['label']}.";
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Backtracking Search pada subset kelas tertentu.
     */
    private function backtrackList(array $classList, int $index, array $assignment) {
        if ($this->stepsExplored >= $this->maxSteps) {
            $this->limitReached = true;
            return false;
        }
        $this->stepsExplored++;

        if ($index >= count($classList)) {
            return $assignment;
        }

        $class = $classList[$index];
        foreach ($class['candidates'] as $domain) {
            if ($this->limitReached) {
                return false;
            }

            $conflictReason = null;
            if ($this->isConsistent($class, $domain, $assignment, $conflictReason)) {
                $assignment[$class['id_kelas']] = $domain;
                $result = $this->backtrackList($classList, $index + 1, $assignment);
                if ($result !== false) {
                    return $result;
                }
                $this->backtrackCount++;
                unset($assignment[$class['id_kelas']]);
            } else {
                if (count($this->conflictLog) < 25 && $conflictReason !== null) {
                    $this->conflictLog[] = [
                        'kelas'   => $class['nama_kelas'],
                        'tutor'   => $class['nama_tutor'],
                        'hari'    => $domain['hari'],
                        'slot'    => $domain['slot_data']['label'],
                        'ruangan' => $domain['ruangan']['nama_ruangan'],
                        'alasan'  => $conflictReason,
                    ];
                }
            }
        }

        return false;
    }

    /**
     * Jika tidak semua kelas dapat dijadwalkan secara bersamaan, gunakan Backtracking untuk mencari
     * himpunan maksimal kelas yang bebas konflik serta identifikasi alasan kelas yang gagal.
     */
    private function solveMaximalWithDiagnostics(): array {
        $scheduledClasses = [];
        $assignment = [];
        $failedDuringSolve = [];

        foreach ($this->classes as $cls) {
            // Coba tambahkan $cls ke himpunan kelas yang sudah berhasil + jalankan ulang Backtracking
            // agar Backtracking tetap bisa merelokasi kelas sebelumnya jika memungkinkan!
            $trialList = array_merge($scheduledClasses, [$cls]);
            $res = $this->backtrackList($trialList, 0, []);
            if ($res !== false) {
                $scheduledClasses = $trialList;
                $assignment = $res;
            } else {
                // Diagnosis spesifik mengapa $cls tidak bisa masuk bersama $assignment saat ini
                $diagReason = $this->diagnoseClassFailure($cls, $assignment);
                $failedDuringSolve[] = $this->makeFailedRecord(
                    $cls,
                    (int)$cls['total_siswa'],
                    $diagReason['kategori'],
                    $diagReason['alasan']
                );
            }
        }

        return [
            'assignment' => $assignment,
            'failed'     => $failedDuringSolve,
        ];
    }

    private function diagnoseClassFailure(array $cls, array $assignment): array {
        $reasons = [];
        $tutorHit = 0;
        $roomHit = 0;
        $studentHit = 0;

        foreach ($cls['candidates'] as $dom) {
            $err = null;
            $this->isConsistent($cls, $dom, $assignment, $err);
            if ($err !== null) {
                if (stripos($err, 'Bentrok Tutor') !== false) $tutorHit++;
                elseif (stripos($err, 'Bentrok Ruangan') !== false) $roomHit++;
                elseif (stripos($err, 'Bentrok Siswa') !== false) $studentHit++;
                if (count($reasons) < 3) {
                    $reasons[] = $err;
                }
            }
        }

        $kat = 'Bentrok Jadwal';
        if ($tutorHit >= $roomHit && $tutorHit >= $studentHit && $tutorHit > 0) {
            $kat = 'Bentrok Tutor';
        } elseif ($studentHit >= $roomHit && $studentHit > 0) {
            $kat = 'Bentrok Siswa';
        } elseif ($roomHit > 0) {
            $kat = 'Bentrok Ruangan';
        }

        $alasan = !empty($reasons)
            ? 'Tidak ditemukan slot bebas bentrok pada seluruh domain yang memenuhi jam sekolah. Contoh konflik: ' . implode(' | ', $reasons)
            : 'Tidak ditemukan kombinasi hari, sesi, dan ruangan yang bebas bentrok.';

        return ['kategori' => $kat, 'alasan' => $alasan];
    }

    /**
     * Format solusi mingguan + ekspansi ke seluruh tanggal operasional satu bulan penuh.
     */
    private function formatAndExpandSolution(array $assignment): array {
        $formatted = [];
        $monthlySessions = [];

        foreach ($assignment as $id_kelas => $dom) {
            $cls = $this->classById[(int)$id_kelas] ?? null;
            if (!$cls) continue;

            $hari = $dom['hari'];
            $dates = $this->datesByDay[$hari] ?? [];
            if (empty($dates)) continue;

            $rowClass = [
                'id_kelas'           => (int)$id_kelas,
                'kode_kelas'         => $cls['kode_kelas'],
                'nama_kelas'         => $cls['nama_kelas'],
                'id_paket'           => (int)$cls['id_paket'],
                'nama_paket'         => $cls['nama_paket'],
                'jenjang'            => $cls['jenjang'] ?? '-',
                'jenis_program'      => $cls['jenis_program'] ?? 'Reguler',
                'id_tutor'           => (int)$cls['id_tutor'],
                'nama_tutor'         => $cls['nama_tutor'],
                'id_ruangan'         => (int)$dom['ruangan']['id_ruangan'],
                'nama_ruangan'       => $dom['ruangan']['nama_ruangan'],
                'lokasi'             => $dom['ruangan']['lokasi'] ?? '',
                'kapasitas_ruangan'  => (int)$dom['ruangan']['kapasitas'],
                'total_siswa'        => (int)$cls['total_siswa'],
                'daftar_siswa_kelas' => $cls['daftar_siswa_kelas'] ?? '',
                'hari'               => $hari,
                'jam_mulai'          => $dom['slot_data']['mulai'],
                'jam_selesai'        => $dom['slot_data']['selesai'],
                'slot_label'         => $dom['slot_data']['label'],
                'dates'              => $dates,
                'session_count'      => count($dates),
            ];
            $formatted[] = $rowClass;

            foreach ($dates as $dt) {
                $monthlySessions[] = [
                    'id_jadwal'          => 0,
                    'kode_jadwal'        => 'PREVIEW',
                    'id_kelas'           => (int)$id_kelas,
                    'kode_kelas'         => $cls['kode_kelas'],
                    'nama_kelas'         => $cls['nama_kelas'],
                    'id_paket'           => (int)$cls['id_paket'],
                    'nama_paket'         => $cls['nama_paket'],
                    'jenjang'            => $cls['jenjang'] ?? '-',
                    'jenjang_paket'      => $cls['jenjang'] ?? '-',
                    'id_tutor'           => (int)$cls['id_tutor'],
                    'nama_tutor'         => $cls['nama_tutor'],
                    'id_ruangan'         => (int)$dom['ruangan']['id_ruangan'],
                    'nama_ruangan'       => $dom['ruangan']['nama_ruangan'],
                    'lokasi'             => $dom['ruangan']['lokasi'] ?? '',
                    'kapasitas'          => (int)$dom['ruangan']['kapasitas'],
                    'kapasitas_ruangan'  => (int)$dom['ruangan']['kapasitas'],
                    'total_siswa'        => (int)$cls['total_siswa'],
                    'daftar_siswa_kelas' => $cls['daftar_siswa_kelas'] ?? '',
                    'hari'               => $hari,
                    'tanggal'            => $dt,
                    'periode'            => $this->periode,
                    'jam_mulai'          => $dom['slot_data']['mulai'],
                    'jam_selesai'        => $dom['slot_data']['selesai'],
                    'status_jadwal'      => 'Aktif',
                    'metode_pembuatan'   => 'CSP_Backtracking',
                ];
            }
        }

        $dayOrder = array_flip($this->days);
        usort($formatted, function ($a, $b) use ($dayOrder) {
            $da = $dayOrder[$a['hari']] ?? 99;
            $db = $dayOrder[$b['hari']] ?? 99;
            if ($da !== $db) return $da <=> $db;
            $tc = strcmp($a['jam_mulai'], $b['jam_mulai']);
            if ($tc !== 0) return $tc;
            return $a['id_kelas'] <=> $b['id_kelas'];
        });

        usort($monthlySessions, function ($a, $b) {
            $dc = strcmp($a['tanggal'], $b['tanggal']);
            if ($dc !== 0) return $dc;
            $tc = strcmp($a['jam_mulai'], $b['jam_mulai']);
            if ($tc !== 0) return $tc;
            return $a['id_kelas'] <=> $b['id_kelas'];
        });

        return [
            'solution'         => $formatted,
            'monthly_sessions' => $monthlySessions,
        ];
    }

    /**
     * Validasi independen seluruh solusi terhadap seluruh kendala sistem:
     * - Hari & jam operasional (tanpa Minggu)
     * - Kapasitas ruangan & max_siswa
     * - Ketersediaan tutor
     * - Jam sekolah reguler & jeda perjalanan setiap siswa
     * - Bebas bentrok tutor, ruangan, dan siswa antar kelas serta jadwal tetap
     */
    public function validateSolution(array $solution): array {
        $errors = [];
        $seenClasses = [];

        foreach ($solution as $i => $row) {
            $kid = (int)($row['id_kelas'] ?? 0);
            if ($kid <= 0) {
                $errors[] = 'ID kelas pada solusi tidak valid.';
                continue;
            }
            if (isset($seenClasses[$kid])) {
                $errors[] = "Jadwal ganda terdeteksi pada kelas '{$row['nama_kelas']}'.";
            }
            $seenClasses[$kid] = true;

            if ($row['hari'] === 'Minggu' || !jadwal_is_valid_operational_slot((string)$row['hari'], (string)$row['jam_mulai'], (string)$row['jam_selesai'])) {
                $errors[] = "Kelas '{$row['nama_kelas']}' memiliki hari/sesi di luar ketentuan operasional ({$row['hari']} {$row['jam_mulai']}-{$row['jam_selesai']}).";
            }

            $totalSiswa = (int)($row['total_siswa'] ?? 0);
            $kapRuang = (int)($row['kapasitas_ruangan'] ?? 0);
            if ($totalSiswa > $kapRuang) {
                $errors[] = "Jumlah siswa kelas '{$row['nama_kelas']}' ({$totalSiswa}) melebihi kapasitas ruangan {$row['nama_ruangan']} ({$kapRuang}).";
            }

            $clsI = $this->classById[$kid] ?? null;
            if ($clsI) {
                $maxK = (int)($clsI['max_siswa'] ?? 0);
                if ($maxK > 0 && $totalSiswa > $maxK) {
                    $errors[] = "Jumlah siswa kelas '{$row['nama_kelas']}' ({$totalSiswa}) melebihi max_siswa ({$maxK}).";
                }
                $tErr = jadwal_check_tutor_availability($clsI['tutor_info'], $row['hari'], $row['jam_mulai'], $row['jam_selesai']);
                if ($tErr !== null) {
                    $errors[] = $tErr;
                }
                foreach ($clsI['students'] as $stu) {
                    $sErr = jadwal_check_student_school_conflict($stu, $row['hari'], $row['jam_mulai'], $row['jam_selesai']);
                    if ($sErr !== null) {
                        $errors[] = "Kelas '{$row['nama_kelas']}': {$sErr}";
                    }
                }
                $datesForDay = $this->datesByDay[$row['hari']] ?? [];
                $fErr = $this->checkFixedScheduleConflict($clsI, $row['hari'], $row['jam_mulai'], $row['jam_selesai'], (int)$row['id_ruangan'], $datesForDay);
                if ($fErr !== null) {
                    $errors[] = "Kelas '{$row['nama_kelas']}': {$fErr}";
                }
            }

            $studentsI = $clsI ? $clsI['siswa_ids'] : [];
            for ($j = $i + 1; $j < count($solution); $j++) {
                $other = $solution[$j];
                if ($row['hari'] !== $other['hari']) {
                    continue;
                }
                if (!($row['jam_mulai'] < $other['jam_selesai'] && $row['jam_selesai'] > $other['jam_mulai'])) {
                    continue;
                }
                if ((int)$row['id_tutor'] === (int)$other['id_tutor']) {
                    $errors[] = "Bentrok tutor {$row['nama_tutor']} antara '{$row['nama_kelas']}' dan '{$other['nama_kelas']}'.";
                }
                if ((int)$row['id_ruangan'] === (int)$other['id_ruangan']) {
                    $errors[] = "Bentrok ruangan {$row['nama_ruangan']} antara '{$row['nama_kelas']}' dan '{$other['nama_kelas']}'.";
                }
                $clsJ = $this->classById[(int)$other['id_kelas']] ?? null;
                $studentsJ = $clsJ ? $clsJ['siswa_ids'] : [];
                if (!empty($studentsI) && !empty($studentsJ) && !empty(array_intersect($studentsI, $studentsJ))) {
                    $errors[] = "Bentrok jadwal siswa antara '{$row['nama_kelas']}' dan '{$other['nama_kelas']}'.";
                }
            }
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Eksekusi algoritma CSP + Backtracking untuk satu bulan penuh.
     */
    public function solve(): array {
        $this->stepsExplored = 0;
        $this->backtrackCount = 0;
        $this->conflictLog = [];
        $this->limitReached = false;
        $this->failedClasses = $this->precheckFailedClasses;

        if (empty($this->classes)) {
            $msg = !empty($this->failedClasses)
                ? 'Seluruh kelas aktif belum dapat dijadwalkan karena melanggar prasyarat atau bentrok jam sekolah/tutor.'
                : ($this->preserveMode === 'only_unscheduled'
                    ? 'Seluruh kelas aktif sudah memiliki jadwal pada bulan ini.'
                    : 'Tidak ada kelas berstatus Aktif yang perlu dijadwalkan.');

            return [
                'success'           => false,
                'all_scheduled'     => false,
                'year'              => $this->year,
                'month'             => $this->month,
                'periode'           => $this->periode,
                'preserve_mode'     => $this->preserveMode,
                'message'           => $msg,
                'solution'          => [],
                'monthly_sessions'  => [],
                'failed_classes'    => $this->failedClasses,
                'excluded_classes'  => $this->excludedCancelledClasses,
                'skipped_classes'   => $this->getUnschedulableReasons(),
                'steps'             => 0,
                'backtracks'        => 0,
                'conflicts'         => [],
            ];
        }

        // Tahap 1: Full CSP + Backtracking untuk seluruh kelas yang lolos unary domain
        $fullAssignment = $this->backtrackList($this->classes, 0, []);

        if ($fullAssignment !== false) {
            $finalAssignment = $fullAssignment;
        } else {
            // Tahap 2: Maximal Subset Backtracking agar kelas yang bisa dijadwalkan tetap tampil beserta kelas yang gagal + alasannya
            $recovery = $this->solveMaximalWithDiagnostics();
            $finalAssignment = $recovery['assignment'];
            $this->failedClasses = array_merge($this->failedClasses, $recovery['failed']);
        }

        $expanded = $this->formatAndExpandSolution($finalAssignment);
        $formatted = $expanded['solution'];
        $monthlySessions = $expanded['monthly_sessions'];

        if (!empty($formatted)) {
            $validation = $this->validateSolution($formatted);
            if (!$validation['valid']) {
                return [
                    'success'          => false,
                    'all_scheduled'    => false,
                    'year'             => $this->year,
                    'month'            => $this->month,
                    'periode'          => $this->periode,
                    'preserve_mode'    => $this->preserveMode,
                    'message'          => 'Validasi hasil penjadwalan gagal: ' . implode(' ', $validation['errors']),
                    'solution'         => [],
                    'monthly_sessions' => [],
                    'failed_classes'   => $this->failedClasses,
                    'excluded_classes' => $this->excludedCancelledClasses,
                    'skipped_classes'  => $this->getUnschedulableReasons(),
                    'steps'            => $this->stepsExplored,
                    'backtracks'       => $this->backtrackCount,
                    'conflicts'        => $this->conflictLog,
                ];
            }
        }

        $allScheduled = empty($this->failedClasses);
        $scheduledCount = count($formatted);
        $sessionCount = count($monthlySessions);
        $failedCount = count($this->failedClasses);

        if ($scheduledCount === 0) {
            $msg = 'Tidak ditemukan jadwal yang memenuhi seluruh kendala untuk kelas mana pun pada periode ini.';
        } elseif ($allScheduled) {
            $msg = "Penjadwalan otomatis CSP Backtracking berhasil menemukan kombinasi bebas bentrok untuk seluruh {$scheduledCount} kelas aktif ({$sessionCount} sesi pembelajaran dalam sebulan penuh).";
        } else {
            $msg = "Berhasil menjadwalkan {$scheduledCount} kelas ({$sessionCount} sesi sebulan penuh), namun {$failedCount} kelas belum dapat dijadwalkan karena kendala.";
        }

        return [
            'success'          => ($scheduledCount > 0),
            'all_scheduled'    => $allScheduled,
            'year'             => $this->year,
            'month'            => $this->month,
            'periode'          => $this->periode,
            'preserve_mode'    => $this->preserveMode,
            'message'          => $msg,
            'solution'         => $formatted,
            'monthly_sessions' => $monthlySessions,
            'failed_classes'   => $this->failedClasses,
            'excluded_classes' => $this->excludedCancelledClasses,
            'skipped_classes'  => $this->getUnschedulableReasons(),
            'steps'            => $this->stepsExplored,
            'backtracks'       => $this->backtrackCount,
            'conflicts'        => $this->conflictLog,
        ];
    }
}
