<?php
require __DIR__ . '/../src/bootstrap.php';

header('Referrer-Policy: no-referrer');          // token ada di URL: jangan bocor lewat header Referer

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$valid = PasswordService::findUserId($token) !== null;

if (is_post()) {
    csrf_check();
    $new     = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if ($msg = validate_new_password($new)) {
        flash('danger', $msg);
    } elseif ($new !== $confirm) {
        flash('danger', 'The password confirmation does not match.');
    } elseif (!PasswordService::reset($token, $new)) {             // token sekali pakai / kedaluwarsa (AC-24)
        flash('danger', 'This reset link is invalid or has expired. Please request a new one.');
        redirect('forgot-password.php');
    } else {
        flash('success', 'Your password has been updated. Please sign in with your new password.');
        redirect('index.php');
    }
    redirect('reset-password.php?token=' . rawurlencode($token));
}

$pageTitle = 'Reset password';
$aside = [
    'heading' => 'Choose a new password',
    'lead'    => 'Pick something you do not use anywhere else.',
    'items'   => [
        ['rulers', 'At least 8 characters', 'Longer is better; a short phrase works well.'],
        ['box-arrow-right', 'Signed out everywhere', 'All devices will need to sign in again.'],
    ],
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
<?php if (!$valid): ?>
              <div class="pf-state">
                <div class="pf-state-ico text-warning"><i class="bi bi-exclamation-triangle"></i></div>
                <h2>This link is invalid or has expired</h2>
                <p class="text-muted mb-3">Reset links work once and expire after 60 minutes.</p>
                <?= flash_render() ?>
                <a href="forgot-password.php" class="btn btn-primary">Request a new link</a>
              </div>
<?php else: ?>
              <h2 class="pf-title">Set a new password</h2>
              <p class="pf-lead">Enter and confirm your new password.</p>
              <?= flash_render() ?>
              <form action="reset-password.php" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="input-group pf-pw">
                  <div class="form-floating">
                    <input id="newPassword" name="password" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" placeholder="New password" required autofocus />
                    <label for="newPassword">New password (minimum 8 characters)</label>
                  </div>
                  <button type="button" class="btn btn-outline-secondary" data-toggle-password="newPassword" aria-pressed="false">
                    <i class="bi bi-eye"></i><span class="visually-hidden">Show password</span>
                  </button>
                </div>
                <div class="pf-strength" data-strength-for="newPassword" aria-live="polite">
                  <div class="pf-bars"><i></i><i></i><i></i><i></i></div>
                  <small></small>
                </div>
                <div class="form-floating my-3">
                  <input id="confirmPassword" name="password_confirm" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" placeholder="Confirm password" required />
                  <label for="confirmPassword">Confirm new password</label>
                </div>
                <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Update password</button></div>
              </form>
<?php endif; ?>
<?php include VIEWS_PATH . '/layout/auth-end.php';
