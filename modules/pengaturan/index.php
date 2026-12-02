<?php
/**
 * PENGATURAN SISTEM & PEMBAYARAN (KHUSUS SUPER ADMIN)
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);
if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_permission('pengaturan', 'manage');

$current_page = 'pengaturan';
$page_title = 'Pengaturan Sistem & Pembayaran';

if (empty($_SESSION['csrf_pengaturan'])) {
    $_SESSION['csrf_pengaturan'] = bin2hex(random_bytes(32));
}

$setting = $pdo->query("SELECT * FROM pengaturan LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$setting) {
    $pdo->exec("INSERT INTO pengaturan (nama_instansi) VALUES ('Smart Education Parepare')");
    $setting = $pdo->query("SELECT * FROM pengaturan LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_pengaturan'], $csrf)) {
        set_flash('danger', 'Permintaan tidak valid (CSRF token tidak cocok).');
        header('Location: ' . base_url('modules/pengaturan/index.php'));
        exit;
    }

    $nama_instansi = trim($_POST['nama_instansi'] ?? '');
    $tagline       = trim($_POST['tagline'] ?? '');
    $alamat        = trim($_POST['alamat'] ?? '');
    $telepon       = trim($_POST['telepon'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $nama_bank     = trim($_POST['nama_bank'] ?? '');
    $no_rekening   = trim($_POST['no_rekening'] ?? '');
    $atas_nama     = trim($_POST['atas_nama'] ?? '');
    $petunjuk      = trim($_POST['petunjuk_pembayaran'] ?? '');

    if ($nama_instansi === '' || $nama_bank === '' || $no_rekening === '' || $atas_nama === '') {
        set_flash('danger', 'Nama instansi, nama bank, nomor rekening, dan atas nama rekening wajib diisi.');
        header('Location: ' . base_url('modules/pengaturan/index.php'));
        exit;
    }

    $qris_image = $setting['qris_image'] ?? 'assets/images/qris-smart-education.png';
    if (isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['qris_image']['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'Gagal mengunggah gambar QRIS.');
            header('Location: ' . base_url('modules/pengaturan/index.php'));
            exit;
        }
        $ext = strtolower(pathinfo((string)$_FILES['qris_image']['name'], PATHINFO_EXTENSION));
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES['qris_image']['tmp_name']);
        if (!in_array($ext, ['png', 'jpg', 'jpeg'], true) || !in_array($mime, ['image/png', 'image/jpeg'], true)) {
            set_flash('danger', 'Gambar QRIS harus berformat PNG atau JPG/JPEG.');
            header('Location: ' . base_url('modules/pengaturan/index.php'));
            exit;
        }
        if ($_FILES['qris_image']['size'] > 2097152) {
            set_flash('danger', 'Ukuran gambar QRIS maksimal 2 MB.');
            header('Location: ' . base_url('modules/pengaturan/index.php'));
            exit;
        }
        $fname = 'qris_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . ($mime === 'image/png' ? 'png' : 'jpg');
        if (!move_uploaded_file($_FILES['qris_image']['tmp_name'], $root . '/assets/images/' . $fname)) {
            set_flash('danger', 'Gagal menyimpan file QRIS.');
            header('Location: ' . base_url('modules/pengaturan/index.php'));
            exit;
        }
        $qris_image = 'assets/images/' . $fname;
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE pengaturan SET
                nama_instansi = :nama_instansi,
                tagline = :tagline,
                alamat = :alamat,
                telepon = :telepon,
                email = :email,
                nama_bank = :nama_bank,
                no_rekening = :no_rekening,
                atas_nama = :atas_nama,
                qris_image = :qris_image,
                petunjuk_pembayaran = :petunjuk
            WHERE id = :id
        ");
        $stmt->execute([
            ':nama_instansi' => $nama_instansi,
            ':tagline'       => $tagline,
            ':alamat'        => $alamat,
            ':telepon'       => $telepon,
            ':email'         => $email,
            ':nama_bank'     => $nama_bank,
            ':no_rekening'   => $no_rekening,
            ':atas_nama'     => $atas_nama,
            ':qris_image'    => $qris_image,
            ':petunjuk'      => $petunjuk,
            ':id'            => (int)$setting['id'],
        ]);

        set_flash('success', 'Pengaturan sistem dan informasi pembayaran berhasil diperbarui.');
    } catch (PDOException $e) {
        error_log('Pengaturan update error: ' . $e->getMessage());
        set_flash('danger', 'Gagal menyimpan pengaturan sistem.');
    }

    header('Location: ' . base_url('modules/pengaturan/index.php'));
    exit;
}

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1" style="color:#173B38;">Pengaturan Sistem &amp; Pembayaran</h3>
            <p class="text-muted small mb-0">Kelola informasi instansi, rekening bank tujuan transfer, gambar QRIS, dan petunjuk pembayaran siswa.</p>
        </div>
    </div>

    <form method="POST" enctype="multipart/form-data" class="row g-4">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_pengaturan'], ENT_QUOTES, 'UTF-8'); ?>">

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-building me-2 text-success"></i>Identitas Instansi</h6>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Nama Instansi <span class="text-danger">*</span></label>
                            <input type="text" name="nama_instansi" class="form-control" value="<?= htmlspecialchars($setting['nama_instansi'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Telepon</label>
                            <input type="text" name="telepon" class="form-control" value="<?= htmlspecialchars($setting['telepon'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($setting['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Tagline</label>
                            <input type="text" name="tagline" class="form-control" value="<?= htmlspecialchars($setting['tagline'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Alamat Lengkap</label>
                            <textarea name="alamat" class="form-control" rows="2"><?= htmlspecialchars($setting['alamat'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-bank me-2 text-success"></i>Informasi Rekening &amp; Petunjuk Pembayaran</h6>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Nama Bank <span class="text-danger">*</span></label>
                            <input type="text" name="nama_bank" class="form-control" value="<?= htmlspecialchars($setting['nama_bank'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Nomor Rekening <span class="text-danger">*</span></label>
                            <input type="text" name="no_rekening" class="form-control" value="<?= htmlspecialchars($setting['no_rekening'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Nama Pemilik Rekening <span class="text-danger">*</span></label>
                            <input type="text" name="atas_nama" class="form-control" value="<?= htmlspecialchars($setting['atas_nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Petunjuk Pembayaran</label>
                            <textarea name="petunjuk_pembayaran" class="form-control" rows="4"><?= htmlspecialchars($setting['petunjuk_pembayaran'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                            <small class="text-muted">Ditampilkan kepada siswa/orang tua pada menu Tagihan &amp; Pembayaran. Verifikasi dilakukan manual oleh Admin.</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-qr-code-scan me-2 text-success"></i>Gambar QRIS Resmi</h6>
                </div>
                <div class="card-body p-4 text-center">
                    <?php $qrisUrl = base_url($setting['qris_image'] ?? 'assets/images/qris-smart-education.png'); ?>
                    <div class="p-3 rounded-3 border mb-3 bg-light">
                        <img src="<?= htmlspecialchars($qrisUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="QRIS Smart Education" id="qrisPreviewImg" class="img-fluid rounded-3" style="max-height:320px;">
                    </div>
                    <div class="text-start mb-3">
                        <label class="form-label fw-semibold small">Ganti Gambar QRIS (PNG / JPG, Maks 2 MB)</label>
                        <input type="file" name="qris_image" id="inputQrisFile" class="form-control" accept="image/png,image/jpeg">
                    </div>
                    <button type="submit" class="btn btn-success w-100 py-2 fw-semibold" style="background:#287E72;border-color:#287E72;">
                        <i class="bi bi-save me-1"></i> Simpan Pengaturan
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
document.getElementById('inputQrisFile')?.addEventListener('change', function (e) {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (ev) {
        document.getElementById('qrisPreviewImg').src = ev.target.result;
    };
    reader.readAsDataURL(file);
});
</script>

<?php require_once $root . '/includes/footer.php'; ?>
