<?php
/** Data halaman About (tabel user_about). Alamat dan telepon BUKAN di sini: sumber tunggalnya tb_user. */
final class AboutRepository
{
    /** Kolom yang boleh diedit, beserta batas panjangnya. */
    public const FIELDS = [
        'headline'   => 150,
        'about'      => 5000,
        'education'  => 5000,
        'skills'     => 5000,
        'experience' => 5000,
    ];

    public static function get(int $userId): array
    {
        $stmt = db()->prepare('SELECT headline, about, education, skills, experience FROM user_about WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $out = [];
        foreach (array_keys(self::FIELDS) as $f) {
            $out[$f] = (string) ($row[$f] ?? '');
        }
        return $out;
    }

    public static function saveField(int $userId, string $field, string $value): void
    {
        if (!isset(self::FIELDS[$field])) {
            throw new InvalidArgumentException('Unknown About field.');
        }
        // Nama kolom tidak bisa diparameterkan; aman karena sudah divalidasi whitelist di atas.
        $stmt = db()->prepare("INSERT INTO user_about (user_id, `$field`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `$field` = VALUES(`$field`)");
        $stmt->bind_param('is', $userId, $value);
        $stmt->execute();
    }

    public static function deleteByUser(int $userId): void
    {
        $stmt = db()->prepare('DELETE FROM user_about WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
    }
}
