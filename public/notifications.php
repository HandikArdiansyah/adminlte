<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];

if (is_post()) {
    csrf_check();
    AnnouncementRepository::markAllNotifications($uid);
    redirect('notifications.php');
}
if (isset($_GET['open'])) {
    redirect(AnnouncementRepository::openNotification((int) $_GET['open'], $uid) ?? 'notifications.php');
}
$items = AnnouncementRepository::notifications($uid);

$pageTitle = 'Notifications';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Notifications</h3></div></div>
        <div class="app-content">
          <div class="container-fluid" style="max-width: 860px; margin-left: 0">
            <form method="post" class="mb-2"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Mark all as read</button></form>
            <div class="list-group">
<?php foreach ($items as $n): ?>
              <a class="list-group-item list-group-item-action<?= $n['read_at'] ? '' : ' fw-bold' ?>" href="notifications.php?open=<?= (int) $n['id'] ?>">
                <?= e($n['message']) ?><br><small class="text-secondary fw-normal"><?= e($n['created_at']) ?></small>
              </a>
<?php endforeach; ?>
<?php if (!$items): ?>              <div class="list-group-item text-secondary">You have no notifications.</div>
<?php endif; ?>
            </div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
