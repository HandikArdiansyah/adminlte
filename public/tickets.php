<?php
require __DIR__ . '/../src/bootstrap.php';
$user    = require_login();
$isAdmin = $user['role'] === 'admin';
$uid     = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $body   = trim((string) ($_POST['body'] ?? ''));
    $okBody = $body !== '' && mb_strlen($body) <= 5000;

    if ($action === 'create') {
        $subject = trim((string) ($_POST['subject'] ?? ''));
        if ($isAdmin) { http_response_code(403); exit('Only members open tickets.'); }
        if ($subject === '' || mb_strlen($subject) > 150 || !$okBody) {
            flash('danger', 'Enter a subject and a message.');
        } elseif (InteractionRepository::recentTicketCount($uid) >= 5) {
            flash('danger', 'You can open up to 5 tickets per hour. Try again later.');
        } else {
            redirect('tickets.php?id=' . InteractionRepository::createTicket($uid, $subject, $body));
        }
        redirect('tickets.php');
    }

    $ticket = InteractionRepository::ticket((int) ($_POST['id'] ?? 0), $uid, $isAdmin);
    if (!$ticket) { http_response_code(403); exit('You do not have access to this ticket.'); }
    if ($ticket['status'] === 'closed') {
        flash('warning', 'This ticket is closed.');
    } elseif ($action === 'close') {
        InteractionRepository::closeTicket((int) $ticket['id']);
        LogService::log('TICKET_CLOSE', '#' . $ticket['id'], $uid);
    } elseif ($action === 'reply' && $okBody) {
        InteractionRepository::reply($ticket, $uid, $isAdmin, $body);
    } else {
        flash('danger', 'Enter a message.');
    }
    redirect('tickets.php?id=' . (int) $ticket['id']);
}

$one = null;
if (isset($_GET['id'])) {
    $one = InteractionRepository::ticket((int) $_GET['id'], $uid, $isAdmin);
    if (!$one) { flash('warning', 'That ticket is not available.'); redirect('tickets.php'); }
}
$color = ['open' => 'warning', 'answered' => 'success', 'closed' => 'secondary'];

$pageTitle  = 'Support';
$activePage = 'tickets';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Support</h3></div></div>
        <div class="app-content">
          <div class="container-fluid" style="max-width: 860px; margin-left: 0">
            <?= flash_render() ?>
<?php if ($one): ?>
            <h5><?= e($one['subject']) ?> <span class="badge text-bg-<?= $color[$one['status']] ?>"><?= e(ucfirst($one['status'])) ?></span></h5>
<?php foreach (InteractionRepository::replies((int) $one['id']) as $r): ?>
            <div class="card mb-2"><div class="card-body">
              <small class="text-secondary"><?= $r['role'] === 'admin' ? 'Administrator' : e($r['username'] ?? 'Deleted account') ?>, <?= e($r['created_at']) ?></small>
              <div class="text-break"><?= nl2br(e($r['body'])) ?></div>
            </div></div>
<?php endforeach; ?>
<?php if ($one['status'] !== 'closed'): ?>
            <form method="post" action="tickets.php" class="mt-3">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $one['id'] ?>">
              <textarea class="form-control mb-2" name="body" rows="3" maxlength="5000" aria-label="Reply" placeholder="Write a reply"></textarea>
              <button class="btn btn-primary" name="action" value="reply">Send reply</button>
              <button class="btn btn-outline-secondary" name="action" value="close">Close ticket</button>
            </form>
<?php endif; ?>
            <p class="mt-3"><a href="tickets.php">All tickets</a></p>
<?php else: ?>
<?php if (!$isAdmin): ?>
            <form method="post" action="tickets.php" class="card mb-4">
              <h5 class="card-header">Ask for help</h5>
              <div class="card-body">
                <?= csrf_field() ?>
                <label class="form-label" for="subject">Subject</label><input class="form-control mb-3" id="subject" name="subject" maxlength="150" required>
                <label class="form-label" for="body">Message</label><textarea class="form-control" id="body" name="body" rows="4" maxlength="5000" required></textarea>
              </div>
              <div class="card-footer"><button class="btn btn-primary" name="action" value="create">Open ticket</button></div>
            </form>
<?php endif; ?>
            <div class="list-group">
<?php foreach ($list = InteractionRepository::tickets($uid, $isAdmin) as $t): ?>
              <a class="list-group-item list-group-item-action d-flex gap-2 align-items-center" href="tickets.php?id=<?= (int) $t['id'] ?>">
                <span class="me-auto"><?= e($t['subject']) ?><?php if ($isAdmin): ?> <small class="text-secondary">@<?= e($t['username']) ?></small><?php endif; ?></span>
                <span class="badge text-bg-<?= $color[$t['status']] ?>"><?= e(ucfirst($t['status'])) ?></span>
              </a>
<?php endforeach; ?>
<?php if (!$list): ?>              <div class="list-group-item text-secondary">No tickets yet.</div>
<?php endif; ?>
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
