<?php
require __DIR__ . '/../src/bootstrap.php';

// Halaman PUBLIK (tanpa login), dibuka dengan memindai QR di kartu anggota (MEM-05, AC-29).
// Kuncinya adalah TOKEN acak 128-bit di QR, BUKAN nomor anggota: nomor berurutan mudah ditebak, sedangkan token tidak.
// Tidak ada kolom pencarian di halaman ini. Hanya nama, status, dan tanggal bergabung yang ditampilkan.
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$raw    = isset($_GET['t']) ? strtolower(trim((string) $_GET['t'])) : null;
$state  = $raw === null ? 'start' : 'notfound';
$member = null;

if ($raw !== null) {
    // Batas pencarian gagal per IP, untuk menghambat percobaan menebak token
    if (LogService::countRecent('VERIFY_MISS', 10, client_ip()) >= 20) {
        http_response_code(429);
        $state = 'throttled';
    } else {
        if (preg_match('/^[a-f0-9]{32}$/', $raw)) {
            $member = UserRepository::findByVerifyToken($raw);
        }
        if ($member) {
            $state = 'found';
        } else {
            LogService::log('VERIFY_MISS', null);          // format salah dan token tak dikenal: respons dan pencatatan sama
        }
    }
}

$pageTitle = 'Verify membership card';
$aside = [
    'heading' => 'Membership verification',
    'lead'    => 'Check that a member card is genuine by scanning its QR code.',
    'items'   => [
        ['qr-code-scan', 'Scan the QR code', 'The code on the card opens this page.'],
        ['eye-slash', 'Minimal information', 'Only name, status, and join date are shown.'],
    ],
];
include VIEWS_PATH . '/layout/auth-start.php';
?>
<?php if ($state === 'found'): ?>
              <div class="pf-state">
<?php if ($member['status'] === 'active'): ?>
                <div class="pf-state-ico text-success"><i class="bi bi-patch-check-fill"></i></div>
                <h2>Valid member</h2>
                <p class="text-muted mb-0">This membership card is genuine and active.</p>
<?php else: ?>
                <div class="pf-state-ico text-secondary"><i class="bi bi-pause-circle-fill"></i></div>
                <h2>Inactive member</h2>
                <p class="text-muted mb-0">This membership is currently not active.</p>
<?php endif; ?>
              </div>
              <dl class="pf-dl">
                <dt>Name</dt><dd><?= e($member['nama_lengkap']) ?></dd>
                <dt>Card number</dt><dd><?= e($member['member_number']) ?></dd>
                <dt>Status</dt><dd><?= e(ucfirst($member['status'])) ?></dd>
                <dt>Member since</dt><dd><?= e(format_month_year($member['joined_at'])) ?></dd>
              </dl>
<?php elseif ($state === 'notfound'): ?>
              <div class="pf-state">
                <div class="pf-state-ico text-warning"><i class="bi bi-question-circle"></i></div>
                <h2>Card not recognised</h2>
                <p class="text-muted mb-0" role="alert">No member card matches this code. It may be invalid, or the member may have replaced their QR code.</p>
              </div>
<?php elseif ($state === 'throttled'): ?>
              <div class="pf-state">
                <div class="pf-state-ico text-danger"><i class="bi bi-hourglass-split"></i></div>
                <h2>Too many attempts</h2>
                <p class="text-muted mb-0" role="alert">Too many lookups. Please try again in a few minutes.</p>
              </div>
<?php else: ?>
              <div class="pf-state">
                <div class="pf-state-ico text-primary"><i class="bi bi-qr-code-scan"></i></div>
                <h2>Scan a member card</h2>
                <p class="text-muted mb-0">Use your phone camera to scan the QR code printed on a member card. The result will appear here.</p>
              </div>
<?php endif; ?>
<?php include VIEWS_PATH . '/layout/auth-end.php';
