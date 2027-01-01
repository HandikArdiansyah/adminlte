<?php
require __DIR__ . '/../src/bootstrap.php';
$user = require_login();

/* ---------- Simpan satu field (dipanggil lewat fetch, balasan JSON) ---------- */
if (is_post()) {
    header('Content-Type: application/json; charset=utf-8');
    $reply = function (int $code, array $body): void {
        http_response_code($code);
        echo json_encode($body);
        exit;
    };

    if (!csrf_valid()) {
        $reply(403, ['ok' => false, 'error' => 'Invalid security token. Please reload the page.']);
    }
    $field = (string) ($_POST['field'] ?? '');
    $value = str_replace("\r\n", "\n", (string) ($_POST['value'] ?? ''));
    $limit = AboutRepository::FIELDS[$field] ?? null;

    if ($limit === null) {
        $reply(422, ['ok' => false, 'error' => 'Unknown section.']);
    }
    if (mb_strlen($value) > $limit) {
        $reply(422, ['ok' => false, 'error' => "Text is too long (maximum $limit characters)."]);
    }
    AboutRepository::saveField((int) $user['id'], $field, trim($value));
    $reply(200, ['ok' => true, 'value' => trim($value)]);
}

/* ---------- Tampilan ---------- */
$about = AboutRepository::get((int) $user['id']);
$sections = [
    'headline'   => ['Headline',   'One sentence about you',            true],
    'about'      => ['About Me',   'Tell us about yourself',            false],
    'education'  => ['Education',  'Your education history',            false],
    'skills'     => ['Skills',     'Skills you have',                   false],
    'experience' => ['Experience', 'Work or organization experience',   false],
];

$pageTitle  = 'About';
$activePage = 'about';
$extraHead  = <<<'HTML'
    <style>
      .about-box { max-width: 1100px; margin: auto; }
      .about-view { cursor: pointer; white-space: pre-wrap; min-height: 2rem; padding: .35rem .5rem; border-radius: .375rem;
                    border: 1px dashed transparent; overflow-wrap: anywhere; }
      .about-view:hover, .about-view:focus-visible { border-color: var(--bs-primary); background: var(--bs-tertiary-bg); outline: none; }
      .about-empty { color: var(--bs-secondary-color); font-style: italic; }
    </style>
HTML;
include VIEWS_PATH . '/layout/head.php';
?>
    <div class="app-wrapper">
<?php include VIEWS_PATH . '/layout/header.php'; ?>
<?php include VIEWS_PATH . '/layout/sidebar.php'; ?>
      <main class="app-main">
        <div class="app-content-header">
          <div class="container-fluid">
            <div class="row">
              <div class="col-sm-6"><h3 class="mb-0">About</h3></div>
              <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                  <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                  <li class="breadcrumb-item active" aria-current="page">About</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <div class="about-box">
              <p class="text-muted">Click any section to edit it. Press <kbd>Ctrl</kbd>+<kbd>Enter</kbd> to save, <kbd>Esc</kbd> to cancel.</p>

              <div class="nx-bento nx-about">
              <div class="card t-name">
                <div class="card-body">
                  <h4 class="mb-0"><?= e($user['nama_lengkap']) ?></h4>
                  <small class="text-muted">@<?= e($user['username']) ?></small>
                </div>
              </div>

<?php foreach ($sections as $key => [$label, $hint, $single]): $max = AboutRepository::FIELDS[$key]; ?>
              <div class="card about-field" data-field="<?= e($key) ?>" data-placeholder="<?= e($hint) ?>">
                <div class="card-body">
                  <h6 class="text-muted text-uppercase small mb-2"><?= e($label) ?></h6>
                  <div class="about-view" role="button" tabindex="0" title="Click to edit"><?php
                    if ($about[$key] === '') { echo '<span class="about-empty">Not filled in yet. Click to add.</span>'; }
                    else { echo e($about[$key]); }
                  ?></div>
                  <div class="about-edit d-none">
                    <textarea class="form-control" rows="<?= $single ? 1 : 5 ?>" maxlength="<?= (int) $max ?>" aria-label="<?= e($label) ?>"><?= e($about[$key]) ?></textarea>
                    <div class="d-flex align-items-center gap-2 mt-2">
                      <button type="button" class="btn btn-primary btn-sm about-save">Save</button>
                      <button type="button" class="btn btn-outline-secondary btn-sm about-cancel">Cancel</button>
                      <span class="about-status small text-muted" role="status" aria-live="polite"></span>
                    </div>
                  </div>
                </div>
              </div>
<?php endforeach; ?>

              <div class="card t-contact">
                <div class="card-body">
                  <h6 class="text-muted text-uppercase small mb-2">Contact</h6>
                  <p class="mb-1"><strong>Address:</strong> <?= e($user['alamat']) ?: '–' ?></p>
                  <p class="mb-2"><strong>Phone:</strong> <?= e($user['no_hp']) ?: '–' ?></p>
                  <a href="profile-edit.php" class="btn btn-outline-primary btn-sm">Edit in Profile</a>
                </div>
              </div>
              </div>
            </div>
          </div>
        </div>
      </main>
<?php include VIEWS_PATH . '/layout/footer.php'; ?>
    </div>
<?php include VIEWS_PATH . '/layout/scripts.php'; ?>
    <script>
      // Editor inline tanpa jQuery (BUG-03). Nilai asli diambil dari <textarea>, bukan dari teks tampilan (BUG-06).
      (function () {
        var token = document.querySelector('meta[name="csrf-token"]').content;

        document.querySelectorAll('.about-field').forEach(function (box) {
          var field  = box.dataset.field;
          var view   = box.querySelector('.about-view');
          var edit   = box.querySelector('.about-edit');
          var area   = box.querySelector('textarea');
          var status = box.querySelector('.about-status');
          var saveB  = box.querySelector('.about-save');
          var saved  = area.value;                       // nilai terakhir yang tersimpan

          function show(text) {
            view.textContent = '';
            if (text === '') {
              var s = document.createElement('span');
              s.className = 'about-empty';
              s.textContent = 'Not filled in yet. Click to add.';
              view.appendChild(s);
            } else {
              view.textContent = text;                   // textContent: tidak pernah ditafsirkan sebagai HTML (SEC-04)
            }
          }
          function open()  { edit.classList.remove('d-none'); view.classList.add('d-none'); status.textContent = ''; area.focus(); }
          function close() { edit.classList.add('d-none'); view.classList.remove('d-none'); }
          function cancel() { area.value = saved; close(); }

          function save() {
            status.className = 'about-status small text-muted';
            status.textContent = 'Saving…';
            saveB.disabled = true;
            var body = new URLSearchParams({ field: field, value: area.value });
            fetch('about.php', {
              method: 'POST',
              headers: { 'X-CSRF-Token': token, 'Accept': 'application/json' },
              body: body
            })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Invalid server response.' }; }); })
            .then(function (res) {
              if (res.ok) {
                saved = res.value; area.value = saved; show(saved); close();
              } else {
                status.className = 'about-status small text-danger';
                status.textContent = res.error || 'Failed to save.';
              }
            })
            .catch(function () {
              status.className = 'about-status small text-danger';
              status.textContent = 'Could not connect to the server.';
            })
            .finally(function () { saveB.disabled = false; });
          }

          view.addEventListener('click', open);
          view.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); open(); } });
          saveB.addEventListener('click', save);
          box.querySelector('.about-cancel').addEventListener('click', cancel);
          area.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { cancel(); }
            if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); save(); }
          });
        });
      })();
    </script>
  </body>
</html>
