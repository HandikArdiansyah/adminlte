<?php
/**
 * Kepala dokumen bersama. Variabel dari halaman pemanggil:
 *   $pageTitle  (string)  judul halaman
 *   $bodyClass  (string)  kelas <body>; default: layout aplikasi
 *   $extraHead  (string)  HTML tambahan di <head> (opsional, mis. <style> khusus halaman)
 */
$pageTitle = $pageTitle ?? 'Nexa';
$bodyClass = $bodyClass ?? 'layout-fixed sidebar-expand-lg bg-body-tertiary';
$extraHead = $extraHead ?? '';
?>
<!doctype html>
<html lang="en" data-bs-theme="light">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= e($pageTitle) ?> | Nexa</title>
    <meta name="description" content="Nexa: account, profile, and membership information." />
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>" />
    <meta name="color-scheme" content="light" />
    <meta name="theme-color" content="#F3F3F4" />
    <link rel="preload" href="css/adminlte.css" as="style" />
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
      integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q="
      crossorigin="anonymous"
      media="print"
      onload="this.media='all'"
    />
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/styles/overlayscrollbars.min.css"
      crossorigin="anonymous"
    />
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
      crossorigin="anonymous"
    />
    <link rel="stylesheet" href="css/adminlte.css" />
    <link rel="icon" href="assets/img/nexa-logo.png" type="image/png" />
    <link rel="stylesheet" href="<?= asset('css/nexa.css') ?>" />
<?= $extraHead ?>
  </head>
  <body class="<?= e($bodyClass) ?>">
