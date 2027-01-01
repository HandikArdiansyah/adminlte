<?php
require __DIR__ . '/../src/bootstrap.php';

// Halaman ini hanya untuk akun yang baru mendaftar / belum memverifikasi email (state dari sesi)
$uid  = (int) ($_SESSION['verify_email_user'] ?? 0);
$user = $uid ? UserRepository::findById($uid) : null;
if (!$user || !empty($user['email_verified_at'])) {
    unset($_SESSION['verify_email_user']);
    redirect('index.php');
}

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'verify');

    if ($action === 'resend') {
        [$type, $msg] = OtpService::issueAndSend($user, 'register');
        flash($type, $msg);
        redirect('verify-email.php');
    }

    $result = OtpService::verify($uid, 'register', trim((string) ($_POST['code'] ?? '')));
    if ($result === 'ok') {
        UserRepository::markEmailVerified($uid);
        LogService::log('EMAIL_VERIFIED', null, $uid);
        unset($_SESSION['verify_email_user']);
        flash('success', 'Email verified. Your account is now awaiting administrator approval; you can sign in once it is approved.');
        redirect('index.php');
    }
    LogService::log('CODE_FAILED', 'register:' . $result, $uid);
    flash('danger', OtpService::errorMessage($result));
    redirect('verify-email.php');
}

$pageTitle = 'Verify email';
$aside = [
    'heading' => 'Check your inbox',
    'lead'    => 'We sent a 6-digit code to confirm that this email address is yours.',
    'items'   => [
        ['clock-history', 'Valid for 10 minutes', 'After that you can request a new code.'],
        ['1-circle', 'One-time use', 'Each code works once, and only the newest code is valid.'],
        ['arrow-repeat', 'Did not arrive?', 'Check spam, or request a new code after a minute.'],
    ],
    'foot' => '<a href="index.php">&larr; Back to sign in</a>',
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
              <h2 class="pf-title">Verify your email</h2>
              <p class="pf-lead">Enter the 6-digit code sent to <strong><?= e(OtpService::maskEmail($user['email'])) ?></strong>.</p>
              <?= flash_render() ?>
              <form action="verify-email.php" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <div class="form-floating mb-3">
                  <input id="code" name="code" type="text" class="form-control pf-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus />
                  <label for="code">6-digit code</label>
                </div>
                <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Verify email</button></div>
              </form>
              <form action="verify-email.php" method="post" class="pf-links">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="btn btn-link">Send a new code</button>
                <a href="index.php" class="d-md-none">Back to sign in</a>
              </form>
<?php include VIEWS_PATH . '/layout/auth-end.php';
