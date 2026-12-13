<?php
/**
 * Reset Password & Notifikasi Password Berhasil Diperbarui
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/auth/reset_password.php
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
}

date_default_timezone_set('Asia/Makassar');

require_once __DIR__ . '/../../config/helper.php';
require_once __DIR__ . '/../../config/koneksi.php';

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

// Jika sudah login, arahkan langsung ke dashboard sesuai role
if (is_logged_in()) {
    $loggedRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if ($loggedRole === 'superadmin') {
        header('Location: ../../dashboard_superadmin.php');
        exit;
    } elseif ($loggedRole === 'admin') {
        header('Location: ../../dashboard.php');
        exit;
    } elseif (($loggedRole === 'siswa' || $loggedRole === 'siswa_orang_tua') && !empty($_SESSION['id_siswa'])) {
        header('Location: ../../portal_siswa/dashboard_siswa.php');
        exit;
    }
}

/**
 * Validasi format token mentah (64 karakter hex dari bin2hex(random_bytes(32))).
 */
function is_valid_token_format(string $rawToken): bool
{
    return preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1;
}

/**
 * Cari token reset password yang masih aktif dan belum kedaluwarsa menggunakan MySQLi prepared statement.
 */
function find_active_reset_record(mysqli $conn, string $tokenHash): ?array
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT pr.id AS reset_id, pr.user_id, pr.expires_at,
                u.username, u.nama_lengkap, u.status
         FROM password_resets pr
         INNER JOIN users u ON u.id = pr.user_id
         WHERE pr.token = ?
           AND pr.expires_at > NOW()
           AND u.status = 'Aktif'
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 's', $tokenHash);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

// Inisialisasi CSRF Token
if (empty($_SESSION['csrf_reset_password'])) {
    $_SESSION['csrf_reset_password'] = bin2hex(random_bytes(32));
}

$error = '';
$step = 'invalid'; // 'form' | 'success' | 'invalid'
$tokenData = null;
$rawToken = '';
$success_msg = '';

// Bersihkan token kedaluwarsa secara berkala
@mysqli_query($conn, "DELETE FROM password_resets WHERE expires_at <= NOW()");

