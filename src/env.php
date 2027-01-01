<?php
/**
 * Pembaca .env sederhana (tanpa Composer). Format: KEY=VALUE, komentar diawali #.
 * Nilai yang mengandung spasi atau # sebaiknya diberi tanda kutip: DB_PASS="abc #123"
 */
function env_load(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val);
        if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
            $q   = $val[0];
            $end = strpos($val, $q, 1);
            $val = $end === false ? substr($val, 1) : substr($val, 1, $end - 1);
        } else {
            $val = trim(preg_replace('/\s+#.*$/', '', $val));   // buang komentar di akhir baris
        }
        $GLOBALS['__env'][$key] = $val;
    }
}

function env(string $key, ?string $default = null): ?string
{
    return $GLOBALS['__env'][$key] ?? (getenv($key) !== false ? getenv($key) : $default);
}
