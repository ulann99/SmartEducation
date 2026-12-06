<?php
/**
 * TAMBAH PENGGUNA / ADMINISTRATOR
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';

$from = trim((string)($_GET['from'] ?? $_POST['from'] ?? ''));
$isFromAdmin = ($from === 'administrator');

if ($isFromAdmin) {
    require_permission('administrator', 'manage');
    $current_page = 'administrator';
    $page_title   = 'Tambah Administrator';
    $back_url     = base_url('modules/users/administrator.php');
} else {
    require_permission('users', 'manage');
    $current_page = 'users';
    $page_title   = 'Tambah Pengguna';
    $back_url     = base_url('modules/users/index.php');
}

$current_user = current_user();
$error = '';

// Token keamanan form
if (empty($_SESSION['csrf_users'])) {
    $_SESSION['csrf_users'] = bin2hex(random_bytes(32));
}

// Mengambil data siswa yang belum memiliki akun
$daftarSiswa = [];
if (!$isFromAdmin) {
    $stmtSiswa = $pdo->query("
        SELECT
            s.id_siswa,
            s.nama_lengkap,
            s.kelas,
            s.no_hp
        FROM siswa s
        LEFT JOIN users u ON u.id_siswa = s.id_siswa
        WHERE u.id IS NULL
        ORDER BY s.nama_lengkap ASC
    ");
    $daftarSiswa = $stmtSiswa->fetchAll();
}

$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$oldRole     = $isPost ? trim((string)($_POST['role'] ?? ($isFromAdmin ? 'admin' : ''))) : ($isFromAdmin ? 'admin' : '');
$oldIdSiswa  = $isPost ? (string)($_POST['id_siswa'] ?? '') : '';
$oldNama     = $isPost ? trim((string)($_POST['nama_lengkap'] ?? '')) : '';
$oldUsername = $isPost ? trim((string)($_POST['username'] ?? '')) : '';
$oldEmail    = $isPost ? trim((string)($_POST['email'] ?? '')) : '';

// Proses penyimpanan
if ($isPost) {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_users'], $token)) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {

        $role                = $isFromAdmin ? 'admin' : trim((string)($_POST['role'] ?? ''));
        $username            = trim((string)($_POST['username'] ?? ''));
        $password            = (string)($_POST['password'] ?? '');
        $konfirmasi_password = (string)($_POST['konfirmasi_password'] ?? '');
        $nama                = trim((string)($_POST['nama_lengkap'] ?? ''));
        $email               = trim((string)($_POST['email'] ?? ''));
        $id_siswa            = null;

        // Validasi role (sesuai ENUM di database: admin, siswa_orang_tua)
        if (!in_array($role, ['admin', 'siswa_orang_tua'], true)) {
            $error = 'Role pengguna tidak valid.';
        } elseif ($username === '' || mb_strlen($username) > 50) {
            $error = 'Username wajib diisi dan maksimal 50 karakter.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{4,50}$/', $username)) {
            $error = 'Username harus terdiri dari 4 sampai 50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        } elseif ($password === '' || strlen($password) < 8) {
            $error = 'Password wajib diisi dan minimal 8 karakter.';
        } elseif ($konfirmasi_password === '') {
            $error = 'Konfirmasi password wajib diisi.';
        } elseif ($password !== $konfirmasi_password) {
            $error = 'Password dan konfirmasi password tidak sama.';
        } else {

            // Jika membuat akun siswa
            if ($role === 'siswa_orang_tua') {

                $id_siswa = (int)($_POST['id_siswa'] ?? 0);

                if ($id_siswa <= 0) {
                    $error = 'Silakan pilih data siswa terlebih dahulu.';
                } else {

                    // Pastikan siswa belum memiliki akun
                    $stmt = $pdo->prepare("
                        SELECT s.id_siswa, s.nama_lengkap
                        FROM siswa s
                        LEFT JOIN users u ON u.id_siswa = s.id_siswa
                        WHERE s.id_siswa = :id_siswa
                          AND u.id IS NULL
                        LIMIT 1
                    ");

                    $stmt->execute([':id_siswa' => $id_siswa]);
                    $dataSiswa = $stmt->fetch();

                    if (!$dataSiswa) {
                        $error = 'Data siswa tidak ditemukan atau sudah memiliki akun.';
                    } else {
                        if ($nama === '') {
                            $nama = $dataSiswa['nama_lengkap'];
                        }
                    }
                }
            } elseif ($role === 'admin') {
                if ($nama === '') {
                    $error = 'Nama lengkap wajib diisi.';
                } elseif ($email === '') {
                    $error = 'Email Admin wajib diisi.';
                }
            }

            if ($error === '' && ($nama === '' || mb_strlen($nama) > 100)) {
                $error = 'Nama lengkap wajib diisi dan maksimal 100 karakter.';
            }

            // Validasi email jika tersedia
            if ($error === '' && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Format email tidak valid.';
            }

            // Periksa username duplikat
            if ($error === '') {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username LIMIT 1");
                $stmt->execute([':username' => $username]);
                if ($stmt->fetch()) {
                    $error = 'Username sudah digunakan. Silakan pilih username lain.';
                }
            }

            // Periksa email duplikat
            if ($error === '' && $email !== '') {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
                $stmt->execute([':email' => $email]);
                if ($stmt->fetch()) {
                    $error = 'Email sudah digunakan oleh akun lain.';
                }
            }

            // Simpan akun
            if ($error === '') {
                try {
                    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                    $kode_user    = generate_entity_code($pdo, 'users');

                    $stmt = $pdo->prepare("
                        INSERT INTO users (
                            kode_user,
                            username,
                            password,
                            nama_lengkap,
                            email,
                            role,
                            id_siswa
                        ) VALUES (
                            :kode_user,
                            :username,
                            :password,
                            :nama,
                            :email,
                            :role,
                            :id_siswa
                        )
                    ");

                    $stmt->execute([
                        ':kode_user' => $kode_user,
                        ':username'  => $username,
                        ':password'  => $passwordHash,
                        ':nama'      => $nama,
                        ':email'     => $email !== '' ? $email : null,
                        ':role'      => $role,
                        ':id_siswa'  => $id_siswa,
                    ]);

                    set_flash(
                        'success',
                        $isFromAdmin ? 'Akun administrator berhasil ditambahkan.' : 'Akun pengguna berhasil ditambahkan.'
                    );

                    header('Location: ' . $back_url);
                    exit;

                } catch (PDOException $e) {
                    error_log('Tambah user error: ' . $e->getMessage());
                    $error = 'Gagal menyimpan akun. Periksa kembali data yang dimasukkan.';
                }
            }
        }
    }
}

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<div class="add-user-page">

    <!-- HEADER -->
    <div class="page-heading">
        <div>
            <h3><?= $isFromAdmin ? 'Tambah Administrator' : 'Tambah Pengguna'; ?></h3>
            <p><?= $isFromAdmin ? 'Tambahkan akun administrator baru ke sistem Smart Education Parepare.' : 'Tambahkan akun baru ke sistem Smart Education Parepare.'; ?></p>
        </div>

        <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>"
           class="btn-back">
            <i class="bi bi-arrow-left"></i>
            Kembali
        </a>
    </div>

    <!-- PESAN ERROR -->
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-1"></i>
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- FORM -->
    <div class="form-card">

        <div class="form-card-heading">
            <div class="form-heading-icon">
                <i class="bi bi-person-plus"></i>
            </div>

            <div>
                <h5><?= $isFromAdmin ? 'Informasi Akun Administrator' : 'Informasi Akun Pengguna'; ?></h5>
                <p>Lengkapi informasi berikut secara manual untuk membuat akun baru.</p>
            </div>
        </div>

        <form method="POST" action="" id="formTambahPengguna" autocomplete="off">

            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_users'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($isFromAdmin): ?>
                <input type="hidden" name="from" value="administrator">
            <?php endif; ?>

            <!-- ROLE -->
            <div class="form-group">
                <label for="role">Role Pengguna <span>*</span></label>

                <?php if ($isFromAdmin): ?>
                    <input type="text" class="form-control" value="Admin (Administrator)" readonly>
                    <input type="hidden" name="role" id="role" value="admin">
                    <small>Akun yang ditambahkan melalui menu ini memiliki role Administrator.</small>
                <?php else: ?>
                    <select name="role" id="role" class="form-control" required>
                        <option value="">-- Pilih Role --</option>
                        <option value="admin" <?= ($oldRole === 'admin') ? 'selected' : ''; ?>>Admin</option>
                        <option value="siswa_orang_tua" <?= ($oldRole === 'siswa_orang_tua') ? 'selected' : ''; ?>>Siswa/Orang Tua</option>
                    </select>
                    <small>Pilih jenis akun yang akan dibuat.</small>
                <?php endif; ?>
            </div>

            <?php if (!$isFromAdmin): ?>
            <!-- PILIH SISWA -->
            <div class="form-group" id="student-group" style="display:none;">
                <label for="id_siswa">Pilih Data Siswa <span>*</span></label>
                <select name="id_siswa" id="id_siswa" class="form-control">
                    <option value="">-- Pilih Siswa --</option>
                    <?php foreach ($daftarSiswa as $siswa): ?>
                        <option
                            value="<?= (int)$siswa['id_siswa']; ?>"
                            data-nama="<?= htmlspecialchars($siswa['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?= ($oldIdSiswa == $siswa['id_siswa']) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($siswa['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>
                            (Kelas: <?= htmlspecialchars($siswa['kelas'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small>Hanya siswa yang belum memiliki akun yang ditampilkan.</small>
                <?php if (empty($daftarSiswa)): ?>
                    <small class="text-danger">Semua data siswa sudah memiliki akun atau belum ada data siswa.</small>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- NAMA -->
            <div class="form-group">
                <label for="nama_lengkap">Nama Lengkap <span>*</span></label>
                <input type="text"
                       name="nama_lengkap"
                       id="nama_lengkap"
                       class="form-control"
                       placeholder="Masukkan nama lengkap"
                       maxlength="100"
                       autocomplete="off"
                       value="<?= htmlspecialchars($oldNama, ENT_QUOTES, 'UTF-8'); ?>"
                       required>
            </div>

            <!-- USERNAME -->
            <div class="form-group">
                <label for="username">Username <span>*</span></label>
                <input type="text"
                       name="username"
                       id="username"
                       class="form-control no-autofill"
                       placeholder="Masukkan username secara manual"
                       maxlength="50"
                       autocomplete="off"
                       readonly
                       onfocus="this.removeAttribute('readonly');"
                       value="<?= htmlspecialchars($oldUsername, ENT_QUOTES, 'UTF-8'); ?>"
                       required>
                <small>Minimal 4 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).</small>
            </div>

            <!-- EMAIL -->
            <div class="form-group">
                <label for="email">Email <?= $isFromAdmin ? '<span>*</span>' : ''; ?></label>
                <input type="email"
                       name="email"
                       id="email"
                       class="form-control"
                       placeholder="contoh@email.com"
                       autocomplete="off"
                       value="<?= htmlspecialchars($oldEmail, ENT_QUOTES, 'UTF-8'); ?>"
                       <?= $isFromAdmin ? 'required' : ''; ?>>
            </div>

            <!-- PASSWORD -->
            <div class="form-group">
                <label for="password">Password <span>*</span></label>
                <div class="pw-input-wrap">
                    <input type="password"
                           name="password"
                           id="password"
                           class="form-control no-autofill"
                           placeholder="Masukkan password secara manual"
                           minlength="8"
                           autocomplete="new-password"
                           readonly
                           onfocus="this.removeAttribute('readonly');"
                           value=""
                           required>
                    <button type="button" class="pw-toggle-btn" data-target="#password" aria-label="Tampilkan Password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <small>Password minimal 8 karakter dan akan disimpan menggunakan Bcrypt.</small>
            </div>

            <!-- KONFIRMASI PASSWORD -->
            <div class="form-group">
                <label for="konfirmasi_password">Konfirmasi Password <span>*</span></label>
                <div class="pw-input-wrap">
                    <input type="password"
                           name="konfirmasi_password"
                           id="konfirmasi_password"
                           class="form-control no-autofill"
                           placeholder="Ulangi password yang dimasukkan"
                           minlength="8"
                           autocomplete="new-password"
                           readonly
                           onfocus="this.removeAttribute('readonly');"
                           value=""
                           required>
                    <button type="button" class="pw-toggle-btn" data-target="#konfirmasi_password" aria-label="Tampilkan Konfirmasi Password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div id="pwMatchFeedback" class="small mt-1 d-none"></div>
            </div>

            <!-- TOMBOL -->
            <div class="form-actions">
                <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn-cancel">
                    Batal
                </a>

                <button type="submit" class="btn-save">
                    <i class="bi bi-check-circle"></i>
                    <?= $isFromAdmin ? 'Simpan Administrator' : 'Simpan Pengguna'; ?>
                </button>
            </div>

        </form>

    </div>

</div>

<style>
.add-user-page {
    padding: 20px 24px 35px;
    background: #f5fbfa;
    min-height: calc(100vh - 140px);
    color: #000000;
}

.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 22px;
    gap: 15px;
    flex-wrap: wrap;
}

.page-heading h3 {
    margin: 0 0 6px;
    color: #000000;
    font-size: 22px;
    font-weight: 700;
}

.page-heading p {
    margin: 0;
    color: #5a6c68;
    font-size: 13px;
}

.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 15px;
    border-radius: 9px;
    background: #E8FDFF;
    border: 1px solid #98EDE1;
    color: #000000;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
}

.btn-back:hover {
    background: #98EDE1;
    color: #000000;
}

.form-card {
    max-width: 850px;
    padding: 26px;
    background: #ffffff;
    border: 1px solid #e4f0ed;
    border-radius: 17px;
    box-shadow: 0 4px 18px rgba(31, 92, 81, .04);
}

.form-card-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    padding-bottom: 20px;
    margin-bottom: 22px;
    border-bottom: 1px solid #edf3f1;
}

.form-heading-icon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #E8FDFF;
    color: #287e72;
    font-size: 21px;
}

.form-card-heading h5 {
    margin: 0 0 4px;
    color: #000000;
    font-size: 16px;
    font-weight: 700;
}

.form-card-heading p {
    margin: 0;
    color: #5a6c68;
    font-size: 12px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    color: #000000;
    font-size: 12px;
    font-weight: 600;
}

.form-group label span {
    color: #dc5555;
}

.form-control {
    width: 100%;
    min-height: 44px;
    padding: 10px 13px;
    border: 1px solid #dceae7;
    border-radius: 9px;
    color: #000000;
    background: #ffffff;
    font-size: 13px;
}

.form-control:focus {
    border-color: #287e72;
    box-shadow: 0 0 0 3px rgba(152, 237, 225, .25);
    outline: none;
}

.form-control:read-only:not(.no-autofill) {
    background: #f4faf8;
    cursor: not-allowed;
}

.form-control.no-autofill:read-only {
    background: #ffffff;
    cursor: text;
}

.pw-input-wrap {
    position: relative;
}

.pw-input-wrap .form-control {
    padding-right: 44px;
}

.pw-toggle-btn {
    position: absolute;
    top: 50%;
    right: 10px;
    transform: translateY(-50%);
    width: 30px;
    height: 30px;
    border: none;
    background: transparent;
    color: #5a6c68;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.form-group small {
    display: block;
    margin-top: 6px;
    color: #6b7d79;
    font-size: 11px;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    padding-top: 20px;
    margin-top: 24px;
    border-top: 1px solid #edf3f1;
}

.btn-cancel,
.btn-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 19px;
    border: none;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.btn-cancel {
    background: #f0f6f4;
    color: #365850;
}

.btn-save {
    background: #287e72;
    color: #ffffff;
}

.btn-save:hover {
    background: #176d63;
}

.btn-cancel:hover {
    background: #e4efeb;
    color: #000000;
}

@media (max-width: 768px) {
    .add-user-page {
        padding: 16px 12px;
    }

    .form-card {
        padding: 18px 15px;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .form-actions {
        flex-direction: column-reverse;
    }

    .btn-cancel,
    .btn-save {
        width: 100%;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const formTambah = document.getElementById('formTambahPengguna');
    const role = document.getElementById('role');
    const studentGroup = document.getElementById('student-group');
    const studentSelect = document.getElementById('id_siswa');
    const nama = document.getElementById('nama_lengkap');
    const email = document.getElementById('email');
    const pw = document.getElementById('password');
    const pwConfirm = document.getElementById('konfirmasi_password');
    const pwFeedback = document.getElementById('pwMatchFeedback');

    document.querySelectorAll('.pw-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.querySelector(this.getAttribute('data-target'));
            const icon = this.querySelector('i');
            if (!target) return;
            target.removeAttribute('readonly');
            if (target.type === 'password') {
                target.type = 'text';
                if (icon) { icon.classList.remove('bi-eye'); icon.classList.add('bi-eye-slash'); }
            } else {
                target.type = 'password';
                if (icon) { icon.classList.remove('bi-eye-slash'); icon.classList.add('bi-eye'); }
            }
        });
    });

    function checkPasswordMatch() {
        if (!pw || !pwConfirm || !pwFeedback) return true;
        const p1 = pw.value;
        const p2 = pwConfirm.value;
        if (p2 === '') {
            pwFeedback.classList.add('d-none');
            pwConfirm.setCustomValidity('');
            return true;
        }
        pwFeedback.classList.remove('d-none');
        if (p1 === p2) {
            pwFeedback.className = 'small mt-1 text-success fw-semibold';
            pwFeedback.innerHTML = '<i class="bi bi-check-circle me-1"></i>Password cocok.';
            pwConfirm.setCustomValidity('');
            return true;
        } else {
            pwFeedback.className = 'small mt-1 text-danger fw-semibold';
            pwFeedback.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i>Konfirmasi password tidak sama.';
            pwConfirm.setCustomValidity('Password dan konfirmasi password harus sama.');
            return false;
        }
    }

    if (pw && pwConfirm) {
        pw.addEventListener('input', checkPasswordMatch);
        pwConfirm.addEventListener('input', checkPasswordMatch);
    }

    if (formTambah) {
        formTambah.addEventListener('submit', function (e) {
            if (pw && pwConfirm && pw.value !== pwConfirm.value) {
                e.preventDefault();
                checkPasswordMatch();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Password Tidak Cocok',
                        text: 'Password dan Konfirmasi Password harus sama.',
                        confirmButtonColor: '#287e72'
                    });
                } else {
                    alert('Password dan Konfirmasi Password harus sama.');
                }
            }
        });
    }

    if (role && studentGroup && studentSelect) {
        function updateStudent() {
            const option = studentSelect.options[studentSelect.selectedIndex];
            if (studentSelect.value !== '' && option) {
                nama.value = option.dataset.nama || '';
            } else if (!<?= $isPost ? 'true' : 'false'; ?>) {
                nama.value = '';
            }
        }

        function updateRole() {
            const isStudent = role.value === 'siswa_orang_tua';
            const isAdmin = role.value === 'admin';
            studentGroup.style.display = isStudent ? 'block' : 'none';
            studentSelect.required = isStudent;
            if (email) {
                email.required = isAdmin;
            }
            if (isStudent && studentSelect.value !== '' && nama.value.trim() === '') {
                updateStudent();
            }
        }

        role.addEventListener('change', updateRole);
        studentSelect.addEventListener('change', updateStudent);
        updateRole();
    }
});
</script>

<?php require_once $root . '/includes/footer.php'; ?>
