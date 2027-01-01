<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
require_post('profile.php');

function avatar_fail(string $msg): void
{
    flash('danger', $msg);
    redirect('profile.php');
}

$file = $_FILES['avatar'] ?? null;

if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    avatar_fail('Please choose a photo file first.');
}
if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
    avatar_fail('Photo size must not exceed 2 MB.');
}
if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    avatar_fail('Upload failed. Please try again.');
}
if ($file['size'] > 2 * 1024 * 1024) {
    avatar_fail('Photo size must not exceed 2 MB.');
}

// Periksa ISI file, bukan nama/ekstensi dari pengguna (SEC-08, AC-09)
$info = @getimagesize($file['tmp_name']);
$allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
if ($info === false || !isset($allowed[$info[2]])) {
    avatar_fail('The file must be a valid JPG, PNG, GIF, or WebP image.');
}
if ($info[0] * $info[1] > 25000000) {
    avatar_fail('Image dimensions are too large.');
}

$folder = avatar_dir();
if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
    throw new RuntimeException('Tidak dapat membuat folder unggahan.');
}

$newname = 'avatar_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info[2]];
if (!move_uploaded_file($file['tmp_name'], $folder . $newname)) {
    avatar_fail('Failed to save the photo. Please try again.');
}
chmod($folder . $newname, 0644);

UserRepository::updateAvatar((int) $user['id'], $newname);
delete_avatar_file($user['avatar']);                     // AC-10

flash('success', 'Profile photo updated successfully.');
redirect('profile.php');
