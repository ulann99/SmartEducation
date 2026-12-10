
<?php
/**
 * EDIT DATA TUTOR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('tutor', 'manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

$id = filter_var($_POST['id_tutor'] ?? null, FILTER_VALIDATE_INT);

$nip = trim($_POST['nip'] ?? '');
$nama = trim($_POST['nama_tutor'] ?? '');
$keahlian = trim($_POST['keahlian'] ?? '');
$telepon = trim($_POST['no_telepon'] ?? '');
$email = trim($_POST['email'] ?? '');
$status = $_POST['status_tutor'] ?? '';

$allowed_hari_op = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$hari_raw = $_POST['hari_tersedia'] ?? $allowed_hari_op;
if (!is_array($hari_raw)) {
    $hari_raw = array_map('trim', explode(',', (string)$hari_raw));
}
$hari_clean = array_values(array_intersect($allowed_hari_op, array_map('trim', $hari_raw)));
if (empty($hari_clean)) {
    set_flash('danger', 'Pilih minimal satu hari tersedia mengajar (Senin–Sabtu).');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}
$hari_tersedia = implode(',', $hari_clean);

$jam_mulai_in = trim($_POST['jam_tersedia_mulai'] ?? '10:00');
$jam_selesai_in = trim($_POST['jam_tersedia_selesai'] ?? '17:00');
$jam_tersedia_mulai = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_mulai_in) ? substr($jam_mulai_in, 0, 5) . ':00' : '10:00:00';
$jam_tersedia_selesai = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jam_selesai_in) ? substr($jam_selesai_in, 0, 5) . ':00' : '17:00:00';
if ($jam_tersedia_mulai >= $jam_tersedia_selesai) {
    set_flash('danger', 'Jam tersedia selesai tutor harus lebih besar dari jam mulai.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (
    !$id ||
    $nip === '' ||
    $nama === '' ||
    $keahlian === '' ||
    !in_array($status, ['Aktif', 'Cuti', 'Non-Aktif'], true)
) {
    set_flash('danger', 'Data tutor tidak valid. Periksa kembali isian Anda.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (!preg_match('/^[0-9]{4,20}$/', $nip)) {
    set_flash('danger', 'Format NIP Tutor tidak valid. NIP hanya boleh berisi angka (0–9) sepanjang 4 hingga 20 digit.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if (
    mb_strlen($nip) > 20 ||
    mb_strlen($nama) > 100 ||
    mb_strlen($keahlian) > 100 ||
    mb_strlen($telepon) > 20 ||
    mb_strlen($email) > 100
) {
    set_flash('danger', 'Panjang salah satu data melebihi batas kolom database.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('danger', 'Format email tidak valid.');
    header('Location: ' . base_url('modules/tutor/index.php'));
    exit;
}

try {
    // Pastikan tutor tersedia
    $cekTutor = $pdo->prepare("
        SELECT id_tutor
        FROM tutor
        WHERE id_tutor = ?
    ");
    $cekTutor->execute([$id]);

    if (!$cekTutor->fetch()) {
        set_flash('danger', 'Data tutor tidak ditemukan.');
        header('Location: ' . base_url('modules/tutor/index.php'));
        exit;
    }

    // Pastikan NIP tidak digunakan tutor lain
    $cekNip = $pdo->prepare("
        SELECT id_tutor
        FROM tutor
        WHERE nip = :nip AND id_tutor != :id
    ");
    $cekNip->execute([
        ':nip' => $nip,
        ':id' => $id
    ]);

    if ($cekNip->fetch()) {
        set_flash('danger', 'NIP atau kode tutor sudah digunakan oleh tutor lain.');
        header('Location: ' . base_url('modules/tutor/index.php'));
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE tutor
        SET
            nip = :nip,
            nama_tutor = :nama,
            no_telepon = :telepon,
            email = :email,
            keahlian = :keahlian,
            hari_tersedia = :hari_tersedia,
            jam_tersedia_mulai = :jam_mulai,
            jam_tersedia_selesai = :jam_selesai,
            status_tutor = :status
        WHERE id_tutor = :id
    ");

    $stmt->execute([
        ':nip' => $nip,
        ':nama' => $nama,
        ':telepon' => $telepon !== '' ? $telepon : null,
        ':email' => $email !== '' ? $email : null,
        ':keahlian' => $keahlian,
        ':hari_tersedia' => $hari_tersedia,
        ':jam_mulai' => $jam_tersedia_mulai,
        ':jam_selesai' => $jam_tersedia_selesai,
        ':status' => $status,
        ':id' => $id
    ]);

    $pesan = 'Data tutor berhasil diperbarui.';
    if ($status !== 'Aktif') {
        $cekRelasi = $pdo->prepare("SELECT COUNT(*) FROM kelas WHERE id_tutor = ? AND status_kelas = 'Aktif'");
        $cekRelasi->execute([$id]);
        $jmlKelasAktif = (int)$cekRelasi->fetchColumn();
        if ($jmlKelasAktif > 0) {
            $pesan .= ' Perhatian: Tutor ini masih terhubung pada ' . $jmlKelasAktif . ' kelas aktif; harap perbarui pengajar kelas atau jadwal terkait.';
        }
    }

    set_flash('success', $pesan);

} catch (PDOException $e) {
    set_flash('danger', 'Data tutor gagal diperbarui. Periksa kembali data Anda.');
}

header('Location: ' . base_url('modules/tutor/index.php'));
exit;
