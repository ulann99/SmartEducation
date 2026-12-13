<?php
/**
 * Email Helper (PHPMailer - Gmail SMTP)
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    http_response_code(403);
    exit('Akses langsung tidak diizinkan.');
}

$autoloadPath = BASEPATH . '/vendor/autoload.php';
if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

/**
 * Ambil konfigurasi SMTP dari file config/mail.php.
 */
function get_mail_config(): array
{
    $configPath = BASEPATH . '/config/mail.php';
    if (!is_file($configPath)) {
        return [];
    }

    $cfg = require $configPath;
    return is_array($cfg) ? $cfg : [];
}

/**
 * Periksa apakah kredensial SMTP Gmail sudah diisi (bukan placeholder).
 */
function is_mail_configured(array $cfg): bool
{
    $username = trim((string)($cfg['username'] ?? ''));
    $password = trim((string)($cfg['password'] ?? ''));

    if ($username === '' || $password === '') {
        return false;
    }

    if (
        stripos($username, 'EMAIL_GMAIL_ANDA') !== false ||
        stripos($password, 'APP_PASSWORD') !== false
    ) {
        return false;
    }

    return filter_var($username, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Kirim email tautan reset password menggunakan PHPMailer & Gmail SMTP.
 *
 * @return array{success: bool, reason: string}
 */
function send_password_reset_email(
    string $recipientEmail,
    string $recipientName,
    string $resetUrl,
    int $expiryMinutes = 10
): array {
    if (!class_exists(PHPMailer::class)) {
        error_log('SmartEducation Mail: PHPMailer tidak ditemukan. Jalankan composer install.');
        return ['success' => false, 'reason' => 'library_missing'];
    }

    $cfg = get_mail_config();
    if (!is_mail_configured($cfg)) {
        error_log('SmartEducation Mail: Konfigurasi SMTP Gmail pada config/mail.php belum dilengkapi.');
        return ['success' => false, 'reason' => 'not_configured'];
    }

    $safeName = htmlspecialchars($recipientName !== '' ? $recipientName : 'Pengguna', ENT_QUOTES, 'UTF-8');
    $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
    $tahun    = date('Y');

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Smart Education Parepare</title>
</head>
<body style="margin:0;padding:0;background-color:#F2FAF8;font-family:'Poppins','Inter',Arial,sans-serif;color:#111827;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F2FAF8;padding:28px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#FFFFFF;border-radius:18px;overflow:hidden;border:1px solid #D6ECE7;box-shadow:0 10px 28px rgba(17,24,39,0.06);">
                    <tr>
                        <td style="background:linear-gradient(135deg,#98EDE1 0%,#E8FDFF 100%);padding:26px 30px;text-align:center;border-bottom:1px solid #CBEBE5;">
                            <div style="font-size:11px;font-weight:700;letter-spacing:2px;color:#111827;text-transform:uppercase;margin-bottom:6px;">
                                Smart Education Parepare
                            </div>
                            <h1 style="margin:0;font-size:22px;font-weight:700;color:#000000;">
                                Permintaan Reset Password
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 30px;font-size:14px;line-height:1.7;color:#111827;">
                            <p style="margin:0 0 14px;">Halo <strong>{$safeName}</strong>,</p>
                            <p style="margin:0 0 18px;">
                                Kami menerima permintaan untuk mengatur ulang kata sandi akun Smart Education Anda.
                                Klik tombol di bawah ini untuk membuat password baru:
                            </p>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:22px 0;">
                                <tr>
                                    <td align="center">
                                        <a href="{$safeUrl}" style="display:inline-block;padding:13px 28px;background-color:#98EDE1;color:#000000;text-decoration:none;font-weight:700;font-size:14px;border-radius:10px;border:1px solid #6ED9CA;">
                                            Reset Password Sekarang
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <div style="background-color:#E8FDFF;border:1px solid #BFECE6;border-radius:10px;padding:12px 15px;margin-bottom:18px;font-size:13px;color:#111827;">
                                <strong>Penting:</strong> Tautan ini hanya berlaku selama <strong>{$expiryMinutes} menit</strong> dan hanya dapat digunakan <strong>satu kali</strong>.
                            </div>
                            <p style="margin:0 0 8px;font-size:12px;color:#374151;">
                                Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke browser Anda:
                            </p>
                            <p style="margin:0 0 18px;font-size:12px;word-break:break-all;">
                                <a href="{$safeUrl}" style="color:#0F766E;text-decoration:underline;">{$safeUrl}</a>
                            </p>
                            <p style="margin:0;font-size:12px;color:#4B5563;">
                                Jika Anda tidak merasa mengajukan permintaan reset password, abaikan email ini. Password akun Anda tidak akan berubah.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#F8FCFB;padding:16px 30px;text-align:center;font-size:11px;color:#4B5563;border-top:1px solid #E5F2EF;">
                            &copy; {$tahun} Smart Education Parepare. Email ini dikirim secara otomatis, mohon tidak membalas.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

    $plainBody = "Halo {$recipientName},\n\n"
        . "Kami menerima permintaan untuk mengatur ulang password akun Smart Education Parepare Anda.\n"
        . "Silakan buka tautan berikut untuk membuat password baru (berlaku {$expiryMinutes} menit, satu kali pakai):\n\n"
        . "{$resetUrl}\n\n"
        . "Jika Anda tidak meminta reset password, abaikan email ini.\n\n"
        . "Smart Education Parepare";

    $mail = new PHPMailer(true);
    try {
        $mail->SMTPDebug = 0;
        $mail->isSMTP();
        $mail->Host       = (string)($cfg['host'] ?? 'smtp.gmail.com');
        $mail->SMTPAuth   = (bool)($cfg['auth'] ?? true);
        $mail->Username   = (string)$cfg['username'];
        $mail->Password   = str_replace(' ', '', (string)$cfg['password']);

        $encryption = strtolower((string)($cfg['encryption'] ?? 'tls'));
        $mail->SMTPSecure = ($encryption === 'ssl')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Port    = (int)($cfg['port'] ?? 587);
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;

        $fromEmail = trim((string)($cfg['from_email'] ?? $cfg['username']));
        $fromName  = trim((string)($cfg['from_name'] ?? 'Smart Education Parepare'));

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($recipientEmail, $recipientName);

        $mail->isHTML(true);
        $mail->Subject = 'Reset Password Akun - Smart Education Parepare';
        $mail->Body    = $htmlBody;
        $mail->AltBody = $plainBody;

        $mail->send();
        return ['success' => true, 'reason' => 'sent'];
    } catch (MailException $e) {
        // Catat pesan ringkas tanpa menyertakan kredensial SMTP
        error_log('SmartEducation Mail: Gagal mengirim email reset password (' . get_class($e) . ').');
        return ['success' => false, 'reason' => 'send_failed'];
    } catch (Throwable $e) {
        error_log('SmartEducation Mail: Kesalahan pengiriman email (' . get_class($e) . ').');
        return ['success' => false, 'reason' => 'send_failed'];
    }
}
