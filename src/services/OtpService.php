<?php
/**
 * Kode verifikasi 6 digit (registrasi dan 2SV login), sesuai dokumen bagian 9.5.
 * Hanya HMAC-SHA256 dari kode yang disimpan; hanya kode TERBARU per (user, tujuan) yang berlaku.
 * Semua waktu dihitung oleh database (NOW()) supaya konsisten.
 */
final class OtpService
{
    public const TTL_MINUTES     = 10;
    public const MAX_ATTEMPTS    = 5;
    public const RESEND_COOLDOWN = 60;     // detik
    public const HOURLY_LIMIT    = 6;      // kode per akun per tujuan per jam

    private static function hmac(string $code): string
    {
        return hash_hmac('sha256', $code, self::key());
    }

    /** Kunci dari .env (OTP_HMAC_KEY) atau dibuat otomatis di storage/otp.key. */
    private static function key(): string
    {
        $k = (string) env('OTP_HMAC_KEY', '');
        if ($k !== '') {
            return $k;
        }
        $file = BASE_PATH . '/storage/otp.key';
        if (!is_file($file)) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
            @chmod($file, 0600);
        }
        return trim((string) file_get_contents($file));
    }

    /** @return array{status:string, code?:string, wait?:int}  status: ok | cooldown | limit */
    public static function issue(int $userId, string $purpose): array
    {
        $db = db();

        // Jeda kirim ulang hanya berlaku selama kode terakhir MASIH BERLAKU (belum dipakai). Kode yang sudah
        // dipakai/hangus tidak menghalangi kode baru; penyalahgunaan dibatasi HOURLY_LIMIT di bawah.
        $stmt = $db->prepare('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()), used_at IS NULL, expires_at > NOW()
                                FROM verification_codes WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('is', $userId, $purpose);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        if ($row !== null && (int) $row[1] === 1 && (int) $row[2] === 1 && (int) $row[0] < self::RESEND_COOLDOWN) {
            return ['status' => 'cooldown', 'wait' => self::RESEND_COOLDOWN - (int) $row[0]];   // kode lama tetap berlaku
        }

        $stmt = $db->prepare('SELECT COUNT(*) FROM verification_codes WHERE user_id = ? AND purpose = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $stmt->bind_param('is', $userId, $purpose);
        $stmt->execute();
        if ((int) $stmt->get_result()->fetch_row()[0] >= self::HOURLY_LIMIT) {
            return ['status' => 'limit'];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = self::hmac($code);

        $db->begin_transaction();
        try {
            $stmt = $db->prepare('UPDATE verification_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL');
            $stmt->bind_param('is', $userId, $purpose);
            $stmt->execute();

            $ttl  = self::TTL_MINUTES;
            $stmt = $db->prepare('INSERT INTO verification_codes (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)');
            $stmt->bind_param('issi', $userId, $purpose, $hash, $ttl);
            $stmt->execute();
            $db->commit();
        } catch (Throwable $t) {
            $db->rollback();
            throw $t;
        }
        return ['status' => 'ok', 'code' => $code];
    }

    /** @return string ok | invalid | expired | locked | none */
    public static function verify(int $userId, string $purpose, string $code): string
    {
        $db   = db();
        $stmt = $db->prepare('SELECT id, code_hash, attempts, used_at IS NOT NULL AS used, expires_at <= NOW() AS expired
                                FROM verification_codes WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('is', $userId, $purpose);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row || $row['used']) {
            return 'none';                                   // belum ada kode, atau kode sudah terpakai/hangus
        }
        if ($row['expired']) {
            return 'expired';
        }
        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            return 'locked';
        }

        $id = (int) $row['id'];
        if (preg_match('/^[0-9]{6}$/', $code) && hash_equals($row['code_hash'], self::hmac($code))) {
            $u = $db->prepare('UPDATE verification_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL');   // sekali pakai
            $u->bind_param('i', $id);
            $u->execute();
            return $u->affected_rows === 1 ? 'ok' : 'none';
        }

        $u = $db->prepare('UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?');
        $u->bind_param('i', $id);
        $u->execute();
        if ((int) $row['attempts'] + 1 >= self::MAX_ATTEMPTS) {   // salah ke-5: kode hangus
            $u = $db->prepare('UPDATE verification_codes SET used_at = NOW() WHERE id = ?');
            $u->bind_param('i', $id);
            $u->execute();
            return 'locked';
        }
        return 'invalid';
    }

    /** Terbitkan kode lalu kirim lewat email. Mengembalikan pesan untuk pengguna dan tipe flash. */
    public static function issueAndSend(array $user, string $purpose): array
    {
        $r = self::issue((int) $user['id'], $purpose);
        if ($r['status'] === 'cooldown') {
            return ['warning', 'Please wait ' . $r['wait'] . ' seconds before requesting a new code. Your previous code is still valid.'];
        }
        if ($r['status'] === 'limit') {
            return ['danger', 'Too many codes requested. Please try again in an hour.'];
        }
        if (!MailService::sendCode($user, $r['code'], $purpose)) {
            LogService::log('CODE_SEND_FAILED', $purpose, (int) $user['id']);
            return ['danger', 'We could not send the email right now. Please try again in a moment.'];
        }
        LogService::log('CODE_SENT', $purpose, (int) $user['id']);
        return ['success', 'A 6-digit code has been sent to ' . self::maskEmail($user['email']) . '.'];
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($local, 0, 2) . str_repeat('*', max(1, mb_strlen($local) - 2)) . '@' . $domain;
    }

    /** Pesan error untuk hasil verify() selain 'ok'. */
    public static function errorMessage(string $result): string
    {
        return match ($result) {
            'expired' => 'That code has expired. Request a new one.',
            'locked'  => 'Too many incorrect attempts. Request a new code.',
            'none'    => 'No valid code found. Request a new one.',
            default   => 'Incorrect code. Please try again.',
        };
    }
}
