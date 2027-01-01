<?php
/** Helper umum: output aman, redirect, flash, CSRF, validasi, berkas avatar. */

/* ---------- Penanganan error: detail teknis hanya tampil di mode development (SEC-09) ---------- */
set_exception_handler(function (Throwable $t) {
    error_log('[adminlte] ' . get_class($t) . ': ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Something went wrong</title>'
       . '<div style="font-family:sans-serif;margin:3rem auto;max-width:40rem">'
       . '<p>A server error occurred. Please try again later.</p>';
    if (env('APP_ENV', 'development') !== 'production') {
        echo '<pre style="background:#f5f5f5;padding:1rem;overflow:auto;font-size:12px">'
           . htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8') . '</pre>';
    }
    echo '</div>';
    exit;
});

/* ---------- Output ---------- */
function e(?string $v): string
{
    return htmlspecialchars($v ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/* ---------- CSRF (SEC-05) ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

/** Hentikan dengan 403 bila token CSRF salah. Dipanggil di awal setiap pemrosesan POST. */
function csrf_check(): void
{
    if (!csrf_valid()) {
        http_response_code(403);
        exit('Request rejected: the security token is invalid or has expired. Reload the page and try again.');
    }
}

/** Untuk endpoint yang hanya menerima POST: selain POST dialihkan tanpa efek (AC-07, AC-08). */
function require_post(string $fallback = 'dashboard.php'): void
{
    if (!is_post()) {
        redirect($fallback);
    }
    csrf_check();
}

/* ---------- Flash message dan input lama ---------- */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flash_render(): string
{
    $out = '';
    foreach (($_SESSION['flash'] ?? []) as $f) {
        $type = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info';
        $out .= '<div class="alert alert-' . $type . ' py-2" role="alert">' . e($f['msg']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

function remember_old_input(array $keys): void
{
    $old = [];
    foreach ($keys as $k) {
        $old[$k] = (string) ($_POST[$k] ?? '');
    }
    $_SESSION['old'] = $old;
}

/** Nilai input dari percobaan sebelumnya; kalau tidak ada, pakai $default. Password tidak pernah disimpan. */
function old(string $key, string $default = ''): string
{
    static $old = null;
    if ($old === null) {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
    }
    return array_key_exists($key, $old) ? $old[$key] : $default;
}

/* ---------- Validasi ---------- */
/** Validasi field profil bersama (registrasi dan edit). Mengembalikan [data bersih, daftar error]. */
function validate_profile_fields(array $in): array
{
    $errors = [];
    $nama   = trim((string) ($in['nama_lengkap'] ?? ''));
    $alamat = trim((string) ($in['alamat'] ?? ''));
    $no_hp  = preg_replace('/[^0-9]/', '', (string) ($in['no_hp'] ?? ''));

    $len = mb_strlen($nama);
    if ($len < 2 || $len > 100) {
        $errors[] = 'Full name must be 2–100 characters.';
    }
    $len = mb_strlen($alamat);
    if ($len < 1 || $len > 255) {
        $errors[] = 'Address is required (maximum 255 characters).';
    }
    if ($no_hp !== '' && (strlen($no_hp) < 8 || strlen($no_hp) > 15)) {
        $errors[] = 'Phone number must be 8–15 digits.';
    }
    return [['nama_lengkap' => $nama, 'alamat' => $alamat, 'no_hp' => $no_hp], $errors];
}

/* ---------- Berkas avatar ---------- */
function avatar_dir(): string
{
    return PUBLIC_PATH . '/uploads/profile/';
}

/** Hapus file avatar lama dengan aman (hanya nama bentuk avatar_*, bukan default.jpg). */
function delete_avatar_file(?string $filename): void
{
    if ($filename && preg_match('/^avatar_[A-Za-z0-9_]+\.(jpe?g|png|gif|webp)$/i', $filename)) {
        $path = avatar_dir() . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/* ---------- Tambahan Tahap 4 ---------- */
function abort(int $code, string $message): void
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>' . $code . '</title>'
       . '<div style="font-family:sans-serif;margin:3rem auto;max-width:32rem"><h1>' . $code . '</h1><p>' . e($message) . '</p>'
       . '<p><a href="dashboard.php">Back to dashboard</a></p></div>';
    exit;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** URL absolut ke berkas di public/. APP_URL dari .env, atau dideteksi dari request. */
function app_url(string $path = ''): string
{
    $base = env('APP_URL', '');
    if ($base === '' || $base === null) {
        $scheme = is_https() ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $base   = $scheme . '://' . $host . $dir;
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function validate_email_address(string $email): ?string
{
    if ($email === '' || mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address (maximum 100 characters).';
    }
    return null;
}

/** Aturan password baru: 8–72 karakter (batas 72 byte bcrypt). Mengembalikan pesan error atau null. */
function validate_new_password(string $pw): ?string
{
    if (strlen($pw) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($pw) > 72) {
        return 'Password must be at most 72 characters.';
    }
    return null;
}

/** Ringkasan browser + sistem operasi dari User-Agent untuk daftar perangkat. */
function describe_user_agent(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') {
        return 'Unknown device';
    }
    $browser = 'Browser';
    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $browser = $v; break; }
    }
    $os = 'Unknown OS';
    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $k => $v) {
        if (stripos($ua, $k) !== false) { $os = $v; break; }
    }
    return "$browser on $os";
}

/* ---------- Tambahan Tahap 5 ---------- */
/** "December 2026" dari DATETIME database; tanda minus bila kosong. */
function format_month_year(?string $datetime): string
{
    $t = $datetime ? strtotime($datetime) : false;
    return $t ? date('F Y', $t) : '–';
}

function format_date(?string $datetime): string
{
    $t = $datetime ? strtotime($datetime) : false;
    return $t ? date('j F Y', $t) : '–';
}

/** Label tampilan untuk nilai tier di database (mengikuti XP). */
function tier_label(?string $tier): string
{
    return ['bronze' => 'Bronze', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum'][$tier] ?? '–';
}

/** URL aset dengan penanda versi, agar browser tidak memakai CSS lama dari cache setelah diperbarui. */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function avatar_url(?string $avatar): string
{
    return 'uploads/profile/' . rawurlencode($avatar ?: 'default.jpg');
}
