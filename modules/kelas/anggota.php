
<?php
/**
 * KELOLA ANGGOTA KELAS
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_once BASEPATH . '/includes/jadwal_calendar_helper.php';
require_permission('kelas', 'monitor');

$can_manage_kelas = has_permission('kelas', 'manage');

// CSRF Token
if (empty($_SESSION['csrf_kelas'])) {
    $_SESSION['csrf_kelas'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_kelas'];
$id_kelas = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id_kelas) {
    set_flash('danger', 'ID kelas tidak valid.');
    header('Location: ' . base_url('modules/kelas/index.php'));
    exit;
}

$redirect = base_url('modules/kelas/anggota.php?id=' . $id_kelas);

// ==========================================
// PROSES TAMBAH DAN HAPUS ANGGOTA
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_permission('kelas', 'manage');

    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_kelas']) ||
        !hash_equals($_SESSION['csrf_kelas'], $_POST['csrf_token'])
    ) {
        set_flash('danger', 'Permintaan tidak valid.');
        header("Location: $redirect");
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    try {

        // TAMBAH ANGGOTA
        if ($aksi === 'tambah') {

            $id_siswa = filter_var(
                $_POST['id_siswa'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id_siswa || $id_siswa <= 0) {
                throw new Exception('Silakan pilih siswa.');
            }

            $pdo->beginTransaction();

            // Kunci dan periksa kelas serta kapasitas ruangan
            $stmtKelas = $pdo->prepare("
                SELECT
                    k.id_kelas,
                    k.nama_kelas,
                    k.id_paket,
                    k.id_ruangan,
                    k.max_siswa,
                    k.status_kelas,
                    r.kapasitas AS kapasitas_ruangan
                FROM kelas k
                LEFT JOIN ruangan r ON r.id_ruangan = k.id_ruangan
                WHERE k.id_kelas = ?
                FOR UPDATE
            ");
            $stmtKelas->execute([$id_kelas]);
            $kelasInfo = $stmtKelas->fetch(PDO::FETCH_ASSOC);

            if (!$kelasInfo) {
                throw new Exception('Data kelas tidak ditemukan.');
            }

            if (($kelasInfo['status_kelas'] ?? '') !== 'Aktif') {
                throw new Exception('Siswa hanya dapat ditambahkan ke kelas berstatus Aktif.');
            }

            // Pastikan siswa aktif & muat data jam sekolah
            $cek = $pdo->prepare("
                SELECT id_siswa, nama_lengkap, jenjang,
                       jam_sekolah_mulai, jam_pulang_sekolah, jam_pulang_jumat,
                       sekolah_sabtu, jam_pulang_sabtu, jeda_perjalanan_menit, jadwal_sekolah_json
                FROM siswa
                WHERE id_siswa = ? AND status_siswa = 'Aktif'
            ");
            $cek->execute([$id_siswa]);
            $siswaRow = $cek->fetch(PDO::FETCH_ASSOC);

            if (!$siswaRow) {
                throw new Exception('Siswa tidak ditemukan atau tidak aktif.');
            }

            // Validasi kesesuaian paket belajar siswa (HARUS berstatus Diterima) dengan paket kelas
            if (!empty($kelasInfo['id_paket'])) {
                $stmtDaftar = $pdo->prepare("
                    SELECT id_pendaftaran, id_paket, status_pendaftaran
                    FROM pendaftaran
                    WHERE id_siswa = ?
                      AND id_paket = ?
                      AND status_pendaftaran = 'Diterima'
                    ORDER BY id_pendaftaran DESC
                    LIMIT 1
                ");
                $stmtDaftar->execute([$id_siswa, (int)$kelasInfo['id_paket']]);
                $pendaftaranRow = $stmtDaftar->fetch(PDO::FETCH_ASSOC);

                if (!$pendaftaranRow) {
                    throw new Exception('Siswa belum memiliki pendaftaran berstatus Diterima pada paket belajar yang sesuai dengan kelas ini.');
                }
            }

            // Cek apakah siswa sudah menjadi anggota
            $cek = $pdo->prepare("
                SELECT id_anggota
                FROM anggota_kelas
                WHERE id_kelas = ? AND id_siswa = ?
            ");
            $cek->execute([$id_kelas, $id_siswa]);

            if ($cek->fetch()) {
                throw new Exception('Siswa sudah terdaftar di kelas ini.');
            }

            // Cek kapasitas kelas & ruangan
            $stmtCount = $pdo->prepare("
                SELECT COUNT(*)
                FROM anggota_kelas
                WHERE id_kelas = ?
            ");
            $stmtCount->execute([$id_kelas]);
            $jumlahSaatIni = (int)$stmtCount->fetchColumn();

            $batasMax = (int)($kelasInfo['max_siswa'] ?? 0);
            $kapasitasRuangan = (int)($kelasInfo['kapasitas_ruangan'] ?? 0);
            if ($kapasitasRuangan > 0 && ($batasMax <= 0 || $kapasitasRuangan < $batasMax)) {
                $batasMax = $kapasitasRuangan;
            }
            if ($batasMax > 0 && $jumlahSaatIni >= $batasMax) {
                throw new Exception("Kapasitas kelas/ruangan sudah penuh ({$jumlahSaatIni}/{$batasMax} siswa).");
            }

            // Cek benturan jadwal aktif siswa & jam sekolah dengan jadwal kelas target
            $stmtJadwalKelas = $pdo->prepare("
                SELECT hari, tanggal, jam_mulai, jam_selesai
                FROM jadwal
                WHERE id_kelas = ? AND status_jadwal = 'Aktif'
            ");
            $stmtJadwalKelas->execute([$id_kelas]);
            $jadwalTarget = $stmtJadwalKelas->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($jadwalTarget)) {
                $stmtBentrok = $pdo->prepare("
                    SELECT k2.nama_kelas, j2.hari, j2.tanggal, j2.jam_mulai, j2.jam_selesai
                    FROM anggota_kelas ak
                    INNER JOIN jadwal j2 ON j2.id_kelas = ak.id_kelas AND j2.status_jadwal = 'Aktif'
                    INNER JOIN kelas k2 ON k2.id_kelas = ak.id_kelas
                    WHERE ak.id_siswa = ?
                      AND ak.id_kelas <> ?
                      AND (
                          (j2.tanggal IS NOT NULL AND ? IS NOT NULL AND j2.tanggal = ?)
                          OR ((j2.tanggal IS NULL OR ? IS NULL) AND j2.hari = ?)
                      )
                      AND j2.jam_mulai < ?
                      AND j2.jam_selesai > ?
                    LIMIT 1
                ");
                $checkedDays = [];
                foreach ($jadwalTarget as $jt) {
                    $daySlotKey = $jt['hari'] . '|' . $jt['jam_mulai'] . '|' . $jt['jam_selesai'];
                    if (!isset($checkedDays[$daySlotKey])) {
                        $schoolErr = jadwal_check_student_school_conflict($siswaRow, $jt['hari'], $jt['jam_mulai'], $jt['jam_selesai']);
                        if ($schoolErr !== null) {
                            throw new Exception($schoolErr);
                        }
                        $checkedDays[$daySlotKey] = true;
                    }

                    $jtTgl = !empty($jt['tanggal']) ? $jt['tanggal'] : null;
                    $stmtBentrok->execute([
                        $id_siswa,
                        $id_kelas,
                        $jtTgl,
                        $jtTgl,
                        $jtTgl,
                        $jt['hari'],
                        $jt['jam_selesai'],
                        $jt['jam_mulai']
                    ]);
                    $bentrok = $stmtBentrok->fetch(PDO::FETCH_ASSOC);
                    if ($bentrok) {
                        $tglB = !empty($bentrok['tanggal']) ? ' ' . $bentrok['tanggal'] : '';
                        throw new Exception(
                            'Jadwal bentrok dengan kelas ' . $bentrok['nama_kelas'] .
                            ' (' . $bentrok['hari'] . $tglB . ' ' . substr($bentrok['jam_mulai'], 0, 5) .
                            '-' . substr($bentrok['jam_selesai'], 0, 5) . ').'
                        );
                    }
                }
            }

            // Simpan anggota
            $stmt = $pdo->prepare("
                INSERT INTO anggota_kelas
                    (id_kelas, id_siswa, tanggal_gabung)
                VALUES (?, ?, CURDATE())
            ");
            $stmt->execute([$id_kelas, $id_siswa]);

            // Sinkronkan referensi kelas & jadwal aktif pada pendaftaran terkait paket ini
            if (!empty($kelasInfo['id_paket'])) {
                $activeJ = !empty($jadwalTarget) ? $jadwalTarget[0] : null;
                $activeJId = null;
                if ($activeJ) {
                    $stJId = $pdo->prepare("SELECT id_jadwal FROM jadwal WHERE id_kelas = ? AND status_jadwal = 'Aktif' ORDER BY id_jadwal ASC LIMIT 1");
                    $stJId->execute([$id_kelas]);
                    $activeJId = $stJId->fetchColumn() ?: null;
                }
                $pdo->prepare("
                    UPDATE pendaftaran
                    SET id_kelas = :id_kelas,
                        id_jadwal = COALESCE(:id_jadwal, id_jadwal),
                        pilihan_hari = COALESCE(:hari, pilihan_hari),
                        pilihan_jam = COALESCE(:jam_mulai, pilihan_jam)
                    WHERE id_siswa = :id_siswa
                      AND id_paket = :id_paket
                      AND status_pendaftaran = 'Diterima'
                      AND id_kelas IS NULL
                ")->execute([
                    ':id_kelas' => $id_kelas,
                    ':id_jadwal' => $activeJId ? (int)$activeJId : null,
                    ':hari' => $activeJ ? $activeJ['hari'] : null,
                    ':jam_mulai' => $activeJ ? $activeJ['jam_mulai'] : null,
                    ':id_siswa' => $id_siswa,
                    ':id_paket' => (int)$kelasInfo['id_paket'],
                ]);
            }

            $pdo->commit();
            set_flash('success', 'Siswa berhasil ditambahkan ke kelas.');

        // HAPUS ANGGOTA
        } elseif ($aksi === 'hapus') {

            $id_anggota = filter_var(
                $_POST['id_anggota'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id_anggota || $id_anggota <= 0) {
                throw new Exception('Data anggota tidak valid.');
            }

            $stmtCheckAg = $pdo->prepare("
                SELECT id_siswa
                FROM anggota_kelas
                WHERE id_anggota = ? AND id_kelas = ?
                LIMIT 1
            ");
            $stmtCheckAg->execute([$id_anggota, $id_kelas]);
            $removedSid = $stmtCheckAg->fetchColumn();

            if (!$removedSid) {
                throw new Exception('Anggota tidak ditemukan.');
            }

            $stmt = $pdo->prepare("
                DELETE FROM anggota_kelas
                WHERE id_anggota = ? AND id_kelas = ?
            ");
            $stmt->execute([$id_anggota, $id_kelas]);

            $pdo->prepare("
                UPDATE pendaftaran
                SET id_kelas = NULL, id_jadwal = NULL
                WHERE id_siswa = ? AND id_kelas = ?
            ")->execute([(int)$removedSid, $id_kelas]);

            set_flash('success', 'Siswa berhasil dikeluarkan dari kelas.');

        } else {
            throw new Exception('Aksi tidak dikenali.');
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }

    header("Location: $redirect");
    exit;
}

// ==========================================
// INFORMASI KELAS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        k.*,
        t.nama_tutor,
        r.nama_ruangan
    FROM kelas k
    LEFT JOIN tutor t ON k.id_tutor = t.id_tutor
    LEFT JOIN ruangan r ON k.id_ruangan = r.id_ruangan
    WHERE k.id_kelas = ?
");
$stmt->execute([$id_kelas]);
$kelas = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$kelas) {
    set_flash('danger', 'Kelas tidak ditemukan.');
    header('Location: ' . base_url('modules/kelas/index.php'));
    exit;
}

// ==========================================
// DAFTAR ANGGOTA KELAS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        ak.id_anggota,
        ak.tanggal_gabung,
        s.id_siswa,
        s.nama_lengkap,
        s.sekolah_asal,
        s.kelas AS tingkat_kelas,
        s.no_hp
    FROM anggota_kelas ak
    JOIN siswa s ON ak.id_siswa = s.id_siswa
    WHERE ak.id_kelas = ?
    ORDER BY ak.id_anggota DESC
");
$stmt->execute([$id_kelas]);
$anggota = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DAFTAR SISWA YANG BELUM MENJADI ANGGOTA
// ==========================================

if (!empty($kelas['id_paket'])) {
    $stmt = $pdo->prepare("
        SELECT
            s.id_siswa,
            s.kode_siswa,
            s.nama_lengkap,
            s.sekolah_asal,
            s.kelas,
            pd.pilihan_hari,
            pd.pilihan_jam,
            pd.status_pendaftaran
        FROM siswa s
        INNER JOIN pendaftaran pd ON pd.id_pendaftaran = (
            SELECT MAX(pd2.id_pendaftaran)
            FROM pendaftaran pd2
            WHERE pd2.id_siswa = s.id_siswa
              AND pd2.id_paket = ?
              AND pd2.status_pendaftaran = 'Diterima'
        )
        WHERE s.status_siswa = 'Aktif'
        AND NOT EXISTS (
            SELECT 1
            FROM anggota_kelas ak
            WHERE ak.id_siswa = s.id_siswa
            AND ak.id_kelas = ?
        )
        ORDER BY s.nama_lengkap ASC
    ");
    $stmt->execute([(int)$kelas['id_paket'], $id_kelas]);
} else {
    $stmt = $pdo->prepare("
        SELECT
            s.id_siswa,
            s.nama_lengkap,
            s.sekolah_asal,
            s.kelas
        FROM siswa s
        WHERE s.status_siswa = 'Aktif'
        AND NOT EXISTS (
            SELECT 1
            FROM anggota_kelas ak
            WHERE ak.id_siswa = s.id_siswa
            AND ak.id_kelas = ?
        )
        ORDER BY s.nama_lengkap ASC
    ");
    $stmt->execute([$id_kelas]);
}
$siswa_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

$current_page = 'kelas';
$page_title = 'Anggota Kelas';

require_once BASEPATH . '/includes/header.php';
require_once BASEPATH . '/includes/sidebar.php';
require_once BASEPATH . '/includes/navbar.php';
?>

<style>
/* HALAMAN ANGGOTA */
.anggota-page {
    padding: 22px 24px;
}

