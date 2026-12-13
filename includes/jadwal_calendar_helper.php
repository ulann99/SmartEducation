<?php
/**
 * Helper Ketentuan Operasional, Jam Sekolah, & Kalender Bulanan Jadwal
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__));
}

/**
 * Daftar hari operasional pembelajaran (Senin - Sabtu; Minggu libur).
 */
function jadwal_operational_days(): array {
    return ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
}

/**
 * Seluruh nama hari dalam kalender (Senin - Minggu).
 */
function jadwal_calendar_weekdays(): array {
    return ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
}

/**
 * Nama bulan Indonesia (1..12).
 */
function jadwal_indonesian_months(): array {
    return [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
}

/**
 * Sesi waktu resmi per hari sesuai ketentuan operasional Smart Education Parepare:
 * - Senin, Rabu, Jumat: 14:00-15:00, 15:00-16:00, 16:00-17:00
 * - Selasa, Kamis, Sabtu: 10:00-11:00, 11:00-12:00, 14:00-15:00, 15:00-16:00, 16:00-17:00
 * - Minggu: tidak ada kegiatan pembelajaran
 */
function jadwal_slots_by_day(string $hari): array {
    $hari = trim($hari);
    if (in_array($hari, ['Senin', 'Rabu', 'Jumat'], true)) {
        return [
            ['slot' => 1, 'mulai' => '14:00:00', 'selesai' => '15:00:00', 'label' => '14.00–15.00 WITA'],
            ['slot' => 2, 'mulai' => '15:00:00', 'selesai' => '16:00:00', 'label' => '15.00–16.00 WITA'],
            ['slot' => 3, 'mulai' => '16:00:00', 'selesai' => '17:00:00', 'label' => '16.00–17.00 WITA'],
        ];
    }
    if (in_array($hari, ['Selasa', 'Kamis', 'Sabtu'], true)) {
        return [
            ['slot' => 1, 'mulai' => '10:00:00', 'selesai' => '11:00:00', 'label' => '10.00–11.00 WITA'],
            ['slot' => 2, 'mulai' => '11:00:00', 'selesai' => '12:00:00', 'label' => '11.00–12.00 WITA'],
            ['slot' => 3, 'mulai' => '14:00:00', 'selesai' => '15:00:00', 'label' => '14.00–15.00 WITA'],
            ['slot' => 4, 'mulai' => '15:00:00', 'selesai' => '16:00:00', 'label' => '15.00–16.00 WITA'],
            ['slot' => 5, 'mulai' => '16:00:00', 'selesai' => '17:00:00', 'label' => '16.00–17.00 WITA'],
        ];
    }
    return [];
}

/**
 * Seluruh sesi waktu unik untuk keperluan header matriks/dropdown.
 */
function jadwal_all_unique_slots(): array {
    return [
        ['mulai' => '10:00:00', 'selesai' => '11:00:00', 'label' => '10.00–11.00 WITA'],
        ['mulai' => '11:00:00', 'selesai' => '12:00:00', 'label' => '11.00–12.00 WITA'],
        ['mulai' => '14:00:00', 'selesai' => '15:00:00', 'label' => '14.00–15.00 WITA'],
        ['mulai' => '15:00:00', 'selesai' => '16:00:00', 'label' => '15.00–16.00 WITA'],
        ['mulai' => '16:00:00', 'selesai' => '17:00:00', 'label' => '16.00–17.00 WITA'],
    ];
}

/**
 * Normalisasi string waktu ke HH:MM:SS.
 */
function jadwal_normalize_time(?string $time): string {
    $t = trim((string)$time);
    if (preg_match('/^(\d{2}):(\d{2})$/', $t, $m)) {
        return $m[1] . ':' . $m[2] . ':00';
    }
    if (preg_match('/^(\d{2}):(\d{2}):(\d{2})$/', $t, $m)) {
        return $m[1] . ':' . $m[2] . ':' . $m[3];
    }
    return '';
}

/**
 * Konversi waktu HH:MM(:SS) ke total menit dari pukul 00:00.
 */
function jadwal_time_to_minutes(string $time): int {
    $norm = jadwal_normalize_time($time);
    if ($norm === '') {
        return -1;
    }
    [$h, $m] = explode(':', $norm);
    return ((int)$h * 60) + (int)$m;
}

/**
 * Konversi menit dari 00:00 ke format HH:MM.
 */
function jadwal_minutes_to_hhmm(int $minutes): string {
    $minutes = max(0, min(1439, $minutes));
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d', $h, $m);
}

/**
 * Validasi apakah kombinasi (hari, jam_mulai, jam_selesai) merupakan sesi operasional resmi.
 */
function jadwal_is_valid_operational_slot(string $hari, string $jamMulai, string $jamSelesai): bool {
    $jm = jadwal_normalize_time($jamMulai);
    $js = jadwal_normalize_time($jamSelesai);
    if ($jm === '' || $js === '') {
        return false;
    }
    foreach (jadwal_slots_by_day($hari) as $slot) {
        if ($slot['mulai'] === $jm && $slot['selesai'] === $js) {
            return true;
        }
    }
    return false;
}

/**
 * Daftar tanggal dalam satu bulan kalender penuh (1 .. tanggal terakhir).
 */
function jadwal_month_dates(int $year, int $month): array {
    $year = max(2020, min(2100, $year));
    $month = max(1, min(12, $month));
    $daysInMonth = (int)cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $dayMap = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    $dates = [];
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $ts = mktime(0, 0, 0, $month, $d, $year);
        $isoWeekday = (int)date('N', $ts);
        $dates[] = [
            'tanggal'     => date('Y-m-d', $ts),
            'day_num'     => $d,
            'iso_weekday' => $isoWeekday,
            'hari'        => $dayMap[$isoWeekday],
            'is_sunday'   => ($isoWeekday === 7),
        ];
    }
    return $dates;
}

