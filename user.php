<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/includes/comic_card.php';
require_once __DIR__ . '/models/GamificationModel.php';
require_once __DIR__ . '/models/CollectionModel.php';

$activeNav = 'profile';
$publicUsername = isset($_GET['u']) ? trim((string) $_GET['u']) : '';

// Mode 1: Public Reader Profile (?u=<username>)
if ($publicUsername !== '') {
    $profile = GamificationModel::getPublicProfile($publicUsername);
    if ($profile === null) {
        require __DIR__ . '/404.php';
        exit;
    }

    $ptab = strtolower(trim((string) ($_GET['ptab'] ?? 'bookmarks')));
    if (!in_array($ptab, array('bookmarks', 'posts', 'comments'), true)) {
        $ptab = 'bookmarks';
    }

    $rank = $profile['rank_info'];
    $avatarUrl = iro_asset_url((string) ($profile['avatar_path'] ?? ''));
    $bannerUrl = iro_asset_url((string) ($profile['banner_path'] ?? ''));
    $joinDate = strtotime((string) $profile['created_at']);
    $joinLabel = $joinDate !== false ? date('d M Y', $joinDate) : '-';

    $pageTitle = (string) $profile['display_name'] . ' (@' . (string) $profile['username'] . ') | Iro Komik';
    $pageDescription = 'Profil pembaca publik ' . (string) $profile['display_name'] . ' di Iro Komik.';
    $pageScripts = array('assets/js/comic-detail.js');

    require __DIR__ . '/includes/head.php';
    require __DIR__ . '/includes/navbar.php';
    ?>
    <main class="container browse-shell" id="mainContent">
      <div class="profile-banner">
        <?php if ($bannerUrl !== ''): ?>
          <img src="<?php echo e($bannerUrl); ?>" alt="Banner profil <?php echo e((string) $profile['display_name']); ?>" width="1200" height="168" decoding="async">
        <?php endif; ?>
      </div>

      <div class="profile-head">
        <div class="profile-avatar" style="display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:800;color:var(--accent);">
          <?php if ($avatarUrl !== ''): ?>
            <img src="<?php echo e($avatarUrl); ?>" alt="Avatar <?php echo e((string) $profile['display_name']); ?>" width="92" height="92" decoding="async">
          <?php else: ?>
            <span><?php echo e(iro_initial_letter((string) $profile['display_name'])); ?></span>
          <?php endif; ?>
        </div>
        <div style="flex:1;min-width:0;">
          <h1 style="margin:0;font-size:1.5rem;"><?php echo e((string) $profile['display_name']); ?></h1>
          <div class="muted" style="font-size:0.88rem;">@<?php echo e((string) $profile['username']); ?> &middot; Bergabung <?php echo e($joinLabel); ?></div>
        </div>
      </div>

      <div class="stat-cards">
        <div class="stat-card">
          <div class="stat-value"><?php echo (int) $profile['stats']['history_count']; ?></div>
          <div class="stat-label">Riwayat</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo (int) $profile['stats']['bookmark_count']; ?></div>
          <div class="stat-label">Bookmark</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo (int) $profile['stats']['review_count']; ?></div>
          <div class="stat-label">Review</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo (int) $profile['stats']['comment_count']; ?></div>
          <div class="stat-label">Komentar</div>
        </div>
      </div>

      <div class="form-grid-2">
        <section class="panel" aria-label="Iro XP">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <h2 style="margin:0;font-size:1rem;">Iro XP</h2>
            <span class="badge badge-accent"><?php echo e((string) $rank['rank_name']); ?></span>
          </div>
          <div style="font-size:1.25rem;font-weight:800;margin-top:6px;">
            <?php echo (int) $profile['iro_xp']; ?> XP
            <?php if ($rank['next_rank_xp'] !== null): ?>
              <span class="muted" style="font-size:0.82rem;font-weight:500;">/ <?php echo (int) $rank['next_rank_xp']; ?> XP ke <?php echo e((string) $rank['next_rank_name']); ?></span>
            <?php endif; ?>
          </div>
          <?php $pubXpPct = (int) round((float) $rank['progress_percent']); ?>
          <div class="xp-bar" role="progressbar" aria-valuenow="<?php echo $pubXpPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres Iro XP">
            <span style="width:<?php echo number_format((float) $rank['progress_percent'], 1, '.', ''); ?>%;"></span>
          </div>
        </section>

        <section class="panel" aria-label="Gelar pembaca">
          <h2 style="margin:0 0 10px;font-size:1rem;">Gelar</h2>
          <?php if (count($profile['titles']) === 0): ?>
            <p class="muted" style="margin:0;font-size:0.86rem;">Belum ada gelar yang terbuka.</p>
          <?php else: ?>
            <div class="chip-row">
              <?php foreach ($profile['titles'] as $title): ?>
                <span class="badge <?php echo $title['tier'] === 'epic' ? 'badge-gold' : ($title['tier'] === 'rare' ? 'badge-accent' : ''); ?>">
                  <?php echo e((string) $title['label']); ?>
                </span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>

      <nav class="profile-tabs" aria-label="Tab profil publik">
        <a class="detail-tab<?php echo $ptab === 'bookmarks' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?u=' . rawurlencode($publicUsername) . '&ptab=bookmarks')); ?>">Bookmark (<?php echo count($profile['bookmarks']); ?>)</a>
        <a class="detail-tab<?php echo $ptab === 'posts' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?u=' . rawurlencode($publicUsername) . '&ptab=posts')); ?>">Postingan (<?php echo count($profile['posts']); ?>)</a>
        <a class="detail-tab<?php echo $ptab === 'comments' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?u=' . rawurlencode($publicUsername) . '&ptab=comments')); ?>">Komentar (<?php echo count($profile['comments']); ?>)</a>
      </nav>

      <?php if ($ptab === 'bookmarks'): ?>
        <?php if (count($profile['bookmarks']) === 0): ?>
          <div class="empty-state muted">Belum ada bookmark publik.</div>
        <?php else: ?>
          <div class="latest-grid">
            <?php foreach ($profile['bookmarks'] as $bm): ?>
              <?php
                $folderLbl = iro_folder_labels()[(string) $bm['folder_status']] ?? (string) $bm['folder_status'];
                echo iro_render_comic_card($bm, array('subtitle' => $folderLbl));
              ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      <?php elseif ($ptab === 'posts'): ?>
        <?php if (count($profile['posts']) === 0): ?>
          <div class="empty-state muted">Belum ada postingan komunitas.</div>
        <?php else: ?>
          <?php foreach ($profile['posts'] as $pp): ?>
            <article class="panel" style="margin-bottom:10px;">
              <h3 style="margin:0 0 6px;font-size:1rem;">
                <a href="<?php echo e(base_url('community.php?post=' . (int) $pp['id'])); ?>"><?php echo e((string) $pp['title']); ?></a>
              </h3>
              <div class="muted" style="font-size:0.8rem;">
                <?php echo e(iro_community_categories()[(string) $pp['category']] ?? (string) $pp['category']); ?>
                &middot; <?php echo e(time_ago_id((string) $pp['created_at'])); ?>
                &middot; <?php echo (int) $pp['comments_count']; ?> komentar
              </div>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php else: ?>
        <?php if (count($profile['comments']) === 0): ?>
          <div class="empty-state muted">Belum ada komentar publik.</div>
        <?php else: ?>
          <?php foreach ($profile['comments'] as $pc): ?>
            <article class="comment-card">
              <div class="muted" style="font-size:0.78rem;margin-bottom:6px;">
                Pada <?php echo e((string) $pc['target_type']); ?> #<?php echo (int) $pc['target_id']; ?>
                &middot; <?php echo e(time_ago_id((string) $pc['created_at'])); ?>
              </div>
              <p style="margin:0;"><?php echo iro_render_comment_body((string) $pc['body'], !empty($pc['has_spoiler'])); ?></p>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php endif; ?>
    </main>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Mode 2: Guest without ?u=
if ($iroCurrentUser === null) {
    $pageTitle = 'Masuk ke Akun | Iro Komik';
    $pageDescription = 'Masuk untuk mengakses pustaka komik, riwayat baca, antrean, koleksi, dan notifikasi.';
    require __DIR__ . '/includes/head.php';
    require __DIR__ . '/includes/navbar.php';
    ?>
    <main class="standalone-shell" id="mainContent">
      <section class="empty-state">
        <h1 style="margin:0 0 8px;font-size:1.5rem;">Pustaka &amp; Profil Pembaca</h1>
        <p class="muted" style="margin:0 auto 20px;max-width:420px;">
          Masuk ke akun Iro Komik untuk menyimpan komik ke 6 folder, melanjutkan riwayat baca, mengelola antrean, dan mengumpulkan Iro XP serta Gelar.
        </p>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
          <button type="button" class="btn btn-primary" data-modal-open="authModal" data-auth-mode="login">Masuk</button>
          <button type="button" class="btn" data-modal-open="authModal" data-auth-mode="register">Daftar</button>
        </div>
      </section>
    </main>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Mode 3: Logged-in user personal space
$uid = (int) $iroCurrentUser['id'];
$tab = strtolower(trim((string) ($_GET['tab'] ?? 'profile')));
if (!in_array($tab, array('profile', 'library', 'history', 'queue', 'collections', 'notifications'), true)) {
    $tab = 'profile';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['action'] ?? '')));
    if (!verify_csrf(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null)) {
        iro_public_flash('Token keamanan tidak valid.', 'error');
        iro_redirect(base_url('user.php?tab=' . rawurlencode($tab)));
    }

    $pdo = db();
    try {
        if ($action === 'update_profile') {
            $displayName = trim((string) ($_POST['display_name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $newPassword = (string) ($_POST['new_password'] ?? '');

            $nameLen = function_exists('mb_strlen') ? mb_strlen($displayName, 'UTF-8') : strlen($displayName);
            if ($nameLen < 2 || $nameLen > 100) {
                throw new InvalidArgumentException('Nama tampilan harus 2–100 karakter.');
            }
            if (preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username) !== 1) {
                throw new InvalidArgumentException('Username harus 3–30 karakter (huruf, angka, _, ., -).');
            }
            if ($email === '' || strlen($email) > 180 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('Alamat email tidak valid.');
            }
            if ($newPassword !== '' && (strlen($newPassword) < 6 || strlen($newPassword) > 255)) {
                throw new InvalidArgumentException('Kata sandi baru harus 6–255 karakter.');
            }

            $dupStmt = $pdo->prepare('SELECT id FROM users WHERE (username = :u OR email = :e) AND id <> :id LIMIT 1');
            $dupStmt->execute(array(':u' => $username, ':e' => $email, ':id' => $uid));
            if ($dupStmt->fetchColumn() !== false) {
                throw new InvalidArgumentException('Username atau email sudah digunakan akun lain.');
            }

            $oldAvatarPath = (string) ($iroCurrentUser['avatar_path'] ?? '');
            $oldBannerPath = (string) ($iroCurrentUser['banner_path'] ?? '');
            $avatarPath = $oldAvatarPath;
            $bannerPath = $oldBannerPath;
            $newUploadedAbs = array();
            $oldFilesToRemove = array();

            try {
                $uploadDirs = array('avatar' => 'avatars', 'banner' => 'banners');
                foreach ($uploadDirs as $field => $subDir) {
                    if (isset($_FILES[$field]) && is_array($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $chk = validate_image_upload($_FILES[$field], 5 * 1024 * 1024, true);
                        if (!$chk['ok']) {
                            throw new InvalidArgumentException((string) $chk['error']);
                        }
                        $relDir = 'uploads/' . $subDir;
                        $absDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subDir;
                        if (!is_dir($absDir)) {
                            mkdir($absDir, 0755, true);
                        }
                        $filename = $uid . '_' . bin2hex(random_bytes(8)) . '.' . $chk['ext'];
                        $destAbs = $absDir . DIRECTORY_SEPARATOR . $filename;
                        if (!move_uploaded_file((string) $_FILES[$field]['tmp_name'], $destAbs)) {
                            throw new RuntimeException('Gagal menyimpan file gambar.');
                        }
                        $newUploadedAbs[] = $destAbs;
                        if ($field === 'avatar') {
                            if ($oldAvatarPath !== '' && strpos($oldAvatarPath, 'uploads/avatars/') === 0) {
                                $oldFilesToRemove[] = array('base' => $absDir, 'rel' => $oldAvatarPath);
                            }
                            $avatarPath = $relDir . '/' . $filename;
                        } else {
                            if ($oldBannerPath !== '' && strpos($oldBannerPath, 'uploads/banners/') === 0) {
                                $oldFilesToRemove[] = array('base' => $absDir, 'rel' => $oldBannerPath);
                            }
                            $bannerPath = $relDir . '/' . $filename;
                        }
                    }
                }

                if ($newPassword !== '') {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $upd = $pdo->prepare(
                        'UPDATE users SET display_name = :d, username = :u, email = :e, avatar_path = :a, banner_path = :b, password_hash = :p WHERE id = :id'
                    );
                    $upd->execute(array(':d' => $displayName, ':u' => $username, ':e' => $email, ':a' => $avatarPath, ':b' => $bannerPath, ':p' => $hash, ':id' => $uid));
                } else {
                    $upd = $pdo->prepare(
                        'UPDATE users SET display_name = :d, username = :u, email = :e, avatar_path = :a, banner_path = :b WHERE id = :id'
                    );
                    $upd->execute(array(':d' => $displayName, ':u' => $username, ':e' => $email, ':a' => $avatarPath, ':b' => $bannerPath, ':id' => $uid));
                }
            } catch (Throwable $e) {
                foreach ($newUploadedAbs as $tmpAbs) {
                    if (is_file($tmpAbs)) {
                        @unlink($tmpAbs);
                    }
                }
                throw $e;
            }

            foreach ($oldFilesToRemove as $oldSpec) {
                $baseReal = realpath($oldSpec['base']);
                $candidateReal = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldSpec['rel']));
                if (
                    $baseReal !== false
                    && $candidateReal !== false
                    && strpos($candidateReal, $baseReal . DIRECTORY_SEPARATOR) === 0
                    && is_file($candidateReal)
                ) {
                    @unlink($candidateReal);
                }
            }

            if ($newPassword !== '') {
                regenerate_session_safely();
                rotate_csrf_token();
            }

            $_SESSION['user'] = sanitize_session_account(array_merge($iroCurrentUser, array(
                'display_name' => $displayName,
                'username' => $username,
                'email' => $email,
                'avatar_path' => $avatarPath,
                'banner_path' => $bannerPath,
            )));
            iro_public_flash('Profil berhasil diperbarui.', 'success');
        } elseif ($action === 'move_folder') {
            $comicId = (int) ($_POST['comic_id'] ?? 0);
            $folder = trim((string) ($_POST['folder'] ?? ''));
            UserLibraryModel::setFollowStatus($uid, $comicId, ($folder === 'unfollow' || $folder === '') ? null : $folder);
            iro_public_flash('Status pustaka diperbarui.', 'success');
        } elseif ($action === 'queue_remove') {
            UserLibraryModel::removeFromQueue($uid, (int) ($_POST['chapter_id'] ?? 0));
            iro_public_flash('Chapter dihapus dari antrean.', 'success');
        } elseif ($action === 'queue_clear') {
            UserLibraryModel::clearQueue($uid);
            iro_public_flash('Antrean baca dikosongkan.', 'success');
        } elseif ($action === 'notif_mark_all') {
            $nTab = isset($_POST['ntab']) ? (string) $_POST['ntab'] : null;
            NotificationModel::markAllRead($uid, ($nTab === 'comic' || $nTab === 'community') ? $nTab : null);
            iro_public_flash('Semua notifikasi ditandai dibaca.', 'success');
        }
    } catch (InvalidArgumentException $e) {
        iro_public_flash($e->getMessage(), 'error');
    } catch (RuntimeException $e) {
        iro_public_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        error_log('Iro Komik user action failed: ' . $e->getMessage());
        iro_public_flash('Terjadi kesalahan saat menyimpan data.', 'error');
    }

    iro_redirect(base_url('user.php?tab=' . rawurlencode($tab)));
}

