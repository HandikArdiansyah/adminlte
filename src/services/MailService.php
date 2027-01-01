<?php
use PHPMailer\PHPMailer\PHPMailer;

/** Pengiriman email via SMTP (PHPMailer). Konfigurasi dari .env; bawaan cocok untuk Mailpit. */
final class MailService
{
    public static function send(string $toEmail, string $toName, string $subject, string $html, string $text): bool
    {
        if (!class_exists(PHPMailer::class)) {
            error_log('[adminlte] PHPMailer belum terpasang. Jalankan: composer install');
            LogService::log('MAIL_FAILED', 'PHPMailer not installed');
            return false;
        }
        try {
            $m = new PHPMailer(true);
            $m->isSMTP();
            $m->Host    = env('MAIL_HOST', '127.0.0.1');
            $m->Port    = (int) env('MAIL_PORT', '1025');
            $m->Timeout = 10;
            $m->CharSet = 'UTF-8';

            $user = (string) env('MAIL_USERNAME', '');
            if ($user !== '') {
                $m->SMTPAuth = true;
                $m->Username = $user;
                $m->Password = (string) env('MAIL_PASSWORD', '');
            }
            $enc = strtolower((string) env('MAIL_ENCRYPTION', ''));
            if ($enc === 'tls') {
                $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($enc === 'ssl') {
                $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $m->SMTPSecure  = '';
                $m->SMTPAutoTLS = false;          // Mailpit/penangkap lokal biasanya tanpa TLS
            }

            $m->setFrom((string) env('MAIL_FROM_ADDRESS', 'no-reply@example.test'), (string) env('MAIL_FROM_NAME', 'Nexa'));
            $m->addAddress($toEmail, $toName);
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body    = $html;
            $m->AltBody = $text;
            $m->send();
            return true;
        } catch (Throwable $t) {
            error_log('[adminlte] Gagal mengirim email: ' . $t->getMessage());
            LogService::log('MAIL_FAILED', mb_substr(get_class($t) . ': ' . $t->getMessage(), 0, 200));
            return false;
        }
    }

    /** Kode 6 digit untuk registrasi atau login (2SV). */
    public static function sendCode(array $user, string $code, string $purpose): bool
    {
        $what    = $purpose === 'login' ? 'sign-in' : 'email verification';
        $subject = $purpose === 'login' ? 'Your sign-in code' : 'Your email verification code';
        $name    = e($user['nama_lengkap']);
        $html = "<p>Hello $name,</p><p>Your $what code is:</p>"
              . "<p style=\"font-size:28px;letter-spacing:6px;font-weight:bold\">" . e($code) . "</p>"
              . '<p>This code is valid for ' . OtpService::TTL_MINUTES . ' minutes and can only be used once.</p>'
              . '<p style="color:#666">If you did not request this, you can safely ignore this email.</p>';
        $text = "Hello {$user['nama_lengkap']},\n\nYour $what code is: $code\n\nThis code is valid for "
              . OtpService::TTL_MINUTES . " minutes and can only be used once.\nIf you did not request this, ignore this email.\n";
        return self::send($user['email'], $user['nama_lengkap'], $subject, $html, $text);
    }

    public static function sendResetLink(array $user, string $url): bool
    {
        $name = e($user['nama_lengkap']);
        $html = "<p>Hello $name,</p><p>We received a request to reset your password. Click the link below to choose a new one:</p>"
              . '<p><a href="' . e($url) . '">Reset my password</a></p>'
              . '<p>This link is valid for 60 minutes and can only be used once.</p>'
              . '<p style="color:#666">If you did not request this, you can safely ignore this email.</p>';
        $text = "Hello {$user['nama_lengkap']},\n\nReset your password using this link (valid for 60 minutes, single use):\n$url\n\nIf you did not request this, ignore this email.\n";
        return self::send($user['email'], $user['nama_lengkap'], 'Reset your password', $html, $text);
    }
}
