<?php
/** Akses data pengguna (tabel `users`, skema v2). Satu-satunya tempat yang tahu nama tabel/kolom. */
final class UserRepository
{
    /** Jumlah bentrok nomor anggota yang diselesaikan dengan percobaan ulang (diagnostik; dipakai skrip uji). */
    public static int $numberCollisions = 0;

    private const COLS = 'id, username, email, nama_lengkap, alamat, no_hp, avatar, role, status, tier, member_number,
                          joined_at, email_verified_at, show_phone, show_address, two_step_enabled, last_login_at, created_at';

    private static function run(string $sql, string $types = '', array $params = []): mysqli_stmt
    {
        $stmt = db()->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }

    private static function one(mysqli_stmt $s): ?array
    {
        return $s->get_result()->fetch_assoc() ?: null;
    }

    public static function findById(int $id): ?array
    {
        return self::one(self::run('SELECT ' . self::COLS . ' FROM users WHERE id = ?', 'i', [$id]));
    }

    public static function findByEmail(string $email): ?array
    {
        return self::one(self::run('SELECT ' . self::COLS . ' FROM users WHERE email = ? LIMIT 1', 's', [$email]));
    }

    /** Termasuk hash password; hanya untuk proses login. */
    public static function findForLogin(string $username): ?array
    {
        return self::one(self::run('SELECT ' . self::COLS . ', password_hash FROM users WHERE username = ? LIMIT 1', 's', [$username]));
    }

    public static function usernameExists(string $username): bool
    {
        return (bool) self::run('SELECT 1 FROM users WHERE username = ? LIMIT 1', 's', [$username])->get_result()->fetch_row();
    }

    public static function emailExists(string $email): bool
    {
        return (bool) self::run('SELECT 1 FROM users WHERE email = ? LIMIT 1', 's', [$email])->get_result()->fetch_row();
    }

    /** Akun baru selalu role member, status pending, email belum terverifikasi. */
    public static function create(string $username, string $email, string $passwordHash, string $nama, string $alamat, string $noHp): int
    {
        $noHp = $noHp === '' ? null : $noHp;
        return self::run(
            'INSERT INTO users (username, email, password_hash, nama_lengkap, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?)',
            'ssssss', [$username, $email, $passwordHash, $nama, $alamat, $noHp]
        )->insert_id;
    }

    public static function markEmailVerified(int $id): void
    {
        self::run('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL', 'i', [$id]);
    }

