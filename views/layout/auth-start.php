<?php
/**
 * Kerangka halaman autentikasi: kartu lebar dengan panel merek di kiri dan isi halaman di kanan.
 * Variabel dari halaman pemanggil:
 *   $pageTitle (string), $authWidth (px, default 960),
 *   $aside = ['heading' => string, 'lead' => string, 'items' => [[ikon, judul, keterangan], ...], 'foot' => HTML tepercaya]
 * Halaman mengisi bagian kanan, lalu memanggil auth-end.php.
 */
$aside     = $aside ?? [];
$authWidth = (int) ($authWidth ?? 960);
$bodyClass = 'bg-body-secondary';
$extraHead = '    <link rel="stylesheet" href="' . asset('css/portal-forms.css') . '" />' . "\n";
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="pf-page">
      <div class="pf-wrap" style="width: min(<?= $authWidth ?>px, 94vw)">
        <div class="card pf-card">
          <div class="row g-0">
            <aside class="col-md-5 pf-aside">
              <a href="index.php" class="pf-brand"><img src="assets/img/nexa-logo.png" alt="" width="32" height="32" class="me-2 align-middle">Nexa</a>
              <h1><?= e($aside['heading'] ?? '') ?></h1>
<?php if (!empty($aside['lead'])): ?>
              <p><?= e($aside['lead']) ?></p>
<?php endif; ?>
<?php if (!empty($aside['items'])): ?>
              <ul class="pf-benefits">
<?php foreach ($aside['items'] as [$icon, $title, $sub]): ?>
                <li>
                  <span class="pf-ico"><i class="bi bi-<?= e($icon) ?>"></i></span>
                  <div><strong><?= e($title) ?></strong><span class="pf-sub"><?= e($sub) ?></span></div>
                </li>
<?php endforeach; ?>
              </ul>
<?php endif; ?>
<?php if (!empty($aside['foot'])): ?>
              <div class="pf-foot"><?= $aside['foot'] ?></div>
<?php endif; ?>
            </aside>
            <div class="col-md-7 pf-main">