/* KARTU */
.anggota-card {
    background: #ffffff;
    border: 1px solid #e5efec;
    border-radius: 14px;
    overflow: hidden;
    margin-bottom: 20px;
}

/* HEADER KELAS */
.anggota-header {
    background: #e8fdff;
    padding: 18px 20px;
    color: #194b44;
}

.anggota-header h5 {
    font-weight: 700;
    margin: 0 0 6px;
}

/* KONTEN */
.anggota-content {
    padding: 20px;
}

/* TABEL */
.anggota-table th {
    background: #effbf8;
    font-size: 12px;
    color: #194b44;
    white-space: nowrap;
}

.anggota-table td {
    font-size: 12px;
    vertical-align: middle;
}

/* TOMBOL KEMBALI */
.btn-kembali-kelas {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 11px 20px;
    background: #258879;
    color: #ffffff !important;
    border: 1px solid #258879;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all 0.2s ease;
}

.btn-kembali-kelas:hover {
    background: #1d7165;
    border-color: #1d7165;
    color: #ffffff !important;
    box-shadow: 0 4px 10px rgba(37, 136, 121, 0.2);
    transform: translateY(-1px);
}

/* TOMBOL TAMBAH */
.btn-tambah-anggota {
    background: #258879;
    border-color: #258879;
    color: #ffffff;
    font-weight: 600;
}