/**
 * Daftar seluruh tanggal Y-m-d dalam bulan ($year, $month) yang jatuh pada hari $hari.
 */
function jadwal_dates_for_weekday_in_month(int $year, int $month, string $hari): array {
    $result = [];
    foreach (jadwal_month_dates($year, $month) as $info) {
        if ($info['hari'] === $hari) {
            $result[] = $info['tanggal'];
        }
    }
    return $result;
}

/**
 * Ambil jendela waktu sibuk sekolah + jeda perjalanan siswa pada hari tertentu.
 * Mengembalikan null apabila siswa tidak bersekolah pada hari tersebut (mis. Minggu atau Sabtu libur).
 */
function jadwal_get_student_school_window(array $siswa, string $hari): ?array {
    $hari = trim($hari);
    if ($hari === '' || $hari === 'Minggu') {
        return null;
    }

    $buffer = isset($siswa['jeda_perjalanan_menit']) ? max(0, (int)$siswa['jeda_perjalanan_menit']) : 30;

    // Cek override JSON per hari jika tersedia
    if (!empty($siswa['jadwal_sekolah_json'])) {
        $decoded = json_decode((string)$siswa['jadwal_sekolah_json'], true);
        if (is_array($decoded) && array_key_exists($hari, $decoded)) {
            $dayCfg = $decoded[$hari];
            if (empty($dayCfg) || !empty($dayCfg['libur'])) {
                return null;
            }
            $m = jadwal_normalize_time($dayCfg['masuk'] ?? '');
            $p = jadwal_normalize_time($dayCfg['pulang'] ?? '');
            if ($m !== '' && $p !== '' && $m < $p) {
                $mMin = jadwal_time_to_minutes($m);
                $pMin = jadwal_time_to_minutes($p);
                return [
                    'masuk'          => $m,
                    'pulang'         => $p,
                    'buffer_menit'   => $buffer,
                    'masuk_min'      => $mMin,
                    'pulang_min'     => $pMin,
                    'busy_start_min' => max(0, $mMin - $buffer),
                    'busy_end_min'   => min(1440, $pMin + $buffer),
                ];
            }
        }
    }

    $jenjang = strtoupper(trim((string)($siswa['jenjang'] ?? '')));
    $defaultMasuk = ($jenjang === 'TK') ? '08:00:00' : '07:00:00';
    $defaultPulang = ($jenjang === 'TK') ? '10:30:00'
        : (($jenjang === 'SD') ? '12:30:00'
        : (($jenjang === 'SMP') ? '13:30:00'
        : (($jenjang === 'SMA') ? '15:00:00' : '13:00:00')));

    $masuk = jadwal_normalize_time($siswa['jam_sekolah_mulai'] ?? '') ?: $defaultMasuk;
    $pulangUmum = jadwal_normalize_time($siswa['jam_pulang_sekolah'] ?? '') ?: $defaultPulang;

    if ($hari === 'Sabtu') {
        if (empty($siswa['sekolah_sabtu'])) {
            return null;
        }
        $pulang = jadwal_normalize_time($siswa['jam_pulang_sabtu'] ?? '') ?: '11:30:00';
    } elseif ($hari === 'Jumat') {
        $pulang = jadwal_normalize_time($siswa['jam_pulang_jumat'] ?? '') ?: '11:30:00';
    } else {
        $pulang = $pulangUmum;
    }

    if ($masuk >= $pulang) {
        return null;
    }

    $mMin = jadwal_time_to_minutes($masuk);
    $pMin = jadwal_time_to_minutes($pulang);

    return [
        'masuk'          => $masuk,
        'pulang'         => $pulang,
        'buffer_menit'   => $buffer,
        'masuk_min'      => $mMin,
        'pulang_min'     => $pMin,
        'busy_start_min' => max(0, $mMin - $buffer),
        'busy_end_min'   => min(1440, $pMin + $buffer),
    ];
}

