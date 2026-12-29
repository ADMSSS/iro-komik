<?php

declare(strict_types=1);

$activeNav = isset($activeNav) ? (string) $activeNav : '';
$mobileUnread = (int) ($iroUnreadCounts['total'] ?? 0);
?>
<nav class="bottom-nav" id="mobileBottomNav" aria-label="Navigasi seluler">
  <a class="bottom-nav-item<?php echo $activeNav === 'home' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('index.php')); ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 11l9-8 9 8"></path>
      <path d="M5 10v10h14V10"></path>
    </svg>
    <span>Beranda</span>
  </a>
  <a class="bottom-nav-item<?php echo $activeNav === 'browse' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('browse.php')); ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
      <circle cx="11" cy="11" r="7"></circle>
      <line x1="20" y1="20" x2="16.5" y2="16.5"></line>
    </svg>
    <span>Cari</span>
  </a>
  <a class="bottom-nav-item<?php echo $activeNav === 'community' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('community.php')); ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
    </svg>
    <span>Komunitas</span>
  </a>
  <a class="bottom-nav-item<?php echo $activeNav === 'profile' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php')); ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="12" cy="8" r="4"></circle>
      <path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"></path>
    </svg>
    <span>Profil</span>
    <span class="notif-dot" data-notif-dot<?php echo $mobileUnread > 0 ? '' : ' hidden'; ?>></span>
  </a>
</nav>
