<?php
/** Catatan aktivitas (activity_logs). Kegagalan mencatat tidak boleh merusak alur utama. */
final class LogService
{
    public static function log(string $action, ?string $description = null, ?int $userId = null): void
    {
        try {
            $ip   = client_ip();
            $desc = $description === null ? null : mb_substr($description, 0, 255);
            $stmt = db()->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('isss', $userId, $action, $desc, $ip);
            $stmt->execute();
        } catch (Throwable $t) {
            error_log('[adminlte] Gagal mencatat log: ' . $t->getMessage());
        }
    }

    /** Jumlah catatan sebuah aksi dalam N menit terakhir (opsional: per IP dan/atau deskripsi). */
    public static function countRecent(string $action, int $minutes, ?string $ip = null, ?string $description = null): int
    {
        $sql    = 'SELECT COUNT(*) FROM activity_logs WHERE action = ? AND created_at > NOW() - INTERVAL ? MINUTE';
        $types  = 'si';
        $params = [$action, $minutes];
        if ($ip !== null)          { $sql .= ' AND ip_address = ?'; $types .= 's'; $params[] = $ip; }
        if ($description !== null) { $sql .= ' AND description = ?'; $types .= 's'; $params[] = $description; }
        $stmt = db()->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        return (int) $stmt->get_result()->fetch_row()[0];
    }
}