/**
 * Periksa apakah sesi les [lesStart, lesEnd] pada hari $hari bentrok dengan jam sekolah atau jeda perjalanan siswa.
 * Mengembalikan null jika aman, atau string alasan konflik jika bentrok.
 */
function jadwal_check_student_school_conflict(array $siswa, string $hari, string $lesStart, string $lesEnd): ?string {
    $win = jadwal_get_student_school_window($siswa, $hari);
    if ($win === null) {
        return null;
    }

    $lStartMin = jadwal_time_to_minutes($lesStart);
    $lEndMin   = jadwal_time_to_minutes($lesEnd);
    if ($lStartMin < 0 || $lEndMin < 0 || $lStartMin >= $lEndMin) {
        return 'Format jam sesi tidak valid.';
    }

    $nama = trim((string)($siswa['nama_lengkap'] ?? 'Siswa'));
    $jenj = strtoupper(trim((string)($siswa['jenjang'] ?? '-')));
    $mStr = substr($win['masuk'], 0, 5);
    $pStr = substr($win['pulang'], 0, 5);
    $buf  = (int)$win['buffer_menit'];
    $readyAfter = jadwal_minutes_to_hhmm($win['busy_end_min']);

    // 1. Tabrakan langsung dengan jam sekolah
    if ($lStartMin < $win['pulang_min'] && $lEndMin > $win['masuk_min']) {
        return "Bentrok jam sekolah {$nama} ({$jenj}, sekolah {$hari} {$mStr}–{$pStr}).";
    }

    // 2. Tabrakan dengan jeda perjalanan / transisi pulang atau berangkat sekolah
    if ($lStartMin < $win['busy_end_min'] && $lEndMin > $win['busy_start_min']) {
        return "Jeda perjalanan tidak cukup untuk {$nama} ({$jenj}, pulang {$pStr} + jeda {$buf} mnt = siap les {$readyAfter}).";
    }

    return null;
}

/**
 * Periksa ketersediaan waktu tutor pada hari & rentang jam tertentu.
 * Mengembalikan null jika tersedia, atau string alasan jika tidak tersedia.
 */
function jadwal_check_tutor_availability(array $tutor, string $hari, string $jamMulai, string $jamSelesai): ?string {
    $status = (string)($tutor['status_tutor'] ?? 'Aktif');
    if ($status !== 'Aktif') {
        return "Tutor {$tutor['nama_tutor']} berstatus {$status}.";
    }

    $hariRaw = trim((string)($tutor['hari_tersedia'] ?? ''));
    $allowedDays = $hariRaw !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $hariRaw))))
        : jadwal_operational_days();

    if (!in_array($hari, $allowedDays, true)) {
        return "Tutor {$tutor['nama_tutor']} tidak tersedia pada hari {$hari}.";
    }

    $tStart = jadwal_normalize_time($tutor['jam_tersedia_mulai'] ?? '10:00:00') ?: '10:00:00';
    $tEnd   = jadwal_normalize_time($tutor['jam_tersedia_selesai'] ?? '17:00:00') ?: '17:00:00';
    $jMulai = jadwal_normalize_time($jamMulai);
    $jSelesai = jadwal_normalize_time($jamSelesai);

    if ($jMulai < $tStart || $jSelesai > $tEnd) {
        return "Tutor {$tutor['nama_tutor']} hanya tersedia pukul " . substr($tStart, 0, 5) . '–' . substr($tEnd, 0, 5) . " WITA.";
    }

    return null;
}

/**
 * Palet warna pembeda jenjang pendidikan TK, SD, SMP, SMA, dan Semua Jenjang
 * selaras dengan identitas visual Smart Education Parepare.
 */
