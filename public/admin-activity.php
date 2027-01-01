<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_role('admin');      // hanya dibaca admin (ADM-03)

$str   = fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$query = ['q' => mb_substr($str('q'), 0, 100), 'action' => mb_substr($str('action'), 0, 50)];
$total = AdminRepository::countLogs($query);
$pages = max(1, (int) ceil($total / 50));
$page  = min(max(1, (int) $str('page')), $pages);
$logs  = AdminRepository::logs($query, 50, ($page - 1) * 50);
$self  = 'admin-activity.php';

$pageTitle  = 'Activity Log';
$activePage = 'activity';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Activity Log</h3></div></div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="card">
              <div class="card-header">
                <form method="get" class="row g-2">
                  <div class="col-md-6"><input type="search" name="q" class="form-control" placeholder="Username, description, or IP" aria-label="Search log" value="<?= e($query['q']) ?>"></div>
                  <div class="col-md-3">
                    <select name="action" class="form-select" aria-label="Filter by action">
                      <option value="">All actions</option>
<?php foreach (AdminRepository::actions() as $a): ?>
                      <option<?= $query['action'] === $a ? ' selected' : '' ?>><?= e($a) ?></option>
<?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary">Filter</button><a class="btn btn-outline-secondary" href="<?= $self ?>">Reset</a></div>
                </form>
                <div class="text-secondary small mt-2"><?= $total ?> entr<?= $total === 1 ? 'y' : 'ies' ?></div>
              </div>
              <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                  <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th>IP address</th></tr></thead>
                  <tbody>
<?php foreach ($logs as $l): ?>
                    <tr>
                      <td class="text-nowrap"><?= e($l['created_at']) ?></td>
                      <td><?= e($l['username'] ?? '–') ?></td>
                      <td><code><?= e($l['action']) ?></code></td>
                      <td class="text-break"><?= e($l['description']) ?></td>
                      <td><?= e($l['ip_address']) ?></td>
                    </tr>
<?php endforeach; ?>
<?php if (!$logs): ?>
                    <tr><td colspan="5" class="text-center text-secondary py-4">No entries match these filters.</td></tr>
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
