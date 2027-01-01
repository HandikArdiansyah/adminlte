<?php
require __DIR__ . '/../src/bootstrap.php';
$user    = require_login();
$isAdmin = $user['role'] === 'admin';
$uid     = (int) $user['id'];

if (is_post()) {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);
    if ($action === 'register' || $action === 'cancel') {
        if ($isAdmin) { http_response_code(403); exit('Only members register for events.'); }
        if ($action === 'register') {
            $err = InteractionRepository::register($id, $uid);
            flash($err ? 'danger' : 'success', $err ?? 'You are registered.');
        } else {
            InteractionRepository::cancel($id, $uid);
            flash('success', 'Registration updated.');
        }
        redirect('events.php');
    }
    require_role('admin');
    $back = 'events.php';
    if ($action === 'toggle' && InteractionRepository::event($id)) {
        InteractionRepository::toggleEvent($id);
        LogService::log('EVENT_TOGGLE', '#' . $id, $uid);
        flash('success', 'Event updated.');
    } elseif ($action === 'attend') {
        if (!InteractionRepository::setAttendance($id, (int) ($_POST['user_id'] ?? 0), ($_POST['attended'] ?? '') === '1')) {
            flash('warning', 'Attendance can be recorded after the event has started.');
        }
        $back = 'events.php?manage=' . $id;
    } elseif ($action === 'save') {
        $d     = array_map(fn ($k) => trim((string) ($_POST[$k] ?? '')), ['title' => 'title', 'description' => 'description', 'location' => 'location', 'starts_at' => 'starts_at', 'quota' => 'quota']);
        $start = DateTime::createFromFormat('Y-m-d\TH:i', $d['starts_at']);
        $valid = $d['title'] !== '' && mb_strlen($d['title']) <= 150 && $d['location'] !== '' && mb_strlen($d['location']) <= 150
              && mb_strlen($d['description']) <= 5000 && $start && ($d['quota'] === '' || (ctype_digit($d['quota']) && (int) $d['quota'] > 0 && (int) $d['quota'] <= 100000));
        if ($valid) {
            $d['starts_at'] = $start->format('Y-m-d H:i:00');
            $d['quota']     = $d['quota'] === '' ? null : (int) $d['quota'];
            $id = InteractionRepository::saveEvent($id, $d, $uid);
            LogService::log('EVENT_SAVE', '#' . $id . ' ' . $d['title'], $uid);
            flash('success', 'Event saved.');
        } else {
            flash('danger', 'Enter a title, location, and start time. Quota must be a positive number or empty.');
        }
    }
    redirect($back);
}

$manage = $isAdmin && isset($_GET['manage']) ? InteractionRepository::event((int) $_GET['manage']) : null;
$edit   = $isAdmin && isset($_GET['edit']) ? InteractionRepository::event((int) $_GET['edit']) : null;
$events = InteractionRepository::events($uid, $isAdmin);

$pageTitle  = 'Events';
$activePage = 'events';
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header"><div class="container-fluid"><h3 class="mb-0">Events</h3></div></div>
        <div class="app-content">
          <div class="container-fluid" style="max-width: 960px; margin-left: 0">
            <?= flash_render() ?>
<?php if ($manage): ?>
            <div class="card">
              <h5 class="card-header">Attendance: <?= e($manage['title']) ?></h5>
              <ul class="list-group list-group-flush">
<?php foreach ($people = InteractionRepository::participants((int) $manage['id']) as $p): ?>
                <li class="list-group-item d-flex gap-2 align-items-center">
                  <span class="me-auto"><?= e($p['nama_lengkap']) ?> <small class="text-secondary"><?= e($p['member_number']) ?></small></span>
                  <span class="badge text-bg-<?= $p['status'] === 'attended' ? 'success' : 'secondary' ?>"><?= e(ucfirst($p['status'])) ?></span>
                  <form method="post" action="events.php">
                    <?= csrf_field() ?><input type="hidden" name="action" value="attend"><input type="hidden" name="id" value="<?= (int) $manage['id'] ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="attended" value="<?= $p['status'] === 'attended' ? '0' : '1' ?>">
                    <button class="btn btn-sm btn-outline-primary"><?= $p['status'] === 'attended' ? 'Undo' : 'Mark attended' ?></button>
                  </form>
                </li>