function jadwal_jenjang_theme(?string $jenjang): array {
    $j = strtoupper(trim((string)$jenjang));
    switch ($j) {
        case 'TK':
            return [
                'label'  => 'TK',
                'bg'     => '#FFF7E0',
                'border' => '#E9C46A',
                'accent' => '#D49A1A',
                'text'   => '#7A590C',
                'badge'  => 'background:#FFEBA8;color:#6E4F08;border:1px solid #E3BE59;',
            ];
        case 'SD':
            return [
                'label'  => 'SD',
                'bg'     => '#FFF0F2',
                'border' => '#EAA4B0',
                'accent' => '#D1546A',
                'text'   => '#8A2E3F',
                'badge'  => 'background:#FFD9DF;color:#822536;border:1px solid #E89CA8;',
            ];
        case 'SMP':
            return [
                'label'  => 'SMP',
                'bg'     => '#EEF5FF',
                'border' => '#9EC2F0',
                'accent' => '#3A74C2',
                'text'   => '#254E85',
                'badge'  => 'background:#D9E9FF;color:#214A82;border:1px solid #9EC2F0;',
            ];
        case 'SMA':
            return [
                'label'  => 'SMA',
                'bg'     => '#F3F0FF',
                'border' => '#C2B3EE',
                'accent' => '#6A4FC2',
                'text'   => '#432D8A',
                'badge'  => 'background:#E4DCFF;color:#3F2985;border:1px solid #BCAEED;',
            ];
        default:
            return [
                'label'  => $j !== '' ? $j : 'Semua',
                'bg'     => '#E9FAF6',
                'border' => '#8EDFD2',
                'accent' => '#268C7D',
                'text'   => '#174B43',
                'badge'  => 'background:#D0F4EC;color:#17594F;border:1px solid #8AD9CB;',
            ];
    }
}

/**
 * Normalisasi data jadwal (termasuk jadwal berulang tanggal=NULL jika masih ada) menjadi peta per tanggal Y-m-d dalam bulan ($year, $month).
 */
function jadwal_group_events_by_date(array $rows, int $year, int $month): array {
    $monthDates = jadwal_month_dates($year, $month);
    $byWeekday = [];
    foreach ($monthDates as $md) {
        if (!$md['is_sunday']) {
            $byWeekday[$md['hari']][] = $md['tanggal'];
        }
    }

    $eventsByDate = [];
    foreach ($rows as $row) {
        $tgl = trim((string)($row['tanggal'] ?? ''));
        if ($tgl !== '' && $tgl !== '0000-00-00') {
            $ts = strtotime($tgl);
            if ($ts !== false && (int)date('Y', $ts) === $year && (int)date('n', $ts) === $month) {
                $rowCopy = $row;
                $rowCopy['tanggal_tampil'] = $tgl;
                $eventsByDate[$tgl][] = $rowCopy;
            }
        } else {
            // Fallback untuk data jadwal lama sebelum ada tanggal spesifik
            $hari = (string)($row['hari'] ?? '');
            if (!empty($byWeekday[$hari])) {
                foreach ($byWeekday[$hari] as $dtStr) {
                    $rowCopy = $row;
                    $rowCopy['tanggal_tampil'] = $dtStr;
                    $eventsByDate[$dtStr][] = $rowCopy;
                }
            }
        }
    }

    foreach ($eventsByDate as $dtKey => &$list) {
        usort($list, function ($a, $b) {
            $c = strcmp((string)($a['jam_mulai'] ?? ''), (string)($b['jam_mulai'] ?? ''));
            if ($c !== 0) return $c;
            return strcmp((string)($a['nama_kelas'] ?? ''), (string)($b['nama_kelas'] ?? ''));
        });
    }
    unset($list);

    return $eventsByDate;
}

/**
 * Render CSS kalender bulanan satu kali per halaman.
 */
