<?php
require __DIR__ . '/../src/bootstrap.php';

// Belum login: tidak ada yang perlu di-logout
if (empty($_SESSION['login'])) {
    SessionService::forgetRememberCookie();
    redirect('index.php');
}

require_post('profile.php');         // logout hanya lewat POST + token CSRF (SEC-05, AC-08)

LogService::log('LOGOUT', null, (int) $_SESSION['user_id']);
logout_current();
redirect('index.php');
