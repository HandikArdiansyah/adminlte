<?php
require __DIR__ . '/../src/bootstrap.php';
require VIEWS_PATH . '/chat_message.php';
$user = require_login();
$uid  = (int) $user['id'];
$conv = ChatRepository::conversation((int) ($_GET['c'] ?? 0), $uid);
if (!$conv) { abort(403, 'You do not have access to this conversation.'); }
$cid  = (int) $conv['id'];
$self = 'chat-room.php?c=' . $cid;

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $target = (int) ($_POST['user_id'] ?? 0);
    if ($action === 'send') {
        $err = ChatRepository::send($conv, $user, trim((string) ($_POST['body'] ?? '')), $_FILES['image'] ?? null);
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['error' => $err]);
            exit;
        }
        if ($err) { flash('danger', $err); }
    } elseif ($action === 'react') {
        ChatRepository::react($cid, $user, (int) ($_POST['message_id'] ?? 0), (string) ($_POST['emoji'] ?? ''));
    } elseif ($action === 'delete') {
        ChatRepository::deleteMessage((int) ($_POST['message_id'] ?? 0), $uid);
    } elseif ($action === 'report') {
        ChatRepository::report((int) ($_POST['message_id'] ?? 0), $uid, mb_substr(trim((string) ($_POST['reason'] ?? '')) ?: 'Reported', 0, 255));
        flash('success', 'Message reported to the administrator.');
    } elseif ($action === 'block') {
        ChatRepository::setBlock($uid, $target, true);
        flash('success', 'Member blocked.');
    } elseif ($action === 'invite') {
        if (!ChatRepository::invite($conv, $uid, $target)) { flash('danger', 'That member cannot be added.'); }
    } elseif ($action === 'remove' && (int) $conv['owner_id'] === $uid && $target !== $uid) {
        ChatRepository::removeMember($conv, $target);
    } elseif ($action === 'leave' && $conv['type'] === 'group') {
        ChatRepository::removeMember($conv, $uid);
        redirect('chat.php');
    }
    redirect($self);
}

// Polling: hanya pesan baru. Tidak memperpanjang batas diam sesi (lihat start_secure_session).
if (isset($_GET['poll'])) {
    $new = ChatRepository::messages($cid, $uid, max(1, (int) $_GET['poll']));
    if ($new) { ChatRepository::markRead($cid, $uid, (int) end($new)['id']); }
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    $reactions = ChatRepository::reactions($cid);
    $isGroup   = $conv['type'] === 'group';
    echo json_encode([
        'messages'  => array_map(fn ($m) => ['id' => (int) $m['id'], 'html' => chat_message_html($m, $user, $isGroup, $self, $reactions[$m['id']] ?? [])], $new),
        'deleted'   => ChatRepository::deletedIds($cid),
        'reactions' => array_map('chat_reactions_html', $reactions),
    ]);
    exit;
}

$messages = ChatRepository::messages($cid, $uid);
if ($messages) { ChatRepository::markRead($cid, $uid, (int) end($messages)['id']); }
$members = ChatRepository::members($cid);
$others  = array_values(array_filter($members, fn ($m) => (int) $m['id'] !== $uid));
$title   = $conv['type'] === 'group' ? $conv['name'] : ($others[0]['nama_lengkap'] ?? 'Deleted account');
$owner   = (int) $conv['owner_id'] === $uid;

$pageTitle  = 'Chat';
$activePage = 'chat';
$extraHead  = '    <link rel="stylesheet" href="' . asset('css/chat.css') . '" />' . "\n";
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><a href="chat.php">All chats</a><h3 class="mb-0 text-break d-flex align-items-center gap-2 mt-1">
<?php if ($conv['type'] === 'group'): ?><span class="ch-av ch-av-group"><i class="bi bi-people-fill"></i></span>
<?php else: ?><img class="ch-av" src="<?= e(avatar_url($others[0]['avatar'] ?? null)) ?>" alt="">
<?php endif; ?><?= e($title) ?></h3></div></div>
        <div class="app-content">
          <div class="container-fluid" style="max-width: 860px; margin-left: 0">
            <?= flash_render() ?>
            <details class="mb-2"><summary><?= $conv['type'] === 'group' ? 'Members (' . count($members) . ')' : 'Options' ?></summary>
<?php foreach ($others as $m): ?>
              <form method="post" action="<?= $self ?>" class="d-flex gap-2 align-items-center mt-1"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>">
                <span class="me-auto"><?= e($m['nama_lengkap']) ?></span>
                <button class="btn btn-sm btn-outline-danger" name="action" value="block">Block</button>
