<?php
/**
 * EDIT PENGGUNA / ADMINISTRATOR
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
    $page_title   = 'Edit Administrator';
    $back_url     = base_url('modules/users/administrator.php');
} else {
    require_permission('users', 'manage');
    $current_page = 'users';
    $page_title   = 'Edit Pengguna';
    $back_url     = base_url('modules/users/index.php');
}

$current_user = current_user();
$error = '';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    set_flash('danger', 'ID pengguna tidak valid.');
    header('Location: ' . $back_url);
    exit;
}

// Ambil data pengguna
$stmt = $pdo->prepare("
    SELECT id, username, nama_lengkap, email, role, id_siswa, status
    FROM users
    WHERE id = :id
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$user = $stmt->fetch();

if (!$user) {
    set_flash('danger', 'Data pengguna tidak ditemukan.');
    header('Location: ' . $back_url);
    exit;
}

$isSuperAdmin = $user['role'] === 'superadmin';

// Token CSRF
if (empty($_SESSION['csrf_edit_user'])) {
    $_SESSION['csrf_edit_user'] = bin2hex(random_bytes(32));
}

// Ambil data siswa yang belum memiliki akun,
// termasuk siswa yang saat ini terhubung dengan akun ini.
$stmtSiswa = $pdo->prepare("
    SELECT
        s.id_siswa,
        s.nama_lengkap,
        s.kelas,
        s.no_hp
    FROM siswa s
    LEFT JOIN users u ON u.id_siswa = s.id_siswa
    WHERE u.id IS NULL OR u.id = :user_id
    ORDER BY s.nama_lengkap ASC
");
$stmtSiswa->execute([':user_id' => $id]);
$daftarSiswa = $stmtSiswa->fetchAll();

$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$valRole     = $isPost ? (string)($_POST['role'] ?? $user['role']) : (string)$user['role'];
$valStatus   = $isPost ? (string)($_POST['status'] ?? ($user['status'] ?? 'Aktif')) : (string)($user['status'] ?? 'Aktif');
$valIdSiswa  = $isPost ? (string)($_POST['id_siswa'] ?? ($user['id_siswa'] ?? '')) : (string)($user['id_siswa'] ?? '');
$valNama     = $isPost ? trim((string)($_POST['nama_lengkap'] ?? '')) : (string)$user['nama_lengkap'];
$valUsername = $isPost ? trim((string)($_POST['username'] ?? '')) : (string)$user['username'];
$valEmail    = $isPost ? trim((string)($_POST['email'] ?? '')) : (string)($user['email'] ?? '');

// Proses update
if ($isPost) {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_edit_user'], $token)) {
        $error = 'Permintaan tidak valid. Muat ulang halaman.';
    } else {

        $username            = trim((string)($_POST['username'] ?? ''));
        $nama                = trim((string)($_POST['nama_lengkap'] ?? ''));
        $email               = trim((string)($_POST['email'] ?? ''));
        $password            = (string)($_POST['password'] ?? '');
        $konfirmasi_password = (string)($_POST['konfirmasi_password'] ?? '');
        $status              = $isSuperAdmin ? 'Aktif' : ($_POST['status'] ?? ($user['status'] ?? 'Aktif'));
        if (!in_array($status, ['Aktif', 'Non-Aktif'], true)) {
            $status = 'Aktif';
        }

        // Role Super Admin tidak boleh diubah.
        $role = $isSuperAdmin
            ? 'superadmin'
            : ($isFromAdmin ? 'admin' : trim((string)($_POST['role'] ?? '')));

        $id_siswa = null;

        if (!in_array($role, ['superadmin', 'admin', 'siswa_orang_tua'], true)) {
            $error = 'Role pengguna tidak valid.';
        } elseif ($username === '' || mb_strlen($username) > 50) {
            $error = 'Username wajib diisi dan maksimal 50 karakter.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{4,50}$/', $username)) {
            $error = 'Username harus terdiri dari 4 sampai 50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        } elseif ($nama === '' || mb_strlen($nama) > 100) {
            $error = 'Nama lengkap wajib diisi dan maksimal 100 karakter.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid.';
        } elseif ($password !== '' || $konfirmasi_password !== '') {
            if (strlen($password) < 8) {
                $error = 'Password baru minimal 8 karakter.';
            } elseif ($password !== $konfirmasi_password) {
                $error = 'Password baru dan konfirmasi password tidak sama.';
            }
        }

        // Jika role siswa, validasi data siswa yang dipilih (tanpa menimpa nama_lengkap yang diedit).
        if ($error === '' && $role === 'siswa_orang_tua') {

            $id_siswa = (int)($_POST['id_siswa'] ?? 0);

            if ($id_siswa <= 0) {
                $error = 'Silakan pilih data siswa.';
            } else {

                $stmt = $pdo->prepare("
                    SELECT s.id_siswa, s.nama_lengkap
                    FROM siswa s
                    LEFT JOIN users u ON u.id_siswa = s.id_siswa
                    WHERE s.id_siswa = :id_siswa
                      AND (u.id IS NULL OR u.id = :user_id)
                    LIMIT 1
                ");

                $stmt->execute([
                    ':id_siswa' => $id_siswa,
                    ':user_id'  => $id,
                ]);

                $dataSiswa = $stmt->fetch();

                if (!$dataSiswa) {
                    $error = 'Data siswa tidak tersedia atau sudah memiliki akun lain.';
                }
            }
        }

        if ($error === '' && $role === 'admin' && $email === '') {
            $error = 'Email Admin wajib diisi.';
        }

        // Periksa username duplikat
        if ($error === '') {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1");
            $stmt->execute([':username' => $username, ':id' => $id]);
            if ($stmt->fetch()) {
                $error = 'Username sudah digunakan akun lain.';
            }
        }

        // Periksa email duplikat
        if ($error === '' && $email !== '') {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1");
            $stmt->execute([':email' => $email, ':id' => $id]);
            if ($stmt->fetch()) {
                $error = 'Email sudah digunakan akun lain.';
            }
        }

        // Simpan perubahan
        if ($error === '') {

            try {

                if ($password !== '') {
                    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                    $sql = "
                        UPDATE users SET
                            username = :username,
                            nama_lengkap = :nama,
                            email = :email,
                            role = :role,
                            id_siswa = :id_siswa,
                            status = :status,
                            password = :password
                        WHERE id = :id
                    ";
                } else {
                    $sql = "
                        UPDATE users SET
                            username = :username,
                            nama_lengkap = :nama,
                            email = :email,
                            role = :role,
                            id_siswa = :id_siswa,
                            status = :status
                        WHERE id = :id
                    ";
                }

                $stmt = $pdo->prepare($sql);

                $params = [
                    ':username' => $username,
                    ':nama'     => $nama,
                    ':email'    => $email !== '' ? $email : null,
                    ':role'     => $role,
                    ':id_siswa' => $id_siswa,
                    ':status'   => $status,
                    ':id'       => $id,
                ];

                if ($password !== '') {
                    $params[':password'] = $passwordHash;
                }

                $stmt->execute($params);

                // Perbarui session jika akun yang diedit adalah akun sendiri
                if ((int)$current_user['id'] === (int)$id) {
                    $_SESSION['username']     = $username;
                    $_SESSION['nama_lengkap'] = $nama;
                    $_SESSION['email']        = $email;
                    $_SESSION['role']         = $role;
                    $_SESSION['id_siswa']     = $id_siswa;
                }

                set_flash(
                    'success',
                    $isFromAdmin ? 'Data administrator berhasil diperbarui.' : 'Data pengguna berhasil diperbarui.'
                );

                header('Location: ' . $back_url);
                exit;

            } catch (PDOException $e) {
                error_log('Edit user error: ' . $e->getMessage());
                $error = 'Gagal memperbarui data pengguna. Periksa kembali data.';
            }
        }
    }
}

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<div class="edit-user-page">

    <div class="page-heading">
        <div>
            <h3><?= $isFromAdmin ? 'Edit Administrator' : 'Edit Pengguna'; ?></h3>
            <p><?= $isFromAdmin ? 'Perbarui informasi akun administrator Smart Education.' : 'Perbarui informasi akun pengguna Smart Education.'; ?></p>
        </div>

        <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn-back">
            <i class="bi bi-arrow-left"></i>
            Kembali
        </a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-1"></i>
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="edit-card">

        <div class="edit-card-heading">
            <div class="edit-icon">
                <i class="bi bi-person-gear"></i>
            </div>

            <div>
                <h5><?= $isFromAdmin ? 'Informasi Akun Administrator' : 'Informasi Akun Pengguna'; ?></h5>
                <p>Ubah informasi akun sesuai kebutuhan.</p>
            </div>
        </div>

        <form method="POST" action="" id="formEditPengguna" autocomplete="off">

            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_edit_user'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($isFromAdmin): ?>
                <input type="hidden" name="from" value="administrator">
            <?php endif; ?>

            <div class="form-group">
                <label>Role Pengguna <span>*</span></label>

                <?php if ($isSuperAdmin): ?>
                    <input type="text" class="form-control" value="Super Admin" readonly>
                    <input type="hidden" name="role" id="role" value="superadmin">
                    <small>Role Super Admin tidak dapat diubah melalui halaman ini.</small>
                <?php elseif ($isFromAdmin): ?>
                    <input type="text" class="form-control" value="Admin (Administrator)" readonly>
                    <input type="hidden" name="role" id="role" value="admin">
                <?php else: ?>
                    <select name="role" id="role" class="form-control" required>
                        <option value="admin" <?= $valRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="siswa_orang_tua" <?= $valRole === 'siswa_orang_tua' ? 'selected' : ''; ?>>Siswa/Orang Tua</option>
                    </select>
                <?php endif; ?>
            </div>

            <?php if (!$isSuperAdmin): ?>
            <div class="form-group">
                <label for="status">Status Akun <span>*</span></label>
                <select name="status" id="status" class="form-control" required>
                    <option value="Aktif" <?= $valStatus === 'Aktif' ? 'selected' : ''; ?>>Aktif</option>
                    <option value="Non-Aktif" <?= $valStatus === 'Non-Aktif' ? 'selected' : ''; ?>>Non-Aktif</option>
                </select>
                <small>Akun yang berstatus Non-Aktif tidak dapat login ke sistem.</small>
            </div>
            <?php endif; ?>

            <?php if (!$isFromAdmin): ?>
            <div class="form-group" id="student-group" style="<?= $valRole === 'siswa_orang_tua' ? '' : 'display:none;'; ?>">
                <label for="id_siswa">Data Siswa <span>*</span></label>
                <select name="id_siswa" id="id_siswa" class="form-control">
                    <option value="">-- Pilih Siswa --</option>
                    <?php foreach ($daftarSiswa as $siswa): ?>
                        <option
                            value="<?= (int)$siswa['id_siswa']; ?>"
                            data-nama="<?= htmlspecialchars($siswa['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?= ((int)$valIdSiswa === (int)$siswa['id_siswa']) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($siswa['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>
                            (Kelas: <?= htmlspecialchars($siswa['kelas'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small>Pilih siswa yang terhubung dengan akun ini.</small>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="nama_lengkap">Nama Lengkap <span>*</span></label>
                <input type="text"
                       name="nama_lengkap"
                       id="nama_lengkap"
                       class="form-control"
                       maxlength="100"
                       value="<?= htmlspecialchars($valNama, ENT_QUOTES, 'UTF-8'); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="username">Username <span>*</span></label>
                <input type="text"
                       name="username"
                       id="username"
                       class="form-control"
                       maxlength="50"
                       autocomplete="off"
                       value="<?= htmlspecialchars($valUsername, ENT_QUOTES, 'UTF-8'); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="email">Email <?= ($valRole === 'admin' || $isFromAdmin) ? '<span>*</span>' : ''; ?></label>
                <input type="email"
                       name="email"
                       id="email"
                       class="form-control"
                       autocomplete="off"
                       value="<?= htmlspecialchars($valEmail, ENT_QUOTES, 'UTF-8'); ?>"
                       <?= ($valRole === 'admin' || $isFromAdmin) ? 'required' : ''; ?>>
            </div>

            <div class="form-group">
                <label for="password">Password Baru</label>
                <div class="pw-input-wrap">
                    <input type="password"
                           name="password"
                           id="password"
                           class="form-control no-autofill"
                           minlength="8"
                           autocomplete="new-password"
                           readonly
                           onfocus="this.removeAttribute('readonly');"
                           value=""
                           placeholder="Kosongkan jika tidak ingin mengganti password">
                    <button type="button" class="pw-toggle-btn" data-target="#password" aria-label="Tampilkan Password Baru">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <small>
                    Isi hanya jika ingin mengganti password. Jika dikosongkan, password lama tetap dipertahankan.
                </small>
            </div>

            <div class="form-group">
                <label for="konfirmasi_password">Konfirmasi Password Baru</label>
                <div class="pw-input-wrap">
                    <input type="password"
                           name="konfirmasi_password"
                           id="konfirmasi_password"
                           class="form-control no-autofill"
                           minlength="8"
                           autocomplete="new-password"
                           readonly
                           onfocus="this.removeAttribute('readonly');"
                           value=""
                           placeholder="Ulangi password baru jika mengganti password">
                    <button type="button" class="pw-toggle-btn" data-target="#konfirmasi_password" aria-label="Tampilkan Konfirmasi Password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div id="pwMatchFeedback" class="small mt-1 d-none"></div>
            </div>

            <div class="form-actions">
                <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn-cancel">
                    Batal
                </a>

                <button type="submit" class="btn-save">
                    <i class="bi bi-check-circle"></i>
                    Simpan Perubahan
                </button>
            </div>

        </form>

    </div>

</div>

<style>
.edit-user-page {
    padding: 20px 24px 35px;
    background: #f5fbfa;
    min-height: calc(100vh - 140px);
    color: #000000;
}

.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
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

.edit-card {
    max-width: 850px;
    padding: 26px;
    background: #ffffff;
    border: 1px solid #e4f0ed;
    border-radius: 17px;
    box-shadow: 0 4px 18px rgba(31, 92, 81, .04);
}

.edit-card-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    padding-bottom: 20px;
    margin-bottom: 22px;
    border-bottom: 1px solid #edf3f1;
}

.edit-icon {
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

.edit-card-heading h5 {
    margin: 0 0 4px;
    color: #000000;
    font-size: 16px;
    font-weight: 700;
}

.edit-card-heading p {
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

@media (max-width: 768px) {
    .edit-user-page {
        padding: 16px 12px;
    }

    .edit-card {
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
    const formEdit = document.getElementById('formEditPengguna');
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
        if (p1 === '' && p2 === '') {
            pwFeedback.classList.add('d-none');
            pwConfirm.setCustomValidity('');
            return true;
        }
        pwFeedback.classList.remove('d-none');
        if (p1 === p2 && p1.length >= 8) {
            pwFeedback.className = 'small mt-1 text-success fw-semibold';
            pwFeedback.innerHTML = '<i class="bi bi-check-circle me-1"></i>Password baru cocok.';
            pwConfirm.setCustomValidity('');
            return true;
        } else if (p1 !== p2) {
            pwFeedback.className = 'small mt-1 text-danger fw-semibold';
            pwFeedback.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i>Password baru dan konfirmasi password tidak sama.';
            pwConfirm.setCustomValidity('Password baru dan konfirmasi password harus sama.');
            return false;
        } else {
            pwFeedback.className = 'small mt-1 text-danger fw-semibold';
            pwFeedback.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i>Password baru minimal 8 karakter.';
            pwConfirm.setCustomValidity('');
            return false;
        }
    }

    if (pw && pwConfirm) {
        pw.addEventListener('input', checkPasswordMatch);
        pwConfirm.addEventListener('input', checkPasswordMatch);
    }

    if (formEdit) {
        formEdit.addEventListener('submit', function (e) {
            if (pw && pwConfirm && (pw.value !== '' || pwConfirm.value !== '')) {
                if (pw.value.length < 8 || pw.value !== pwConfirm.value) {
                    e.preventDefault();
                    checkPasswordMatch();
                    const msg = pw.value.length < 8
                        ? 'Password baru minimal 8 karakter.'
                        : 'Password baru dan Konfirmasi Password tidak sama.';
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Validasi Password',
                            text: msg,
                            confirmButtonColor: '#287e72'
                        });
                    } else {
                        alert(msg);
                    }
                }
            }
        });
    }

    if (role && studentGroup && studentSelect) {
        function updateRole() {
            const isStudent = role.value === 'siswa_orang_tua';
            const isAdmin = role.value === 'admin';
            studentGroup.style.display = isStudent ? 'block' : 'none';
            studentSelect.required = isStudent;
            if (email) {
                email.required = isAdmin;
            }
        }

        studentSelect.addEventListener('change', function () {
            const option = studentSelect.options[studentSelect.selectedIndex];
            if (studentSelect.value !== '' && option && nama.value.trim() === '') {
                nama.value = option.dataset.nama || '';
            }
        });

        role.addEventListener('change', updateRole);
        updateRole();
    }
});
</script>

<?php require_once $root . '/includes/footer.php'; ?>
