<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_role('admin');                        // member -> 403 (AC-23)

$str = fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$query = [
    'q'      => mb_substr($str('q'), 0, 100),
    'status' => in_array($str('status'), ['pending', 'active', 'inactive'], true) ? $str('status') : '',
    'tier'   => in_array($str('tier'), array_keys(XpService::TIERS), true) ? $str('tier') : '',
];
$page = max(1, (int) $str('page'));
$back = 'admin-members.php?' . http_build_query($query + ['page' => $page]);

// Ekspor CSV sesuai filter aktif (AC-33); tanpa password/hash/token
if ($str('export') === 'csv') {
    LogService::log('EXPORT_MEMBERS', http_build_query($query), (int) $user['id']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="members-' . date('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    $out  = fopen('php://output', 'w');
    // cegah formula injection saat dibuka di Excel
    $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    $cols = ['member_number', 'nama_lengkap', 'username', 'email', 'no_hp', 'alamat', 'role', 'status', 'tier', 'joined_at', 'created_at'];
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $cols, ',', '"', '');
    foreach (AdminRepository::members($query) as $row) {
        fputcsv($out, array_map(fn ($c) => $safe($row[$c]), $cols), ',', '"', '');
    }
    exit;
}

if (is_post()) {
    csrf_check();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $action   = (string) ($_POST['action'] ?? '');
    $err = MemberService::changeStatus($user, $targetId, $action);
    if ($err) {
        flash('danger', $err);
    } else {
        flash('success', 'Member updated.');
    }
    redirect($back);
}

// Akun yang diaktifkan sebelum Tahap 5 belum punya nomor anggota: isi otomatis (idempotent)
$filled = MemberService::backfillMemberNumbers();
if ($filled > 0) {
    flash('info', $filled . ' existing member' . ($filled === 1 ? '' : 's') . ' received a member number.');
}

$total   = AdminRepository::countMembers($query);
$pages   = max(1, (int) ceil($total / 20));
$page    = min($page, $pages);
$members = AdminRepository::members($query, 20, ($page - 1) * 20);
$self    = 'admin-members.php';

$pageTitle  = 'Members';
$activePage = 'members';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">Members</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Members</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?= flash_render() ?>
            <div class="card">
              <div class="card-header">
                <h5 class="mb-3">Registered accounts</h5>
                <form method="get" class="row g-2">
                  <div class="col-md-5"><input type="search" name="q" class="form-control" placeholder="Name, username, email, or member number" aria-label="Search members" value="<?= e($query['q']) ?>"></div>
<?php foreach (['status' => ['All statuses', ['pending' => 'Pending', 'active' => 'Active', 'inactive' => 'Inactive']], 'tier' => ['All tiers', ['bronze' => 'Bronze', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum']]] as $name => [$all, $opts]): ?>
                  <div class="col-6 col-md-2">
                    <select name="<?= $name ?>" class="form-select" aria-label="Filter by <?= $name ?>">
                      <option value=""><?= $all ?></option>
<?php foreach ($opts as $v => $l): ?>
                      <option value="<?= $v ?>"<?= $query[$name] === $v ? ' selected' : '' ?>><?= $l ?></option>
<?php endforeach; ?>
                    </select>
                  </div>
<?php endforeach; ?>
                  <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary">Filter</button>
                    <a class="btn btn-outline-secondary" href="admin-members.php">Reset</a>
                    <a class="btn btn-outline-success ms-auto" href="<?= e('admin-members.php?' . http_build_query($query + ['export' => 'csv'])) ?>">Export CSV</a>
                  </div>
                </form>
                <div class="text-secondary small mt-2"><?= $total ?> account<?= $total === 1 ? '' : 's' ?></div>
              </div>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr><th>Name</th><th>Username</th><th>Email</th><th>Verified</th><th>Member no.</th><th>Status</th><th>Tier</th><th>Joined</th><th class="text-end">Actions</th></tr>
                  </thead>
                  <tbody>
<?php foreach ($members as $m):
    $badge   = ['pending' => 'warning', 'active' => 'success', 'inactive' => 'secondary'][$m['status']] ?? 'secondary';
    $isAdmin = $m['role'] === 'admin';
?>
                    <tr>
                      <td><?= e($m['nama_lengkap']) ?><?= $isAdmin ? ' <span class="badge text-bg-dark">Admin</span>' : '' ?></td>
                      <td><?= e($m['username']) ?></td>
                      <td><?= e($m['email']) ?></td>
                      <td><?= $m['email_verified_at'] ? '<span class="badge text-bg-success">Yes</span>' : '<span class="badge text-bg-secondary">No</span>' ?></td>
                      <td><?= $m['member_number'] ? '<code>' . e($m['member_number']) . '</code>' : '–' ?></td>
                      <td><span class="badge text-bg-<?= $badge ?>"><?= e(ucfirst($m['status'])) ?></span></td>
                      <td>
<?php if ($isAdmin): ?>
                        –
<?php else: ?>
                        <?= e(tier_label($m['tier'])) ?>
<?php endif; ?>
                      </td>
                      <td><?= e(format_date($m['joined_at'])) ?></td>
                      <td class="text-end">
<?php
    $actions = [];
    if (!$isAdmin) {
        if ($m['status'] === 'pending' && $m['email_verified_at']) { $actions[] = ['approve', 'Approve', 'btn-success']; }
        if ($m['status'] === 'active')   { $actions[] = ['deactivate', 'Deactivate', 'btn-outline-danger']; }
        if ($m['status'] === 'inactive') { $actions[] = ['activate', 'Reactivate', 'btn-outline-primary']; }
    }
    foreach ($actions as [$act, $label, $cls]): ?>
                        <form action="<?= e($back) ?>" method="post" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>">
                          <input type="hidden" name="action" value="<?= e($act) ?>">
                          <button type="submit" class="btn btn-sm <?= $cls ?>"><?= e($label) ?></button>
                        </form>
<?php endforeach; ?>
                      </td>
                    </tr>
<?php endforeach; ?>
<?php if (!$members): ?>
                    <tr><td colspan="9" class="text-center text-secondary py-4">No accounts match these filters.</td></tr>
<?php endif; ?>
                  </tbody>
                </table>
              </div>
<?php include VIEWS_PATH . '/layout/pager.php'; ?>
            </div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
