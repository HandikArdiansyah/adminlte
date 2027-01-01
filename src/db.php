<?php
/** Koneksi database (lazy, satu per request). Konfigurasi dari .env; default cocok untuk Laragon. */
function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(
            env('DB_HOST', 'localhost'),
            env('DB_USER', 'root'),
            env('DB_PASS', ''),
            env('DB_NAME', 'adminlte_v2'),
            (int) env('DB_PORT', '3306')
        );
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $ex) {
        error_log('[adminlte] Database connection failed: ' . $ex->getMessage());
        http_response_code(500);
        exit('Service temporarily unavailable. Please try again later.');
    }
    return $conn;
}
