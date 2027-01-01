<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
require_post('profile.php');         // hanya POST + token CSRF (SEC-05, AC-08)

if ($user['role'] === 'admin') {
    flash('danger', 'Administrator accounts cannot be deleted here.');
    redirect('profile.php');
}

LogService::log('DELETE_ACCOUNT', $user['username'], (int) $user['id']);   // user_id di log menjadi NULL saat akun terhapus
UserRepository::delete((int) $user['id']);                                 // sesi, token, kode ikut terhapus (CASCADE) (AC-14)
delete_avatar_file($user['avatar']);
SessionService::forgetRememberCookie();
destroy_session();

flash('success', 'Your account has been deleted.');
redirect('index.php');
