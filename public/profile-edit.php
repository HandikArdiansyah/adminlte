<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();

if (is_post()) {
    csrf_check();

    [$data, $errors] = validate_profile_fields($_POST);

    if ($errors) {
        foreach ($errors as $msg) {
            flash('danger', $msg);
        }
        remember_old_input(['nama_lengkap', 'alamat', 'no_hp']);
        redirect('profile-edit.php');
    }

    UserRepository::updateProfile((int) $user['id'], $data['nama_lengkap'], $data['alamat'], $data['no_hp'], isset($_POST['show_phone']), isset($_POST['show_address']));
    LogService::log('UPDATE_PROFILE', null, (int) $user['id']);
    flash('success', 'Profile updated successfully.');
    redirect('profile.php');
}

$pageTitle = 'Edit Profile';
$bodyClass = 'bg-body-secondary';
$extraHead = '    <link rel="stylesheet" href="' . asset('css/portal-forms.css') . '" />' . "\n";
$avatarUrl = 'uploads/profile/' . rawurlencode($user['avatar'] ?: 'default.jpg');
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="pf-page">
    <div class="pf-wrap" style="width: min(860px, 94vw)">
      <div class="card pf-card">
        <div class="pf-head">
          <img src="<?= e($avatarUrl) ?>" alt="Profile photo of <?= e($user['nama_lengkap']) ?>">
          <div>
            <div class="pf-name"><?= e($user['nama_lengkap']) ?></div>
            <div class="pf-meta">@<?= e($user['username']) ?><?= $user['member_number'] ? ' · ' . e($user['member_number']) : '' ?></div>
          </div>
        </div>
        <div class="pf-main">
          <h1 class="pf-title">Edit profile</h1>
          <?= flash_render() ?>
          <form action="profile-edit.php" method="POST">
            <?= csrf_field() ?>

            <div class="pf-section">Personal information</div>
            <div class="row g-3">
              <div class="col-sm-6">
                <div class="form-floating">
                  <input id="editFullName" name="nama_lengkap" type="text" class="form-control" value="<?= e(old('nama_lengkap', $user['nama_lengkap'])) ?>" maxlength="100" placeholder="Full name" autocomplete="name" required />
                  <label for="editFullName">Full name</label>
                </div>
              </div>
              <div class="col-sm-6">
                <div class="form-floating">
                  <input id="editPhone" name="no_hp" type="tel" class="form-control" value="<?= e(old('no_hp', $user['no_hp'] ?? '')) ?>" inputmode="numeric" placeholder="Phone number" autocomplete="tel" />
                  <label for="editPhone">Phone number</label>
                </div>
              </div>
              <div class="col-12">
                <div class="form-floating">
                  <input id="editAddress" name="alamat" type="text" class="form-control" value="<?= e(old('alamat', $user['alamat'] ?? '')) ?>" maxlength="255" placeholder="Address" autocomplete="street-address" required />
                  <label for="editAddress">Address</label>
                </div>
              </div>
            </div>

            <div class="pf-section">Account (cannot be changed)</div>
            <div class="row g-3">
              <div class="col-sm-6">
                <div class="form-floating">
                  <input id="editUsername" type="text" class="form-control" value="<?= e($user['username']) ?>" placeholder="Username" readonly />
                  <label for="editUsername">Username</label>
                </div>
              </div>
              <div class="col-sm-6">
                <div class="form-floating">
                  <input id="editEmail" type="email" class="form-control" value="<?= e($user['email']) ?>" placeholder="Email" readonly />
                  <label for="editEmail">Email</label>
                </div>
              </div>
            </div>

            <div class="pf-section">Directory privacy</div>
            <p class="text-muted small mb-2">Other members can find you in the member directory. Choose which contact details they can see.</p>
            <div class="row g-3">
              <div class="col-sm-6">
                <div class="form-check form-switch pf-switch">
                  <input class="form-check-input" type="checkbox" role="switch" name="show_phone" value="1" id="showPhone"<?= (int) $user['show_phone'] === 1 ? ' checked' : '' ?>>
                  <label class="form-check-label" for="showPhone">Show my phone number<small>Visible to other members in the directory</small></label>
                </div>
              </div>
              <div class="col-sm-6">
                <div class="form-check form-switch pf-switch">
                  <input class="form-check-input" type="checkbox" role="switch" name="show_address" value="1" id="showAddress"<?= (int) $user['show_address'] === 1 ? ' checked' : '' ?>>
                  <label class="form-check-label" for="showAddress">Show my address<small>Visible to other members in the directory</small></label>
                </div>
              </div>
            </div>

            <div class="pf-actions">
              <span class="text-muted small">To change your password or manage two-step verification, go to <a href="security.php">Security</a>.</span>
              <span class="d-flex gap-2">
                <a href="profile.php" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary px-4">Save changes</button>
              </span>
            </div>
          </form>
        </div>
      </div>
    </div>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
