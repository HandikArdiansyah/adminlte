<?php
require __DIR__ . '/../src/bootstrap.php';

attempt_remember_login();
if (!empty($_SESSION['login'])) {
    redirect('dashboard.php');
}

if (is_post()) {
    csrf_check();

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);
    $ip       = client_ip();
    $key      = mb_substr('u:' . mb_strtolower($username), 0, 255);

    // Pembatasan percobaan login (SEC-14): 5 gagal/15 menit per akun+IP, atau 20 per IP
    if (LogService::countRecent('LOGIN_FAILED', 15, $ip, $key) >= 5 || LogService::countRecent('LOGIN_FAILED', 15, $ip) >= 20) {
        flash('danger', 'Too many failed attempts. Please try again in 15 minutes.');
        remember_old_input(['username']);
        redirect('index.php');
    }

    $user = UserRepository::findForLogin($username);

    // Hash pura-pura agar waktu respons sama baik username ada maupun tidak
    $dummyHash = '$2y$10$1D13e4WiTQQCRL7kR5RlauAPZSer48diBBPEmvofGOqjfoCnfW9w6';
    $valid = password_verify($password, $user['password_hash'] ?? $dummyHash) && $user !== null;

    if (!$valid) {
        LogService::log('LOGIN_FAILED', $key, $user ? (int) $user['id'] : null);
        flash('danger', 'Incorrect username or password.');          // satu pesan umum (AC-02)
        remember_old_input(['username']);
        redirect('index.php');
    }

    // Password benar. Periksa status akun sebelum login selesai.
    if ($user['status'] === 'inactive') {
        LogService::log('LOGIN_DENIED', 'inactive', (int) $user['id']);
        flash('danger', 'Your account has been deactivated. Please contact an administrator.');
        redirect('index.php');
    }
    if (empty($user['email_verified_at'])) {
        session_regenerate_id(true);
        $_SESSION['verify_email_user'] = (int) $user['id'];
        [$type, $msg] = OtpService::issueAndSend($user, 'register');
        flash($type, $msg);
        redirect('verify-email.php');
    }
    if ($user['status'] === 'pending') {
        LogService::log('LOGIN_DENIED', 'pending', (int) $user['id']);
        flash('info', 'Your email is verified. Your account is awaiting administrator approval.');
        redirect('index.php');
    }

    // Akun aktif. Verifikasi dua langkah: kirim kode dulu, login baru selesai setelah kode benar.
    if ((int) $user['two_step_enabled'] === 1) {
        [$type, $msg] = OtpService::issueAndSend($user, 'login');
        if ($type === 'danger') {
            flash($type, $msg);                        // email gagal terkirim: belum login, akun tidak rusak (AC-46)
            redirect('index.php');
        }
        session_regenerate_id(true);
        $_SESSION['pending_2sv'] = ['user_id' => (int) $user['id'], 'remember' => $remember, 'expires' => time() + PENDING_STEP_SECONDS];
        flash($type, $msg);
        redirect('verify-login.php');
    }

    login_user($user, $remember);
    redirect('dashboard.php');
}

$pageTitle = 'Sign in';
$aside = [
    'heading' => 'Welcome back',
    'lead'    => 'Sign in to manage your profile, membership card, and security settings in one place.',
    'items'   => [
        ['person-badge', 'Digital member card', 'Your card with a QR code, always at hand.'],
        ['people', 'Member directory', 'Find other members; you choose what they can see.'],
        ['shield-lock', 'Secure by design', 'Two-step verification and a list of signed-in devices.'],
    ],
    'foot' => 'New here? <a href="register.php">Create an account</a>',
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
              <h2 class="pf-title">Sign in</h2>
              <p class="pf-lead">Enter your username and password to continue.</p>
              <?= flash_render() ?>
              <form action="index.php" method="post">
                <?= csrf_field() ?>
                <div class="form-floating mb-3">
                  <input id="loginusername" name="username" type="text" class="form-control" value="<?= e(old('username')) ?>" placeholder="Username" autocomplete="username" required autofocus />
                  <label for="loginusername">Username</label>
                </div>
                <div class="input-group pf-pw mb-3">
                  <div class="form-floating">
                    <input id="loginPassword" name="password" type="password" class="form-control" placeholder="Password" autocomplete="current-password" required />
                    <label for="loginPassword">Password</label>
                  </div>
                  <button type="button" class="btn btn-outline-secondary" data-toggle-password="loginPassword" aria-pressed="false">
                    <i class="bi bi-eye"></i><span class="visually-hidden">Show password</span>
                  </button>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                  <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" />
                    <label class="form-check-label" for="remember">Remember me</label>
                  </div>
                  <a href="forgot-password.php">Forgot password?</a>
                </div>
                <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Sign in</button></div>
                <p class="text-center mt-3 mb-0 d-md-none">New here? <a href="register.php">Create an account</a></p>
              </form>
<?php include VIEWS_PATH . '/layout/auth-end.php';
