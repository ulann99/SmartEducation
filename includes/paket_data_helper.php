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
            j.hari,
            j.jam_mulai,
            j.jam_selesai,
            t.nama_tutor,
            r.nama_ruangan,
            r.kapasitas,
            k.max_siswa,
            (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.id_kelas = k.id_kelas) AS terisi
        FROM kelas k
        LEFT JOIN jadwal j ON j.id_kelas = k.id_kelas AND j.status_jadwal = 'Aktif'
        LEFT JOIN tutor t ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
        LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
        WHERE k.status_kelas = 'Aktif'
        ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'), j.jam_mulai ASC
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
 * Ambil paket yang sedang diikuti & riwayat paket belajar milik siswa tertentu.
 */
function get_student_paket_overview(PDO $pdo, int $id_siswa): array {
    if ($id_siswa <= 0) {
        return [
            'paket_diikuti' => [],
            'riwayat_paket' => [],
        ];
    }

    $stmt = $pdo->prepare("
        SELECT
            pd.id_pendaftaran,
            pd.nomor_registrasi,
            pd.id_paket,
            pd.id_kelas,
            pd.id_jadwal,
            pd.tanggal_pendaftaran,
            pd.periode,
            pd.jenis_program,
            pd.pilihan_hari,
            pd.pilihan_jam,
            pd.biaya_pendaftaran,
            pd.status_pendaftaran,
            pb.kode_paket,
            pb.nama_paket,
            pb.jenjang,
            pb.harga,
            pb.durasi,
            pb.deskripsi,
            pb.fasilitas,
            pb.status AS status_paket,
            k.nama_kelas,
            k.kode_kelas,
            j.hari AS jadwal_hari,
            j.jam_mulai,
            j.jam_selesai,
            t.nama_tutor,
            r.nama_ruangan
        FROM pendaftaran pd
        INNER JOIN paket_belajar pb ON pb.id_paket = pd.id_paket
        LEFT JOIN kelas k ON k.id_kelas = pd.id_kelas
        LEFT JOIN jadwal j ON j.id_jadwal = pd.id_jadwal AND j.status_jadwal = 'Aktif'
        LEFT JOIN tutor t ON t.id_tutor = COALESCE(j.id_tutor, k.id_tutor)
        LEFT JOIN ruangan r ON r.id_ruangan = COALESCE(j.id_ruangan, k.id_ruangan)
        WHERE pd.id_siswa = :id_siswa
        ORDER BY
            FIELD(pd.status_pendaftaran, 'Diterima', 'Menunggu', 'Ditolak'),
            pd.id_pendaftaran DESC
    ");
    $stmt->execute([':id_siswa' => $id_siswa]);
    $riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $diikuti = array_values(array_filter($riwayat, function ($row) {
        return in_array($row['status_pendaftaran'] ?? '', ['Diterima', 'Menunggu'], true);
    }));

    return [
        'paket_diikuti' => $diikuti,
        'riwayat_paket' => $riwayat,
    ];
}
