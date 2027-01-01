<?php
/**
 * Bootstrap tunggal: dimuat sekali di awal setiap halaman publik (ARC-03).
 * Urutan: konstanta path -> .env -> pengaturan error -> Composer -> helper -> database/repository/service -> sesi.
 */
define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');
define('VIEWS_PATH', BASE_PATH . '/views');

require_once __DIR__ . '/env.php';
env_load(BASE_PATH . '/.env');

$__production = env('APP_ENV', 'development') === 'production';
error_reporting(E_ALL);
ini_set('display_errors', $__production ? '0' : '1');   // produksi: tidak ada pesan teknis ke pengguna (ARC-09)
ini_set('log_errors', '1');
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Jakarta'));

// PHPMailer: pakai autoload Composer bila ada; jika tidak, salinan yang disertakan di lib/phpmailer.
if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
}
require_once __DIR__ . '/autoload_fallback.php';

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/repositories/UserRepository.php';
require_once __DIR__ . '/repositories/AboutRepository.php';
require_once __DIR__ . '/repositories/AdminRepository.php';
require_once __DIR__ . '/repositories/AnnouncementRepository.php';
require_once __DIR__ . '/repositories/InteractionRepository.php';
require_once __DIR__ . '/repositories/ChatRepository.php';
require_once __DIR__ . '/services/XpService.php';
foreach (['LogService', 'MailService', 'OtpService', 'SessionService', 'PasswordService', 'MemberService', 'QrService'] as $__svc) {
    require_once __DIR__ . '/services/' . $__svc . '.php';
}
require_once __DIR__ . '/auth.php';

if (PHP_SAPI !== 'cli') {
    start_secure_session();             // skrip CLI (mis. uji paralel) tidak memakai sesi
}