.btn-tambah-anggota:hover {
    background: #1d7165;
    border-color: #1d7165;
    color: #ffffff;
}

/* TOMBOL KELUARKAN */
.btn-keluarkan-anggota {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 8px 13px;
    border: none;
    border-radius: 9px;
    background: #dc3545;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.btn-keluarkan-anggota:hover {
    background: #bb2d3b;
    color: #fff;
}

/* =========================================
   MODAL KONFIRMASI KELUARKAN SISWA
   UKURAN RINGKAS DAN PROPORSIONAL
========================================= */

.modal-keluarkan-siswa .modal-dialog {
    width: calc(100% - 30px) !important;
    max-width: 650px !important;
    margin: 1.75rem auto;
}

.modal-keluarkan-siswa .modal-content {
    width: 100%;
    overflow: hidden;
    border: none !important;
    border-radius: 20px !important;
    background: #fff;
    box-shadow: 0 12px 35px rgba(0, 0, 0, .15);
}

/* HEADER MODAL */
.modal-keluarkan-siswa .modal-header {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    padding: 17px 25px !important;
    background: #E8FDFF !important;
    border-bottom: 1px solid #dcefeb !important;
}

.modal-keluarkan-siswa .modal-title {
    display: flex !important;
    align-items: center !important;
    gap: 11px !important;
    margin: 0 !important;
    color: #173b38 !important;
    font-size: 19px !important;
    font-weight: 750 !important;
}

