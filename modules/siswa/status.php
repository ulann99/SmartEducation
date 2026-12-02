
<?php
/**
 * Pengelolaan Status Siswa
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(dirname(__DIR__)));
}

require_once BASEPATH . '/config/helper.php';

require_permission('siswa', 'manage');

// ========================================
// FUNGSI REDIRECT
// ========================================

function status_siswa_redirect($type, $message)
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;

    header('Location: ' . base_url('modules/siswa/index.php'));
    exit;
}

// ========================================
// VALIDASI METHOD
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    status_siswa_redirect(
        'danger',
        'Permintaan tidak valid.'
    );
}

// ========================================
// VALIDASI CSRF
// ========================================

$csrf_token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_siswa']) ||
    !is_string($csrf_token) ||
    !hash_equals($_SESSION['csrf_siswa'], $csrf_token)
) {
    status_siswa_redirect(
        'danger',
        'Permintaan tidak valid. Silakan coba kembali.'
    );
}

// ========================================
// VALIDASI ID SISWA
// ========================================

$id_siswa = filter_var(
    $_POST['id_siswa'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    $id_siswa === false ||
    $id_siswa === null ||
    $id_siswa <= 0
) {
    status_siswa_redirect(
        'danger',
        'ID siswa tidak valid.'
    );
}

// ========================================
// VALIDASI AKSI
// ========================================

$aksi = $_POST['aksi'] ?? '';

if (!in_array($aksi, ['nonaktifkan', 'aktifkan', 'verifikasi_pendaftaran'], true)) {
    status_siswa_redirect(
        'danger',
        'Aksi tidak dikenal.'
    );
}

// ========================================
// PROSES VERIFIKASI PENDAFTARAN & PENEMPATAN KELAS
// ========================================
if ($aksi === 'verifikasi_pendaftaran') {
    $id_pendaftaran = filter_var($_POST['id_pendaftaran'] ?? null, FILTER_VALIDATE_INT);
    $status_pendaftaran = trim((string)($_POST['status_pendaftaran'] ?? ''));
    $status_dokumen = trim((string)($_POST['status_dokumen'] ?? ''));
    $alasan_penolakan_dokumen = trim((string)($_POST['alasan_penolakan_dokumen'] ?? ''));
    $id_kelas_penempatan = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT);

    if (!$id_pendaftaran || $id_pendaftaran <= 0 || !in_array($status_pendaftaran, ['Menunggu', 'Diterima', 'Ditolak'], true)) {
        status_siswa_redirect('danger', 'Data verifikasi pendaftaran tidak valid.');
    }
    if ($status_dokumen !== '' && !in_array($status_dokumen, ['Belum Diunggah', 'Menunggu Verifikasi', 'Diterima', 'Ditolak'], true)) {
        status_siswa_redirect('danger', 'Status dokumen siswa aktif tidak valid.');
    }
    if ($status_dokumen === 'Ditolak' && $alasan_penolakan_dokumen === '') {
        status_siswa_redirect('danger', 'Alasan penolakan dokumen wajib diisi apabila dokumen ditolak.');
    }

    try {
        $pdo->beginTransaction();

        $stmtDaftar = $pdo->prepare("
            SELECT pd.id_pendaftaran, pd.id_siswa, pd.id_paket, pd.status_pendaftaran,
                   pd.status_dokumen, pd.bukti_siswa_aktif,
                   s.nama_lengkap, s.status_siswa, pk.nama_paket
            FROM pendaftaran pd
            INNER JOIN siswa s ON s.id_siswa = pd.id_siswa
            INNER JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
            WHERE pd.id_pendaftaran = :id_pendaftaran
              AND pd.id_siswa = :id_siswa
            LIMIT 1
            FOR UPDATE
        ");
        $stmtDaftar->execute([
            ':id_pendaftaran' => $id_pendaftaran,
            ':id_siswa'       => $id_siswa,
        ]);
        $daftar = $stmtDaftar->fetch(PDO::FETCH_ASSOC);

        if (!$daftar) {
            throw new Exception('Data pendaftaran siswa tidak ditemukan.');
        }

        $finalStatusDok = $status_dokumen !== '' ? $status_dokumen : ($daftar['status_dokumen'] ?: 'Belum Diunggah');
        $finalAlasanDok = ($finalStatusDok === 'Ditolak') ? $alasan_penolakan_dokumen : null;
        $adminUser = current_user();
        $adminUid = (int)($adminUser['id_user'] ?? 0);

        $pdo->prepare("
            UPDATE pendaftaran
            SET status_pendaftaran = :status_pendaftaran,
                status_dokumen = :status_dokumen,
                alasan_penolakan_dokumen = :alasan_dok,
                verified_by = :vby,
                verified_at = :vat
            WHERE id_pendaftaran = :id_pendaftaran
        ")->execute([
            ':status_pendaftaran' => $status_pendaftaran,
            ':status_dokumen'     => $finalStatusDok,
            ':alasan_dok'         => $finalAlasanDok,
            ':vby'                => $adminUid > 0 ? $adminUid : null,
            ':vat'                => date('Y-m-d H:i:s'),
            ':id_pendaftaran'     => $id_pendaftaran,
        ]);

        $pesanTambahan = '';
        if ($status_pendaftaran === 'Diterima' && $id_kelas_penempatan && $id_kelas_penempatan > 0) {
            if (($daftar['status_siswa'] ?? 'Aktif') !== 'Aktif') {
                throw new Exception('Siswa berstatus Nonaktif tidak dapat ditempatkan ke kelas.');
            }

            $stmtKelas = $pdo->prepare("
                SELECT k.id_kelas, k.nama_kelas, k.id_paket, k.max_siswa, k.status_kelas,
                       r.kapasitas AS kapasitas_ruangan
                FROM kelas k
                LEFT JOIN ruangan r ON r.id_ruangan = k.id_ruangan
                WHERE k.id_kelas = :id_kelas
                LIMIT 1
                FOR UPDATE
            ");
            $stmtKelas->execute([':id_kelas' => $id_kelas_penempatan]);
            $kelasInfo = $stmtKelas->fetch(PDO::FETCH_ASSOC);

            if (!$kelasInfo || ($kelasInfo['status_kelas'] ?? '') !== 'Aktif') {
                throw new Exception('Kelas penempatan tidak ditemukan atau tidak aktif.');
            }

            if ((int)$kelasInfo['id_paket'] !== (int)$daftar['id_paket']) {
                throw new Exception('Kelas yang dipilih tidak sesuai dengan paket belajar siswa.');
            }

            // Cek apakah sudah tergabung di kelas tersebut
            $cekAnggota = $pdo->prepare("SELECT id_anggota FROM anggota_kelas WHERE id_kelas = ? AND id_siswa = ?");
            $cekAnggota->execute([$id_kelas_penempatan, $id_siswa]);

            if (!$cekAnggota->fetch(PDO::FETCH_ASSOC)) {
                $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM anggota_kelas WHERE id_kelas = ?");
                $stmtCount->execute([$id_kelas_penempatan]);
                $jmlSaatIni = (int)$stmtCount->fetchColumn();

                $batasMax = (int)($kelasInfo['max_siswa'] ?? 0);
                $kapRuang = (int)($kelasInfo['kapasitas_ruangan'] ?? 0);
                if ($kapRuang > 0 && ($batasMax <= 0 || $kapRuang < $batasMax)) {
                    $batasMax = $kapRuang;
                }
                if ($batasMax > 0 && $jmlSaatIni >= $batasMax) {
                    throw new Exception("Kapasitas kelas {$kelasInfo['nama_kelas']} sudah penuh ({$jmlSaatIni}/{$batasMax} siswa).");
                }

                // Cek bentrok jadwal siswa dengan kelas lain
                $stmtJadwalKelas = $pdo->prepare("SELECT hari, jam_mulai, jam_selesai FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif'");
                $stmtJadwalKelas->execute([$id_kelas_penempatan]);
                $jadwalTarget = $stmtJadwalKelas->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($jadwalTarget)) {
                    $stmtBentrok = $pdo->prepare("
                        SELECT k2.nama_kelas, j2.hari, j2.jam_mulai, j2.jam_selesai
                        FROM anggota_kelas ak
                        INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                        INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                        WHERE ak.id_siswa = ?
                          AND ak.id_kelas <> ?
                          AND j2.hari = ?
                          AND j2.jam_mulai < ?
                          AND j2.jam_selesai > ?
                        LIMIT 1
                    ");
                    foreach ($jadwalTarget as $jt) {
                        $stmtBentrok->execute([$id_siswa, $id_kelas_penempatan, $jt['hari'], $jt['jam_selesai'], $jt['jam_mulai']]);
                        $bentrok = $stmtBentrok->fetch(PDO::FETCH_ASSOC);
                        if ($bentrok) {
                            throw new Exception("Jadwal siswa bentrok dengan kelas {$bentrok['nama_kelas']} ({$bentrok['hari']} " . substr($bentrok['jam_mulai'], 0, 5) . "-" . substr($bentrok['jam_selesai'], 0, 5) . ").");
                        }
                    }
                }

                $pdo->prepare("
                    INSERT INTO anggota_kelas (id_kelas, id_siswa, tanggal_gabung)
                    VALUES (?, ?, CURDATE())
                ")->execute([$id_kelas_penempatan, $id_siswa]);

                $pesanTambahan = ' dan ditempatkan ke kelas ' . $kelasInfo['nama_kelas'];
            }
        }

        notify_siswa(
            $pdo,
            $id_siswa,
            'Status Pendaftaran: ' . $status_pendaftaran,
            'Pendaftaran paket ' . $daftar['nama_paket'] . ' atas nama ' . $daftar['nama_lengkap'] . ' telah diverifikasi dengan status ' . $status_pendaftaran . $pesanTambahan . '.'
        );

        $pdo->commit();
        status_siswa_redirect('success', 'Pendaftaran ' . $daftar['nama_lengkap'] . ' berhasil diverifikasi menjadi ' . $status_pendaftaran . $pesanTambahan . '.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        status_siswa_redirect('danger', $e->getMessage());
    }
}

// ========================================
// PROSES PERUBAHAN STATUS
// ========================================

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_siswa, nama_lengkap, status_siswa
        FROM siswa
        WHERE id_siswa = :id_siswa
        FOR UPDATE
    ");

    $stmt->execute([
        ':id_siswa' => $id_siswa
    ]);

    $siswa = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$siswa) {
        throw new Exception('Data siswa tidak ditemukan.');
    }

    if (
        $aksi === 'nonaktifkan' &&
        $siswa['status_siswa'] === 'Nonaktif'
    ) {
        throw new Exception('Siswa sudah berstatus Nonaktif.');
    }

    if (
        $aksi === 'aktifkan' &&
        $siswa['status_siswa'] === 'Aktif'
    ) {
        throw new Exception('Siswa sudah berstatus Aktif.');
    }

    $status_baru = (
        $aksi === 'nonaktifkan'
    ) ? 'Nonaktif' : 'Aktif';

    $stmt_update = $pdo->prepare("
        UPDATE siswa
        SET status_siswa = :status
        WHERE id_siswa = :id_siswa
    ");

    $stmt_update->execute([
        ':status' => $status_baru,
        ':id_siswa' => $id_siswa
    ]);

    $nama_siswa = $siswa['nama_lengkap'];

    $pdo->commit();

    if ($aksi === 'nonaktifkan') {
        status_siswa_redirect(
            'success',
            'Siswa ' . $nama_siswa .
            ' berhasil dinonaktifkan. Riwayat pendaftaran dan pembayaran tetap tersimpan.'
        );
    }

    status_siswa_redirect(
        'success',
        'Siswa ' . $nama_siswa .
        ' berhasil diaktifkan kembali.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Gagal mengubah status siswa: ' . $e->getMessage()
    );

    $pesan = $e->getMessage();

    if (
        $pesan === 'Data siswa tidak ditemukan.' ||
        $pesan === 'Siswa sudah berstatus Aktif.' ||
        $pesan === 'Siswa sudah berstatus Nonaktif.'
    ) {
        status_siswa_redirect('warning', $pesan);
    }

    status_siswa_redirect(
        'danger',
        'Status siswa gagal diperbarui. Silakan coba kembali.'
    );
}
