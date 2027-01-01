# lib/

Salinan dependensi yang disertakan langsung supaya aplikasi bisa jalan tanpa Composer/jaringan.

- `phpmailer/` : PHPMailer (https://github.com/PHPMailer/PHPMailer), rilis tertera di `phpmailer/VERSION`, lisensi LGPL-2.1 (`phpmailer/LICENSE`).
  Sumber: tag rilis resmi di GitHub, tanpa modifikasi.

Bila `composer install` dijalankan, autoload Composer (`vendor/`) dipakai lebih dulu dan salinan ini hanya menjadi cadangan.

- `qrcode/` : qrcode-generator oleh Kazuhiko Arase (https://github.com/kazuhikoarase/qrcode-generator), berkas `php/qrcode.php`, lisensi MIT.
  Dipakai `src/services/QrService.php` untuk QR di kartu anggota (dirender di server sebagai SVG, tanpa JavaScript dan tanpa layanan luar).
  Repositori tidak punya tag rilis; checksum berkas dicatat di `qrcode/VERSION`. Tidak dimodifikasi.