.modal-keluarkan-siswa .modal-title i {
    color: #dc3545 !important;
    font-size: 21px !important;
}

/* BODY MODAL */
.modal-keluarkan-siswa .modal-body {
    display: block !important;
    padding: 25px !important;
    text-align: left !important;
}

.modal-keluarkan-siswa .modal-body p {
    margin-bottom: 10px;
    color: #263a37;
    font-size: 14px !important;
    line-height: 1.6;
    text-align: left !important;
}

.modal-keluarkan-siswa .nama-siswa-keluarkan {
    display: block !important;
    margin-top: 10px !important;
    color: #173b38 !important;
    font-size: 16px !important;
    font-weight: 750 !important;
}

.modal-keluarkan-siswa .modal-body .text-muted {
    color: #718582 !important;
}

/* FOOTER MODAL */
.modal-keluarkan-siswa .modal-footer {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    gap: 10px !important;
    padding: 17px 25px !important;
    border-top: 1px solid #dcefeb !important;
    background: #fff !important;
}

/* TOMBOL BATAL */
.modal-keluarkan-siswa .btn-batal-keluarkan {
    min-width: 85px !important;
    min-height: 46px !important;
    padding: 10px 18px !important;
    border: none !important;
    border-radius: 11px !important;
    background: #77818a !important;
    color: white !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    cursor: pointer;
}

