<?php
/**
 * Daftar perangkat (login_sessions) dan token Remember Me (remember_tokens).
 * Yang disimpan hanya hash: hash ID sesi PHP, dan hash validator token (selector terpisah).
 */
final class SessionService
{
    public const REMEMBER_DAYS = 30;

    private static function currentHash(): string
    {
        return hash('sha256', session_id());
    }

    /* ---------- Perangkat ---------- */
    public static function registerDevice(int $userId): void
    {
        $db = db();
        $db->query('DELETE FROM login_sessions WHERE last_seen_at < NOW() - INTERVAL 1 DAY');     // pembersihan berkala
        $hash = self::currentHash();
        $ua   = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $ip   = client_ip();
        $stmt = $db->prepare('INSERT INTO login_sessions (user_id, session_hash, user_agent, ip_address, last_seen_at) VALUES (?, ?, ?, ?, NOW())
                              ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), last_seen_at = NOW()');
        $stmt->bind_param('isss', $userId, $hash, $ua, $ip);
        $stmt->execute();
    }

    /** Sesi ini masih punya baris perangkat? Bila baris dihapus (dicabut), sesi dianggap tidak sah. */
    public static function validateCurrent(int $userId): bool
    {
        $hash = self::currentHash();
        $stmt = db()->prepare('SELECT id, TIMESTAMPDIFF(SECOND, last_seen_at, NOW()) FROM login_sessions WHERE session_hash = ? AND user_id = ?');
        $stmt->bind_param('si', $hash, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        if (!$row) {
            return false;
        }
        if ((int) $row[1] >= 60) {                                   // perbarui "terakhir aktif" paling sering 1x/menit
            $u = db()->prepare('UPDATE login_sessions SET last_seen_at = NOW() WHERE id = ?');
            $id = (int) $row[0];
            $u->bind_param('i', $id);
            $u->execute();
        }
        return true;
    }

    /** Ganti ID sesi (mis. setelah ubah password) dan ikutkan barisnya agar sesi ini tidak ikut tercabut. */
    public static function rotateCurrent(): void
    {
        $old = self::currentHash();
        session_regenerate_id(true);
        $new = self::currentHash();
        $stmt = db()->prepare('UPDATE login_sessions SET session_hash = ? WHERE session_hash = ?');
        $stmt->bind_param('ss', $new, $old);
        $stmt->execute();
    }

    public static function forgetCurrent(): void
    {
        $hash = self::currentHash();
        $stmt = db()->prepare('DELETE FROM login_sessions WHERE session_hash = ?');
        $stmt->bind_param('s', $hash);
        $stmt->execute();
    }

    public static function listDevices(int $userId): array
    {
        $hash = self::currentHash();
        $win  = SESSION_IDLE_SECONDS + 60;
        $stmt = db()->prepare('SELECT id, user_agent, ip_address, last_seen_at, created_at, (session_hash = ?) AS is_current
                                 FROM login_sessions WHERE user_id = ? AND last_seen_at > NOW() - INTERVAL ? SECOND
                                ORDER BY is_current DESC, last_seen_at DESC');
        $stmt->bind_param('sii', $hash, $userId, $win);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Cabut satu perangkat (bukan perangkat ini). */
    public static function revoke(int $userId, int $deviceId): bool
    {
        $hash = self::currentHash();
        $stmt = db()->prepare('DELETE FROM login_sessions WHERE id = ? AND user_id = ? AND session_hash <> ?');
        $stmt->bind_param('iis', $deviceId, $userId, $hash);
        $stmt->execute();
        return $stmt->affected_rows === 1;
    }

    /** Keluar dari semua perangkat lain (sesi ini tetap) beserta token Remember Me-nya. */
    public static function revokeOthers(int $userId): void
    {
        $hash = self::currentHash();
        $stmt = db()->prepare('DELETE FROM login_sessions WHERE user_id = ? AND session_hash <> ?');
        $stmt->bind_param('is', $userId, $hash);
        $stmt->execute();
        self::revokeAllRemember($userId);
    }

    /** Cabut semua perangkat dan token (dipakai saat reset password atau akun dinonaktifkan). */
    public static function revokeAll(int $userId): void
    {
        $stmt = db()->prepare('DELETE FROM login_sessions WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        self::revokeAllRemember($userId);
    }

    /* ---------- Remember Me: cookie "selector:validator" ---------- */
    public static function issueRemember(int $userId): void
    {
        $db = db();
        $db->query('DELETE FROM remember_tokens WHERE expires_at < NOW()');
        $selector  = bin2hex(random_bytes(12));          // 24 karakter hex
        $validator = bin2hex(random_bytes(32));
        $hash      = hash('sha256', $validator);
        $days      = self::REMEMBER_DAYS;
        $stmt = $db->prepare('INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? DAY)');
        $stmt->bind_param('issi', $userId, $selector, $hash, $days);
        $stmt->execute();
        setcookie('remember_token', $selector . ':' . $validator, cookie_options(time() + $days * 86400));
    }

    /** Pulihkan login dari cookie. Token dirotasi setiap dipakai. Mengembalikan pengguna aktif atau null. */
    public static function restoreFromCookie(): ?array
    {
        $cookie = $_COOKIE['remember_token'] ?? '';
        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            if ($cookie !== '') {
                clear_remember_cookie();                // format lama/rusak
            }
            return null;
        }
        [, $selector, $validator] = $m;

        $db   = db();
        $stmt = $db->prepare('SELECT id, user_id, validator_hash FROM remember_tokens WHERE selector = ? AND expires_at > NOW()');
        $stmt->bind_param('s', $selector);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            if ($row) {                                  // selector benar, validator salah: cabut token itu
                self::deleteSelector($selector);
            }
            clear_remember_cookie();
            return null;
        }

        $user = UserRepository::findById((int) $row['user_id']);
        if (!$user || $user['status'] !== 'active') {
            self::deleteSelector($selector);
            clear_remember_cookie();
            return null;
        }

        $new  = bin2hex(random_bytes(32));               // rotasi validator + perpanjang masa berlaku
        $hash = hash('sha256', $new);
        $days = self::REMEMBER_DAYS;
        $id   = (int) $row['id'];
        $u = $db->prepare('UPDATE remember_tokens SET validator_hash = ?, expires_at = NOW() + INTERVAL ? DAY WHERE id = ?');
        $u->bind_param('sii', $hash, $days, $id);
        $u->execute();
        setcookie('remember_token', $selector . ':' . $new, cookie_options(time() + $days * 86400));
        return $user;
    }

    /** Hapus token milik cookie ini (saat logout) dan bersihkan cookie-nya. */
    public static function forgetRememberCookie(): void
    {
        $cookie = $_COOKIE['remember_token'] ?? '';
        if (is_string($cookie) && preg_match('/^([a-f0-9]{24}):/', $cookie, $m)) {
            self::deleteSelector($m[1]);
        }
        clear_remember_cookie();
    }

    private static function deleteSelector(string $selector): void
    {
        $stmt = db()->prepare('DELETE FROM remember_tokens WHERE selector = ?');
        $stmt->bind_param('s', $selector);
        $stmt->execute();
    }

    public static function revokeAllRemember(int $userId): void
    {
        $stmt = db()->prepare('DELETE FROM remember_tokens WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
    }
}
