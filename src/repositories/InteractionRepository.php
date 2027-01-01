<?php
/** Agenda dan kehadiran (INT-03) serta tiket bantuan (INT-04). */
final class InteractionRepository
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

    // ---- Agenda ----
    public static function events(int $userId, bool $all): array
    {
        return self::rows("SELECT e.*, e.starts_at > NOW() AS upcoming, r.status AS my_status,
              (SELECT COUNT(*) FROM event_registrations x WHERE x.event_id = e.id AND x.status <> 'cancelled') AS taken
            FROM events e LEFT JOIN event_registrations r ON r.event_id = e.id AND r.user_id = ?"
            . ($all ? '' : ' WHERE e.is_active = 1') . ' ORDER BY upcoming DESC, e.starts_at DESC LIMIT 100', [$userId]);
    }

    public static function event(int $id): ?array
    {
        return self::rows('SELECT * FROM events WHERE id = ?', [$id])[0] ?? null;
    }

    public static function saveEvent(int $id, array $d, int $authorId): int
    {
        $p = [$d['title'], $d['description'], $d['location'], $d['starts_at'], $d['quota']];
        if ($id > 0) {
            self::run('UPDATE events SET title = ?, description = ?, location = ?, starts_at = ?, quota = ? WHERE id = ?', [...$p, $id]);
            return $id;
        }
        return self::run('INSERT INTO events (title, description, location, starts_at, quota, created_by) VALUES (?, ?, ?, ?, ?, ?)', [...$p, $authorId])->insert_id;
    }

    public static function toggleEvent(int $id): void
    {
        self::run('UPDATE events SET is_active = 1 - is_active WHERE id = ?', [$id]);
    }

    /** Daftar ke acara. Baris acara dikunci agar kuota tidak terlampaui saat pendaftaran bersamaan. Null = berhasil. */
    public static function register(int $eventId, int $userId): ?string
    {
        db()->begin_transaction();
        try {
            $e = self::rows('SELECT quota FROM events WHERE id = ? AND is_active = 1 AND starts_at > NOW() FOR UPDATE', [$eventId])[0] ?? null;
            $err = $e ? null : 'Registration for this event is closed.';
            if ($e && $e['quota'] !== null) {
                // pembacaan dengan kunci: melihat pendaftaran yang baru saja di-commit transaksi lain
                $taken = count(self::rows("SELECT user_id FROM event_registrations WHERE event_id = ? AND user_id <> ? AND status <> 'cancelled' FOR UPDATE", [$eventId, $userId]));
                if ($taken >= (int) $e['quota']) { $err = 'This event is full.'; }
            }
            if (!$err) {
                self::run("INSERT INTO event_registrations (event_id, user_id) VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE status = IF(status = 'cancelled', 'registered', status)", [$eventId, $userId]);
            }
            db()->commit();
            return $err;
        } catch (Throwable $t) {
            db()->rollback();
            throw $t;
        }
    }

    public static function cancel(int $eventId, int $userId): void
    {
        self::run("UPDATE event_registrations r JOIN events e ON e.id = r.event_id SET r.status = 'cancelled'
            WHERE r.event_id = ? AND r.user_id = ? AND r.status = 'registered' AND e.starts_at > NOW()", [$eventId, $userId]);
    }

    public static function participants(int $eventId): array
    {
        return self::rows("SELECT u.id, u.nama_lengkap, u.member_number, r.status FROM event_registrations r JOIN users u ON u.id = r.user_id
            WHERE r.event_id = ? AND r.status <> 'cancelled' ORDER BY u.nama_lengkap", [$eventId]);
    }

    /** Kehadiran hanya dapat dicatat setelah acara dimulai. */
    public static function setAttendance(int $eventId, int $userId, bool $attended): bool
    {
        return self::run("UPDATE event_registrations r JOIN events e ON e.id = r.event_id SET r.status = ?
            WHERE r.event_id = ? AND r.user_id = ? AND r.status <> 'cancelled' AND e.starts_at <= NOW()",
            [$attended ? 'attended' : 'registered', $eventId, $userId])->affected_rows > 0;
    }

    // ---- Tiket ----
    public static function tickets(int $userId, bool $all): array
    {
        return self::rows('SELECT t.*, u.username FROM support_tickets t JOIN users u ON u.id = t.user_id'
            . ($all ? '' : ' WHERE t.user_id = ?') . " ORDER BY (t.status = 'open') DESC, t.updated_at DESC LIMIT 200", $all ? [] : [$userId]);
    }

    /** Null bila tiket tidak ada ATAU bukan milik pengguna (member). */
    public static function ticket(int $id, int $userId, bool $isAdmin): ?array
    {
        $t = self::rows('SELECT * FROM support_tickets WHERE id = ?', [$id])[0] ?? null;
        return $t && ($isAdmin || (int) $t['user_id'] === $userId) ? $t : null;
    }

    public static function replies(int $ticketId): array
    {
        return self::rows('SELECT r.*, u.username, u.role FROM ticket_replies r LEFT JOIN users u ON u.id = r.user_id WHERE r.ticket_id = ? ORDER BY r.id', [$ticketId]);
    }

    public static function recentTicketCount(int $userId): int
    {
        return (int) self::rows('SELECT COUNT(*) n FROM support_tickets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$userId])[0]['n'];
    }

    public static function createTicket(int $userId, string $subject, string $body): int
    {
        $id = self::run('INSERT INTO support_tickets (user_id, subject) VALUES (?, ?)', [$userId, $subject])->insert_id;
        self::run('INSERT INTO ticket_replies (ticket_id, user_id, body) VALUES (?, ?, ?)', [$id, $userId, $body]);
        self::run("INSERT INTO notifications (user_id, type, message, link) SELECT id, 'ticket', ?, ? FROM users WHERE role = 'admin' AND status = 'active'",
            [mb_substr('New support ticket: ' . $subject, 0, 255), 'tickets.php?id=' . $id]);
        return $id;
    }

    public static function reply(array $ticket, int $userId, bool $isAdmin, string $body): void
    {
        self::run('INSERT INTO ticket_replies (ticket_id, user_id, body) VALUES (?, ?, ?)', [$ticket['id'], $userId, $body]);
        self::run('UPDATE support_tickets SET status = ?, updated_at = NOW() WHERE id = ?', [$isAdmin ? 'answered' : 'open', $ticket['id']]);
        if ($isAdmin && (int) $ticket['user_id'] !== $userId) {
            AnnouncementRepository::notify((int) $ticket['user_id'], 'ticket', 'Your support ticket has a reply.', 'tickets.php?id=' . $ticket['id']);
        }
    }

    public static function closeTicket(int $id): void
    {
        self::run("UPDATE support_tickets SET status = 'closed' WHERE id = ?", [$id]);
    }
}
