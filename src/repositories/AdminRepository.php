<?php
/** Query khusus halaman admin dan dashboard (Tahap 6). Semua nilai masuk lewat parameter. */
final class AdminRepository
{
    private static function rows(string $sql, array $p = []): array
    {
        $s = db()->prepare($sql);
        if ($p) { $s->bind_param(str_repeat('s', count($p)), ...$p); }
        $s->execute();
        return $s->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private static function like(string $q): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    }

    private static function memberWhere(array $f): array
    {
        $w = ['1=1']; $p = [];
        if ($f['q'] !== '') {
            $w[] = "(nama_lengkap LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR member_number LIKE ? ESCAPE '!')";
            array_push($p, ...array_fill(0, 4, self::like($f['q'])));
        }
        if ($f['status'] !== '') { $w[] = 'status = ?'; $p[] = $f['status']; }
        if ($f['tier'] !== '')   { $w[] = "tier = ? AND role = 'member'"; $p[] = $f['tier']; }
        return [implode(' AND ', $w), $p];
    }

    public static function countMembers(array $f): int
    {
        [$w, $p] = self::memberWhere($f);
        return (int) self::rows("SELECT COUNT(*) n FROM users WHERE $w", $p)[0]['n'];
    }

    /** $limit 0 = semua (ekspor). Kolom rahasia sengaja tidak dipilih. */
    public static function members(array $f, int $limit = 0, int $offset = 0): array
    {
        [$w, $p] = self::memberWhere($f);
        $sql = "SELECT id, username, email, nama_lengkap, alamat, no_hp, role, status, tier, member_number, joined_at, email_verified_at, created_at
                FROM users WHERE $w ORDER BY (status = 'pending') DESC, created_at DESC, id DESC";
        if ($limit > 0) { $sql .= ' LIMIT ' . $limit . ' OFFSET ' . max(0, $offset); }
        return self::rows($sql, $p);
    }

    /** Ringkasan anggota (role member saja). Rata-rata kelengkapan mengikuti aturan ACC-06, untuk anggota aktif. */
    public static function stats(): array
    {
        return self::rows("SELECT COUNT(*) total, COALESCE(SUM(u.status='active'),0) active, COALESCE(SUM(u.status='inactive'),0) inactive,
              COALESCE(SUM(u.status='pending' AND u.email_verified_at IS NOT NULL),0) awaiting,
              COALESCE(ROUND(AVG(CASE WHEN u.status='active' THEN
                25*(u.avatar<>'default.jpg') + 25*(TRIM(COALESCE(u.alamat,''))<>'') + 25*(TRIM(COALESCE(u.no_hp,''))<>'')
                + 25*(TRIM(COALESCE(a.headline,''))<>'' OR TRIM(COALESCE(a.about,''))<>'') END)),0) completeness
            FROM users u LEFT JOIN user_about a ON a.user_id = u.id WHERE u.role='member'")[0];
    }

    /** Anggota baru per bulan (berdasarkan joined_at), 12 bulan terakhir; bulan kosong bernilai 0. */
    public static function newPerMonth(): array
    {
        $found = array_column(self::rows("SELECT DATE_FORMAT(joined_at,'%Y-%m') m, COUNT(*) n FROM users
              WHERE role='member' AND joined_at >= DATE_FORMAT(CURDATE() - INTERVAL 11 MONTH,'%Y-%m-01') GROUP BY m"), 'n', 'm');
        $first = new DateTimeImmutable(self::rows("SELECT DATE_FORMAT(CURDATE() - INTERVAL 11 MONTH,'%Y-%m-01') d")[0]['d']);
        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $d = $first->modify("+$i month");
            $out[$d->format('M Y')] = (int) ($found[$d->format('Y-m')] ?? 0);
        }
        return $out;
    }

    public static function actions(): array
    {
        return array_column(self::rows('SELECT DISTINCT action FROM activity_logs ORDER BY action'), 'action');
    }

    private static function logWhere(array $f): array
    {
        $w = ['1=1']; $p = [];
        if ($f['action'] !== '') { $w[] = 'l.action = ?'; $p[] = $f['action']; }
        if ($f['q'] !== '') {
            $w[] = "(u.username LIKE ? ESCAPE '!' OR l.description LIKE ? ESCAPE '!' OR l.ip_address LIKE ? ESCAPE '!')";
            array_push($p, ...array_fill(0, 3, self::like($f['q'])));
        }
        return ['FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE ' . implode(' AND ', $w), $p];
    }

    public static function countLogs(array $f): int
    {
        [$from, $p] = self::logWhere($f);
        return (int) self::rows("SELECT COUNT(*) n $from", $p)[0]['n'];
    }

    public static function logs(array $f, int $limit, int $offset): array
    {
        [$from, $p] = self::logWhere($f);
        return self::rows("SELECT l.created_at, l.action, l.description, l.ip_address, u.username $from
            ORDER BY l.id DESC LIMIT $limit OFFSET $offset", $p);
    }
}
