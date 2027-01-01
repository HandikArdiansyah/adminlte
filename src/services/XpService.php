<?php
/** XP dari chat dan hak istimewa per tier. users.tier selalu mengikuti XP. */
final class XpService
{
    public const TIERS = ['bronze' => 0, 'silver' => 100, 'gold' => 500, 'platinum' => 1500];
    public const DAILY_CAP = 50;
    public const COLORS = ['default' => '', 'red' => '#d6336c', 'green' => '#198754', 'purple' => '#6f42c1', 'orange' => '#d9480f', 'teal' => '#0c8599'];
    public const THEMES = ['blue' => ['#3c45a5', '#5865f2'], 'gold' => ['#7a5c00', '#b8860b'], 'emerald' => ['#0b5138', '#1a8f63'], 'slate' => ['#1f2933', '#52606d']];

    private static function run(string $sql, array $p): mysqli_stmt
    {
        $s = db()->prepare($sql);
        $s->bind_param(str_repeat('s', count($p)), ...$p);
        $s->execute();
        return $s;
    }

    public static function atLeast(?string $tier, string $needed): bool
    {
        return (self::TIERS[$tier] ?? 0) >= self::TIERS[$needed];
    }

    public static function tierFor(int $xp): string
    {
        $result = 'bronze';
        foreach (self::TIERS as $name => $min) { if ($xp >= $min) { $result = $name; } }
        return $result;
    }

    public static function profile(int $userId): array
    {
        return self::run('SELECT xp, name_color, card_theme FROM user_xp WHERE user_id = ?', [$userId])->get_result()->fetch_assoc()
            ?? ['xp' => 0, 'name_color' => 'default', 'card_theme' => 'blue'];
    }

    private static function ensure(int $userId): void
    {
        self::run('INSERT IGNORE INTO user_xp (user_id) VALUES (?)', [$userId]);
    }

    /** 1 XP per pesan, maksimal 1 per menit dan DAILY_CAP per hari; satu UPDATE agar tidak bisa dikejar serentak. */
    public static function award(array $user): void
    {
        if ($user['role'] !== 'member') { return; }
        $id = (int) $user['id'];
        self::ensure($id);
        // urutan SET penting: today_xp dihitung sebelum today diperbarui
        $hit = self::run('UPDATE user_xp SET xp = xp + 1, today_xp = IF(today = CURDATE(), today_xp + 1, 1), today = CURDATE(), last_award = NOW()
            WHERE user_id = ? AND (last_award IS NULL OR last_award <= NOW() - INTERVAL 1 MINUTE)
              AND (today IS NULL OR today <> CURDATE() OR today_xp < ' . self::DAILY_CAP . ')', [$id])->affected_rows;
        if ($hit) {
            self::run('UPDATE users SET tier = ? WHERE id = ?', [self::tierFor((int) self::profile($id)['xp']), $id]);
        }
    }

    /** Pilihan tampilan; hanya disimpan bila tier mencukupi. */
    public static function setStyle(array $user, string $field, string $value): bool
    {
        [$needed, $allowed] = $field === 'name_color' ? ['silver', self::COLORS] : ['gold', self::THEMES];
        if (!in_array($field, ['name_color', 'card_theme'], true) || !isset($allowed[$value]) || !self::atLeast($user['tier'], $needed)) {
            return false;
        }
        self::ensure((int) $user['id']);
        self::run("UPDATE user_xp SET $field = ? WHERE user_id = ?", [$value, $user['id']]);
        return true;
    }

    /** "120 XP, 380 more to Gold" */
    public static function progress(int $userId): string
    {
        $xp = (int) self::profile($userId)['xp'];
        foreach (self::TIERS as $name => $min) {
            if ($xp < $min) { return $xp . ' XP, ' . ($min - $xp) . ' more to ' . ucfirst($name); }
        }
        return $xp . ' XP, highest tier reached';
    }
}
