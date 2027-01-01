<?php
require __DIR__ . '/../src/bootstrap.php';

attempt_remember_login();
if (!empty($_SESSION['login'])) {
    redirect('dashboard.php');
}

if (is_post()) {
    csrf_check();

    [$data, $errors] = validate_profile_fields($_POST);
    $username = trim((string) ($_POST['username'] ?? ''));
    $email    = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors[] = 'Username must be 3–50 characters: letters, numbers, dots, underscores, or hyphens.';
    }
    if ($msg = validate_email_address($email)) {
        $errors[] = $msg;
    }
    if ($msg = validate_new_password($password)) {
        $errors[] = $msg;
    }
    if (empty($_POST['agree'])) {
        $errors[] = 'You must agree to the terms and conditions.';
    }
    if (!$errors && UserRepository::usernameExists($username)) {              // AC-04
        $errors[] = 'That username is already taken. Please choose another.';
    }
    if (!$errors && UserRepository::emailExists($email)) {
        $errors[] = 'An account with that email address already exists.';
    }

    if (!$errors) {
        try {
            $id = UserRepository::create($username, $email, password_hash($password, PASSWORD_DEFAULT), $data['nama_lengkap'], $data['alamat'], $data['no_hp']);
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() !== 1062) {      // 1062 = duplikat (username/email unik)
                throw $ex;
            }
            flash('danger', 'That username or email address is already registered.');
            remember_old_input(['nama_lengkap', 'username', 'email', 'alamat', 'no_hp']);
            redirect('register.php');
        }
        LogService::log('REGISTER', $username, $id);

        // Akun berstatus pending; belum bisa login. Kirim kode verifikasi email (ACC-02, AC-35).
        session_regenerate_id(true);
        $_SESSION['verify_email_user'] = $id;
        [$type, $msg] = OtpService::issueAndSend(UserRepository::findById($id), 'register');
        flash($type, $msg);
        redirect('verify-email.php');
    }

    foreach ($errors as $msg) {
        flash('danger', $msg);
    }
    remember_old_input(['nama_lengkap', 'username', 'email', 'alamat', 'no_hp']);
    redirect('register.php');
}

$pageTitle = 'Register';
$aside = [
    'heading' => 'Create your membership',
    'lead'    => 'Join in a minute. We verify your email, then an administrator activates your account.',
    'items'   => [
        ['envelope-check', 'Verified account', 'Confirm your email with a 6-digit code.'],
        ['qr-code', 'Digital member card', 'A card with a QR code, ready to print or save.'],
        ['shield-lock', 'You stay in control', 'Choose whether your phone and address are visible to other members.'],
    ],
    'foot' => 'Already have an account? <a href="index.php">Sign in</a>',
];
$authWidth = 1040;
include VIEWS_PATH . '/layout/auth-start.php';
?>
  <h2 class="pf-title">Register a new membership</h2>
              <?= flash_render() ?>
              <form action="register.php" method="post">
                <?= csrf_field() ?>

                <div class="pf-section">About you</div>
                <div class="row g-3">
                  <div class="col-sm-6">
                    <div class="form-floating">
                      <input id="registerFullName" name="nama_lengkap" type="text" class="form-control" value="<?= e(old('nama_lengkap')) ?>" maxlength="100" placeholder="Full name" autocomplete="name" required />
                      <label for="registerFullName">Full name</label>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="form-floating">
                      <input id="registerPhone" name="no_hp" type="tel" class="form-control" value="<?= e(old('no_hp')) ?>" inputmode="numeric" placeholder="Phone number" autocomplete="tel" />
                      <label for="registerPhone">Phone number (optional)</label>
                    </div>
                  </div>
                  <div class="col-12">
                    <div class="form-floating">
                      <input id="registerAddress" name="alamat" type="text" class="form-control" value="<?= e(old('alamat')) ?>" maxlength="255" placeholder="Address" autocomplete="street-address" required />
                      <label for="registerAddress">Address</label>
                    </div>
                  </div>
                </div>

                <div class="pf-section">Your account</div>
                <div class="row g-3">
                  <div class="col-sm-6">
                    <div class="form-floating">
                      <input id="registerUsername" name="username" type="text" class="form-control" value="<?= e(old('username')) ?>" maxlength="50" placeholder="Username" autocomplete="username" required />
                      <label for="registerUsername">Username</label>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="form-floating">
                      <input id="registerEmail" name="email" type="email" class="form-control" value="<?= e(old('email')) ?>" maxlength="100" placeholder="Email" autocomplete="email" required />
                      <label for="registerEmail">Email</label>
                    </div>
                  </div>
                  <div class="col-12">
                    <div class="input-group pf-pw">
                      <div class="form-floating">
                        <input id="registerPassword" name="password" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" placeholder="Password" required />
                        <label for="registerPassword">Password (minimum 8 characters)</label>
                      </div>
                      <button type="button" class="btn btn-outline-secondary" data-toggle-password="registerPassword" aria-pressed="false">
                        <i class="bi bi-eye"></i><span class="visually-hidden">Show password</span>
                      </button>
                    </div>
                    <div class="pf-strength" data-strength-for="registerPassword" aria-live="polite">
                      <div class="pf-bars"><i></i><i></i><i></i><i></i></div>
                      <small></small>
                    </div>
                  </div>
                </div>

                <div class="form-check mt-4">
                  <input class="form-check-input" type="checkbox" name="agree" value="1" id="agree" required />
                  <label class="form-check-label" for="agree">
                    I agree to the <a href="terms.php" target="_blank" rel="noopener">terms and conditions</a>
                  </label>
                </div>
                <div class="d-grid mt-3">
                  <button type="submit" class="btn btn-primary btn-lg">Register</button>
                </div>
                <p class="text-center mt-3 mb-0 d-md-none">Already have an account? <a href="index.php">Sign in</a></p>
              </form>
<?php include VIEWS_PATH . '/layout/auth-end.php';
