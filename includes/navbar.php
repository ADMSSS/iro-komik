<?php

declare(strict_types=1);

$navSearchValue = isset($navSearchValue) ? (string) $navSearchValue : '';
$unreadTotal = (int) ($iroUnreadCounts['total'] ?? 0);
?>
<header class="navbar">
  <a class="skip-link" href="#mainContent">Lewati ke konten utama</a>
  <div class="nav-inner">
    <div class="nav-left">
      <button type="button" class="icon-btn" data-dropdown-toggle="menuDropdown" aria-label="Buka menu navigasi" aria-haspopup="true" aria-expanded="false">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
          <line x1="4" y1="7" x2="20" y2="7"></line>
          <line x1="4" y1="12" x2="20" y2="12"></line>
          <line x1="4" y1="17" x2="20" y2="17"></line>
        </svg>
      </button>
      <div class="dropdown-panel dropdown-left" id="menuDropdown" role="menu" aria-label="Menu utama">
        <a class="dropdown-item" href="<?php echo e(base_url('collections.php')); ?>" role="menuitem">Koleksi</a>
        <a class="dropdown-item" href="<?php echo e(base_url('browse.php')); ?>" role="menuitem">Daftar Komik</a>
        <button type="button" class="dropdown-item" data-modal-open="themeModal" role="menuitem">
          <span>Tema (<span data-theme-label>Gelap</span>)</span>
          <span class="muted"><?php echo iro_icon('contrast', 'ico'); ?></span>
        </button>
        <div class="dropdown-divider" role="separator"></div>
        <div class="dropdown-section-label" role="none">Informasi</div>
        <a class="dropdown-item" href="<?php echo e(base_url('contact.php')); ?>" role="menuitem">Hubungi Kami</a>
        <a class="dropdown-item" href="<?php echo e(base_url('privacy.php')); ?>" role="menuitem">Kebijakan Privasi</a>
        <a class="dropdown-item" href="<?php echo e(base_url('user.php')); ?>" role="menuitem">Pustaka &amp; Profil</a>
        <div class="dropdown-divider" role="separator"></div>
        <div class="dropdown-section-label" role="none">Kanal Darurat</div>
        <?php foreach (iro_social_links() as $navCh): ?>
          <?php if ($navCh['url'] !== ''): ?>
            <a class="dropdown-item" href="<?php echo e($navCh['url']); ?>" target="_blank" rel="noopener noreferrer" role="menuitem"><?php echo e($navCh['label']); ?></a>
          <?php else: ?>
            <span class="dropdown-item muted" role="none"><?php echo e($navCh['label']); ?></span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <a class="brand" href="<?php echo e(base_url('index.php')); ?>" aria-label="Iro Komik, Beranda">
        <img class="brand-logo brand-logo-dark" src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" width="124" height="30" decoding="async">
        <img class="brand-logo brand-logo-light" src="<?php echo e(asset_url('assets/img/logo-light.png')); ?>" alt="Iro Komik" width="124" height="30" decoding="async">
      </a>
    </div>

    <div class="nav-right">
      <form class="nav-search" action="<?php echo e(base_url('browse.php')); ?>" method="get" role="search">
        <label class="sr-only" for="navSearchInput">Cari judul komik</label>
        <svg class="nav-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
          <circle cx="11" cy="11" r="7"></circle>
          <line x1="20" y1="20" x2="16.5" y2="16.5"></line>
        </svg>
        <input type="search" id="navSearchInput" name="q" class="nav-search-input" placeholder="Cari komik" autocomplete="off" value="<?php echo e($navSearchValue); ?>">
        <div class="dropdown-panel search-dropdown" id="searchDropdown" aria-live="polite"></div>
      </form>

      <?php if ($iroCurrentUser === null): ?>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Login</button>
      <?php else: ?>
        <button type="button" class="icon-btn" data-dropdown-toggle="notifPopup" aria-label="Notifikasi" aria-haspopup="true" aria-expanded="false">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
          </svg>
          <span class="notif-dot" data-notif-dot<?php echo $unreadTotal > 0 ? '' : ' hidden'; ?>></span>
        </button>
        <div class="dropdown-panel dropdown-right notif-popup" id="notifPopup" role="region" aria-label="Daftar notifikasi">
          <div class="notif-head">
            <strong>Notifikasi</strong>
            <button type="button" class="section-link" data-notif-mark-all>Tandai semua dibaca</button>
          </div>
          <div class="notif-tabs">
            <button type="button" class="notif-tab is-active" data-notif-tab="comic">Komik<span id="notifComicBadge"><?php echo (int) ($iroUnreadCounts['comic'] ?? 0) > 0 ? ' (' . (int) $iroUnreadCounts['comic'] . ')' : ''; ?></span></button>
            <button type="button" class="notif-tab" data-notif-tab="community">Komunitas<span id="notifCommunityBadge"><?php echo (int) ($iroUnreadCounts['community'] ?? 0) > 0 ? ' (' . (int) $iroUnreadCounts['community'] . ')' : ''; ?></span></button>
          </div>
          <div class="notif-list" id="notifPopupList">
            <div class="muted" style="padding:14px;text-align:center;">Klik ikon lonceng untuk memuat notifikasi.</div>
          </div>
          <a class="notif-foot" href="<?php echo e(base_url('user.php?tab=notifications')); ?>">Lihat semua notifikasi</a>
        </div>

        <button type="button" class="nav-avatar" data-dropdown-toggle="avatarDropdown" aria-label="Menu akun <?php echo e((string) $iroCurrentUser['display_name']); ?>" aria-haspopup="true" aria-expanded="false">
          <?php $navAvatarUrl = iro_asset_url((string) ($iroCurrentUser['avatar_path'] ?? '')); ?>
          <?php if ($navAvatarUrl !== ''): ?>
            <img src="<?php echo e($navAvatarUrl); ?>" alt="Avatar <?php echo e((string) $iroCurrentUser['display_name']); ?>" width="36" height="36" decoding="async">
          <?php else: ?>
            <span aria-hidden="true"><?php echo e(iro_initial_letter((string) $iroCurrentUser['display_name'])); ?></span>
          <?php endif; ?>
        </button>
        <div class="dropdown-panel dropdown-right" id="avatarDropdown" role="menu" aria-label="Menu pengguna">
          <div class="dropdown-header" role="none">
            <span class="nav-avatar" aria-hidden="true">
              <?php if ($navAvatarUrl !== ''): ?>
                <img src="<?php echo e($navAvatarUrl); ?>" alt="" width="36" height="36" decoding="async">
              <?php else: ?>
                <span><?php echo e(iro_initial_letter((string) $iroCurrentUser['display_name'])); ?></span>
              <?php endif; ?>
            </span>
            <div class="search-result-meta">
              <div class="search-result-title"><?php echo e((string) $iroCurrentUser['display_name']); ?></div>
              <div class="search-result-sub">@<?php echo e((string) $iroCurrentUser['username']); ?></div>
            </div>
          </div>
          <div class="dropdown-divider" role="separator"></div>
          <a class="dropdown-item" href="<?php echo e(base_url('user.php?tab=profile')); ?>" role="menuitem">Profil Saya</a>
          <a class="dropdown-item" href="<?php echo e(base_url('user.php?tab=library')); ?>" role="menuitem">Komik Diikuti</a>
          <a class="dropdown-item" href="<?php echo e(base_url('user.php?tab=history')); ?>" role="menuitem">Riwayat Baca</a>
          <a class="dropdown-item" href="<?php echo e(base_url('user.php?tab=collections')); ?>" role="menuitem">Koleksi</a>
          <a class="dropdown-item" href="<?php echo e(base_url('user.php?tab=notifications')); ?>" role="menuitem">
            <span>Notifikasi</span>
            <span class="badge badge-accent" data-notif-count><?php echo $unreadTotal > 0 ? (string) $unreadTotal : ''; ?></span>
          </a>
          <div class="dropdown-divider" role="separator"></div>
          <button type="button" class="dropdown-item is-danger" data-action="logout" role="menuitem">Keluar</button>
        </div>
      <?php endif; ?>
    </div>
  </div>
</header>