.modal-keluarkan-siswa .btn-batal-keluarkan:hover {
    background: #626c75 !important;
}

/* FORM KONFIRMASI */
.modal-keluarkan-siswa .modal-footer form {
    display: inline-flex;
    margin: 0;
}

/* TOMBOL YA, KELUARKAN */
.modal-keluarkan-siswa .btn-konfirmasi-keluarkan {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-width: 145px !important;
    min-height: 46px !important;
    padding: 10px 17px !important;
    border: none !important;
    border-radius: 11px !important;
    background: #dc3545 !important;
    color: white !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    cursor: pointer;
}

.modal-keluarkan-siswa .btn-konfirmasi-keluarkan:hover {
    background: #bb2d3b !important;
    color: white !important;
}

/* RESPONSIVE */
@media (max-width: 768px) {
    .anggota-page {
        padding: 15px;
    }

    .anggota-content {
        padding: 15px;
    }
}

@media (max-width: 576px) {
    .modal-keluarkan-siswa .modal-dialog {
        width: calc(100% - 24px) !important;
        max-width: 650px !important;
        margin: 12px auto !important;
    }

    .modal-keluarkan-siswa .modal-header,
    .modal-keluarkan-siswa .modal-body {
        padding: 17px !important;
    }

    .modal-keluarkan-siswa .modal-title {
        font-size: 16px !important;
    }

    .modal-keluarkan-siswa .modal-footer {
        padding: 14px 17px !important;
    }
}
</style>

