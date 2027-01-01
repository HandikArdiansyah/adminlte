<?php
require __DIR__ . '/../src/bootstrap.php';

// Langkah kedua login (2SV). Hanya dapat diakses setelah password benar; BUKAN tanda login (AC-42).
$pending = $_SESSION['pending_2sv'] ?? null;
if (!$pending || (int) $pending['expires'] < time()) {
    if ($pending) {
        flash('warning', 'The verification step expired. Please sign in again.');
    }
    unset($_SESSION['pending_2sv']);
    redirect('index.php');
}
$uid  = (int) $pending['user_id'];
$user = UserRepository::findById($uid);
if (!$user || $user['status'] !== 'active') {
    unset($_SESSION['pending_2sv']);
    redirect('index.php');
}

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'verify');

    if ($action === 'cancel') {
        unset($_SESSION['pending_2sv']);
        redirect('index.php');
    }
    if ($action === 'resend') {
        [$type, $msg] = OtpService::issueAndSend($user, 'login');
        flash($type, $msg);
        redirect('verify-login.php');
    }

    $result = OtpService::verify($uid, 'login', trim((string) ($_POST['code'] ?? '')));
    if ($result === 'ok') {
        $remember = (bool) $pending['remember'];
        unset($_SESSION['pending_2sv']);
        login_user($user, $remember, 'LOGIN_2SV');           // regenerasi sesi, tanda login, catat perangkat (AC-43)
        redirect('dashboard.php');
    }
    LogService::log('CODE_FAILED', 'login:' . $result, $uid);
    if ($result === 'locked' || $result === 'expired') {      // kode hangus: ulangi dari login
        unset($_SESSION['pending_2sv']);
        flash('danger', OtpService::errorMessage($result) . ' Please sign in again.');
        redirect('index.php');
    }
    flash('danger', OtpService::errorMessage($result));
    redirect('verify-login.php');
}

$pageTitle = 'Two-step verification';
$aside = [
    'heading' => 'One more step',
    'lead'    => 'Two-step verification keeps your account safe even if your password is stolen.',
    'items'   => [
        ['envelope-paper', 'Code sent by email', 'We emailed a 6-digit code to your address.'],
        ['clock-history', 'Valid for 10 minutes', 'Request a new one if it expires.'],
        ['shield-check', 'Five tries per code', 'Too many wrong attempts and the code is cancelled.'],
    ],
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
              <h2 class="pf-title">Two-step verification</h2>
              <p class="pf-lead">Enter the 6-digit code sent to <strong><?= e(OtpService::maskEmail($user['email'])) ?></strong> to finish signing in.</p>
              <?= flash_render() ?>
              <form action="verify-login.php" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <div class="form-floating mb-3">
                  <input id="code" name="code" type="text" class="form-control pf-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus />
                  <label for="code">6-digit code</label>
                </div>
                <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Verify and sign in</button></div>
              </form>
              <div class="pf-links">
                <form action="verify-login.php" method="post">
                  <?= csrf_field() ?><input type="hidden" name="action" value="resend">
                  <button type="submit" class="btn btn-link">Send a new code</button>
                </form>
                <form action="verify-login.php" method="post">
                  <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
                  <button type="submit" class="btn btn-link">Cancel</button>
                </form>
              </div>
<?php include VIEWS_PATH . '/layout/auth-end.php';
