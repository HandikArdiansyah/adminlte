<?php
/** Chat 1-ke-1 dan grup. Setiap akses percakapan diperiksa lewat keanggotaan. */
final class ChatRepository
{
    public const GROUP_MAX = 20;
    public const PER_MINUTE = 20;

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

    public static function allows(int $userId): bool
    {
        return (bool) (self::rows('SELECT allow_messages a FROM chat_settings WHERE user_id = ?', [$userId])[0]['a'] ?? 0);
    }

    public static function setAllows(int $userId, bool $on): void
    {
        self::run('INSERT INTO chat_settings (user_id, allow_messages) VALUES (?, ?) ON DUPLICATE KEY UPDATE allow_messages = VALUES(allow_messages)', [$userId, (int) $on]);
    }

    public static function blockedBetween(int $a, int $b): bool
    {
        return (bool) self::rows('SELECT 1 FROM user_blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)', [$a, $b, $b, $a]);
    }

    public static function setBlock(int $me, int $other, bool $on): void
    {
        if ($me === $other) { return; }
        if ($on) {
            self::run('INSERT IGNORE INTO user_blocks (blocker_id, blocked_id) SELECT ?, id FROM users WHERE id = ?', [$me, $other]);
        } else {
            self::run('DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?', [$me, $other]);
        }
    }

    public static function blockedList(int $me): array
    {
        return self::rows('SELECT u.id, u.nama_lengkap, u.username FROM user_blocks b JOIN users u ON u.id = b.blocked_id WHERE b.blocker_id = ? ORDER BY u.nama_lengkap', [$me]);
    }

