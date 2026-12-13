<?php
/**
 * Lupa Password & Notifikasi Email Terkirim
 * SMART EDUCATION PAREPARE
 * Lokasi: modules/auth/lupa_password.php
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
}

date_default_timezone_set('Asia/Makassar');

require_once __DIR__ . '/../../config/helper.php';
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/mail_helper.php';

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: 0');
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

const RESET_TOKEN_TTL_MINUTES  = 10;   // Masa berlaku tautan reset password (10 menit)
const RESET_RATE_LIMIT_WINDOW  = 300;  // Jendela rate limit sesi (5 menit)
const RESET_MAX_REQUESTS       = 5;    // Maksimal 5 permintaan per 5 menit per sesi
const RESET_COOLDOWN_SECONDS   = 60;   // Jeda minimal antar permintaan (60 detik)

/**
 * Ambil daftar timestamp permintaan reset yang masih aktif dalam jendela waktu.
 */
function get_active_reset_requests(string $sessionKey, int $windowSeconds): array
{
    $now = time();
    $items = $_SESSION[$sessionKey] ?? [];
    if (!is_array($items)) {
        return [];
    }

    $active = array_values(array_filter($items, function ($ts) use ($now, $windowSeconds) {
        return is_int($ts) && ($now - $ts) < $windowSeconds;
    }));

    $_SESSION[$sessionKey] = $active;
    return $active;
}

/**
 * Catat timestamp permintaan reset password pada sesi.
 */
function record_reset_request(string $sessionKey, int $windowSeconds): void
{
    $active = get_active_reset_requests($sessionKey, $windowSeconds);
    $active[] = time();
    $_SESSION[$sessionKey] = $active;
}

/**
 * Hitung sisa waktu tunggu jika rate limit atau cooldown aktif.
 */
function get_reset_wait_seconds(string $sessionKey, int $windowSeconds, int $maxRequests, int $cooldownSeconds): int
{
    $active = get_active_reset_requests($sessionKey, $windowSeconds);
    if (empty($active)) {
        return 0;
    }

    $now = time();
    $latest = (int)max($active);
    $cooldownRemaining = $cooldownSeconds - ($now - $latest);

    $windowRemaining = 0;
    if (count($active) >= $maxRequests) {
        $oldest = (int)min($active);
        $windowRemaining = $windowSeconds - ($now - $oldest);
    }

    return max(0, $cooldownRemaining, $windowRemaining);
}

// Inisialisasi CSRF Token
if (empty($_SESSION['csrf_lupa_password'])) {
    $_SESSION['csrf_lupa_password'] = bin2hex(random_bytes(32));
}

$error = '';
$input_email = '';
$step = 'email';
$sent_email_display = '';

// Tampilkan halaman notifikasi email berhasil dikirim (via PRG)
if (isset($_GET['status']) && $_GET['status'] === 'terkirim' && !empty($_SESSION['reset_email_sent'])) {
    $sentInfo = $_SESSION['reset_email_sent'];
    if (is_array($sentInfo) && (time() - (int)($sentInfo['time'] ?? 0)) <= 600) {
        $step = 'sent';
        $sent_email_display = (string)($sentInfo['email'] ?? '');
    } else {
        unset($_SESSION['reset_email_sent']);
    }
}

