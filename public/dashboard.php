<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$isAdmin = $user['role'] === 'admin';
if ($isAdmin) {
    $stats  = AdminRepository::stats();
    $growth = AdminRepository::newPerMonth();
} else {
    $me   = UserRepository::findById((int) $user['id']);
    $done = MemberService::completeness($me, AboutRepository::get((int) $user['id']) ?? []);
}

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content">
          <div class="container-fluid pt-3">
            <div class="nx-hero">
              <div>
                <h1>Hello, <?= e(strtok($user['nama_lengkap'], ' ')) ?></h1>
                <p><?= $isAdmin ? ($stats['awaiting'] ? e($stats['awaiting'] . ' account(s) waiting for your approval.') : 'No accounts are waiting for approval.') : 'Here is what is new in Nexa.' ?></p>
              </div>
<?php if ($isAdmin): ?>
              <a class="btn" href="admin-members.php?status=pending">Review accounts</a>
<?php else: ?>
              <a class="btn" href="member-card.php">Open member card</a>
<?php endif; ?>
            </div>
<?php if ($isAdmin): ?>
            <div class="nx-bento nx-admin">
<?php foreach ([['Total members', $stats['total'], 'people', 'admin-members.php'],
                ['Awaiting approval', $stats['awaiting'], 'hourglass-split', 'admin-members.php?status=pending'],
                ['Active members', $stats['active'], 'person-check', 'admin-members.php?status=active'],
                ['Average profile completeness', $stats['completeness'] . '%', 'pie-chart', 'directory.php']] as [$label, $value, $icon, $href]): ?>
                <a class="card nx-stat flex-row" href="<?= e($href) ?>">
                  <i class="bi bi-<?= $icon ?>" aria-hidden="true"></i>
                  <div><strong><?= e((string) $value) ?></strong><span><?= e($label) ?></span></div>
                </a>
<?php endforeach; ?>
            <div class="card t-chart">
              <h5 class="card-header">New members per month</h5>
              <div class="card-body">
                <div id="growth" data-points="<?= e(json_encode($growth)) ?>"></div>
                <details><summary>Show numbers</summary>
                  <table class="table table-sm w-auto mt-2">
<?php foreach ($growth as $month => $n): ?>
                    <tr><th><?= e($month) ?></th><td class="text-end"><?= $n ?></td></tr>
<?php endforeach; ?>
                  </table>
                </details>
              </div>
            </div>
            </div>
<?php else: ?>
            <div class="nx-bento nx-member">
            <div class="card t-news">
              <h5 class="card-header">Latest announcements</h5>
              <ul class="list-group list-group-flush nx-news">
<?php foreach (AnnouncementRepository::latest((int) $user['id'], false, 3) as $a): ?>
                <li class="list-group-item"><a class="<?= $a['is_read'] ? '' : 'fw-bold' ?>" href="announcements.php?id=<?= (int) $a['id'] ?>"><span><?= e($a['title']) ?></span><small class="text-secondary fw-normal"><?= e(format_date($a['published_at'])) ?></small></a></li>
<?php endforeach; ?>
                <li class="list-group-item"><a href="announcements.php">All announcements</a></li>
              </ul>
            </div>
                <div class="card t-member">
                  <h5 class="card-header">Your membership</h5>
                  <dl class="card-body row mb-0">
                    <dt class="col-5">Status</dt><dd class="col-7"><?= e(ucfirst($me['status'])) ?></dd>
                    <dt class="col-5">Tier</dt><dd class="col-7"><?= e(tier_label($me['tier'])) ?> <small class="text-secondary d-block"><?= e(XpService::progress((int) $me['id'])) ?></small></dd>
                    <dt class="col-5">Member number</dt><dd class="col-7"><?= e($me['member_number'] ?? '–') ?></dd>
                    <dt class="col-5">Joined</dt><dd class="col-7 mb-0"><?= e(format_date($me['joined_at'])) ?></dd>
                  </dl>
                  <div class="card-footer"><a href="member-card.php">Open member card</a></div>
                </div>
                <div class="card t-done">
                  <h5 class="card-header">Profile completeness: <?= $done['percent'] ?>%</h5>
                  <div class="card-body">
                    <div class="progress mb-3" role="progressbar" aria-label="Profile completeness" aria-valuenow="<?= $done['percent'] ?>" aria-valuemin="0" aria-valuemax="100">
                      <div class="progress-bar" style="width: <?= $done['percent'] ?>%"></div>
                    </div>
<?php if ($done['missing']): ?>
                    <p class="mb-2">Still missing: <?= e(implode(', ', $done['missing'])) ?>.</p>
                    <a href="profile.php" class="btn btn-primary">Complete profile</a>
<?php else: ?>
                    <p class="mb-0">Your profile is complete.</p>
<?php endif; ?>
                  </div>
                </div>
            </div>
<?php endif; ?>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
<?php if ($isAdmin): ?>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js" crossorigin="anonymous"></script>
    <script>
      const el = document.getElementById('growth');
      const points = JSON.parse(el.dataset.points);
      if (window.ApexCharts) {
        new ApexCharts(el, {
          chart: { type: 'bar', height: 280, background: 'transparent', toolbar: { show: false } },
          series: [{ name: 'New members', data: Object.values(points) }],
          xaxis: { categories: Object.keys(points) },
          yaxis: { min: 0, forceNiceScale: true, labels: { formatter: v => Math.round(v) } },
          dataLabels: { enabled: false },
          colors: ['#5865F2'],
          theme: { mode: 'light' },
          plotOptions: { bar: { borderRadius: 6, columnWidth: '45%' } }
        }).render();
      }
    </script>
<?php endif; ?>
  </body>
</html>