$flash = iro_public_flash();
$freshStmt = db()->prepare('SELECT id, username, display_name, email, status, avatar_path, banner_path, iro_xp, created_at FROM users WHERE id = :id LIMIT 1');
$freshStmt->execute(array(':id' => $uid));
$meRow = $freshStmt->fetch(PDO::FETCH_ASSOC);
if ($meRow === false || (string) ($meRow['status'] ?? '') !== 'active') {
    logout_user_session();
    iro_redirect(base_url('user.php'));
}

$rankInfo = GamificationModel::getRankInfo((int) $meRow['iro_xp']);
$myTitles = GamificationModel::syncTitles($uid);
$myMissions = $tab === 'profile' ? GamificationModel::getUserMissionProgress($uid) : array();
$folderLabels = iro_folder_labels();
$pageTitle = 'Akun & Pustaka Saya | Iro Komik';
$pageDescription = 'Kelola profil pembaca, judul yang diikuti, riwayat baca, antrean baca, koleksi, dan notifikasi.';

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container browse-shell" id="mainContent">
  <div class="section-head" style="flex-wrap:wrap;margin-top:6px;margin-bottom:16px;">
    <h1 style="margin:0;font-size:1.5rem;">Ruang Pembaca</h1>
    <a class="btn btn-sm" href="<?php echo e(base_url('user.php?u=' . rawurlencode((string) $meRow['username']))); ?>">Lihat Profil Publik</a>
  </div>

  <?php if ($flash !== null): ?>
    <div class="alert <?php echo $flash['type'] === 'error' ? 'alert-error' : 'alert-success'; ?>" role="alert">
      <?php echo e((string) $flash['message']); ?>
    </div>
  <?php endif; ?>

  <nav class="profile-tabs" aria-label="Menu akun pribadi">
    <a class="detail-tab<?php echo $tab === 'profile' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=profile')); ?>">Edit Profil</a>
    <a class="detail-tab<?php echo $tab === 'library' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=library')); ?>">Judul yang Diikuti</a>
    <a class="detail-tab<?php echo $tab === 'history' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=history')); ?>">Riwayat Baca</a>
    <a class="detail-tab<?php echo $tab === 'queue' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=queue')); ?>">Antrean Baca</a>
    <a class="detail-tab<?php echo $tab === 'collections' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=collections')); ?>">Koleksi Saya</a>
  </nav>

  <?php if ($tab === 'profile'): ?>
    <div class="form-grid-2" style="margin-bottom:18px;">
      <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <strong>Iro XP</strong>
          <span class="badge badge-accent"><?php echo e((string) $rankInfo['rank_name']); ?></span>
        </div>
        <div style="font-size:1.2rem;font-weight:800;margin-top:6px;"><?php echo (int) $meRow['iro_xp']; ?> XP</div>
        <?php $myXpPct = (int) round((float) $rankInfo['progress_percent']); ?>
        <div class="xp-bar" role="progressbar" aria-valuenow="<?php echo $myXpPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres Iro XP"><span style="width:<?php echo number_format((float) $rankInfo['progress_percent'], 1, '.', ''); ?>%;"></span></div>
      </div>
      <div class="panel">
        <strong>Gelar Terbuka</strong>
        <div class="chip-row" style="margin-top:8px;">
          <?php if (count($myTitles) === 0): ?>
            <span class="muted" style="font-size:0.84rem;">Selesaikan misi gelar di bawah untuk membuka gelar.</span>
          <?php else: ?>
            <?php foreach ($myTitles as $mt): ?>
              <?php $mtCls = $mt['tier'] === 'epic' ? 'badge-gold' : ($mt['tier'] === 'rare' ? 'badge-accent' : ''); ?>
              <span class="badge <?php echo $mtCls; ?>"><?php echo e((string) $mt['label']); ?></span>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if (count($myMissions) > 0): ?>
      <section class="panel" style="margin-bottom:18px;" aria-label="Misi gelar aktif">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
          <h2 style="margin:0;font-size:1.02rem;">Misi Gelar</h2>
          <span class="muted" style="font-size:0.8rem;">Dikelola khusus oleh Super Admin</span>
        </div>
        <div class="form-grid-2" style="gap:10px;">
          <?php foreach ($myMissions as $ms): ?>
            <?php
              $msCls = $ms['tier'] === 'epic' ? 'badge-gold' : ($ms['tier'] === 'rare' ? 'badge-accent' : '');
              $msPct = (int) round((float) $ms['progress_percent']);
            ?>
            <div style="padding:12px;border-radius:var(--radius-sm);background:var(--bg-elevated);border:1px solid var(--border);">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <span class="badge <?php echo $msCls; ?>"><?php echo e((string) $ms['label']); ?></span>
                <span style="font-size:0.78rem;font-weight:700;color:<?php echo $ms['is_unlocked'] ? 'var(--accent)' : 'var(--text-muted)'; ?>;">
                  <?php echo $ms['is_unlocked'] ? 'Terbuka' : ((int) $ms['current_value'] . ' / ' . (int) $ms['threshold']); ?>
                </span>
              </div>
              <div class="muted" style="font-size:0.8rem;margin-top:6px;"><?php echo e((string) $ms['description']); ?></div>
              <div class="xp-bar" style="margin-top:8px;" role="progressbar" aria-valuenow="<?php echo $msPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progres misi <?php echo e((string) $ms['label']); ?>">
                <span style="width:<?php echo number_format((float) $ms['progress_percent'], 1, '.', ''); ?>%;"></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <form class="panel" action="<?php echo e(base_url('user.php?tab=profile')); ?>" method="post" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
      <input type="hidden" name="action" value="update_profile">
      <h2 style="margin:0 0 14px;font-size:1.08rem;">Edit Profil</h2>
      <div class="form-grid-2">
        <div class="form-field">
          <label class="form-label" for="profDisplay">Nama Tampilan</label>
          <input class="input" type="text" id="profDisplay" name="display_name" value="<?php echo e((string) $meRow['display_name']); ?>" required maxlength="100">
        </div>
        <div class="form-field">
          <label class="form-label" for="profUsername">Username</label>
          <input class="input" type="text" id="profUsername" name="username" value="<?php echo e((string) $meRow['username']); ?>" required maxlength="30">
        </div>
        <div class="form-field">
          <label class="form-label" for="profEmail">Email</label>
          <input class="input" type="email" id="profEmail" name="email" value="<?php echo e((string) $meRow['email']); ?>" required maxlength="180">
        </div>
        <div class="form-field">
          <label class="form-label" for="profPass">Kata Sandi Baru <span class="muted">(opsional)</span></label>
          <input class="input" type="password" id="profPass" name="new_password" minlength="6" autocomplete="new-password" placeholder="Biarkan kosong jika tidak diganti">
        </div>
        <div class="form-field">
          <label class="form-label" for="profAvatar">Avatar (JPG/PNG/WEBP, maks 5 MB)</label>
          <input class="input" type="file" id="profAvatar" name="avatar" accept="image/jpeg,image/png,image/webp">
        </div>
        <div class="form-field">
          <label class="form-label" for="profBanner">Banner (JPG/PNG/WEBP, maks 5 MB)</label>
          <input class="input" type="file" id="profBanner" name="banner" accept="image/jpeg,image/png,image/webp">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
    </form>

  <?php elseif ($tab === 'library'): ?>
    <?php
      $folder = strtolower(trim((string) ($_GET['folder'] ?? 'all')));
      $libSearch = trim((string) ($_GET['q'] ?? ''));
      $libPage = max(1, (int) ($_GET['page'] ?? 1));
      $libRes = UserLibraryModel::getFollowedList($uid, $folder, $libSearch, 'updated', $libPage, 20);
    ?>
    <div class="chip-row" style="margin-bottom:14px;">
      <a class="chip<?php echo $folder === 'all' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=library&folder=all')); ?>">Semua</a>
      <?php foreach ($folderLabels as $fk => $fl): ?>
        <a class="chip<?php echo $folder === $fk ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=library&folder=' . rawurlencode($fk))); ?>"><?php echo e($fl); ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (count($libRes['items']) === 0): ?>
      <div class="empty-state muted">
        Belum ada komik pada folder ini.
        <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Cari Komik</a></div>
      </div>
    <?php else: ?>
      <div class="compact-list">
        <?php foreach ($libRes['items'] as $li): ?>
          <div class="compact-item" style="flex-wrap:wrap;">
            <img src="<?php echo e(iro_cover_src((string) $li['cover_path'])); ?>" alt="Sampul <?php echo e((string) $li['comic_title']); ?>" width="48" height="68" loading="lazy" decoding="async">
            <div class="compact-info">
              <div class="compact-title"><a href="<?php echo e(base_url('comic.php?slug=' . rawurlencode((string) $li['comic_slug']))); ?>"><?php echo e((string) $li['comic_title']); ?></a></div>
              <div class="comic-meta">Dibaca <?php echo (int) $li['read_chapters']; ?>/<?php echo (int) $li['total_chapters']; ?> bab</div>
            </div>
            <form action="<?php echo e(base_url('user.php?tab=library')); ?>" method="post" style="display:flex;gap:6px;align-items:center;">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="move_folder">
              <input type="hidden" name="comic_id" value="<?php echo (int) $li['comic_id']; ?>">
              <select class="select" name="folder" style="width:auto;min-height:32px;font-size:0.82rem;" aria-label="Pindah folder">
                <?php foreach ($folderLabels as $fk => $fl): ?>
                  <option value="<?php echo e($fk); ?>"<?php echo $li['folder_status'] === $fk ? ' selected' : ''; ?>><?php echo e($fl); ?></option>
                <?php endforeach; ?>
                <option value="unfollow">Berhenti mengikuti</option>
              </select>
              <button type="submit" class="btn btn-sm">Simpan</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
      <?php echo iro_render_pagination((int) $libRes['page'], (int) $libRes['total_pages'], array('tab' => 'library', 'folder' => $folder), 'user.php'); ?>
    <?php endif; ?>

  <?php elseif ($tab === 'history'): ?>
    <?php
      $hPage = max(1, (int) ($_GET['page'] ?? 1));
      $histRes = UserLibraryModel::getReadHistory($uid, $hPage, 20);
    ?>
    <?php if (count($histRes['items']) === 0): ?>
      <div class="empty-state muted">
        Riwayat baca masih kosong. Mulai baca satu bab agar progresmu tercatat otomatis.
        <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Buka Daftar Komik</a></div>
      </div>
    <?php else: ?>
      <div class="latest-grid">
        <?php foreach ($histRes['items'] as $hi): ?>
          <?php
            $sub = 'Ch. ' . format_chapter_number((float) $hi['last_chapter_number'])
                . ((int) $hi['total_chapters'] > 0 ? '/' . (int) $hi['total_chapters'] : '');
            echo iro_render_comic_card($hi, array(
                'subtitle' => $sub,
                'read_url' => base_url('read.php?chapter_id=' . (int) $hi['last_chapter_id']),
                'show_progress' => true,
                'progress_percent' => (float) $hi['progress_percent'],
            ));
          ?>
        <?php endforeach; ?>
      </div>
      <?php echo iro_render_pagination((int) $histRes['page'], (int) $histRes['total_pages'], array('tab' => 'history'), 'user.php'); ?>
    <?php endif; ?>

  <?php elseif ($tab === 'queue'): ?>
    <?php $queueItems = UserLibraryModel::getQueue($uid); ?>
    <div class="queue-toolbar">
      <span><strong><?php echo count($queueItems); ?> / <?php echo UserLibraryModel::MAX_QUEUE_SIZE; ?></strong> chapter dalam antrean baca</span>
      <?php if (count($queueItems) > 0): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <a class="btn btn-primary btn-sm" href="<?php echo e(base_url('read.php?chapter_id=' . (int) $queueItems[0]['chapter_id'] . '&queue=1')); ?>">Mulai Baca Antrean</a>
          <form action="<?php echo e(base_url('user.php?tab=queue')); ?>" method="post">
            <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
            <input type="hidden" name="action" value="queue_clear">
            <button type="submit" class="btn btn-sm btn-danger">Kosongkan</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
    <?php if (count($queueItems) === 0): ?>
      <div class="empty-state muted">
        Antrean baca kosong. Klik kanan atau tekan lama kartu komik untuk menambahkan chapter.
        <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Pilih Komik</a></div>
      </div>
    <?php else: ?>
      <div class="compact-list">
        <?php foreach ($queueItems as $qi): ?>
          <div class="compact-item">
            <img src="<?php echo e(iro_cover_src((string) $qi['cover_path'])); ?>" alt="Sampul <?php echo e((string) $qi['comic_title']); ?>" width="48" height="68" loading="lazy" decoding="async">
            <div class="compact-info">
              <div class="compact-title"><a href="<?php echo e(base_url('read.php?chapter_id=' . (int) $qi['chapter_id'] . '&queue=1')); ?>"><?php echo e((string) $qi['comic_title']); ?> - Ch. <?php echo e(format_chapter_number((float) $qi['chapter_number'])); ?></a></div>
              <div class="comic-meta"><?php echo e((string) $qi['chapter_title']); ?></div>
            </div>
            <form action="<?php echo e(base_url('user.php?tab=queue')); ?>" method="post">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="queue_remove">
              <input type="hidden" name="chapter_id" value="<?php echo (int) $qi['chapter_id']; ?>">
              <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php elseif ($tab === 'collections'): ?>
    <?php
      $ctab = (isset($_GET['ctab']) && $_GET['ctab'] === 'liked') ? 'liked' : 'mine';
      $cols = CollectionModel::listByUser($uid, $ctab);
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
      <div class="tab-pills">
        <a class="tab-pill<?php echo $ctab === 'mine' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=collections&ctab=mine')); ?>">Buatan Saya</a>
        <a class="tab-pill<?php echo $ctab === 'liked' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=collections&ctab=liked')); ?>">Disukai</a>
      </div>
      <a class="btn btn-primary btn-sm" href="<?php echo e(base_url('collections.php')); ?>">Kelola / Buat Koleksi</a>
    </div>
    <?php if (count($cols) === 0): ?>
      <div class="empty-state muted">
        Belum ada koleksi pada daftar ini.
        <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('collections.php')); ?>">Jelajahi atau Buat Koleksi</a></div>
      </div>
    <?php else: ?>
      <div class="collection-grid">
        <?php foreach ($cols as $c): ?>
          <article class="panel">
            <h3 style="margin:0 0 6px;font-size:1rem;"><a href="<?php echo e(base_url('collections.php?id=' . (int) $c['id'])); ?>"><?php echo e((string) $c['title']); ?></a></h3>
            <div class="muted" style="font-size:0.82rem;"><?php echo (int) $c['item_count']; ?> komik &middot; <?php echo !empty($c['is_public']) ? 'Publik' : 'Privat'; ?></div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <?php
      $ntab = (isset($_GET['ntab']) && $_GET['ntab'] === 'community') ? 'community' : 'comic';
      $notifs = NotificationModel::listNotifications($uid, $ntab, false, 50);
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
      <div class="tab-pills">
        <a class="tab-pill<?php echo $ntab === 'comic' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=notifications&ntab=comic')); ?>">Komik</a>
        <a class="tab-pill<?php echo $ntab === 'community' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('user.php?tab=notifications&ntab=community')); ?>">Komunitas</a>
      </div>
      <form action="<?php echo e(base_url('user.php?tab=notifications')); ?>" method="post">
        <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
        <input type="hidden" name="action" value="notif_mark_all">
        <input type="hidden" name="ntab" value="<?php echo e($ntab); ?>">
        <button type="submit" class="btn btn-sm">Tandai semua dibaca</button>
      </form>
    </div>
    <?php if (count($notifs) === 0): ?>
      <div class="empty-state muted">Belum ada notifikasi pada tab ini.</div>
    <?php else: ?>
      <div class="panel" style="padding:0;overflow:hidden;">
        <?php foreach ($notifs as $nf): ?>
          <?php $nfLink = iro_asset_url((string) $nf['link_url']); ?>
          <a class="notif-item<?php echo empty($nf['is_read']) ? ' is-unread' : ''; ?>" href="<?php echo e($nfLink !== '' ? $nfLink : '#'); ?>">
            <?php $nt = iro_asset_url((string) ($nf['thumbnail_path'] ?? '')); ?>
            <?php if ($nt !== ''): ?>
              <img class="notif-thumb" src="<?php echo e($nt); ?>" alt="" width="40" height="56" loading="lazy">
            <?php else: ?>
              <div class="notif-thumb" aria-hidden="true"></div>
            <?php endif; ?>
            <div class="search-result-meta">
              <div class="search-result-title"><?php echo e((string) $nf['title']); ?></div>
              <div class="search-result-sub"><?php echo e((string) $nf['subtitle']); ?> &middot; <?php echo e(time_ago_id((string) $nf['created_at'])); ?></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
