<?php
/** Sesi, login/logout, penjaga halaman (require_login, require_role), dan state sementara 2SV. */

const SESSION_IDLE_SECONDS = 1800;      // 30 menit tanpa aktivitas -> sesi berakhir (AC-16)
const PENDING_STEP_SECONDS = 600;       // batas waktu langkah verifikasi (sama dengan masa berlaku kode)

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function cookie_options(int $expires): array
{
    return ['expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax'];
}

function clear_remember_cookie(): void
{
    setcookie('remember_token', '', cookie_options(time() - 3600));
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();

    if (!empty($_SESSION['login'])) {
        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - $_SESSION['last_activity']) > SESSION_IDLE_SECONDS) {
            SessionService::forgetCurrent();
            destroy_session();
            flash('warning', 'Your session expired due to inactivity. Please sign in again.');
        } elseif (!(isset($_GET['poll']) && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'chat-room.php') && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'chat-image.php') {
            // polling chat berjalan otomatis, jadi tidak dihitung sebagai aktivitas
            $_SESSION['last_activity'] = $now;
        }
    }
}

/** Hapus sesi sepenuhnya, lalu mulai sesi anonim baru (agar flash message tetap bisa dipakai). */
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
}

/**
 * Menyelesaikan login (hanya dipanggil SETELAH password dan, bila aktif, kode 2SV benar).
 * Sesi hanya menyimpan user_id; data profil selalu diambil segar dari database (BUG-11).
 */
function login_user(array $user, bool $remember = false, string $logAction = 'LOGIN'): void
{
    session_regenerate_id(true);
    $_SESSION = array_intersect_key($_SESSION, ['flash' => 1]);      // buang state sementara; flash tetap
    $_SESSION['login']         = true;
    $_SESSION['user_id']       = (int) $user['id'];
    $_SESSION['last_activity'] = time();

    UserRepository::touchLogin((int) $user['id']);
    SessionService::registerDevice((int) $user['id']);
    if ($remember) {
        SessionService::issueRemember((int) $user['id']);
    }
    LogService::log($logAction, null, (int) $user['id']);
}

/** Keluar dari perangkat ini: hapus baris perangkat, token Remember Me, dan sesi. */
function logout_current(): void
{
    SessionService::forgetCurrent();
    SessionService::forgetRememberCookie();
    destroy_session();
}

/** Pengguna yang sedang login (data segar dari DB, di-cache selama satu request). */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = empty($_SESSION['login']) ? null : UserRepository::findById((int) $_SESSION['user_id']);
    }
    return $user;
}

/** Pulihkan sesi dari cookie Remember Me bila belum login. Tidak meminta kode 2SV lagi (dokumen 9.5). */
function attempt_remember_login(): void
{
    if (!empty($_SESSION['login']) || !empty($_SESSION['pending_2sv'])) {
        return;
    }
    $user = SessionService::restoreFromCookie();
    if ($user) {
        login_user($user, false, 'LOGIN_REMEMBER');
    }
}

/**
 * Penjaga halaman internal (ARC-04). Mengembalikan pengguna yang login, atau mengalihkan:
 * ke halaman kode bila 2SV belum selesai (AC-42), selain itu ke halaman login.
 */
function require_login(): array
{
    attempt_remember_login();
    if (empty($_SESSION['login'])) {
        redirect(!empty($_SESSION['pending_2sv']) ? 'verify-login.php' : 'index.php');
    }
    $user = current_user();
    if (!$user || $user['status'] !== 'active' || !SessionService::validateCurrent((int) $user['id'])) {
        SessionService::forgetCurrent();                      // dicabut dari perangkat lain / akun dinonaktifkan / dihapus
        destroy_session();
        flash('warning', 'You have been signed out. Please sign in again.');
        redirect('index.php');
    }
    return $user;
}

/** Pemeriksaan role di backend (bukan sekadar menyembunyikan menu). Selain role yang diminta -> 403. */
function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        abort(403, 'You do not have permission to access this page.');
    }
    return $user;
}
