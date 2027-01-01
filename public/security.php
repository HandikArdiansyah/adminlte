<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'change_password':
            $old = (string) ($_POST['password_old'] ?? '');
            $new = (string) ($_POST['password_new'] ?? '');
            $cfm = (string) ($_POST['password_confirm'] ?? '');
            $hash = UserRepository::getPasswordHash($uid);

            if (!$hash || $old === '' || !password_verify($old, $hash)) {            // wajib password lama (AC-13)
                flash('danger', 'The current password is incorrect.');
            } elseif ($msg = validate_new_password($new)) {
                flash('danger', $msg);
            } elseif ($new !== $cfm) {
                flash('danger', 'The password confirmation does not match.');
            } else {
                UserRepository::updatePassword($uid, password_hash($new, PASSWORD_DEFAULT));
                SessionService::revokeOthers($uid);        // perangkat lain keluar + token Remember Me dicabut (AC-26)
                SessionService::rotateCurrent();           // ID sesi baru; sesi ini tetap sah
                LogService::log('CHANGE_PASSWORD', null, $uid);
                flash('success', 'Password changed. You have been signed out of all other devices.');
            }
            break;

        case 'two_step':
            $enable = ($_POST['enable'] ?? '') === '1';
            $hash   = UserRepository::getPasswordHash($uid);
            if (!$hash || !password_verify((string) ($_POST['password_old'] ?? ''), $hash)) {
                flash('danger', 'The current password is incorrect.');
            } elseif (!$enable && $user['role'] === 'admin') {                         // admin wajib 2SV (AC-44)
                flash('danger', 'Administrator accounts must keep two-step verification enabled.');
            } else {
                UserRepository::setTwoStep($uid, $enable);
                LogService::log($enable ? 'TWO_STEP_ON' : 'TWO_STEP_OFF', null, $uid);
                flash('success', $enable ? 'Two-step verification is now enabled.' : 'Two-step verification is now disabled.');
            }
            break;

        case 'revoke_device':
            if (SessionService::revoke($uid, (int) ($_POST['device_id'] ?? 0))) {
                LogService::log('DEVICE_REVOKED', null, $uid);
                flash('success', 'Device signed out.');
            } else {
                flash('danger', 'That device could not be signed out.');
            }
            break;

        case 'revoke_others':
            SessionService::revokeOthers($uid);        // AC-27
            LogService::log('DEVICES_REVOKED_ALL', null, $uid);
            flash('success', 'Signed out of all other devices.');
            break;

        default:
            flash('danger', 'Unknown action.');
    }
    redirect('security.php');
}

$devices = SessionService::listDevices($uid);

$pageTitle  = 'Security';
$activePage = 'security';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">Security</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Security</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?= flash_render() ?>
            <div class="row">
              <div class="col-lg-6">
                <div class="card mb-3 shadow-sm">
                  <h5 class="card-header"><i class="bi bi-key me-2"></i>Change password</h5>
                  <div class="card-body">
                    <form action="security.php" method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="change_password">
                      <div class="mb-3">
                        <label for="pwOld" class="form-label">Current password</label>
                        <input id="pwOld" name="password_old" type="password" class="form-control" autocomplete="current-password" required>
                      </div>
                      <div class="mb-3">
                        <label for="pwNew" class="form-label">New password (minimum 8 characters)</label>
                        <input id="pwNew" name="password_new" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
                      </div>
                      <div class="mb-3">
                        <label for="pwCfm" class="form-label">Confirm new password</label>
                        <input id="pwCfm" name="password_confirm" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
                      </div>
                      <button type="submit" class="btn btn-primary">Change password</button>
                      <p class="form-text mb-0 mt-2">You will stay signed in here and be signed out everywhere else.</p>
                    </form>
                  </div>
                </div>
              </div>

              <div class="col-lg-6">
                <div class="card mb-3 shadow-sm">
                  <h5 class="card-header"><i class="bi bi-shield-check me-2"></i>Two-step verification</h5>
                  <div class="card-body">
                    <p>
                      Status:
                      <?php if ((int) $user['two_step_enabled'] === 1): ?>
                        <span class="badge text-bg-success">Enabled</span>
                      <?php else: ?>
                        <span class="badge text-bg-secondary">Disabled</span>
                      <?php endif; ?>
                    </p>
                    <p class="text-muted">After your password, we email a 6-digit code to <strong><?= e(OtpService::maskEmail($user['email'])) ?></strong> that you must enter to finish signing in.</p>
<?php if ($user['role'] === 'admin'): ?>
                    <p class="mb-0"><em>Required for administrator accounts.</em></p>
<?php else: ?>
                    <form action="security.php" method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="two_step">
                      <input type="hidden" name="enable" value="<?= (int) $user['two_step_enabled'] === 1 ? '0' : '1' ?>">
                      <div class="mb-3">
                        <label for="pw2sv" class="form-label">Confirm with your current password</label>
                        <input id="pw2sv" name="password_old" type="password" class="form-control" autocomplete="current-password" required>
                      </div>
                      <button type="submit" class="btn <?= (int) $user['two_step_enabled'] === 1 ? 'btn-outline-danger' : 'btn-success' ?>">
                        <?= (int) $user['two_step_enabled'] === 1 ? 'Disable two-step verification' : 'Enable two-step verification' ?>
                      </button>
                    </form>
<?php endif; ?>
                  </div>
                </div>
              </div>
            </div>

            <div class="card mb-3 shadow-sm">
              <h5 class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-laptop me-2"></i>Signed-in devices</span>
                <form action="security.php" method="post" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="revoke_others">
                  <button type="submit" class="btn btn-outline-danger btn-sm">Sign out of all other devices</button>
                </form>
              </h5>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr><th>Device</th><th>IP address</th><th>Last active</th><th>Signed in</th><th></th></tr>
                  </thead>
                  <tbody>
<?php foreach ($devices as $d): ?>
                    <tr>
                      <td>
                        <?= e(describe_user_agent($d['user_agent'])) ?>
                        <?php if ($d['is_current']): ?><span class="badge text-bg-primary ms-1">This device</span><?php endif; ?>
                      </td>
                      <td><?= e($d['ip_address']) ?></td>
                      <td><?= e($d['last_seen_at']) ?></td>
                      <td><?= e($d['created_at']) ?></td>
                      <td class="text-end">
<?php if (!$d['is_current']): ?>
                        <form action="security.php" method="post" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="revoke_device">
                          <input type="hidden" name="device_id" value="<?= (int) $d['id'] ?>">
                          <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
                        </form>
<?php endif; ?>
                      </td>
                    </tr>
<?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