function jadwal_calendar_styles(): string {
    static $rendered = false;
    if ($rendered) {
        return '';
    }
    $rendered = true;
    ob_start();
    ?>
    <style>
    .se-cal-card {
        background: #FFFFFF;
        border: 1px solid #DCECE8;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 4px 18px rgba(23, 59, 56, 0.05);
    }
    .se-cal-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 16px 20px;
        background: linear-gradient(120deg, #E8FDFF 0%, #F4FCFA 100%);
        border-bottom: 1px solid #D8ECE7;
    }
    .se-cal-title-wrap h5 {
        margin: 0 0 2px;
        color: #173B38;
        font-size: 16px;
        font-weight: 700;
    }
    .se-cal-title-wrap small {
        color: #5E7570;
        font-size: 11px;
    }
    .se-cal-nav {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .se-cal-nav-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 7px 12px;
        border-radius: 9px;
        border: 1px solid #BFE3DA;
        background: #FFFFFF;
        color: #173B38;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        transition: all .16s ease;
    }
    .se-cal-nav-btn:hover {
        background: #269889;
        border-color: #269889;
        color: #FFFFFF;
    }
    .se-cal-legend {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        padding: 10px 20px;
        background: #FAFDFC;
        border-bottom: 1px solid #E8F2EF;
        font-size: 11px;
    }
    .se-cal-legend-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-weight: 700;
        font-size: 10px;
    }
    .se-cal-scroll {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    .se-cal-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(145px, 1fr));
        min-width: 1015px;
        background: #E2EFEC;
        gap: 1px;
    }
    .se-cal-head {
        background: #EFFBF8;
        color: #173B38;
        padding: 10px 8px;
        text-align: center;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .se-cal-head.is-sunday {
        background: #FFF3F3;
        color: #9E3B3B;
    }
    .se-cal-cell {
        background: #FFFFFF;
        min-height: 128px;
        padding: 8px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        vertical-align: top;
    }
    .se-cal-cell.is-empty {
        background: #F8FBFA;
        min-height: 90px;
    }
    .se-cal-cell.is-sunday {
        background: #FFFBFB;
    }
    .se-cal-cell.is-today {
        background: #F2FFFC;
        box-shadow: inset 0 0 0 2px #269889;
    }
    .se-cal-day-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 4px;
        margin-bottom: 2px;
    }
    .se-cal-day-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 24px;
        height: 24px;
        padding: 0 6px;
        border-radius: 7px;
        font-size: 11px;
        font-weight: 700;
        color: #173B38;
        background: #EFF7F5;
    }
    .se-cal-cell.is-today .se-cal-day-num {
        background: #269889;
        color: #FFFFFF;
    }
    .se-cal-cell.is-sunday .se-cal-day-num {
        background: #FDEAEA;
        color: #9E3B3B;
    }
    .se-cal-day-count {
        font-size: 10px;
        font-weight: 600;
        color: #5E7570;
    }
    .se-cal-sunday-off {
        margin: auto 0;
        text-align: center;
        color: #C27B7B;
        font-size: 10px;
        font-weight: 600;
        padding: 8px 4px;
        border: 1px dashed #F1CECE;
        border-radius: 8px;
        background: #FFF6F6;
    }
    .se-cal-no-event {
        margin: auto 0;
        text-align: center;
        color: #AAB8B4;
        font-size: 10px;
    }
    .se-cal-events {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    .se-cal-event {
        width: 100%;
        text-align: left;
        border: 1px solid #CBE8E2;
        border-left-width: 4px;
        border-radius: 8px;
        padding: 6px 7px;
        cursor: pointer;
        transition: transform .13s ease, box-shadow .13s ease;
        font-family: inherit;
    }
    .se-cal-event:hover {
        transform: translateY(-1px);
        box-shadow: 0 3px 10px rgba(23, 59, 56, 0.10);
    }
    .se-cal-event.is-cancelled {
        opacity: 0.62;
        text-decoration: line-through;
    }
    .se-cal-ev-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 4px;
        margin-bottom: 2px;
    }
    .se-cal-ev-time {
        font-size: 10px;
        font-weight: 700;
        color: #173B38;
        white-space: nowrap;
    }
    .se-cal-ev-jenjang {
        font-size: 9px;
        font-weight: 700;
        padding: 1px 5px;
        border-radius: 4px;
        line-height: 1.3;
        white-space: nowrap;
    }
    .se-cal-ev-class {
        font-size: 11px;
        font-weight: 700;
        color: #132C29;
        line-height: 1.25;
        margin-bottom: 2px;
        word-break: break-word;
    }
    .se-cal-ev-meta {
        font-size: 10px;
        color: #4D625E;
        line-height: 1.3;
        display: flex;
        flex-direction: column;
        gap: 1px;
    }
    .se-cal-ev-meta span {
        display: flex;
        align-items: center;
        gap: 3px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    </style>
    <?php
    return ob_get_clean();
}

/**
 * Render kalender bulanan lengkap (Senin–Minggu) + modal detail jadwal interaktif.
 */