<?php if ($conv['type'] === 'group' && $owner): ?>                <button class="btn btn-sm btn-outline-secondary" name="action" value="remove">Remove</button>
<?php endif; ?>
              </form>
<?php endforeach; ?>
<?php if ($conv['type'] === 'group'): ?>
<?php if ($owner): ?>
              <form method="post" action="<?= $self ?>" class="d-flex gap-2 mt-2"><?= csrf_field() ?><select class="form-select" name="user_id" aria-label="Member to add">
<?php foreach (ChatRepository::contacts($uid) as $p): if (in_array($p['id'], array_column($members, 'id'), true)) { continue; } ?>                <option value="<?= (int) $p['id'] ?>"><?= e($p['nama_lengkap']) ?></option>
<?php endforeach; ?>
              </select><button class="btn btn-outline-primary" name="action" value="invite">Add</button></form>
<?php endif; ?>
              <form method="post" action="<?= $self ?>" class="mt-2"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" name="action" value="leave">Leave group</button></form>
<?php endif; ?>
            </details>

            <div class="card">
              <div class="ch-log" id="log" aria-live="polite">
<?php $reactions = ChatRepository::reactions($cid); ?>
<?php foreach ($messages as $m) { echo chat_message_html($m, $user, $conv['type'] === 'group', $self, $reactions[$m['id']] ?? []); } ?>
              </div>
              <form method="post" action="<?= $self ?>" class="card-footer d-flex flex-wrap gap-2" id="send" enctype="multipart/form-data">
                <?= csrf_field() ?><input type="hidden" name="action" value="send">
                <?php if (XpService::atLeast($user['tier'], 'gold')): ?>
                <input type="file" class="form-control form-control-sm w-100" name="image" accept="image/jpeg,image/png,image/gif,image/webp" aria-label="Attach image">
<?php endif; ?>
                <textarea class="form-control flex-grow-1 w-auto" name="body" rows="1" maxlength="2000" aria-label="Message" placeholder="Write a message"></textarea>
                <button class="btn btn-primary">Send</button>
              </form>
            </div>
            <div class="text-danger small mt-1" id="err" role="alert"></div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
    <script>
    (() => {
      const url = <?= json_encode($self) ?>;
      const log = document.getElementById('log'), form = document.getElementById('send'), err = document.getElementById('err');
      let last = <?= $messages ? (int) end($messages)['id'] : 0 ?>, busy = false;
      const bottom = () => { log.scrollTop = log.scrollHeight; };
      const row = (id) => log.querySelector('[data-id="' + id + '"]');

      async function poll() {
        if (busy || document.hidden) return;
        busy = true;
        try {
          const r = await fetch(url + '&poll=' + Math.max(1, last), { cache: 'no-store' });
          if (r.redirected) { location.reload(); return; }   // sesi berakhir
          if (!r.ok) return;
          const data = await r.json();
          const atEnd = log.scrollHeight - log.scrollTop - log.clientHeight < 80;
          for (const m of data.messages) {
            if (m.id <= last || row(m.id)) continue;
            last = m.id;
            log.insertAdjacentHTML('beforeend', m.html);      // HTML dirender dan di-escape oleh server
          }
          for (const box of log.querySelectorAll('[data-id]')) {
            box.querySelector('.ch-react').innerHTML = data.reactions[box.dataset.id] || '';
          }
          for (const id of data.deleted) {
            const box = row(id);
            if (!box || box.querySelector('.ch-deleted')) continue;
            box.querySelectorAll('.ch-text, .ch-img, details').forEach((n) => n.remove());
            box.querySelector('.ch-react').insertAdjacentHTML('beforebegin', '<div class="ch-deleted">Message deleted</div>');
          }
          if (atEnd && data.messages.length) bottom();
        } catch (e) { /* coba lagi pada putaran berikutnya */ } finally { busy = false; }
      }

      form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const data = new FormData(form);
        data.append('ajax', '1');
        try {
          const res = await (await fetch(url, { method: 'POST', body: data })).json();
          err.textContent = res.error || '';
          if (!res.error) { form.reset(); await poll(); bottom(); }
        } catch (e) { err.textContent = 'The message was not sent. Reload the page and try again.'; }
      });
      log.addEventListener('submit', async (ev) => {
        if (!ev.target.matches('[data-react]')) return;
        ev.preventDefault();
        await fetch(url, { method: 'POST', body: new FormData(ev.target, ev.submitter) });
        ev.target.closest('details').open = false;
        poll();
      });
      form.body.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); form.requestSubmit(); }
      });
      bottom();
      setInterval(poll, 3000);
    })();
    </script>
  </body>
</html>
