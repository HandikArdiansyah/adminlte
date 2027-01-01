<?php
/** Lupa dan reset password lewat tautan sekali pakai (hash SHA-256 disimpan, berlaku 60 menit). */
final class PasswordService
{
    private const TTL_MINUTES = 60;
    private const PER_USER_HOURLY = 5;
    private const PER_IP_HOURLY   = 10;

    /**
     * Selalu tidak membocorkan apakah email terdaftar: pemanggil menampilkan pesan yang sama.
     * Akun nonaktif/pending diam-diam dilewati. Kegagalan kirim hanya dicatat di log.
     */
    public static function requestReset(string $email): void
    {
        if (LogService::countRecent('RESET_REQUEST', 60, client_ip()) >= self::PER_IP_HOURLY) {
            return;
        }
        LogService::log('RESET_REQUEST', null);

        $user = UserRepository::findByEmail($email);
        if (!$user || $user['status'] !== 'active') {
            return;
        }

        $db   = db();
        $uid  = (int) $user['id'];
        $stmt = $db->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        if ((int) $stmt->get_result()->fetch_row()[0] >= self::PER_USER_HOURLY) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $hash  = hash('sha256', $token);
        $ttl   = self::TTL_MINUTES;

        $stmt = $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');   // tautan lama tidak berlaku
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt = $db->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? MINUTE)');
        $stmt->bind_param('isi', $uid, $hash, $ttl);
        $stmt->execute();

        if (MailService::sendResetLink($user, app_url('reset-password.php?token=' . $token))) {
            LogService::log('RESET_SENT', null, $uid);
        }
    }

    /** ID pengguna pemilik token yang masih berlaku (belum dipakai, belum kedaluwarsa), atau null. */
    public static function findUserId(string $token): ?int
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        $stmt = db()->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->bind_param('s', $hash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        return $row ? (int) $row[0] : null;
    }

    /** Pakai token (sekali) lalu ganti password; semua sesi dan token Remember Me dicabut. */
    public static function reset(string $token, string $newPassword): bool
    {
        $hash = hash('sha256', $token);
        $db   = db();
        $db->begin_transaction();
        try {
            $stmt = $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
            $stmt->bind_param('s', $hash);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $db->rollback();
                return false;
            }
            $stmt = $db->prepare('SELECT user_id FROM password_resets WHERE token_hash = ?');
            $stmt->bind_param('s', $hash);
            $stmt->execute();
            $uid = (int) $stmt->get_result()->fetch_row()[0];

            UserRepository::updatePassword($uid, password_hash($newPassword, PASSWORD_DEFAULT));
            SessionService::revokeAll($uid);
            $db->commit();
        } catch (Throwable $t) {
            $db->rollback();
            throw $t;
        }
        LogService::log('RESET_PASSWORD', null, $uid);
        return true;
    }
}
