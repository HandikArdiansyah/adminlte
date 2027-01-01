<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$about = AboutRepository::get((int) $user['id']);
$completeness = MemberService::completeness($user, $about);

$pageTitle  = 'Profile';
$activePage = 'profile';
$extraHead  = '    <link rel="stylesheet" href="' . asset('css/portal-forms.css') . '" />' . "\n";
$avatarUrl  = 'uploads/profile/' . rawurlencode($user['avatar'] ?: 'default.jpg');
$statusBadge = ['pending' => 'warning', 'active' => 'success', 'inactive' => 'secondary'][$user['status']] ?? 'secondary';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">Profile</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Profile</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?= flash_render() ?>

            <div class="card mb-3 overflow-hidden border-0 shadow-sm">
              <div class="pf-banner"></div>
              <div class="card-body pt-0">
                <div class="d-flex flex-wrap align-items-start gap-3 pf-profile-top">
                  <div class="pf-avatar" id="avatarPicker" role="button" tabindex="0" aria-label="Upload profile photo">
                    <img src="<?= e($avatarUrl) ?>" alt="Profile photo of <?= e($user['nama_lengkap']) ?>">
                    <div class="pf-avatar-ov"><i class="bi bi-camera-fill"></i><span>Upload photo</span></div>
                  </div>
                  <form id="uploadForm" action="avatar-upload.php" method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="file" id="fileInput" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                  </form>
                  <div class="flex-grow-1" style="min-width: 12rem">
                    <h2 class="h4 mb-0"><?= e($user['nama_lengkap']) ?></h2>
                    <div class="text-muted">@<?= e($user['username']) ?></div>
                    <div class="mt-2 d-flex flex-wrap gap-1">
                      <span class="badge text-bg-dark"><?= e(ucfirst($user['role'])) ?></span>
                      <span class="badge text-bg-<?= $statusBadge ?>"><?= e(ucfirst($user['status'])) ?></span>
<?php if ($user['role'] !== 'admin'): ?>
                      <span class="badge text-bg-primary"><?= e(tier_label($user['tier'])) ?> tier</span>
<?php endif; ?>
                    </div>
                  </div>
                  <div class="d-flex flex-wrap gap-2">
                    <a href="profile-edit.php" class="btn btn-primary"><i class="bi bi-pencil-square"></i> Edit Profile</a>
<?php if ($user['member_number']): ?>
                    <a href="member-card.php" class="btn btn-outline-primary"><i class="bi bi-person-badge"></i> Member Card</a>
<?php endif; ?>
                    <form action="logout.php" method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-left"></i> Logout</button>
                    </form>
                  </div>
                </div>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-lg-7">
                <div class="card h-100 shadow-sm">
                  <div class="card-header"><h5 class="pf-card-title">Details</h5></div>
                  <div class="card-body">
                    <dl class="pf-dl mt-0">
                      <dt>Username</dt><dd><?= e($user['username']) ?></dd>
                      <dt>Email</dt><dd><?= e($user['email']) ?></dd>
                      <dt>Phone</dt><dd><?= e($user['no_hp']) ?: '–' ?></dd>
                      <dt>Address</dt><dd><?= e($user['alamat']) ?: '–' ?></dd>
                      <dt>Role</dt><dd><?= e(ucfirst($user['role'])) ?></dd>
<?php if ($user['member_number']): ?>
                      <dt>Member no.</dt><dd><code><?= e($user['member_number']) ?></code></dd>
<?php endif; ?>
                      <dt>Tier</dt><dd><?= e(tier_label($user['tier'])) ?></dd>
<?php if ($user['role'] !== 'admin'): ?>
                      <dt>Experience</dt><dd><?= e(XpService::progress((int) $user['id'])) ?></dd>
<?php endif; ?>
                      <dt>Member since</dt><dd><?= e(format_month_year($user['joined_at'])) ?></dd>
                    </dl>
                  </div>
                </div>
              </div>

              <div class="col-lg-5">
                <div class="card mb-3 shadow-sm">
                  <div class="card-header"><h5 class="pf-card-title">Profile completeness</h5></div>
                  <div class="card-body">
                    <div class="d-flex justify-content-between small mb-1">
                      <span>Profile completeness</span><strong><?= (int) $completeness['percent'] ?>%</strong>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Profile completeness" aria-valuenow="<?= (int) $completeness['percent'] ?>" aria-valuemin="0" aria-valuemax="100" style="height: .6rem">
                      <div class="progress-bar" style="width: <?= (int) $completeness['percent'] ?>%"></div>
                    </div>
<?php if ($completeness['missing']): ?>
                    <div class="form-text mt-2">Still missing: <?= e(implode(', ', $completeness['missing'])) ?></div>
<?php else: ?>
                    <div class="form-text mt-2 text-success"><i class="bi bi-check-circle-fill"></i> Your profile is complete.</div>
<?php endif; ?>
                  </div>
                </div>
<?php if ($user['role'] !== 'admin'): ?>
                <div class="card pf-danger shadow-sm">
                  <div class="card-header"><h5 class="pf-card-title text-danger">Danger zone</h5></div>
                  <div class="card-body">
                    <p class="small text-muted">Deleting your account removes your profile, About section, and photo permanently. This cannot be undone.</p>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#konfirmasiHapusModal">Delete Account</button>
                  </div>
                </div>
<?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>

<?php if ($user['role'] !== 'admin'): ?>
    <div class="modal fade" id="konfirmasiHapusModal" tabindex="-1" aria-labelledby="konfirmasiHapusLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="konfirmasiHapusLabel">Confirm Account Deletion</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            Are you sure you want to delete your account? This action cannot be undone, and all data (profile, About, photo) will be lost.
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <form action="account-delete.php" method="POST" class="d-inline">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-danger">Yes, Delete Account</button>
            </form>
          </div>
        </div>
      </div>
    </div>
<?php endif; ?>

<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
    <script>
      (function () {
        var picker = document.getElementById('avatarPicker');
        var input  = document.getElementById('fileInput');
        picker.addEventListener('click', function () { input.click(); });
        picker.addEventListener('keydown', function (ev) {
          if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); input.click(); }
        });
        input.addEventListener('change', function () {
          if (input.files.length) { document.getElementById('uploadForm').submit(); }
        });
      })();
    </script>
  </body>
</html>
