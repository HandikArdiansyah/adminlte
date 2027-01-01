<?php
/** Gambar chat disimpan di luar folder web; hanya anggota percakapan (atau admin untuk pesan terlapor) yang bisa membukanya. */
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$file = ChatRepository::imageFor((int) ($_GET['id'] ?? 0), $user);
$path = $file ? ChatRepository::imageDir() . basename($file) : '';
if (!$file || !is_file($path)) {
    abort(403, 'You do not have access to this image.');
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
