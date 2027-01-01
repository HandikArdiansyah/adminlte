<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$user = MemberService::ensureMemberNumber($user);          // pengaman: anggota aktif selalu punya nomor
$number = $user['member_number'];

// Ganti QR: token baru, QR lama (mis. kartu yang sudah dicetak/bocor) langsung tidak berlaku
if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'regenerate_qr' && $number) {
        UserRepository::regenerateVerifyToken((int) $user['id']);
        LogService::log('QR_REGENERATED', null, (int) $user['id']);
        flash('success', 'Your QR code has been replaced. Previously printed cards will no longer verify.');
    }
    if (($_POST['action'] ?? '') === 'theme' && XpService::setStyle($user, 'card_theme', (string) ($_POST['theme'] ?? ''))) {
        flash('success', 'Card theme saved.');
    }
    redirect('member-card.php');
}

$gold  = XpService::atLeast($user['tier'], 'gold');
$theme = $gold ? XpService::profile((int) $user['id'])['card_theme'] : 'blue';
$band  = XpService::THEMES[$theme] ?? XpService::THEMES['blue'];

// QR berisi token acak (bukan nomor anggota): nomor berurutan mudah ditebak orang lain
$token     = $number ? UserRepository::ensureVerifyToken((int) $user['id']) : null;
$verifyUrl = $token ? app_url('verify.php?t=' . $token) : null;
$qrSvg     = $verifyUrl ? QrService::svg($verifyUrl, 'QR code to verify membership card ' . $number) : '';
$avatarUrl = 'uploads/profile/' . rawurlencode($user['avatar'] ?: 'default.jpg');