<div class="anggota-page">

    <!-- TOMBOL KEMBALI -->
    <div class="mb-3">
        <a href="<?= base_url('modules/kelas/index.php') ?>"
           class="btn-kembali-kelas">
            <i class="bi bi-arrow-left"></i>
            Kembali ke Data Kelas
        </a>
    </div>

    <!-- INFORMASI KELAS -->
    <div class="anggota-card">

        <div class="anggota-header">
            <h5>
                <i class="bi bi-people me-2"></i>
                <?= htmlspecialchars($kelas['nama_kelas']) ?>
            </h5>

            <small>
                Tutor:
                <?= htmlspecialchars($kelas['nama_tutor'] ?? 'Belum ditentukan') ?>

                &nbsp; | &nbsp;

                Ruangan:
                <?= htmlspecialchars($kelas['nama_ruangan'] ?? 'Belum ditentukan') ?>
            </small>
        </div>

        <?php if ($can_manage_kelas): ?>
        <div class="anggota-content">

            <h6 class="fw-bold mb-3">
                Tambah Siswa ke Kelas
            </h6>

            <form method="POST" class="row g-2">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($csrf) ?>">

                <input type="hidden"
                       name="aksi"
                       value="tambah">

                <div class="col-md-9">
                    <select name="id_siswa"
                            class="form-select"
                            required>

                        <option value="">-- Pilih Siswa --</option>

                        <?php foreach ($siswa_list as $s): ?>
                            <option value="<?= (int)$s['id_siswa'] ?>">
                                <?= htmlspecialchars($s['nama_lengkap']) ?>
                                - <?= htmlspecialchars($s['kelas']) ?>
                                <?php if (!empty($s['pilihan_hari'])): ?>
                                    (Pilihan: <?= htmlspecialchars($s['pilihan_hari']) ?> <?= !empty($s['pilihan_jam']) ? substr((string)$s['pilihan_jam'], 0, 5) : '' ?> &bull; <?= htmlspecialchars($s['status_pendaftaran'] ?? '') ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-md-3">
                    <button type="submit"
                            class="btn btn-tambah-anggota w-100">

                        <i class="bi bi-plus-circle me-1"></i>
                        Tambah Siswa

                    </button>
                </div>

            </form>

            <?php if (empty($siswa_list)): ?>
                <small class="text-muted d-block mt-2">
                    Tidak ada siswa aktif dengan paket yang sesuai tersedia untuk ditambahkan.
                </small>
            <?php endif; ?>

        </div>
        <?php endif; ?>
    </div>

    <!-- DAFTAR ANGGOTA -->
    <div class="anggota-card">

        <div class="anggota-content">

            <div class="d-flex justify-content-between align-items-center mb-3">

                <h6 class="fw-bold mb-0">
                    Daftar Anggota Kelas
                </h6>

                <span class="badge text-bg-info">
                    <?= count($anggota) ?> Siswa
                </span>

            </div>

            <div class="table-responsive">

                <table class="table table-hover anggota-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Siswa</th>
                            <th>Sekolah Asal</th>
                            <th>Kelas</th>
                            <th>Tanggal Bergabung</th>
                            <?php if ($can_manage_kelas): ?>
                            <th>Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($anggota)): ?>

                        <tr>
                            <td colspan="<?= $can_manage_kelas ? 6 : 5 ?>"
                                class="text-center text-muted py-5">

                                <i class="bi bi-people fs-2 d-block mb-2"></i>

                                Belum ada siswa yang tergabung dalam kelas ini.

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php $no = 1; ?>

                        <?php foreach ($anggota as $a): ?>

                            <tr>

                                <td>
                                    <?= $no++ ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($a['nama_lengkap']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a['sekolah_asal']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($a['tingkat_kelas']) ?>
                                </td>

                                <td>
                                    <?= date(
                                        'd-m-Y',
                                        strtotime($a['tanggal_gabung'])
                                    ) ?>
                                </td>

                                <?php if ($can_manage_kelas): ?>
                                <td>

                                    <!-- TOMBOL BUKA MODAL -->
                                    <button
                                        type="button"
                                        class="btn-keluarkan-anggota"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalKeluarkanSiswa<?= (int)$a['id_anggota'] ?>"
                                    >
                                        <i class="bi bi-person-dash"></i>
                                        Keluarkan
                                    </button>

                                </td>
                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

    <!-- MODAL KONFIRMASI KELUARKAN SISWA -->
    <?php if ($can_manage_kelas): ?>
    <?php foreach ($anggota as $a): ?>

        <div
            class="modal fade modal-keluarkan-siswa"
            id="modalKeluarkanSiswa<?= (int)$a['id_anggota'] ?>"
            tabindex="-1"
            aria-labelledby="judulKeluarkanSiswa<?= (int)$a['id_anggota'] ?>"
            aria-hidden="true"
        >

            <div class="modal-dialog modal-dialog-centered">

                <div class="modal-content">

                    <!-- HEADER MODAL -->
                    <div class="modal-header">

                        <h5
                            class="modal-title"
                            id="judulKeluarkanSiswa<?= (int)$a['id_anggota'] ?>"
                        >
                            <i class="bi bi-person-dash"></i>
                            Konfirmasi Keluarkan Siswa
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close"
                        ></button>

                    </div>

                    <!-- BODY MODAL -->
                    <div class="modal-body">

                        <p>
                            Apakah Anda yakin ingin mengeluarkan
                            siswa ini dari kelas?
                        </p>

                        <strong class="nama-siswa-keluarkan">
                            <?= htmlspecialchars($a['nama_lengkap']) ?>
                        </strong>

                        <p class="text-muted mt-3 mb-0">
                            Siswa akan dihapus dari daftar anggota kelas ini.
                            Data siswa tetap tersimpan di dalam sistem.
                        </p>

                    </div>

                    <!-- FOOTER MODAL -->
                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn-batal-keluarkan"
                            data-bs-dismiss="modal"
                        >
                            Batal
                        </button>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($csrf) ?>"
                            >

                            <input
                                type="hidden"
                                name="aksi"
                                value="hapus"
                            >

                            <input
                                type="hidden"
                                name="id_anggota"
                                value="<?= (int)$a['id_anggota'] ?>"
                            >

                            <button
                                type="submit"
                                class="btn-konfirmasi-keluarkan"
                            >
                                <i class="bi bi-person-dash"></i>
                                Ya, Keluarkan
                            </button>

                        </form>

                    </div>

                </div>
            </div>
        </div>

    <?php endforeach; ?>
    <?php endif; ?>

</div>

<?php require_once BASEPATH . '/includes/footer.php'; ?>
