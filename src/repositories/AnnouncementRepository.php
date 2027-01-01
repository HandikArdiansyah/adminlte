<?php
/** Pengumuman (INT-01) dan notifikasi dalam aplikasi (INT-02). */
final class AnnouncementRepository
{
    private static function run(string $sql, array $p = []): mysqli_stmt
    {
        $s = db()->prepare($sql);
        if ($p) { $s->bind_param(str_repeat('s', count($p)), ...$p); }
        $s->execute();
        return $s;
    }

    private static function rows(string $sql, array $p = []): array
    {
        return self::run($sql, $p)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Daftar terbaru. $all = termasuk yang nonaktif (admin). */
    public static function latest(int $userId, bool $all, int $limit = 50): array
    {
        return self::rows('SELECT a.*, r.read_at IS NOT NULL AS is_read FROM announcements a
              LEFT JOIN announcement_reads r ON r.announcement_id = a.id AND r.user_id = ?'
            . ($all ? '' : ' WHERE a.is_active = 1') . ' ORDER BY a.id DESC LIMIT ' . $limit, [$userId]);
    }

    public static function find(int $id): ?array
    {
        return self::rows('SELECT * FROM announcements WHERE id = ?', [$id])[0] ?? null;
    }

    public static function unreadCount(int $userId): int
    {
        return (int) self::rows('SELECT COUNT(*) n FROM announcements a WHERE a.is_active = 1 AND NOT EXISTS
              (SELECT 1 FROM announcement_reads r WHERE r.announcement_id = a.id AND r.user_id = ?)', [$userId])[0]['n'];
    }

    public static function markRead(int $id, int $userId): void
    {
        self::run('INSERT IGNORE INTO announcement_reads (announcement_id, user_id) VALUES (?, ?)', [$id, $userId]);
        self::run('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND link = ? AND read_at IS NULL', [$userId, 'announcements.php?id=' . $id]);
    }

    /** Terbitkan lalu beri notifikasi ke semua akun aktif selain penulis. */
    public static function create(string $title, string $body, int $authorId): int
    {
        $id = self::run('INSERT INTO announcements (title, body, created_by) VALUES (?, ?, ?)', [$title, $body, $authorId])->insert_id;
        self::run("INSERT INTO notifications (user_id, type, message, link)
            SELECT id, 'announcement', ?, ? FROM users WHERE status = 'active' AND id <> ?",
            [mb_substr('New announcement: ' . $title, 0, 255), 'announcements.php?id=' . $id, $authorId]);
        return $id;
    }

    public static function update(int $id, string $title, string $body): void
    {
        self::run('UPDATE announcements SET title = ?, body = ? WHERE id = ?', [$title, $body, $id]);
    }

    public static function toggle(int $id): void
    {
        self::run('UPDATE announcements SET is_active = 1 - is_active WHERE id = ?', [$id]);
    }

    public static function notify(int $userId, string $type, string $message, string $link): void
    {
        self::run('INSERT INTO notifications (user_id, type, message, link) VALUES (?, ?, ?, ?)', [$userId, $type, $message, $link]);
    }

    /** Notifikasi milik pengguna; pengumuman yang dinonaktifkan tidak ditampilkan. */
    private const VISIBLE = " FROM notifications n WHERE n.user_id = ? AND NOT EXISTS (SELECT 1 FROM announcements a
        WHERE a.is_active = 0 AND n.link = CONCAT('announcements.php?id=', a.id))";

    public static function notifications(int $userId): array
    {
        return self::rows('SELECT n.*' . self::VISIBLE . ' ORDER BY n.id DESC LIMIT 50', [$userId]);
    }

    public static function unreadNotifications(int $userId): int
    {
        return (int) self::rows('SELECT COUNT(*) c' . self::VISIBLE . ' AND n.read_at IS NULL', [$userId])[0]['c'];
    }

    /** Tandai dibaca dan kembalikan tautannya; null bila bukan milik pengguna ini. */
    public static function openNotification(int $id, int $userId): ?string
    {
        $row = self::rows('SELECT link FROM notifications WHERE id = ? AND user_id = ?', [$id, $userId])[0] ?? null;
        if (!$row) { return null; }
        self::run('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = ?', [$id]);
        return $row['link'];
    }

    public static function markAllNotifications(int $userId): void
    {
        self::run('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }
}