    /** Ubah status. Saat pertama kali aktif, tanggal bergabung diisi. */
    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['pending', 'active', 'inactive'], true)) {
            throw new InvalidArgumentException('Status tidak valid.');
        }
        self::run('UPDATE users SET status = ?, joined_at = IF(? = \'active\', COALESCE(joined_at, NOW()), joined_at) WHERE id = ?', 'ssi', [$status, $status, $id]);
    }

    /** Data profil + pengaturan privasi direktori (show_phone / show_address). */
    public static function updateProfile(int $id, string $nama, string $alamat, string $noHp, bool $showPhone, bool $showAddress): void
    {
        $noHp = $noHp === '' ? null : $noHp;
        $sp = $showPhone ? 1 : 0;
        $sa = $showAddress ? 1 : 0;
        self::run('UPDATE users SET nama_lengkap = ?, alamat = ?, no_hp = ?, show_phone = ?, show_address = ? WHERE id = ?', 'sssiii', [$nama, $alamat, $noHp, $sp, $sa, $id]);
    }


    /**
     * Buat nomor anggota MBR-YYYY-NNNN (YYYY = tahun bergabung, NNNN = urutan per tahun) bila belum ada.
     * Aman dari bentrok (AC-22): kolom member_number UNIQUE; bila dua proses menghitung nomor yang sama,
     * salah satu gagal (error 1062) lalu menghitung ulang dan mencoba lagi.
     */
    public static function assignMemberNumber(int $id): ?string
    {
        for ($try = 0; $try < 10; $try++) {
            $row = self::one(self::run('SELECT member_number, YEAR(COALESCE(joined_at, NOW())) AS y FROM users WHERE id = ?', 'i', [$id]));
            if (!$row) {
                return null;
            }
            if ($row['member_number'] !== null) {
                return $row['member_number'];
            }
            $prefix = 'MBR-' . (int) $row['y'] . '-';
            $like   = $prefix . '%';
            $max    = (int) self::run('SELECT COALESCE(MAX(CAST(SUBSTRING(member_number, 10) AS UNSIGNED)), 0) FROM users WHERE member_number LIKE ?', 's', [$like])
                          ->get_result()->fetch_row()[0];
            $number = $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
            try {
                $u = self::run('UPDATE users SET member_number = ? WHERE id = ? AND member_number IS NULL', 'si', [$number, $id]);
                if ($u->affected_rows === 1) {
                    return $number;
                }
            } catch (mysqli_sql_exception $ex) {
                if ($ex->getCode() !== 1062) {
                    throw $ex;
                }
                self::$numberCollisions++;      // bentrok nomor: hitung ulang dan coba lagi
                usleep(random_int(1000, 20000));
            }
        }
        throw new RuntimeException('Gagal membuat nomor anggota setelah beberapa percobaan.');
    }

    /**
     * Data minimal untuk verifikasi kartu publik (tanpa kontak). Dicari lewat TOKEN acak 128-bit dari QR,
     * bukan nomor anggota (nomor berurutan mudah ditebak sehingga tidak boleh menjadi kunci pencarian publik).
     */
    public static function findByVerifyToken(string $token): ?array
    {
        return self::one(self::run('SELECT nama_lengkap, status, joined_at, member_number FROM users WHERE verify_token = ? LIMIT 1', 's', [$token]));
    }

    /** Token verifikasi kartu milik pengguna ini; dibuat bila belum ada. Aman dari bentrok (kolom UNIQUE). */
    public static function ensureVerifyToken(int $id): string
    {
        $row = self::one(self::run('SELECT verify_token FROM users WHERE id = ?', 'i', [$id]));
        if (!$row) {
            throw new RuntimeException('Pengguna tidak ditemukan.');
        }
        if ($row['verify_token'] !== null) {
            return $row['verify_token'];
        }
        for ($try = 0; $try < 5; $try++) {
            $token = bin2hex(random_bytes(16));
            try {
                self::run('UPDATE users SET verify_token = ? WHERE id = ? AND verify_token IS NULL', 'si', [$token, $id]);
                break;
            } catch (mysqli_sql_exception $ex) {
                if ($ex->getCode() !== 1062) {
                    throw $ex;
                }
            }
        }
        return (string) self::one(self::run('SELECT verify_token FROM users WHERE id = ?', 'i', [$id]))['verify_token'];
    }

    /** Ganti token (mis. kartu bocor): QR lama langsung tidak berlaku. */
    public static function regenerateVerifyToken(int $id): string
    {
        self::run('UPDATE users SET verify_token = NULL WHERE id = ?', 'i', [$id]);
        return self::ensureVerifyToken($id);
    }

    /** Akun aktif/nonaktif yang belum punya token (untuk pengisian ulang). */
    public static function idsWithoutVerifyToken(): array
    {
        $r = self::run("SELECT id FROM users WHERE verify_token IS NULL AND status IN ('active','inactive') ORDER BY id");
        return array_map('intval', array_column($r->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    }

    /** Akun aktif/nonaktif yang belum bernomor (untuk pengisian ulang), urut tanggal bergabung. */
    public static function idsWithoutMemberNumber(): array
    {
        $r = self::run("SELECT id FROM users WHERE member_number IS NULL AND status IN ('active','inactive') ORDER BY COALESCE(joined_at, created_at), id");
        return array_map('intval', array_column($r->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    }

    /** Escape wildcard LIKE (% dan _) agar pencarian dianggap teks biasa. Karakter escape: '!' (lihat ESCAPE '!'). */
    private static function likeEscape(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }

    /**
     * Direktori anggota: hanya akun ACTIVE. Nomor HP/alamat disaring di SQL, sehingga data yang tidak
     * diizinkan pemiliknya tidak pernah keluar dari lapisan database (kecuali untuk admin).
     */
    public static function directory(string $q, int $limit, int $offset, bool $isAdmin): array
    {
        $adm  = $isAdmin ? 1 : 0;
        $like = '%' . self::likeEscape($q) . '%';
        $r = self::run(
            "SELECT id, nama_lengkap, member_number, tier, joined_at,
                    CASE WHEN ? = 1 OR show_phone = 1 THEN no_hp END AS phone,
                    CASE WHEN ? = 1 OR show_address = 1 THEN alamat END AS address
               FROM users
              WHERE status = 'active' AND nama_lengkap LIKE ? ESCAPE '!'
              ORDER BY nama_lengkap ASC, id ASC LIMIT ? OFFSET ?",
            'iisii', [$adm, $adm, $like, $limit, $offset]
        );
        return $r->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public static function directoryCount(string $q): int
    {
        $like = '%' . self::likeEscape($q) . '%';
        return (int) self::run("SELECT COUNT(*) FROM users WHERE status = 'active' AND nama_lengkap LIKE ? ESCAPE '!'", 's', [$like])->get_result()->fetch_row()[0];
    }

    public static function getPasswordHash(int $id): ?string
    {
        return self::one(self::run('SELECT password_hash FROM users WHERE id = ?', 'i', [$id]))['password_hash'] ?? null;
    }

    public static function updatePassword(int $id, string $hash): void
    {
        self::run('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [$hash, $id]);
    }

    public static function updateAvatar(int $id, string $filename): void
    {
        self::run('UPDATE users SET avatar = ? WHERE id = ?', 'si', [$filename, $id]);
    }

    public static function setTwoStep(int $id, bool $enabled): void
    {
        $v = $enabled ? 1 : 0;
        self::run('UPDATE users SET two_step_enabled = ? WHERE id = ?', 'ii', [$v, $id]);
    }

    public static function touchLogin(int $id): void
    {
        self::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', 'i', [$id]);
    }

    /** Hapus akun; tabel turunan (about, sesi, token, kode) ikut terhapus lewat ON DELETE CASCADE. */
    public static function delete(int $id): void
    {
        AboutRepository::deleteByUser($id);
        self::run('DELETE FROM users WHERE id = ?', 'i', [$id]);
    }

    /** Daftar untuk halaman admin (pagination, pencarian, dan filter menyusul di Tahap 6). */
    public static function listForAdmin(int $limit = 200): array
    {
        $r = self::run('SELECT ' . self::COLS . ' FROM users ORDER BY (status = \'pending\') DESC, created_at DESC LIMIT ?', 'i', [$limit]);
        return $r->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
