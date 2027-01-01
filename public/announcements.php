<?php
require __DIR__ . '/../src/bootstrap.php';
$user    = require_login();
$isAdmin = $user['role'] === 'admin';
$uid     = (int) $user['id'];

if (is_post()) {
    $user = require_role('admin');
    csrf_check();
    $id     = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $title  = trim((string) ($_POST['title'] ?? ''));
    $body   = trim((string) ($_POST['body'] ?? ''));
    if ($action === 'toggle' && AnnouncementRepository::find($id)) {
        AnnouncementRepository::toggle($id);
        LogService::log('ANNOUNCEMENT_TOGGLE', '#' . $id, $uid);
        flash('success', 'Announcement updated.');
    } elseif ($action === 'save' && $title !== '' && $body !== '' && mb_strlen($title) <= 150 && mb_strlen($body) <= 5000) {
        if ($id > 0) {
            AnnouncementRepository::update($id, $title, $body);
        } else {
            $id = AnnouncementRepository::create($title, $body, $uid);
        }
        LogService::log('ANNOUNCEMENT_SAVE', '#' . $id . ' ' . $title, $uid);
        flash('success', 'Announcement saved.');
    } else {
        flash('danger', 'Enter a title (up to 150 characters) and a message (up to 5,000 characters).');
    }
    redirect('announcements.php');
}

$one = null;
if (isset($_GET['id'])) {
    $one = AnnouncementRepository::find((int) $_GET['id']);
    if (!$one || (!$one['is_active'] && !$isAdmin)) {
        flash('warning', 'That announcement is not available.');
        redirect('announcements.php');
    }
    AnnouncementRepository::markRead((int) $one['id'], $uid);
}
$edit = $isAdmin && isset($_GET['edit']) ? AnnouncementRepository::find((int) $_GET['edit']) : null;
$list = AnnouncementRepository::latest($uid, $isAdmin);

$pageTitle  = 'Announcements';
$activePage = 'announcements';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Announcements</h3></div></div>
        <div class="app-content">
          <div class="container-fluid" style="max-width: 860px; margin-left: 0">
            <?= flash_render() ?>
<?php if ($one): ?>
            <article class="card mb-4">
              <div class="card-header"><h4 class="mb-0"><?= e($one['title']) ?></h4><small class="text-secondary"><?= e(format_date($one['published_at'])) ?></small></div>
              <div class="card-body text-break"><?= nl2br(e($one['body'])) ?></div>
              <div class="card-footer"><a href="announcements.php">All announcements</a></div>
            </article>
<?php else: ?>
<?php if ($isAdmin): ?>
            <form method="post" action="announcements.php" class="card mb-4">
              <h5 class="card-header"><?= $edit ? 'Edit announcement' : 'New announcement' ?></h5>
              <div class="card-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
                <label class="form-label" for="title">Title</label>
                <input class="form-control mb-3" id="title" name="title" maxlength="150" required value="<?= e($edit['title'] ?? '') ?>">
                <label class="form-label" for="body">Message</label>
                <textarea class="form-control" id="body" name="body" rows="4" maxlength="5000" required><?= e($edit['body'] ?? '') ?></textarea>
              </div>
              <div class="card-footer"><button class="btn btn-primary"><?= $edit ? 'Save changes' : 'Publish' ?></button>
<?php if ($edit): ?> <a class="btn btn-link" href="announcements.php">Cancel</a><?php endif; ?></div>
            </form>
<?php endif; ?>
            <div class="card">
              <ul class="list-group list-group-flush">
<?php foreach ($list as $a): ?>
                <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                  <a class="me-auto<?= $a['is_read'] ? '' : ' fw-bold' ?>" href="announcements.php?id=<?= (int) $a['id'] ?>"><?= e($a['title']) ?></a>
<?php if (!$a['is_read']): ?>                  <span class="badge text-bg-primary">Unread</span>
<?php endif; ?>
                  <small class="text-secondary"><?= e(format_date($a['published_at'])) ?></small>
<?php if ($isAdmin): ?>
<?php if (!$a['is_active']): ?>                  <span class="badge text-bg-secondary">Hidden</span>
<?php endif; ?>
                  <a class="btn btn-sm btn-outline-secondary" href="announcements.php?edit=<?= (int) $a['id'] ?>">Edit</a>
                  <form method="post" action="announcements.php">
                    <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary"><?= $a['is_active'] ? 'Hide' : 'Show' ?></button>
                  </form>
<?php endif; ?>
                </li>
<?php endforeach; ?>
<?php if (!$list): ?>                <li class="list-group-item text-secondary">No announcements yet.</li>
<?php endif; ?>
              </ul>
            </div>
<?php endif; ?>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
