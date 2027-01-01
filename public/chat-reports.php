<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_role('admin');
if (is_post()) {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $remove = ($_POST['action'] ?? '') === 'remove';
    ChatRepository::resolveReport($id, $remove);
    LogService::log('CHAT_REPORT', '#' . $id . ($remove ? ' removed' : ' dismissed'), (int) $user['id']);
    redirect('chat-reports.php');
}
$pageTitle  = 'Reported messages';
$activePage = 'chat';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Reported messages</h3></div></div>
        <div class="app-content"><div class="container-fluid" style="max-width: 860px; margin-left: 0">
<?php foreach ($reports = ChatRepository::openReports() as $r): ?>
          <form method="post" class="card mb-3"><div class="card-body">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <small class="text-secondary">From @<?= e($r['sender'] ?? 'deleted') ?>, reported by @<?= e($r['reporter'] ?? 'deleted') ?>, <?= e($r['created_at']) ?></small>
            <?php if ($r['image']): ?><img src="chat-image.php?id=<?= (int) $r['message_id'] ?>" alt="Reported image" class="img-fluid d-block" style="max-height: 240px"><?php endif; ?>
            <p class="text-break my-2" style="white-space: pre-wrap"><?= e($r['body']) ?></p>
            <p class="mb-2">Reason: <?= e($r['reason']) ?></p>
            <button class="btn btn-sm btn-danger" name="action" value="remove">Remove message</button>
            <button class="btn btn-sm btn-outline-secondary" name="action" value="dismiss">Dismiss</button>
          </div></form>
<?php endforeach; ?>
<?php if (!$reports): ?>          <p class="text-secondary">No open reports.</p>
<?php endif; ?>
        </div></div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
