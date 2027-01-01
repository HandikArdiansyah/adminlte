<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'allow') {
        ChatRepository::setAllows($uid, isset($_POST['allow']));
        flash('success', 'Chat setting saved.');
    } elseif ($action === 'color') {
        if (XpService::setStyle($user, 'name_color', (string) ($_POST['color'] ?? ''))) { flash('success', 'Name color saved.'); }
    } elseif ($action === 'unblock') {
        ChatRepository::setBlock($uid, (int) ($_POST['user_id'] ?? 0), false);
    } elseif ($action === 'direct') {
        $id = ChatRepository::startDirect($uid, (int) ($_POST['user_id'] ?? 0));
        if ($id) { redirect('chat-room.php?c=' . $id); }
        flash('danger', 'That member is not accepting messages.');
    } elseif ($action === 'group') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $id   = $name !== '' && mb_strlen($name) <= 80 ? ChatRepository::createGroup($uid, $name, (array) ($_POST['members'] ?? [])) : null;
        if ($id) { redirect('chat-room.php?c=' . $id); }
        flash('danger', 'Enter a group name and choose 1 to ' . (ChatRepository::GROUP_MAX - 1) . ' members.');
    }
    redirect('chat.php');
}
$list     = ChatRepository::listFor($uid);
$contacts = ChatRepository::contacts($uid);
$blocked  = ChatRepository::blockedList($uid);

$pageTitle  = 'Chat';
$activePage = 'chat';
$extraHead  = '    <link rel="stylesheet" href="' . asset('css/chat.css') . '" />' . "\n";
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Chat</h3></div></div>
        <div class="app-content">
          <div class="container-fluid">
            <?= flash_render() ?>
            <div class="row">
              <div class="col-lg-7">
                <div class="list-group mb-4">
<?php foreach ($list as $c): ?>
                  <a class="list-group-item list-group-item-action d-flex gap-2 align-items-center" href="chat-room.php?c=<?= (int) $c['id'] ?>">
                    <?php if ($c['type'] === 'group'): ?><span class="ch-av ch-av-group"><i class="bi bi-people-fill"></i></span>
<?php else: ?><img class="ch-av" src="<?= e(avatar_url($c['avatar'])) ?>" alt="">
<?php endif; ?>
                    <span class="me-auto<?= $c['unread'] ? ' fw-bold' : '' ?>"><?= e($c['title']) ?></span>
<?php if ($c['unread']): ?>                    <span class="badge text-bg-primary"><?= (int) $c['unread'] ?></span>
<?php endif; ?>
                  </a>
<?php endforeach; ?>
<?php if (!$list): ?>                  <div class="list-group-item text-secondary">No conversations yet.</div>
<?php endif; ?>
                </div>
<?php if ($user['role'] === 'admin'): ?>                <a href="chat-reports.php" class="btn btn-outline-secondary mb-4">Reported messages</a>
<?php endif; ?>
              </div>
              <div class="col-lg-5">
                <form method="post" class="card mb-3"><div class="card-body">
                  <?= csrf_field() ?><input type="hidden" name="action" value="allow">
                  <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="allow" name="allow"<?= ChatRepository::allows($uid) ? ' checked' : '' ?>><label class="form-check-label" for="allow">Let members start a chat with me</label></div>
                  <button class="btn btn-sm btn-primary">Save</button>
                  <p class="small text-secondary mt-2 mb-0">Messages are stored on the server. Administrators can see messages that someone reports.</p>
                </div></form>
<?php if ($user['role'] === 'member' && XpService::atLeast($user['tier'], 'silver')): $cur = XpService::profile($uid)['name_color']; ?>
                <form method="post" class="card mb-3"><div class="card-body d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="color">
                  <select name="color" class="form-select" aria-label="Name color">
<?php foreach (XpService::COLORS as $k => $v): ?>                    <option value="<?= $k ?>"<?= $k === $cur ? ' selected' : '' ?>>Name color: <?= $k ?></option>
<?php endforeach; ?>
                  </select><button class="btn btn-outline-primary">Save</button></div></form>
<?php endif; ?>
<?php if ($contacts): ?>
                <form method="post" class="card mb-3"><div class="card-body">
                  <?= csrf_field() ?><input type="hidden" name="action" value="direct">
                  <label class="form-label" for="to">New chat</label>
                  <div class="d-flex gap-2"><select class="form-select" id="to" name="user_id">
<?php foreach ($contacts as $p): ?>                    <option value="<?= (int) $p['id'] ?>"><?= e($p['nama_lengkap'] . ' (@' . $p['username'] . ')') ?></option>
<?php endforeach; ?>
                  </select><button class="btn btn-primary">Open</button></div>
                </div></form>
                <form method="post" class="card mb-3"><div class="card-body">
                  <?= csrf_field() ?><input type="hidden" name="action" value="group">
                  <label class="form-label" for="name">New group</label><input class="form-control mb-2" id="name" name="name" maxlength="80" placeholder="Group name" required>
                  <div class="border rounded p-2 mb-2 overflow-auto" style="max-height: 180px">
<?php foreach ($contacts as $p): ?>                    <label class="d-block"><input type="checkbox" class="form-check-input me-1" name="members[]" value="<?= (int) $p['id'] ?>"><?= e($p['nama_lengkap']) ?></label>
<?php endforeach; ?>
                  </div>
                  <button class="btn btn-primary">Create group</button>
                </div></form>
<?php else: ?>
                <p class="text-secondary">No members are accepting new chats yet.</p>
<?php endif; ?>
<?php foreach ($blocked as $p): ?>
                <form method="post" class="d-flex gap-2 mb-1"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>">
                  <span class="me-auto">Blocked: <?= e($p['nama_lengkap']) ?></span><button class="btn btn-sm btn-outline-secondary">Unblock</button></form>
<?php endforeach; ?>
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