<?php endforeach; ?>
<?php if (!$people): ?>                <li class="list-group-item text-secondary">No one has registered yet.</li>
<?php endif; ?>
              </ul>
              <div class="card-footer"><a href="events.php">All events</a></div>
            </div>
<?php else: ?>
<?php if ($isAdmin): ?>
            <form method="post" action="events.php" class="card mb-4">
              <h5 class="card-header"><?= $edit ? 'Edit event' : 'New event' ?></h5>
              <div class="card-body row g-3">
                <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
                <div class="col-md-6"><label class="form-label" for="title">Title</label><input class="form-control" id="title" name="title" maxlength="150" required value="<?= e($edit['title'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label" for="location">Location</label><input class="form-control" id="location" name="location" maxlength="150" required value="<?= e($edit['location'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label" for="starts_at">Starts at</label><input type="datetime-local" class="form-control" id="starts_at" name="starts_at" required value="<?= $edit ? e(str_replace(' ', 'T', substr($edit['starts_at'], 0, 16))) : '' ?>"></div>
                <div class="col-md-6"><label class="form-label" for="quota">Quota (empty for no limit)</label><input type="number" min="1" class="form-control" id="quota" name="quota" value="<?= e((string) ($edit['quota'] ?? '')) ?>"></div>
                <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="5000"><?= e($edit['description'] ?? '') ?></textarea></div>
              </div>
              <div class="card-footer"><button class="btn btn-primary"><?= $edit ? 'Save changes' : 'Create event' ?></button><?php if ($edit): ?> <a class="btn btn-link" href="events.php">Cancel</a><?php endif; ?></div>
            </form>
<?php endif; ?>
<?php foreach ($events as $ev): $full = $ev['quota'] !== null && (int) $ev['taken'] >= (int) $ev['quota']; ?>
            <div class="card mb-3">
              <div class="card-body">
                <h5><?= e($ev['title']) ?><?= $ev['is_active'] ? '' : ' <span class="badge text-bg-secondary">Hidden</span>' ?><?= $ev['upcoming'] ? '' : ' <span class="badge text-bg-light">Past</span>' ?></h5>
                <p class="text-secondary mb-2"><?= e(format_date($ev['starts_at'])) ?> at <?= e(substr($ev['starts_at'], 11, 5)) ?>, <?= e($ev['location']) ?>. <?= (int) $ev['taken'] ?><?= $ev['quota'] !== null ? ' of ' . (int) $ev['quota'] : '' ?> registered.</p>
                <p class="text-break"><?= nl2br(e($ev['description'])) ?></p>
<?php if ($isAdmin): ?>
                <div class="d-flex gap-2">
                  <a class="btn btn-sm btn-outline-primary" href="events.php?manage=<?= (int) $ev['id'] ?>">Attendance</a>
                  <a class="btn btn-sm btn-outline-secondary" href="events.php?edit=<?= (int) $ev['id'] ?>">Edit</a>
                  <form method="post" action="events.php"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><?= $ev['is_active'] ? 'Hide' : 'Show' ?></button></form>
                </div>
<?php elseif ($ev['my_status'] === 'attended'): ?>
                <span class="badge text-bg-success">You attended</span>
<?php elseif ($ev['upcoming'] && ($ev['my_status'] === 'registered' || !$full)): $on = $ev['my_status'] === 'registered'; ?>
                <form method="post" action="events.php"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $on ? 'cancel' : 'register' ?>"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                  <button class="btn btn-sm <?= $on ? 'btn-outline-danger' : 'btn-primary' ?>"><?= $on ? 'Cancel registration' : 'Register' ?></button></form>
<?php elseif ($ev['upcoming']): ?>
                <span class="badge text-bg-warning">Full</span>
<?php endif; ?>
              </div>
            </div>
<?php endforeach; ?>
<?php if (!$events): ?>            <p class="text-secondary">No events yet.</p>
<?php endif; ?>
<?php endif; ?>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
  </body>
</html>
