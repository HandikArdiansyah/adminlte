<?php
require __DIR__ . '/../src/bootstrap.php';

attempt_remember_login();
if (!empty($_SESSION['login'])) {
    redirect('dashboard.php');
}

if (is_post()) {
    csrf_check();
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));

    if ($msg = validate_email_address($email)) {
        flash('danger', $msg);
        remember_old_input(['email']);
        redirect('forgot-password.php');
    }
    PasswordService::requestReset($email);
    // Pesan sama untuk email terdaftar maupun tidak (AC-25)
    flash('success', 'If an account exists for that email address, we have sent a password reset link. It is valid for 60 minutes.');
    redirect('forgot-password.php');
}

$pageTitle = 'Forgot password';
$aside = [
    'heading' => 'Forgot your password?',
    'lead'    => 'It happens. Tell us your email and we will send you a link to choose a new one.',
    'items'   => [
        ['link-45deg', 'One-time link', 'The link works once and expires after 60 minutes.'],
        ['box-arrow-right', 'Signed out everywhere', 'After a reset, all devices must sign in again.'],
    ],
    'foot' => '<a href="index.php">&larr; Back to sign in</a>',
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
              <h2 class="pf-title">Reset your password</h2>
              <p class="pf-lead">Enter the email address you registered with.</p>
              <?= flash_render() ?>
              <form action="forgot-password.php" method="post">
                <?= csrf_field() ?>
                <div class="form-floating mb-3">
                  <input id="forgotEmail" name="email" type="email" class="form-control" value="<?= e(old('email')) ?>" maxlength="100" placeholder="Email" autocomplete="email" required autofocus />
                  <label for="forgotEmail">Email</label>
                </div>
                <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Send reset link</button></div>
                <p class="text-center mt-3 mb-0 d-md-none"><a href="index.php">Back to sign in</a></p>
              </form>
<?php include VIEWS_PATH . '/layout/auth-end.php';