$pageTitle  = 'Member Card';
$activePage = 'card';
$extraHead  = <<<'HTML'
    <style>
      /* Semua ukuran memakai satuan --u: layar maks. 1,6mm (menyusut di layar sempit), cetak 1mm (ukuran kartu ID asli 85,6 x 54 mm) */
      .member-card { --u: min(1.6mm, calc((100vw - 48px) / 85.6)); width: calc(85.6 * var(--u)); height: calc(54 * var(--u)); margin: 0 auto;
        border-radius: calc(3.5 * var(--u)); overflow: hidden; position: relative; background: #fff; color: #1b2a41;
        box-shadow: 0 .5rem 1.5rem rgba(0,0,0,.2); border: 1px solid #d0d7e2; font-family: inherit; }
      .member-card, .member-card * { box-sizing: border-box; }
      .member-card .mc-band { height: calc(10 * var(--u)); background: linear-gradient(90deg, #3c45a5, #5865f2); color: #fff;
        display: flex; align-items: center; justify-content: space-between; padding: 0 calc(4 * var(--u));
        -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .member-card .mc-band strong { font-size: calc(4 * var(--u)); letter-spacing: .04em; }
      .member-card .mc-band span { font-size: calc(2.4 * var(--u)); opacity: .9; text-transform: uppercase; letter-spacing: .08em; }
      .member-card .mc-body { display: flex; align-items: flex-start; gap: calc(3 * var(--u)); padding: calc(4 * var(--u)); height: calc(44 * var(--u)); }
      .member-card .mc-photo { width: calc(18 * var(--u)); height: calc(23 * var(--u)); object-fit: cover; border-radius: calc(1.5 * var(--u)); border: 1px solid #d0d7e2; flex: none; }
      .member-card .mc-info { flex: 1 1 0; min-width: 0; }
      .member-card .mc-name { font-size: calc(4 * var(--u)); font-weight: 700; line-height: 1.2; overflow-wrap: break-word; margin: 0;
        display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; line-clamp: 3; overflow: hidden; }   /* nama panjang maksimal 3 baris */
      .member-card .mc-no { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: calc(3.3 * var(--u)); font-weight: 600; margin-top: calc(2 * var(--u)); white-space: nowrap; }
      .member-card .mc-meta { font-size: calc(2.7 * var(--u)); color: #4a5a73; margin-top: calc(2 * var(--u)); line-height: 1.5; }
      .member-card .mc-qr { width: calc(21 * var(--u)); flex: none; text-align: center; }
      .member-card .mc-qr svg { width: 100%; height: auto; display: block; }
      .member-card .mc-qr small { display: block; font-size: calc(2.1 * var(--u)); color: #4a5a73; margin-top: calc(.5 * var(--u)); }
      @media print {
        @page { margin: 12mm; }
        /* Cetak HANYA kartu, tidak bergantung pada tata letak AdminLTE. Pada kertas portrait lebar halaman < 992px sehingga
           AdminLTE memakai tata letak ponsel dengan lapisan abu-abu (.sidebar-overlay) yang bisa menutupi kartu. */
        html, body, body.bg-body-tertiary { background: #fff !important; }     /* .bg-body-tertiary (Bootstrap) memakai !important */
        .app-header, .app-sidebar, .app-footer, .app-content-header, .sidebar-overlay, .no-print { display: none !important; }
        body * { visibility: hidden !important; }
        .member-card, .member-card * { visibility: visible !important; }
        .member-card { --u: 1mm; position: fixed; left: 0; top: 0; margin: 0; box-shadow: none; }
      }
    </style>
HTML;
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">Member Card</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Member Card</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?= flash_render() ?>
<?php if (!$number): ?>
            <div class="alert alert-info">Your membership card will be available once your account has been activated.</div>
<?php else: ?>
            <div class="member-card" id="memberCard">
              <div class="mc-band" style="background: linear-gradient(90deg, <?= $band[0] ?>, <?= $band[1] ?>); -webkit-print-color-adjust: exact; print-color-adjust: exact"><strong>Nexa</strong><span>Membership card</span></div>
              <div class="mc-body">
                <img class="mc-photo" src="<?= e($avatarUrl) ?>" alt="Photo of <?= e($user['nama_lengkap']) ?>">
                <div class="mc-info">
                  <p class="mc-name" title="<?= e($user['nama_lengkap']) ?>"><?= e($user['nama_lengkap']) ?></p>
                  <div class="mc-no"><?= e($number) ?></div>
                  <div class="mc-meta">
                    <?= e(tier_label($user['tier'])) ?> member<br>
                    Member since <?= e(format_month_year($user['joined_at'])) ?>
                  </div>
                </div>
                <div class="mc-qr">
                  <?= $qrSvg ?>
                  <small>Scan to verify</small>
                </div>
              </div>
            </div>
            <div class="text-center mt-4 no-print">
<?php if ($gold): ?>
              <form method="post" action="member-card.php" class="d-inline-flex gap-2 mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="theme">
                <select name="theme" class="form-select" aria-label="Card theme">
<?php foreach (XpService::THEMES as $k => $v): ?>                  <option value="<?= $k ?>"<?= $k === $theme ? ' selected' : '' ?>><?= ucfirst($k) ?></option>
<?php endforeach; ?>
                </select><button class="btn btn-outline-primary">Apply theme</button></form><br>
<?php endif; ?>
              <button type="button" class="btn btn-primary" id="printCard"><i class="bi bi-printer"></i> Print / Save as PDF</button>
              <p class="text-muted small mt-2 mb-2">
                The QR code opens a public page showing only your name, status, and join date.<br>
                To save as PDF, choose "Save as PDF" as the printer in the print dialog.
              </p>
              <form action="member-card.php" method="post" class="d-inline" id="regenForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="regenerate_qr">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat"></i> Replace QR code</button>
              </form>
            </div>
<?php endif; ?>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
    <script>
      var b = document.getElementById('printCard');
      if (b) { b.addEventListener('click', function () { window.print(); }); }
      var f = document.getElementById('regenForm');
      if (f) { f.addEventListener('submit', function (ev) {
        if (!confirm('Replace your QR code? Cards that were already printed or shared will stop verifying.')) { ev.preventDefault(); }
      }); }
    </script>
  </body>
</html>
