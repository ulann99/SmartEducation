<?php
/**
 * Konfigurasi SMTP Gmail (PHPMailer)
 * SMART EDUCATION PAREPARE
 *
 * File ini tidak boleh diakses langsung melalui browser.
 * Gunakan Google App Password (16 karakter), BUKAN password login Gmail biasa.
 */

if (!defined('BASEPATH')) {
    http_response_code(403);
    exit('Akses langsung ke file konfigurasi tidak diizinkan.');
}

// Konfigurasi default SMTP Gmail
$mailConfig = [
    'host'       => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
    'port'       => (int)(getenv('SMTP_PORT') ?: 587),
    'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls', // STARTTLS pada port 587
    'auth'       => true,
    'username'   => getenv('SMTP_USERNAME') ?: 'EMAIL_GMAIL_ANDA@gmail.com',
    'password'   => getenv('SMTP_PASSWORD') ?: 'APP_PASSWORD_16_KARAKTER',
    'from_email' => getenv('SMTP_FROM_EMAIL') ?: (getenv('SMTP_USERNAME') ?: 'EMAIL_GMAIL_ANDA@gmail.com'),
    'from_name'  => getenv('SMTP_FROM_NAME') ?: 'Smart Education Parepare',
];

// Opsional: override melalui file lokal terpisah (config/mail.local.php) jika tersedia
$localOverride = __DIR__ . '/mail.local.php';
if (is_file($localOverride)) {
    $overrideData = require $localOverride;
    if (is_array($overrideData)) {
        $mailConfig = array_merge($mailConfig, $overrideData);
    }
}

return $mailConfig;