    /** Orang yang boleh diajak: aktif, mengizinkan pesan, tidak saling blokir. */
    public static function contacts(int $me): array
    {
        return self::rows("SELECT u.id, u.nama_lengkap, u.username FROM users u JOIN chat_settings s ON s.user_id = u.id AND s.allow_messages = 1
            WHERE u.status = 'active' AND u.id <> ? AND NOT EXISTS (SELECT 1 FROM user_blocks b
              WHERE (b.blocker_id = ? AND b.blocked_id = u.id) OR (b.blocker_id = u.id AND b.blocked_id = ?))
            ORDER BY u.nama_lengkap LIMIT 500", [$me, $me, $me]);
    }

    private static function canInvite(int $me, int $other): bool
    {
        return in_array($other, array_map('intval', array_column(self::contacts($me), 'id')), true);
    }

    private static function addMember(int $conv, int $userId): void
    {
        self::run('INSERT IGNORE INTO conversation_members (conversation_id, user_id) VALUES (?, ?)', [$conv, $userId]);
    }

    /** Buka percakapan 1-ke-1 (yang sudah ada tetap bisa dibuka). Null bila tidak diizinkan. */
    public static function startDirect(int $me, int $other): ?int
    {
        $key = min($me, $other) . ':' . max($me, $other);
        $row = self::rows('SELECT id FROM conversations WHERE direct_key = ?', [$key])[0] ?? null;
        if ($row) { return (int) $row['id']; }
        if (!self::canInvite($me, $other)) { return null; }
        // LAST_INSERT_ID(id): aman bila dua orang memulai bersamaan
        $id = self::run("INSERT INTO conversations (type, direct_key) VALUES ('direct', ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)", [$key])->insert_id;
        self::addMember($id, $me);
        self::addMember($id, $other);
        return $id;
    }

    public static function createGroup(int $me, string $name, array $ids): ?int
    {
        $ids = array_unique(array_map('intval', $ids));
        $ids = array_values(array_filter($ids, fn ($i) => self::canInvite($me, $i)));
        if (!$ids || count($ids) >= self::GROUP_MAX) { return null; }
        $id = self::run("INSERT INTO conversations (type, name, owner_id) VALUES ('group', ?, ?)", [$name, $me])->insert_id;
        foreach (array_merge([$me], $ids) as $u) { self::addMember($id, $u); }
        return $id;
    }

    public static function invite(array $conv, int $me, int $other): bool
    {
        if ($conv['type'] !== 'group' || (int) $conv['owner_id'] !== $me || !self::canInvite($me, $other)
            || count(self::members((int) $conv['id'])) >= self::GROUP_MAX) {
            return false;
        }
        self::addMember((int) $conv['id'], $other);
        return true;
    }

    /** Keluar atau dikeluarkan. Pemilik keluar: kepemilikan pindah; anggota habis: grup dihapus. */
    public static function removeMember(array $conv, int $userId): void
    {
        $id = (int) $conv['id'];
        self::run('DELETE FROM conversation_members WHERE conversation_id = ? AND user_id = ?', [$id, $userId]);
        $left = self::members($id);
        if (!$left) {
            foreach (self::rows('SELECT image FROM messages WHERE conversation_id = ? AND image IS NOT NULL', [$id]) as $m) { @unlink(self::imageDir() . $m['image']); }
            self::run('DELETE FROM conversations WHERE id = ?', [$id]);
        } elseif ((int) $conv['owner_id'] === $userId) {
            self::run('UPDATE conversations SET owner_id = ? WHERE id = ?', [$left[0]['id'], $id]);
        }
    }

    /** Percakapan hanya dikembalikan bila pengguna anggotanya. */
    public static function conversation(int $id, int $me): ?array
    {
        return self::rows('SELECT c.* FROM conversations c JOIN conversation_members m ON m.conversation_id = c.id AND m.user_id = ? WHERE c.id = ?', [$me, $id])[0] ?? null;
    }

    public static function members(int $conv): array
    {
        return self::rows('SELECT u.id, u.nama_lengkap, u.status, u.avatar FROM conversation_members m JOIN users u ON u.id = m.user_id WHERE m.conversation_id = ? ORDER BY u.id', [$conv]);
    }

    private const NOT_BLOCKED = ' NOT EXISTS (SELECT 1 FROM user_blocks b WHERE b.blocker_id = cm.user_id AND b.blocked_id = msg.user_id)';

    public static function listFor(int $me): array
    {
        return self::rows("SELECT c.id, c.type,
              (SELECT u.avatar FROM conversation_members o JOIN users u ON u.id = o.user_id
                WHERE o.conversation_id = c.id AND o.user_id <> cm.user_id LIMIT 1) AS avatar,
              COALESCE(c.name, (SELECT u.nama_lengkap FROM conversation_members o JOIN users u ON u.id = o.user_id
                                 WHERE o.conversation_id = c.id AND o.user_id <> cm.user_id LIMIT 1), 'Deleted account') AS title,
              (SELECT COUNT(*) FROM messages msg WHERE msg.conversation_id = c.id AND msg.id > cm.last_read_id AND msg.deleted_at IS NULL
                 AND COALESCE(msg.user_id, 0) <> cm.user_id AND" . self::NOT_BLOCKED . ") AS unread,
              (SELECT MAX(id) FROM messages x WHERE x.conversation_id = c.id) AS last_id
            FROM conversation_members cm JOIN conversations c ON c.id = cm.conversation_id
            WHERE cm.user_id = ? ORDER BY last_id DESC, c.id DESC", [$me]);
    }

    public static function unreadTotal(int $me): int
    {
        return (int) array_sum(array_column(self::listFor($me), 'unread'));
    }

    /** $after = 0: 100 pesan terakhir; selain itu pesan sesudah id tersebut. */
    public static function messages(int $conv, int $me, int $after = 0): array
    {
        $order = $after ? 'ASC' : 'DESC';
        $rows = self::rows("SELECT msg.id, msg.user_id, msg.created_at, u.nama_lengkap AS sender, u.avatar, u.tier, x.name_color, msg.deleted_at IS NOT NULL AS deleted,
              IF(msg.deleted_at IS NULL, msg.body, NULL) AS body, IF(msg.deleted_at IS NULL, msg.image, NULL) AS image
            FROM messages msg JOIN conversation_members cm ON cm.conversation_id = msg.conversation_id AND cm.user_id = ?
            LEFT JOIN users u ON u.id = msg.user_id LEFT JOIN user_xp x ON x.user_id = msg.user_id
            WHERE msg.conversation_id = ? AND msg.id > ? AND" . self::NOT_BLOCKED . " ORDER BY msg.id $order LIMIT 100", [$me, $conv, $after]);
        return $after ? $rows : array_reverse($rows);
    }

    /** Id pesan yang dihapus, agar layar penerima ikut diperbarui saat polling. */
    public static function deletedIds(int $conv): array
    {
        return array_map('intval', array_column(self::rows('SELECT id FROM messages WHERE conversation_id = ? AND deleted_at IS NOT NULL ORDER BY id DESC LIMIT 100', [$conv]), 'id'));
    }

    public static function markRead(int $conv, int $me, int $lastId): void
    {
        self::run('UPDATE conversation_members SET last_read_id = GREATEST(last_read_id, ?) WHERE conversation_id = ? AND user_id = ?', [$lastId, $conv, $me]);
    }

    /** Null = terkirim; selain itu alasan ditolak. */
    public static function send(array $conv, array $user, string $body, ?array $file = null): ?string
    {
        $me = (int) $user['id'];
        $hasFile = $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (($body === '' && !$hasFile) || mb_strlen($body) > 2000) { return 'Write a message of up to 2,000 characters.'; }
        $ext = null;
        if ($hasFile) {
            if (!XpService::atLeast($user['tier'], 'gold')) { return 'Sending images unlocks at Gold tier.'; }
            $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
            $info = $file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']) && $file['size'] <= 2 * 1024 * 1024 ? @getimagesize($file['tmp_name']) : false;
            $ext = $info && $info[0] * $info[1] <= 25000000 ? ($types[$info[2]] ?? null) : null;
            if (!$ext) { return 'Choose a JPG, PNG, GIF, or WebP image up to 2 MB.'; }
        }
        if ($conv['type'] === 'direct') {
            $other = array_values(array_filter(self::members((int) $conv['id']), fn ($m) => (int) $m['id'] !== $me))[0] ?? null;
            if (!$other || $other['status'] !== 'active' || self::blockedBetween($me, (int) $other['id'])) {
                return 'You can no longer send messages in this conversation.';
            }
        }
        $n = (int) self::rows('SELECT COUNT(*) n FROM messages WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 MINUTE', [$me])[0]['n'];
        if ($n >= self::PER_MINUTE) { return 'You are sending too fast. Wait a moment.'; }
        $image = null;
        if ($ext) {
            $dir = self::imageDir();
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) { throw new RuntimeException('Tidak dapat membuat folder gambar chat.'); }
            $image = bin2hex(random_bytes(16)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], $dir . $image)) { return 'Failed to save the image.'; }
        }
        self::run('INSERT INTO messages (conversation_id, user_id, body, image) VALUES (?, ?, ?, ?)', [$conv['id'], $me, $body, $image]);
        XpService::award($user);
        return null;
    }

