<?php
require __DIR__ . '/../src/bootstrap.php';
$user    = require_login();                    // hanya anggota aktif (yang bisa login) dan admin
$isAdmin = $user['role'] === 'admin';

$q       = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$perPage = 20;
$total   = UserRepository::directoryCount($q);
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$rows    = UserRepository::directory($q, $perPage, ($page - 1) * $perPage, $isAdmin);

$qs = fn (int $p) => 'directory.php?' . http_build_query(array_filter(['q' => $q, 'page' => $p > 1 ? $p : null]));

$pageTitle  = 'Member Directory';
$activePage = 'directory';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">Member Directory</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">Directory</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="card">
              <div class="card-header">
                <form action="directory.php" method="get" class="row g-2 align-items-center">
                  <div class="col-sm-8 col-md-6">
                    <input type="search" name="q" class="form-control" value="<?= e($q) ?>" maxlength="100" placeholder="Search by name" aria-label="Search by name">
                  </div>
                  <div class="col-auto"><button type="submit" class="btn btn-primary">Search</button></div>
<?php if ($q !== ''): ?>
                  <div class="col-auto"><a href="directory.php" class="btn btn-outline-secondary">Clear</a></div>
<?php endif; ?>
                </form>
              </div>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr><th>Name</th><th>Member no.</th><th>Tier</th><th>Member since</th><th>Phone</th><th>Address</th></tr>
                  </thead>
                  <tbody>
<?php foreach ($rows as $r): ?>
                    <tr>
                      <td><?= e($r['nama_lengkap']) ?></td>
                      <td><code><?= e($r['member_number'] ?? '–') ?></code></td>
                      <td><?= e(tier_label($r['tier'])) ?><?php if ($r['tier'] === 'platinum'): ?> <span class="badge text-bg-info" title="Platinum member"><i class="bi bi-gem"></i></span><?php endif; ?></td>
                      <td><?= e(format_month_year($r['joined_at'])) ?></td>
                      <td><?= e($r['phone']) ?: '–' ?></td>
                      <td><?= e($r['address']) ?: '–' ?></td>
                    </tr>
<?php endforeach; ?>
<?php if (!$rows): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4"><?= $q !== '' ? 'No members match your search.' : 'No members yet.' ?></td></tr>
<?php endif; ?>
                  </tbody>
                </table>
              </div>
              <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted">
                  <?= (int) $total ?> member<?= $total === 1 ? '' : 's' ?>.
                  <?= $isAdmin ? 'As an administrator you can see all contact details.' : 'Contact details are shown only when the member allows it.' ?>
                </small>
<?php if ($pages > 1): ?>
                <nav aria-label="Directory pages">
                  <ul class="pagination pagination-sm mb-0">
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($qs($page - 1)) ?>">Previous</a></li>
                    <li class="page-item disabled"><span class="page-link">Page <?= (int) $page ?> of <?= (int) $pages ?></span></li>
                    <li class="page-item<?= $page >= $pages ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($qs($page + 1)) ?>">Next</a></li>
                  </ul>
                </nav>
<?php endif; ?>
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
