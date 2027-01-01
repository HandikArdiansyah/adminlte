<?php
/** Navbar atas. Memakai $user (dari require_login() di halaman pemanggil). */
$avatarUrl = 'uploads/profile/' . rawurlencode($user['avatar'] ?: 'default.jpg');
$unread = AnnouncementRepository::unreadNotifications((int) $user['id']);
?>
    <nav class="app-header navbar navbar-expand bg-body">
      <div class="container-fluid">
        <ul class="navbar-nav">
          <li class="nav-item">
            <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="Toggle sidebar">
              <i class="bi bi-list"></i>
            </a>
          </li>
        </ul>
        <ul class="navbar-nav ms-auto">
          <li class="nav-item">
            <a class="nav-link nx-bell" href="notifications.php" aria-label="Notifications, <?= $unread ?> unread">
              <i class="bi bi-bell"></i><?php if ($unread): ?> <span class="badge text-bg-danger"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
            </a>
          </li>
          <li class="nav-item dropdown user-menu">
            <a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown">
              <img src="<?= e($avatarUrl) ?>" class="user-image rounded-circle shadow" alt="Profile photo of <?= e($user['nama_lengkap']) ?>" />
              <span class="d-none d-md-inline"><?= e($user['nama_lengkap']) ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
              <li class="user-header">
                <img src="<?= e($avatarUrl) ?>" class="rounded-circle shadow" alt="Profile photo of <?= e($user['nama_lengkap']) ?>" />
                <p>
                  <?= e($user['nama_lengkap']) ?>
                  <small>@<?= e($user['username']) ?></small>
<?php if (!empty($user['joined_at'])): ?>
                  <small>Member since <?= e(format_month_year($user['joined_at'])) ?></small>
<?php endif; ?>
                </p>
              </li>
              <li class="user-footer">
                <a href="profile.php" class="btn btn-default btn-flat">Profile</a>
              </li>
            </ul>
          </li>
        </ul>
      </div>
    </nav>
