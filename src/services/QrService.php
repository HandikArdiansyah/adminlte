<?php
/**
 * QR code dirender di server sebagai SVG inline (tanpa JavaScript dan tanpa layanan eksternal),
 * memakai pustaka lib/qrcode (qrcode-generator, MIT) hanya untuk menghitung matriks modul.
 */
final class QrService
{
    private const MAX_BYTES = 300;       // pustaka memakai trigger_error fatal bila data melebihi kapasitas

    public static function svg(string $data, string $label = 'QR code'): string
    {
        if ($data === '' || strlen($data) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Data QR kosong atau terlalu panjang.');
        }
        require_once BASE_PATH . '/lib/qrcode/qrcode.php';

        $qr = QRCode::getMinimumQRCode($data, QR_ERROR_CORRECT_LEVEL_M);
        $n  = $qr->getModuleCount();
        $q  = 4;                                          // quiet zone 4 modul (syarat spesifikasi QR)
        $d  = '';
        for ($r = 0; $r < $n; $r++) {                     // gabungkan modul gelap berurutan menjadi satu segmen
            $c = 0;
            while ($c < $n) {
                if ($qr->isDark($r, $c)) {
                    $start = $c;
                    while ($c < $n && $qr->isDark($r, $c)) {
                        $c++;
                    }
                    $d .= 'M' . ($start + $q) . ' ' . ($r + $q) . 'h' . ($c - $start) . 'v1h-' . ($c - $start) . 'z';
                } else {
                    $c++;
                }
            }
        }
        $size = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-label="' . e($label) . '" shape-rendering="crispEdges">'
             . '<rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
    }
}