// Halaman 4: Notifikasi password berhasil diperbarui (via PRG)
if (isset($_GET['status']) && $_GET['status'] === 'berhasil' && !empty($_SESSION['reset_password_done'])) {
    $doneData = $_SESSION['reset_password_done'];
    unset($_SESSION['reset_password_done']);

    $step = 'success';
    $usernameDone = trim((string)($doneData['username'] ?? ''));
    $success_msg = $usernameDone !== ''
        ? 'Password untuk akun "' . $usernameDone . '" telah berhasil diperbarui! Anda akan diarahkan kembali ke halaman Login.'
        : 'Password Anda telah berhasil diperbarui! Anda akan diarahkan kembali ke halaman Login.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Proses pembaruan password
    $csrfPost = $_POST['csrf_token'] ?? '';
    $rawToken = strtolower(trim((string)($_POST['token'] ?? '')));

    if (
        !isset($_SESSION['csrf_reset_password']) ||
        !is_string($csrfPost) ||
        !hash_equals($_SESSION['csrf_reset_password'], $csrfPost)
    ) {
        $step = 'invalid';
        $error = 'Permintaan tidak valid atau sesi keamanan telah kedaluwarsa. Silakan buka kembali tautan dari email Anda.';
    } elseif (!is_valid_token_format($rawToken)) {
        $step = 'invalid';
        $error = 'Tautan reset password tidak valid. Silakan ajukan permintaan reset password baru.';
    } else {
        $tokenHash = hash('sha256', $rawToken);
        $tokenData = find_active_reset_record($conn, $tokenHash);

        if (!$tokenData) {
            $step = 'invalid';
            $error = 'Tautan reset password tidak ditemukan, sudah kedaluwarsa (lebih dari 10 menit), atau sudah pernah digunakan.';
        } else {
            $step = 'form';
            $passwordBaru = (string)($_POST['password_baru'] ?? '');
            $konfirmasiPassword = (string)($_POST['konfirmasi_password'] ?? '');

            if ($passwordBaru === '' || $konfirmasiPassword === '') {
                $error = 'Password baru dan konfirmasi password wajib diisi.';
            } elseif (strlen($passwordBaru) < 8) {
                $error = 'Password baru minimal terdiri dari 8 karakter.';
            } elseif (strlen($passwordBaru) > 72) {
                $error = 'Password baru maksimal terdiri dari 72 karakter.';
            } elseif (!preg_match('/[a-zA-Z]/', $passwordBaru) || !preg_match('/[0-9]/', $passwordBaru)) {
                $error = 'Password baru harus mengandung kombinasi huruf dan angka.';
            } elseif ($passwordBaru !== $konfirmasiPassword) {
                $error = 'Konfirmasi password tidak cocok dengan password baru.';
            } else {
                mysqli_begin_transaction($conn);
                try {
                    // Kunci baris token & user dalam transaksi untuk menjamin single-use atomik
                    $stmtLock = mysqli_prepare(
                        $conn,
                        "SELECT pr.id AS reset_id, pr.user_id, u.username, u.password AS current_password, u.status
                         FROM password_resets pr
                         INNER JOIN users u ON u.id = pr.user_id
                         WHERE pr.token = ?
                           AND pr.expires_at > NOW()
                           AND u.status = 'Aktif'
                         LIMIT 1
                         FOR UPDATE"
                    );
                    if (!$stmtLock) {
                        throw new RuntimeException('Gagal menyiapkan verifikasi token transaksi.');
                    }
                    mysqli_stmt_bind_param($stmtLock, 's', $tokenHash);
                    mysqli_stmt_execute($stmtLock);
                    $resLock = mysqli_stmt_get_result($stmtLock);
                    $lockedRow = $resLock ? mysqli_fetch_assoc($resLock) : null;
                    mysqli_stmt_close($stmtLock);

                    if (!$lockedRow) {
                        mysqli_rollback($conn);
                        $step = 'invalid';
                        $error = 'Tautan reset password sudah kedaluwarsa atau telah digunakan.';
                    } elseif (password_verify($passwordBaru, (string)$lockedRow['current_password'])) {
                        mysqli_rollback($conn);
                        $error = 'Password baru tidak boleh sama dengan password lama Anda.';
                    } else {
                        $newHash = password_hash($passwordBaru, PASSWORD_BCRYPT);
                        if ($newHash === false) {
                            throw new RuntimeException('Gagal mengenkripsi password baru.');
                        }

                        $userId = (int)$lockedRow['user_id'];

                        // Simpan password baru dengan Bcrypt
                        $stmtUpd = mysqli_prepare(
                            $conn,
                            "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ? AND status = 'Aktif' LIMIT 1"
                        );
                        if (!$stmtUpd) {
                            throw new RuntimeException('Gagal menyiapkan pembaruan password.');
                        }
                        mysqli_stmt_bind_param($stmtUpd, 'si', $newHash, $userId);
                        mysqli_stmt_execute($stmtUpd);
                        $affected = mysqli_stmt_affected_rows($stmtUpd);
                        mysqli_stmt_close($stmtUpd);

                        if ($affected < 1) {
                            // Pastikan hash memang tersimpan bila row tidak berubah
                            $stmtCheck = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ? LIMIT 1");
                            mysqli_stmt_bind_param($stmtCheck, 'i', $userId);
                            mysqli_stmt_execute($stmtCheck);
                            $resCheck = mysqli_stmt_get_result($stmtCheck);
                            $rowCheck = $resCheck ? mysqli_fetch_assoc($resCheck) : null;
                            mysqli_stmt_close($stmtCheck);

                            if (!$rowCheck || !password_verify($passwordBaru, (string)$rowCheck['password'])) {
                                throw new RuntimeException('Gagal memperbarui password pada database.');
                            }
                        }

                        // Hapus/nonaktifkan seluruh token reset milik user agar hanya dapat digunakan satu kali
                        $stmtDel = mysqli_prepare($conn, "DELETE FROM password_resets WHERE user_id = ?");
                        if (!$stmtDel) {
                            throw new RuntimeException('Gagal menghapus token reset.');
                        }
                        mysqli_stmt_bind_param($stmtDel, 'i', $userId);
                        mysqli_stmt_execute($stmtDel);
                        mysqli_stmt_close($stmtDel);

                        mysqli_commit($conn);

                        session_regenerate_id(true);
                        $_SESSION['csrf_reset_password'] = bin2hex(random_bytes(32));
                        $_SESSION['reset_password_done'] = [
                            'username' => (string)$lockedRow['username'],
                            'time'     => time(),
                        ];
                        set_flash('success', 'Password berhasil diperbarui! Silakan login menggunakan password baru Anda.');

                        header('Location: reset_password.php?status=berhasil');
                        exit;
                    }
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    error_log('Reset password error: ' . $e->getMessage());
                    $error = 'Terjadi kesalahan pada sistem saat menyimpan password baru. Silakan coba kembali.';
                }
            }
        }
    }
} else {
    // GET: Verifikasi token dari tautan email
    $rawToken = strtolower(trim((string)($_GET['token'] ?? '')));
    if ($rawToken === '' || !is_valid_token_format($rawToken)) {
        $step = 'invalid';
        $error = 'Tautan reset password tidak valid atau tidak lengkap. Silakan ajukan permintaan reset password baru.';
    } else {
        $tokenHash = hash('sha256', $rawToken);
        $tokenData = find_active_reset_record($conn, $tokenHash);

        if (!$tokenData) {
            $step = 'invalid';
            $error = 'Tautan reset password sudah kedaluwarsa (batas waktu 10 menit), tidak valid, atau sudah pernah digunakan.';
        } else {
            $step = 'form';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $step === 'success' ? 'Password Diperbarui' : 'Reset Password'; ?> | Smart Education Parepare</title>

    <!-- GOOGLE FONTS (POPPINS & INTER) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <!-- BOOTSTRAP ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #98EDE1;
            --secondary: #E8FDFF;
            --text-black: #111827;
            --text-muted: #4B5563;
            --accent: #1F7A6E;
            --border-soft: #CDE7E2;
        }

        body {
            min-height: 100vh;
            font-family: 'Poppins', 'Inter', sans-serif;
            color: var(--text-black);

            display: flex;
            align-items: center;
            justify-content: center;

            padding: 24px 20px;

            background:
                linear-gradient(
                    rgba(15, 35, 27, .42),
                    rgba(15, 35, 27, .42)
                ),
                url("../../assets/images/background-login.jpg")
                center center / cover no-repeat fixed;
        }

        .auth-container {
            width: 100%;
            max-width: 760px;

            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .welcome-section {
            width: 100%;
            text-align: center;
            color: #FFFFFF;
            margin-bottom: 16px;
            animation: fadeDown .7s ease;
            text-shadow: 0 2px 8px rgba(0, 0, 0, .3);
        }

        .welcome-eyebrow {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 3px;
            margin-bottom: 8px;
        }

        .welcome-section h1 {
            font-size: 38px;
            line-height: 1.2;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .welcome-section p {
            max-width: 570px;
            margin: 0 auto;
            font-size: 14px;
            line-height: 1.6;
            font-weight: 400;
        }

        .form-section {
            width: 100%;
            max-width: 760px;
            padding: 28px 48px 30px;

            background: rgba(255, 255, 255, .98);
            border-radius: 20px;
            box-shadow: 0 18px 55px rgba(0, 0, 0, .18);
            animation: fadeUp .7s ease;
        }

        .logo-form {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }

        .logo-form img {
            width: 54px;
            height: 54px;
            object-fit: contain;
        }

        .logo-form h2 {
            color: var(--text-black);
            font-size: 20px;
            font-weight: 800;
            margin-bottom: 3px;
        }

        .logo-form p {
            color: var(--text-muted);
            font-size: 11px;
        }

        .step-indicator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
            font-size: 11px;
            font-weight: 600;
            color: var(--text-muted);
            flex-wrap: wrap;
        }

        .step-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            background: #F4FAF9;
            border: 1px solid #DCECE9;
            color: var(--text-muted);
        }

        .step-pill.active {
            background: var(--secondary);
            border-color: var(--primary);
            color: var(--text-black);
        }

        .step-pill.done {
            background: #ECFEF5;
            border-color: #B7F0D4;
            color: #065F46;
        }

        .step-divider {
            width: 20px;
            height: 2px;
            background: #DCECE9;
            border-radius: 2px;
        }

        .verified-account-box {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            margin-bottom: 16px;
            border-radius: 12px;
            background: var(--secondary);
            border: 1px solid #BFECE6;
        }

        .verified-account-icon {
            width: 38px;
            height: 38px;
            min-width: 38px;
            border-radius: 10px;
            background: var(--primary);
            color: #000000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .verified-account-text small {
            display: block;
            font-size: 11px;
            color: var(--text-muted);
        }

        .verified-account-text strong {
            display: block;
            font-size: 13px;
            color: var(--text-black);
            word-break: break-word;
        }

        .form-group {
            margin-bottom: 13px;
        }

        .input-label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-black);
        }

        .input-wrapper {
            width: 100%;
            height: 52px;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 15px;
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            background: var(--secondary);
            transition: .2s ease;
        }

        .input-wrapper:focus-within {
            border-color: var(--accent);
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(152, 237, 225, .35);
        }

        .input-icon {
            color: #4B5563;
            font-size: 16px;
        }

        .input-wrapper input {
            width: 100%;
            height: 100%;
            border: none;
            outline: none;
            background: transparent;
            color: var(--text-black);
            font-family: inherit;
            font-size: 13px;
        }

        .input-wrapper input::placeholder {
            color: #6B7280;
        }

        .toggle-password {
            border: none;
            background: transparent;
            color: #4B5563;
            font-size: 18px;
            cursor: pointer;
        }

        .password-rules {
            margin: 10px 0 16px;
            padding: 12px 14px;
            border-radius: 10px;
            background: #F6FBF9;
            border: 1px solid #DFECE8;
            font-size: 11px;
            color: var(--text-black);
        }

        .password-rules-title {
            font-weight: 700;
            color: var(--text-black);
            margin-bottom: 6px;
        }

        .rule-item {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 3px;
            transition: color .2s ease;
        }

        .rule-item:last-child {
            margin-bottom: 0;
        }

        .rule-item.valid {
            color: #166534;
            font-weight: 600;
        }

        .rule-item.invalid {
            color: #B42318;
        }

        .primary-button {
            width: 100%;
            height: 50px;
            margin-top: 6px;
            border: 1px solid #76DFD0;
            border-radius: 11px;
            background: var(--primary);
            color: #000000;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: .25s ease;

            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .primary-button:hover {
            background: #7EE4D6;
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(31, 122, 110, .18);
        }

        .secondary-button {
            width: 100%;
            height: 46px;
            margin-top: 10px;
            border: 1px solid var(--border-soft);
            border-radius: 11px;
            background: var(--secondary);
            color: var(--text-black);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: .2s ease;

            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .secondary-button:hover {
            background: #D6F8FB;
        }

        .error-alert {
            padding: 11px 14px;
            margin-bottom: 14px;
            border-radius: 10px;
            background: #FFF0F0;
            border: 1px solid #FFD4D4;
            color: #B42318;
            font-size: 12px;
            line-height: 1.5;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .status-panel {
            text-align: center;
            padding: 6px 0 4px;
        }

        .status-icon-circle {
            width: 68px;
            height: 68px;
            margin: 0 auto 14px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
        }

        .status-icon-circle.success {
            background: var(--secondary);
            border: 2px solid var(--primary);
            color: #000000;
        }

        .status-icon-circle.warning {
            background: #FFF0F0;
            border: 2px solid #FFD4D4;
            color: #B42318;
        }

        .status-panel h3 {
            color: var(--text-black);
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .success-card {
            padding: 14px 16px;
            margin-bottom: 16px;
            border-radius: 12px;
            background: var(--secondary);
            border: 1px solid #BFECE6;
            color: var(--text-black);
            font-size: 13px;
            line-height: 1.6;
        }

        .redirect-note {
            margin-top: 12px;
            font-size: 12px;
            color: var(--text-muted);
        }

        .bottom-nav {
            margin-top: 18px;
            text-align: center;
            color: var(--text-muted);
            font-size: 12px;
        }

        .bottom-nav a {
            color: var(--accent);
            font-weight: 700;
            text-decoration: none;
        }

        .bottom-nav a:hover {
            text-decoration: underline;
        }

        @keyframes fadeDown {
            from {
                opacity: 0;
                transform: translateY(-15px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(15px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 24px 16px;
                background-attachment: scroll;
            }

            .auth-container,
            .form-section {
                max-width: 560px;
            }

            .welcome-section h1 {
                font-size: 32px;
            }

            .welcome-section p {
                font-size: 13px;
            }

            .form-section {
                padding: 25px 30px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 20px 12px;
            }

            .welcome-section h1 {
                font-size: 26px;
            }

            .welcome-section p {
                font-size: 12px;
            }

            .form-section {
                padding: 22px 18px;
            }

            .logo-form {
                gap: 10px;
                margin-bottom: 18px;
            }

            .logo-form img {
                width: 48px;
                height: 48px;
            }

            .logo-form h2 {
                font-size: 17px;
            }

            .step-indicator {
                gap: 6px;
                font-size: 10px;
            }

            .step-pill {
                padding: 5px 9px;
            }

            .step-divider {
                width: 12px;
            }

            .input-wrapper {
                height: 48px;
            }

            .primary-button {
                height: 47px;
            }
        }
    </style>
</head>

<body>

<div class="auth-container">

    <section class="welcome-section">
        <div class="welcome-eyebrow">PEMULIHAN AKSES AKUN</div>
        <h1><?= $step === 'success' ? 'Password Diperbarui' : 'Atur Ulang Password'; ?></h1>
        <p>
            <?php if ($step === 'success'): ?>
                Kata sandi akun Smart Education Parepare Anda telah berhasil diperbarui.
            <?php elseif ($step === 'form'): ?>
                Buat password baru yang kuat untuk mengamankan kembali akun Smart Education Anda.
            <?php else: ?>
                Verifikasi tautan pemulihan password akun Smart Education Parepare.
            <?php endif; ?>
        </p>
    </section>

    <section class="form-section">

        <div class="logo-form">
            <img src="../../assets/images/logo.png" alt="Logo Smart Education">
            <div>
                <h2>Smart Education</h2>
                <p>Bimbingan Belajar Parepare</p>
            </div>
        </div>

        <div class="step-indicator" aria-label="Tahapan reset password">
            <span class="step-pill done">
                <i class="bi bi-check-circle-fill"></i>
                1. Masukkan Email
            </span>
            <span class="step-divider"></span>
            <span class="step-pill done">
                <i class="bi bi-check-circle-fill"></i>
                2. Cek Gmail
            </span>
            <span class="step-divider"></span>
            <span class="step-pill <?= $step === 'form' ? 'active' : ($step === 'success' ? 'done' : ''); ?>">
                <i class="bi <?= $step === 'success' ? 'bi-check-circle-fill' : 'bi-key-fill'; ?>"></i>
                3. Password Baru
            </span>
        </div>

        <?php if ($step === 'success'): ?>

            <!-- HALAMAN 4: NOTIFIKASI PASSWORD BERHASIL DIPERBARUI -->
            <div class="status-panel">
                <div class="status-icon-circle success">
                    <i class="bi bi-shield-check"></i>
                </div>
                <h3>Password Berhasil Diperbarui</h3>
                <div class="success-card" role="status">
                    <i class="bi bi-check-circle-fill"></i>
                    <?= htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <a href="login.php" class="primary-button">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Masuk ke Halaman Login</span>
                </a>
                <p class="redirect-note" id="redirectCountdown">
                    Mengarahkan otomatis ke halaman Login dalam <strong id="countdownSec">5</strong> detik...
                </p>
            </div>

        <?php elseif ($step === 'form' && $tokenData !== null): ?>

            <!-- HALAMAN 3: FORM RESET PASSWORD -->
            <?php if ($error !== ''): ?>
                <div class="error-alert" role="alert">
                    <i class="bi bi-exclamation-circle-fill" style="margin-top:2px;"></i>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <div class="verified-account-box">
                <div class="verified-account-icon">
                    <i class="bi bi-person-check-fill"></i>
                </div>
                <div class="verified-account-text">
                    <small>Token terverifikasi (berlaku 10 menit &amp; satu kali pakai)</small>
                    <strong>
                        @<?= htmlspecialchars((string)$tokenData['username'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php if (!empty($tokenData['nama_lengkap'])): ?>
                            &mdash; <?= htmlspecialchars((string)$tokenData['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php endif; ?>
                    </strong>
                </div>
            </div>

            <form method="POST" action="" id="formResetPassword" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_reset_password'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="token" value="<?= htmlspecialchars($rawToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label class="input-label" for="password_baru">Password Baru</label>
                    <div class="input-wrapper">
                        <i class="bi bi-lock input-icon"></i>
                        <input
                            type="password"
                            name="password_baru"
                            id="password_baru"
                            placeholder="Masukkan password baru"
                            minlength="8"
                            maxlength="72"
                            required
                            autocomplete="new-password"
                            autofocus
                        >
                        <button
                            type="button"
                            class="toggle-password"
                            data-target="password_baru"
                            aria-label="Tampilkan password baru"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label class="input-label" for="konfirmasi_password">Konfirmasi Password Baru</label>
                    <div class="input-wrapper">
                        <i class="bi bi-shield-lock input-icon"></i>
                        <input
                            type="password"
                            name="konfirmasi_password"
                            id="konfirmasi_password"
                            placeholder="Ulangi password baru"
                            minlength="8"
                            maxlength="72"
                            required
                            autocomplete="new-password"
                        >
                        <button
                            type="button"
                            class="toggle-password"
                            data-target="konfirmasi_password"
                            aria-label="Tampilkan konfirmasi password baru"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="password-rules" id="passwordRules">
                    <div class="password-rules-title">Ketentuan Password Baru:</div>
                    <div class="rule-item" id="ruleLength">
                        <i class="bi bi-circle"></i>
                        <span>Minimal 8 karakter dan maksimal 72 karakter</span>
                    </div>
                    <div class="rule-item" id="ruleCombo">
                        <i class="bi bi-circle"></i>
                        <span>Mengandung kombinasi huruf dan angka</span>
                    </div>
                    <div class="rule-item" id="ruleMatch">
                        <i class="bi bi-circle"></i>
                        <span>Password baru dan konfirmasi password cocok</span>
                    </div>
                </div>

                <button type="submit" class="primary-button">
                    <i class="bi bi-key-fill"></i>
                    <span>Simpan Password Baru</span>
                </button>
            </form>

            <div class="bottom-nav">
                Sudah ingat password Anda?
                <a href="login.php">Kembali ke Login</a>
            </div>

        <?php else: ?>

            <!-- HALAMAN TOKEN TIDAK VALID / KEDALUWARSA -->
            <div class="status-panel">
                <div class="status-icon-circle warning">
                    <i class="bi bi-link-45deg"></i>
                </div>
                <h3>Tautan Tidak Berlaku</h3>
                <div class="error-alert" role="alert" style="text-align:left;">
                    <i class="bi bi-exclamation-circle-fill" style="margin-top:2px;"></i>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <a href="lupa_password.php" class="primary-button">
                    <i class="bi bi-envelope-arrow-up"></i>
                    <span>Ajukan Tautan Reset Baru</span>
                </a>
                <a href="login.php" class="secondary-button">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Kembali ke Halaman Login</span>
                </a>
            </div>

        <?php endif; ?>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Toggle lihat / sembunyikan password
    document.querySelectorAll('.toggle-password').forEach(function (button) {
        button.addEventListener('click', function () {
            const targetId = this.getAttribute('data-target');
            const input = document.getElementById(targetId);
            const icon = this.querySelector('i');
            if (!input || !icon) return;

            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
                this.setAttribute('aria-label', 'Sembunyikan password');
            } else {
                input.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
                this.setAttribute('aria-label', 'Tampilkan password');
            }
        });
    });

    // Validasi interaktif password baru
    const pwInput = document.getElementById('password_baru');
    const confirmInput = document.getElementById('konfirmasi_password');
    const ruleLength = document.getElementById('ruleLength');
    const ruleCombo = document.getElementById('ruleCombo');
    const ruleMatch = document.getElementById('ruleMatch');

    function updateRuleState(element, isPassed, isTouched) {
        if (!element) return;
        const icon = element.querySelector('i');
        element.classList.remove('valid', 'invalid');
        if (icon) {
            icon.className = 'bi';
        }

        if (!isTouched) {
            if (icon) icon.classList.add('bi-circle');
            return;
        }

        if (isPassed) {
            element.classList.add('valid');
            if (icon) icon.classList.add('bi-check-circle-fill');
        } else {
            element.classList.add('invalid');
            if (icon) icon.classList.add('bi-x-circle-fill');
        }
    }

    function evaluateRules() {
        if (!pwInput || !confirmInput) return;
        const pw = pwInput.value;
        const cf = confirmInput.value;
        const pwTouched = pw.length > 0;
        const cfTouched = cf.length > 0;

        const okLength = pw.length >= 8 && pw.length <= 72;
        const okCombo = /[a-zA-Z]/.test(pw) && /[0-9]/.test(pw);
        const okMatch = pw.length > 0 && pw === cf;

        updateRuleState(ruleLength, okLength, pwTouched);
        updateRuleState(ruleCombo, okCombo, pwTouched);
        updateRuleState(ruleMatch, okMatch, cfTouched || (pwTouched && cf.length > 0));
    }

    if (pwInput && confirmInput) {
        pwInput.addEventListener('input', evaluateRules);
        confirmInput.addEventListener('input', evaluateRules);
    }

    // Hitung mundur pengalihan ke halaman Login setelah berhasil reset password
    const countdownEl = document.getElementById('countdownSec');
    if (countdownEl) {
        let sec = 5;
        const timer = setInterval(function () {
            sec -= 1;
            if (sec <= 0) {
                clearInterval(timer);
                window.location.href = 'login.php';
            } else {
                countdownEl.textContent = String(sec);
            }
        }, 1000);
    }
});
</script>

</body>
</html>