// Proses pengiriman permintaan reset password
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPost = $_POST['csrf_token'] ?? '';

    if (
        !isset($_SESSION['csrf_lupa_password']) ||
        !is_string($csrfPost) ||
        !hash_equals($_SESSION['csrf_lupa_password'], $csrfPost)
    ) {
        $error = 'Permintaan tidak valid atau sesi keamanan telah kedaluwarsa. Silakan muat ulang halaman.';
    } else {
        $input_email = trim((string)($_POST['email'] ?? ''));

        $waitSeconds = get_reset_wait_seconds(
            'lupa_pw_email_requests',
            RESET_RATE_LIMIT_WINDOW,
            RESET_MAX_REQUESTS,
            RESET_COOLDOWN_SECONDS
        );

        if ($waitSeconds > 0) {
            $error = "Permintaan reset password terlalu sering. Silakan tunggu {$waitSeconds} detik sebelum mencoba kembali.";
        } elseif ($input_email === '') {
            $error = 'Alamat email wajib diisi terlebih dahulu.';
        } elseif (mb_strlen($input_email) > 100 || !filter_var($input_email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format alamat email tidak valid. Masukkan alamat email yang benar.';
        } elseif (!is_mail_configured(get_mail_config())) {
            error_log('Lupa password: Konfigurasi SMTP Gmail pada config/mail.php belum dilengkapi.');
            $error = 'Layanan pengiriman email belum dikonfigurasi oleh administrator. Silakan hubungi pengelola sistem.';
        } else {
            // Catat permintaan untuk mencegah spam berlebihan
            record_reset_request('lupa_pw_email_requests', RESET_RATE_LIMIT_WINDOW);

            try {
                // Bersihkan token yang sudah kedaluwarsa
                mysqli_query($conn, "DELETE FROM password_resets WHERE expires_at <= NOW()");

                // Periksa email pada tabel users menggunakan MySQLi prepared statement
                $stmtUser = mysqli_prepare(
                    $conn,
                    "SELECT id, username, nama_lengkap, email, status FROM users WHERE LOWER(TRIM(email)) = LOWER(TRIM(?)) LIMIT 1"
                );
                if (!$stmtUser) {
                    throw new RuntimeException('Gagal menyiapkan query pencarian akun.');
                }

                mysqli_stmt_bind_param($stmtUser, 's', $input_email);
                mysqli_stmt_execute($stmtUser);
                $resUser = mysqli_stmt_get_result($stmtUser);
                $user = $resUser ? mysqli_fetch_assoc($resUser) : null;
                mysqli_stmt_close($stmtUser);

                if ($user && ($user['status'] ?? 'Aktif') === 'Aktif') {
                    $userId = (int)$user['id'];

                    // Cegah pengiriman ulang berlebihan untuk akun yang sama dalam 60 detik
                    $stmtRecent = mysqli_prepare(
                        $conn,
                        "SELECT id FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND) LIMIT 1"
                    );
                    $recentlySent = false;
                    if ($stmtRecent) {
                        $cooldownSec = RESET_COOLDOWN_SECONDS;
                        mysqli_stmt_bind_param($stmtRecent, 'ii', $userId, $cooldownSec);
                        mysqli_stmt_execute($stmtRecent);
                        $resRecent = mysqli_stmt_get_result($stmtRecent);
                        $recentlySent = ($resRecent && mysqli_num_rows($resRecent) > 0);
                        mysqli_stmt_close($stmtRecent);
                    }

                    if (!$recentlySent) {
                        // Buat token acak aman secara kriptografis (64 karakter hex)
                        $rawToken  = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $rawToken);

                        mysqli_begin_transaction($conn);
                        try {
                            // Hapus token lama milik pengguna agar hanya token terbaru yang berlaku
                            $stmtDel = mysqli_prepare($conn, "DELETE FROM password_resets WHERE user_id = ?");
                            if (!$stmtDel) {
                                throw new RuntimeException('Gagal menyiapkan query hapus token lama.');
                            }
                            mysqli_stmt_bind_param($stmtDel, 'i', $userId);
                            mysqli_stmt_execute($stmtDel);
                            mysqli_stmt_close($stmtDel);

                            // Simpan hash token dengan masa berlaku 10 menit
                            $stmtIns = mysqli_prepare(
                                $conn,
                                "INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))"
                            );
                            if (!$stmtIns) {
                                throw new RuntimeException('Gagal menyiapkan query simpan token reset.');
                            }
                            $ttlMinutes = RESET_TOKEN_TTL_MINUTES;
                            mysqli_stmt_bind_param($stmtIns, 'isi', $userId, $tokenHash, $ttlMinutes);
                            mysqli_stmt_execute($stmtIns);
                            mysqli_stmt_close($stmtIns);

                            mysqli_commit($conn);
                        } catch (Throwable $txErr) {
                            mysqli_rollback($conn);
                            throw $txErr;
                        }

                        // Buat tautan reset password & kirim melalui Gmail SMTP
                        $resetLink = base_url('modules/auth/reset_password.php?token=' . urlencode($rawToken));
                        $recipientName = trim((string)($user['nama_lengkap'] ?: $user['username']));
                        $mailResult = send_password_reset_email(
                            (string)$user['email'],
                            $recipientName,
                            $resetLink,
                            RESET_TOKEN_TTL_MINUTES
                        );

                        if (empty($mailResult['success'])) {
                            // Hapus token jika email gagal dikirim agar tidak menyisakan token yatim
                            $stmtCleanup = mysqli_prepare($conn, "DELETE FROM password_resets WHERE token = ?");
                            if ($stmtCleanup) {
                                mysqli_stmt_bind_param($stmtCleanup, 's', $tokenHash);
                                mysqli_stmt_execute($stmtCleanup);
                                mysqli_stmt_close($stmtCleanup);
                            }
                        }
                    }
                }

                // Selalu tampilkan halaman notifikasi netral tanpa mengungkapkan apakah email terdaftar
                session_regenerate_id(true);
                $_SESSION['csrf_lupa_password'] = bin2hex(random_bytes(32));
                $_SESSION['reset_email_sent'] = [
                    'email' => $input_email,
                    'time'  => time(),
                ];

                header('Location: lupa_password.php?status=terkirim');
                exit;
            } catch (Throwable $e) {
                error_log('Lupa password error: ' . $e->getMessage());
                $error = 'Terjadi kesalahan pada sistem saat memproses permintaan. Silakan coba kembali beberapa saat lagi.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $step === 'sent' ? 'Email Terkirim' : 'Lupa Password'; ?> | Smart Education Parepare</title>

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

        .helper-desc {
            text-align: center;
            color: var(--text-black);
            font-size: 13px;
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .form-group {
            margin-bottom: 14px;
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

        .sent-panel {
            text-align: center;
            padding: 4px 0;
        }

        .sent-icon-circle {
            width: 68px;
            height: 68px;
            margin: 0 auto 14px;
            border-radius: 50%;
            background: var(--secondary);
            border: 2px solid var(--primary);
            color: #000000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
        }

        .sent-panel h3 {
            color: var(--text-black);
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .info-card {
            padding: 15px 18px;
            margin-bottom: 16px;
            border-radius: 12px;
            background: var(--secondary);
            border: 1px solid #BFECE6;
            color: var(--text-black);
            font-size: 13px;
            line-height: 1.65;
            text-align: left;
        }

        .info-card ul {
            margin: 8px 0 0 18px;
            color: var(--text-black);
            font-size: 12px;
        }

        .info-card li {
            margin-bottom: 4px;
        }

        .email-chip {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 6px;
            background: #FFFFFF;
            border: 1px solid var(--border-soft);
            font-weight: 600;
            color: var(--text-black);
            word-break: break-all;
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
        <h1><?= $step === 'sent' ? 'Periksa Email Anda' : 'Lupa Password?'; ?></h1>
        <p>
            <?php if ($step === 'sent'): ?>
                Kami telah memproses permintaan pemulihan kata sandi akun Smart Education Parepare Anda.
            <?php else: ?>
                Masukkan alamat email Gmail yang terdaftar untuk menerima tautan reset password secara aman.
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
            <span class="step-pill <?= $step === 'email' ? 'active' : 'done'; ?>">
                <i class="bi <?= $step === 'email' ? 'bi-1-circle-fill' : 'bi-check-circle-fill'; ?>"></i>
                1. Masukkan Email
            </span>
            <span class="step-divider"></span>
            <span class="step-pill <?= $step === 'sent' ? 'active' : ''; ?>">
                <i class="bi bi-envelope-check-fill"></i>
                2. Cek Gmail
            </span>
            <span class="step-divider"></span>
            <span class="step-pill">
                <i class="bi bi-key-fill"></i>
                3. Password Baru
            </span>
        </div>

        <?php if ($error !== ''): ?>
            <div class="error-alert" role="alert">
                <i class="bi bi-exclamation-circle-fill" style="margin-top:2px;"></i>
                <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step === 'sent'): ?>

            <!-- HALAMAN 2: NOTIFIKASI EMAIL BERHASIL DIKIRIM -->
            <div class="sent-panel">
                <div class="sent-icon-circle">
                    <i class="bi bi-envelope-paper-heart"></i>
                </div>

                <h3>Permintaan Reset Password Diproses</h3>

                <div class="info-card" role="status">
                    <p style="margin-bottom:8px;">
                        Jika alamat email
                        <?php if ($sent_email_display !== ''): ?>
                            <span class="email-chip"><?= htmlspecialchars($sent_email_display, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php else: ?>
                            tersebut
                        <?php endif; ?>
                        terdaftar dan aktif di sistem Smart Education, tautan untuk mengatur ulang password telah dikirim melalui Gmail.
                    </p>
                    <ul>
                        <li>Tautan reset password hanya berlaku selama <strong>10 menit</strong>.</li>
                        <li>Tautan hanya dapat digunakan <strong>satu kali</strong>.</li>
                        <li>Jika belum terlihat di Kotak Masuk, periksa folder <strong>Spam</strong> atau <strong>Promosi</strong>.</li>
                    </ul>
                </div>

                <a href="login.php" class="primary-button">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Kembali ke Halaman Login</span>
                </a>

                <a href="lupa_password.php" class="secondary-button">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Kirim Ulang / Gunakan Email Lain</span>
                </a>
            </div>

        <?php else: ?>

            <!-- HALAMAN 1: FORM LUPA PASSWORD (INPUT EMAIL) -->
            <p class="helper-desc">
                Masukkan alamat email yang terdaftar pada akun Smart Education Anda. Kami akan mengirimkan tautan pemulihan password ke Gmail Anda.
            </p>

            <form method="POST" action="" id="formLupaPassword" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_lupa_password'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label class="input-label" for="email">Alamat Email Terdaftar</label>
                    <div class="input-wrapper">
                        <i class="bi bi-envelope input-icon"></i>
                        <input
                            type="email"
                            name="email"
                            id="email"
                            placeholder="contoh: nama@gmail.com"
                            maxlength="100"
                            required
                            autocomplete="email"
                            autofocus
                            value="<?= htmlspecialchars($input_email, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>
                </div>

                <button type="submit" class="primary-button" id="btnSubmitReset">
                    <i class="bi bi-send-fill"></i>
                    <span>Kirim Tautan Reset Password</span>
                </button>
            </form>

            <div class="bottom-nav">
                Sudah ingat password Anda?
                <a href="login.php">Kembali ke Login</a>
            </div>

        <?php endif; ?>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('formLupaPassword');
    const btn = document.getElementById('btnSubmitReset');
    if (form && btn) {
        form.addEventListener('submit', function () {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split"></i><span>Mengirim Tautan...</span>';
        });
    }
});
</script>

</body>
</html>
