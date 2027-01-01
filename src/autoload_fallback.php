<?php
/**
 * Autoload cadangan untuk PHPMailer yang disertakan di lib/phpmailer (dipakai bila `composer install`
 * belum/tidak bisa dijalankan). Jika Composer sudah memuat kelasnya, berkas ini tidak dipakai.
 */
spl_autoload_register(function (string $class): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/lib/phpmailer/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