function jadwal_render_monthly_calendar(int $year, int $month, array $rows, array $options = []): string {
    $monthsId = jadwal_indonesian_months();
    $monthName = $monthsId[$month] ?? date('F', mktime(0, 0, 0, $month, 1, $year));
    $monthDates = jadwal_month_dates($year, $month);
    $eventsByDate = jadwal_group_events_by_date($rows, $year, $month);

    $firstIsoWeekday = $monthDates[0]['iso_weekday']; // 1 (Senin) .. 7 (Minggu)
    $leadingBlanks = $firstIsoWeekday - 1;
    $totalCells = $leadingBlanks + count($monthDates);
    $trailingBlanks = ($totalCells % 7 === 0) ? 0 : (7 - ($totalCells % 7));

    $title       = $options['title'] ?? ("Kalender Jadwal Pembelajaran — {$monthName} {$year}");
    $subtitle    = $options['subtitle'] ?? 'Seluruh jadwal operasional (Senin–Sabtu). Hari Minggu tidak ada kegiatan belajar.';
    $prevUrl     = $options['prev_url'] ?? '';
    $nextUrl     = $options['next_url'] ?? '';
    $canManage   = !empty($options['can_manage']);
    $modalPrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($options['modal_prefix'] ?? 'seCalModal'));
    $todayStr    = date('Y-m-d');

    $totalEventsMonth = 0;
    foreach ($eventsByDate as $evList) {
        $totalEventsMonth += count($evList);
    }

    $jenjangLegend = ['TK', 'SD', 'SMP', 'SMA', 'Semua'];

    ob_start();
    echo jadwal_calendar_styles();
    ?>
    <div class="se-cal-card mb-4">
        <div class="se-cal-toolbar">
            <div class="se-cal-title-wrap">
                <h5><i class="bi bi-calendar3 me-2 text-success"></i><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h5>
                <small><?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?> &bull; <strong><?= number_format($totalEventsMonth); ?> sesi</strong> pada bulan ini</small>
            </div>
            <div class="se-cal-nav">
                <?php if ($prevUrl !== ''): ?>
                    <a href="<?= htmlspecialchars($prevUrl, ENT_QUOTES, 'UTF-8'); ?>" class="se-cal-nav-btn">
                        <i class="bi bi-chevron-left"></i> Bulan Sebelumnya
                    </a>
                <?php endif; ?>
                <span class="badge px-3 py-2" style="background:#173B38;color:#FFFFFF;font-size:12px;border-radius:9px;">
                    <?= htmlspecialchars($monthName . ' ' . $year, ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <?php if ($nextUrl !== ''): ?>
                    <a href="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8'); ?>" class="se-cal-nav-btn">
                        Bulan Berikutnya <i class="bi bi-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="se-cal-legend">
            <span class="fw-semibold text-muted me-1">Warna Jenjang:</span>
            <?php foreach ($jenjangLegend as $jl): ?>
                <?php $th = jadwal_jenjang_theme($jl); ?>
                <span class="se-cal-legend-pill" style="<?= $th['badge']; ?>">
                    <span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:<?= $th['accent']; ?>;"></span>
                    <?= htmlspecialchars($jl === 'Semua' ? 'Semua Jenjang' : $jl, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            <?php endforeach; ?>
            <span class="ms-auto text-muted"><i class="bi bi-hand-index-thumb me-1"></i>Klik jadwal untuk melihat detail</span>
        </div>

        <div class="se-cal-scroll">
            <div class="se-cal-grid">
                <?php foreach (jadwal_calendar_weekdays() as $wd): ?>
                    <div class="se-cal-head <?= $wd === 'Minggu' ? 'is-sunday' : ''; ?>">
                        <?= htmlspecialchars($wd, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endforeach; ?>

                <?php for ($b = 0; $b < $leadingBlanks; $b++): ?>
                    <div class="se-cal-cell is-empty"></div>
                <?php endfor; ?>

                <?php foreach ($monthDates as $md): ?>
                    <?php
                    $dt = $md['tanggal'];
                    $dayEvents = $eventsByDate[$dt] ?? [];
                    $isToday = ($dt === $todayStr);
                    $cellClasses = 'se-cal-cell';
                    if ($md['is_sunday']) $cellClasses .= ' is-sunday';
                    if ($isToday) $cellClasses .= ' is-today';
                    ?>
                    <div class="<?= $cellClasses; ?>">
                        <div class="se-cal-day-top">
                            <span class="se-cal-day-num"><?= (int)$md['day_num']; ?></span>
                            <?php if (!$md['is_sunday'] && !empty($dayEvents)): ?>
                                <span class="se-cal-day-count"><?= count($dayEvents); ?> sesi</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($md['is_sunday']): ?>
                            <div class="se-cal-sunday-off">
                                <i class="bi bi-moon-stars d-block mb-1"></i>
                                Libur / Tidak Ada Jadwal
                            </div>
                        <?php elseif (empty($dayEvents)): ?>
                            <div class="se-cal-no-event">Tidak ada jadwal</div>
                        <?php else: ?>
                            <div class="se-cal-events">
                                <?php foreach ($dayEvents as $ev): ?>
                                    <?php
                                    $jenjangEv = $ev['jenjang_paket'] ?? ($ev['jenjang'] ?? 'Semua');
                                    $theme = jadwal_jenjang_theme($jenjangEv);
                                    $jamLabel = substr((string)($ev['jam_mulai'] ?? ''), 0, 5) . '–' . substr((string)($ev['jam_selesai'] ?? ''), 0, 5);
                                    $isCancelled = (($ev['status_jadwal'] ?? 'Aktif') === 'Dibatalkan');
                                    $payload = [
                                        'id_jadwal'         => (int)($ev['id_jadwal'] ?? 0),
                                        'id_tutor'          => (int)($ev['id_tutor'] ?? 0),
                                        'id_ruangan'        => (int)($ev['id_ruangan'] ?? 0),
                                        'kode_jadwal'       => (string)($ev['kode_jadwal'] ?? '-'),
                                        'tanggal'           => format_tanggal($dt, true),
                                        'tanggal_raw'       => $dt,
                                        'hari'              => (string)($ev['hari'] ?? $md['hari']),
                                        'jam'               => $jamLabel . ' WITA',
                                        'jam_mulai'         => substr((string)($ev['jam_mulai'] ?? ''), 0, 5),
                                        'jam_selesai'       => substr((string)($ev['jam_selesai'] ?? ''), 0, 5),
                                        'nama_kelas'        => (string)($ev['nama_kelas'] ?? '-'),
                                        'kode_kelas'        => (string)($ev['kode_kelas'] ?? ''),
                                        'nama_paket'        => (string)($ev['nama_paket'] ?? '-'),
                                        'jenjang'           => (string)$jenjangEv,
                                        'nama_tutor'        => (string)($ev['nama_tutor'] ?? '-'),
                                        'nama_ruangan'      => (string)($ev['nama_ruangan'] ?? '-'),
                                        'lokasi'            => (string)($ev['lokasi'] ?? ''),
                                        'total_siswa'       => (int)($ev['total_siswa'] ?? 0),
                                        'kapasitas'         => (int)($ev['kapasitas'] ?? ($ev['kapasitas_ruangan'] ?? 0)),
                                        'status_jadwal'     => (string)($ev['status_jadwal'] ?? 'Aktif'),
                                        'metode_pembuatan'  => (string)($ev['metode_pembuatan'] ?? 'CSP_Backtracking'),
                                        'daftar_siswa'      => (string)($ev['daftar_siswa_kelas'] ?? ''),
                                    ];
                                    ?>
                                    <button type="button"
                                            class="se-cal-event <?= $isCancelled ? 'is-cancelled' : ''; ?>"
                                            style="background:<?= $theme['bg']; ?>;border-color:<?= $theme['border']; ?>;border-left-color:<?= $theme['accent']; ?>;"
                                            data-cal-detail="<?= htmlspecialchars(json_encode($payload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-cal-modal="<?= htmlspecialchars($modalPrefix, ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="se-cal-ev-top">
                                            <span class="se-cal-ev-time"><i class="bi bi-clock me-1"></i><?= htmlspecialchars($jamLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="se-cal-ev-jenjang" style="<?= $theme['badge']; ?>"><?= htmlspecialchars($theme['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                        <div class="se-cal-ev-class"><?= htmlspecialchars($ev['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="se-cal-ev-meta">
                                            <span><i class="bi bi-person"></i> <?= htmlspecialchars($ev['nama_tutor'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span><i class="bi bi-door-open"></i> <?= htmlspecialchars($ev['nama_ruangan'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <?php for ($t = 0; $t < $trailingBlanks; $t++): ?>
                    <div class="se-cal-cell is-empty"></div>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    <!-- Modal Detail Jadwal Kalender -->
    <div class="modal fade" id="<?= htmlspecialchars($modalPrefix, ENT_QUOTES, 'UTF-8'); ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4">
                <div class="modal-header" style="background:#E8FDFF;color:#173B38;">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-calendar-event me-2 text-success"></i>
                        <span data-field="nama_kelas">Detail Jadwal</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge bg-light text-dark border" data-field="kode_jadwal">-</span>
                        <span class="badge bg-info-subtle text-dark border" data-field="jenjang">-</span>
                        <span class="badge bg-success-subtle text-success border" data-field="status_jadwal">Aktif</span>
                        <span class="badge bg-light text-dark border" data-field="metode_pembuatan">-</span>
                    </div>
                    <ul class="list-group list-group-flush small">
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Tanggal &amp; Hari</span>
                            <strong data-field="tanggal" class="text-end">-</strong>
                        </li>
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Jam Pembelajaran</span>
                            <strong data-field="jam" class="text-end text-success">-</strong>
                        </li>
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Paket Belajar</span>
                            <strong data-field="nama_paket" class="text-end">-</strong>
                        </li>
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Tutor Pengajar</span>
                            <strong data-field="nama_tutor" class="text-end">-</strong>
                        </li>
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Ruangan</span>
                            <strong data-field="ruangan_full" class="text-end">-</strong>
                        </li>
                        <li class="list-group-item d-flex justify-content-between gap-2 px-0">
                            <span class="text-muted">Kapasitas Kelas</span>
                            <strong data-field="kapasitas_full" class="text-end">-</strong>
                        </li>
                        <li class="list-group-item px-0 d-none" data-wrap="daftar_siswa">
                            <span class="text-muted d-block mb-1">Siswa Terdaftar</span>
                            <div class="p-2 rounded bg-light border small" data-field="daftar_siswa">-</div>
                        </li>
                    </ul>
                </div>
                <div class="modal-footer border-top">
                    <?php if ($canManage): ?>
                        <button type="button" class="btn btn-outline-success btn-sm d-none" data-action="open-edit">
                            <i class="bi bi-pencil-square me-1"></i> Ubah Jadwal Ini
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        if (window.__seCalDetailBound) return;
        window.__seCalDetailBound = true;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-cal-detail]');
            if (!btn) return;
            var modalId = btn.getAttribute('data-cal-modal');
            var modalEl = document.getElementById(modalId);
            if (!modalEl || typeof bootstrap === 'undefined') return;

            var data = {};
            try {
                data = JSON.parse(btn.getAttribute('data-cal-detail') || '{}');
            } catch (err) {
                return;
            }

            var setTxt = function (field, val) {
                var el = modalEl.querySelector('[data-field="' + field + '"]');
                if (el) el.textContent = val || '-';
            };

            setTxt('nama_kelas', (data.nama_kelas || 'Detail Jadwal') + (data.kode_kelas ? ' (' + data.kode_kelas + ')' : ''));
            setTxt('kode_jadwal', data.kode_jadwal || '-');
            setTxt('jenjang', 'Jenjang ' + (data.jenjang || '-'));
            setTxt('status_jadwal', data.status_jadwal || 'Aktif');
            setTxt('metode_pembuatan', data.metode_pembuatan === 'CSP_Backtracking' ? 'CSP Backtracking' : (data.metode_pembuatan || 'Manual'));
            setTxt('tanggal', data.tanggal || data.hari || '-');
            setTxt('jam', data.jam || '-');
            setTxt('nama_paket', data.nama_paket || '-');
            setTxt('nama_tutor', data.nama_tutor || '-');
            setTxt('ruangan_full', (data.nama_ruangan || '-') + (data.lokasi ? ' (' + data.lokasi + ')' : ''));
            setTxt('kapasitas_full', (data.total_siswa ?? 0) + ' / ' + (data.kapasitas ?? 0) + ' Siswa');

            var siswaWrap = modalEl.querySelector('[data-wrap="daftar_siswa"]');
            var siswaEl = modalEl.querySelector('[data-field="daftar_siswa"]');
            if (siswaWrap && siswaEl) {
                if (data.daftar_siswa) {
                    siswaEl.textContent = data.daftar_siswa;
                    siswaWrap.classList.remove('d-none');
                } else {
                    siswaWrap.classList.add('d-none');
                }
            }

            var editBtn = modalEl.querySelector('[data-action="open-edit"]');
            if (editBtn) {
                if (data.id_jadwal > 0 && data.status_jadwal === 'Aktif') {
                    editBtn.classList.remove('d-none');
                    editBtn.onclick = function () {
                        var openTargetEditModal = function () {
                            var targetEditModal = document.getElementById('modalEditJadwal' + data.id_jadwal);
                            if (targetEditModal) {
                                bootstrap.Modal.getOrCreateInstance(targetEditModal).show();
                            } else if (typeof window.openDynamicEditJadwal === 'function') {
                                window.openDynamicEditJadwal(data);
                            }
                        };
                        var inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst && modalEl.classList.contains('show')) {
                            modalEl.addEventListener('hidden.bs.modal', openTargetEditModal, { once: true });
                            inst.hide();
                        } else {
                            openTargetEditModal();
                        }
                    };
                } else {
                    editBtn.classList.add('d-none');
                }
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}
