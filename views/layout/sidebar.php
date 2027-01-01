<?php
/** Menu samping. Halaman pemanggil menetapkan $activePage: 'dashboard' | 'about' | 'profile' | 'card' | 'directory' | 'security' | 'members'. */
$activePage = $activePage ?? '';
$menu = [
    'dashboard' => ['dashboard.php', 'nav-icon bi bi-speedometer', 'Dashboard'],
    'announcements' => ['announcements.php', 'nav-icon bi bi-megaphone', 'Announcements'],
    'chat'      => ['chat.php', 'nav-icon bi bi-chat-dots', 'Chat'],
    'events'    => ['events.php', 'nav-icon bi bi-calendar-event', 'Events'],
    'tickets'   => ['tickets.php', 'nav-icon bi bi-life-preserver', 'Support'],
    'about'     => ['about.php',     'nav-icon bi bi-file-person', 'About'],
    'profile'   => ['profile.php',   'nav-icon bi bi-person-lines-fill', 'Profile'],
    'card'      => ['member-card.php', 'nav-icon bi bi-person-badge', 'Member Card'],
    'directory' => ['directory.php', 'nav-icon bi bi-journal-bookmark', 'Directory'],
    'security'  => ['security.php',  'nav-icon bi bi-shield-lock', 'Security'],
];
if (($user['role'] ?? '') === 'admin') {
    $menu['members'] = ['admin-members.php', 'nav-icon bi bi-people', 'Members'];     // hanya tampil untuk admin; akses tetap dijaga require_role()
    $menu['activity'] = ['admin-activity.php', 'nav-icon bi bi-clock-history', 'Activity Log'];
}
?>
    <aside class="app-sidebar">
      <div class="sidebar-brand">
        <a href="dashboard.php" class="brand-link">
          <img src="assets/img/nexa-logo.png" alt="" width="36" height="36" class="nx-logo">
          <span class="brand-text">Nexa</span>
        </a>
      </div>
      <div class="sidebar-wrapper">
        <nav class="mt-2">
          <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="navigation" aria-label="Main navigation" data-accordion="false" id="navigation">
<?php $groups = ['announcements' => 'Community', 'about' => 'My account', 'members' => 'Administration']; ?>
<?php foreach ($menu as $key => [$href, $icon, $label]): ?>
<?php if (isset($groups[$key])): ?>
            <li class="nav-header"><?= $groups[$key] ?></li>
<?php endif; ?>
            <li class="nav-item">
              <a href="<?= e($href) ?>" class="nav-link<?= $activePage === $key ? ' active' : '' ?>"<?= $activePage === $key ? ' aria-current="page"' : '' ?>>
                <i class="<?= e($icon) ?>"></i>
                <p><?= e($label) ?><?php if ($key === 'chat' && ($nc = ChatRepository::unreadTotal((int) $user['id']))): ?> <span class="badge text-bg-primary"><?= $nc ?></span><?php endif; ?><?php if ($key === 'announcements' && ($nu = AnnouncementRepository::unreadCount((int) $user['id']))): ?> <span class="badge text-bg-primary"><?= $nu ?></span><?php endif; ?></p>
              </a>
            </li>
<?php endforeach; ?>
          </ul>
        </nav>
      </div>
    </aside>