    /** Hanya pesan milik sendiri. Teks dikosongkan, kecuali ada laporan terbuka (bukti untuk admin). */
    public static function deleteMessage(int $id, int $me): void
    {
        self::run("UPDATE messages SET deleted_at = NOW(),
              body = IF(EXISTS (SELECT 1 FROM message_reports r WHERE r.message_id = messages.id AND r.status = 'open'), body, '')
            WHERE id = ? AND user_id = ? AND deleted_at IS NULL", [$id, $me]);
        self::purgeImages('m.id = ?', [$id]);
    }

    public static function report(int $messageId, int $me, string $reason): void
    {
        self::run('INSERT IGNORE INTO message_reports (message_id, reporter_id, reason)
            SELECT m.id, cm.user_id, ? FROM messages m JOIN conversation_members cm ON cm.conversation_id = m.conversation_id AND cm.user_id = ?
            WHERE m.id = ? AND m.deleted_at IS NULL AND COALESCE(m.user_id, 0) <> cm.user_id', [$reason, $me, $messageId]);
    }

    public static function openReports(): array
    {
        return self::rows("SELECT r.id, r.reason, r.created_at, m.id AS message_id, m.image, m.body, s.username AS sender, p.username AS reporter
            FROM message_reports r JOIN messages m ON m.id = r.message_id
            LEFT JOIN users s ON s.id = m.user_id LEFT JOIN users p ON p.id = r.reporter_id
            WHERE r.status = 'open' ORDER BY r.id");
    }

    public static function resolveReport(int $id, bool $remove): void
    {
        $r = self::rows("SELECT message_id FROM message_reports WHERE id = ? AND status = 'open'", [$id])[0] ?? null;
        if (!$r) { return; }
        if ($remove) {
            self::run("UPDATE messages SET deleted_at = COALESCE(deleted_at, NOW()), body = '' WHERE id = ?", [$r['message_id']]);
            self::run("UPDATE message_reports SET status = 'resolved' WHERE message_id = ?", [$r['message_id']]);
            self::purgeImages('m.id = ?', [$r['message_id']]);
        } else {
            self::run("UPDATE message_reports SET status = 'resolved' WHERE id = ?", [$id]);
            self::run("UPDATE messages SET body = '' WHERE id = ? AND deleted_at IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM message_reports x WHERE x.message_id = messages.id AND x.status = 'open')", [$r['message_id']]);
            self::purgeImages('m.id = ?', [$r['message_id']]);
        }
    }

    public static function imageDir(): string
    {
        return dirname(PUBLIC_PATH) . '/storage/chat/';
    }

    /** Hapus file gambar milik pesan yang sudah dihapus, kecuali masih menjadi bukti laporan terbuka. */
    private static function purgeImages(string $where, array $p): void
    {
        foreach (self::rows("SELECT m.id, m.image FROM messages m WHERE $where AND m.deleted_at IS NOT NULL AND m.image IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM message_reports r WHERE r.message_id = m.id AND r.status = 'open')", $p) as $m) {
            @unlink(self::imageDir() . $m['image']);
            self::run('UPDATE messages SET image = NULL WHERE id = ?', [$m['id']]);
        }
    }

    public static function imageFor(int $messageId, array $user): ?string
    {
        $m = self::rows('SELECT conversation_id, image, deleted_at FROM messages WHERE id = ?', [$messageId])[0] ?? null;
        if (!$m || !$m['image']) { return null; }
        if (!$m['deleted_at'] && self::conversation((int) $m['conversation_id'], (int) $user['id'])) { return $m['image']; }
        $reported = self::rows("SELECT 1 FROM message_reports WHERE message_id = ? AND status = 'open'", [$messageId]);
        return $user['role'] === 'admin' && $reported ? $m['image'] : null;
    }

    /** Satu reaksi per orang per pesan; memilih emoji yang sama membatalkannya. */
    public static function react(int $conv, array $user, int $messageId, string $emoji): void
    {
        if (!XpService::atLeast($user['tier'], 'silver') || !isset(CHAT_EMOJI[$emoji])
            || !self::rows('SELECT 1 FROM messages WHERE id = ? AND conversation_id = ? AND deleted_at IS NULL', [$messageId, $conv])) {
            return;
        }
        $removed = self::run('DELETE FROM message_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?', [$messageId, $user['id'], $emoji])->affected_rows;
        if (!$removed) {
            self::run('INSERT INTO message_reactions (message_id, user_id, emoji) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE emoji = VALUES(emoji)', [$messageId, $user['id'], $emoji]);
        }
    }

    /** [id pesan => [emoji => jumlah]] untuk 100 pesan terakhir percakapan. */
    public static function reactions(int $conv): array
    {
        $out = [];
        foreach (self::rows('SELECT r.message_id, r.emoji, COUNT(*) n FROM message_reactions r JOIN
              (SELECT id FROM messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 100) m ON m.id = r.message_id
              GROUP BY r.message_id, r.emoji', [$conv]) as $r) {
            $out[$r['message_id']][$r['emoji']] = (int) $r['n'];
        }
        return $out;
    }
}
