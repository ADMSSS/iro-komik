<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/models/CommunityModel.php';
require_once __DIR__ . '/models/ReviewCommentModel.php';

$categories = iro_community_categories();
$userCategories = array();
foreach (CommunityModel::ALLOWED_USER_CATEGORIES as $ck) {
    if (isset($categories[$ck])) {
        $userCategories[$ck] = $categories[$ck];
    }
}

$viewerId = $iroCurrentUser !== null ? (int) $iroCurrentUser['id'] : null;
$postId = isset($_GET['post']) ? (int) $_GET['post'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['action'] ?? '')));
    if ($iroCurrentUser === null) {
        iro_public_flash('Silakan masuk terlebih dahulu.', 'error');
        iro_redirect(base_url('community.php' . ($postId > 0 ? '?post=' . $postId : '')));
    }
    if (!verify_csrf(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null)) {
        iro_public_flash('Token keamanan tidak valid.', 'error');
        iro_redirect(base_url('community.php' . ($postId > 0 ? '?post=' . $postId : '')));
    }

    try {
        if ($action === 'create_post') {
            $cat = strtolower(trim((string) ($_POST['category'] ?? 'general')));
            if ($cat === 'announcement') {
                throw new InvalidArgumentException('Hanya Super Admin yang dapat membuat pengumuman.');
            }
            $linkedComic = (int) ($_POST['comic_id'] ?? 0);
            $pollQuestion = trim((string) ($_POST['poll_question'] ?? ''));
            $pollOptionsRaw = trim((string) ($_POST['poll_options'] ?? ''));
            $pollData = null;
            if ($pollQuestion !== '' || $pollOptionsRaw !== '') {
                $opts = preg_split('/\r\n|\r|\n/', $pollOptionsRaw);
                $pollData = array(
                    'question' => $pollQuestion,
                    'options' => is_array($opts) ? $opts : array(),
                );
            }
            $newPostId = CommunityModel::createPost(
                (int) $iroCurrentUser['id'],
                $cat,
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['body'] ?? ''),
                $linkedComic > 0 ? $linkedComic : null,
                $pollData,
                false
            );
            iro_public_flash('Postingan berhasil diterbitkan.', 'success');
            iro_redirect(base_url('community.php?post=' . $newPostId));
        }

        if ($action === 'vote_post') {
            $targetPost = (int) ($_POST['post_id'] ?? $postId);
            $vote = (int) ($_POST['vote'] ?? 0);
            CommunityModel::votePost($targetPost, (int) $iroCurrentUser['id'], $vote);
            iro_redirect(base_url('community.php' . ($postId > 0 ? '?post=' . $postId : '')));
        }

        if ($action === 'vote_poll' && $postId > 0) {
            CommunityModel::votePoll((int) ($_POST['poll_id'] ?? 0), (int) $iroCurrentUser['id'], (int) ($_POST['option_id'] ?? 0));
            iro_public_flash('Suara polling tersimpan.', 'success');
            iro_redirect(base_url('community.php?post=' . $postId));
        }

        if ($action === 'add_comment' && $postId > 0) {
            ReviewCommentModel::addComment(
                (int) $iroCurrentUser['id'],
                'post',
                $postId,
                (string) ($_POST['body'] ?? '')
            );
            iro_public_flash('Komentar berhasil dikirim.', 'success');
            iro_redirect(base_url('community.php?post=' . $postId . '#postComments'));
        }
    } catch (InvalidArgumentException $e) {
        iro_public_flash($e->getMessage(), 'error');
    } catch (RuntimeException $e) {
        iro_public_flash($e->getMessage(), 'error');
    }
    iro_redirect(base_url('community.php' . ($postId > 0 ? '?post=' . $postId : '')));
}

$flash = iro_public_flash();
$activeNav = 'community';
$pageScripts = array('assets/js/comic-detail.js');

if ($postId > 0) {
    $post = CommunityModel::getPostDetail($postId, $viewerId);
    if ($post === null) {
        require __DIR__ . '/404.php';
        exit;
    }

    if ($viewerId !== null && (string) $post['category'] === 'announcement') {
        try {
            NotificationModel::markOneRead($viewerId, $postId, true);
        } catch (PDOException $e) {
            error_log('Iro Komik announcement mark read failed: ' . $e->getMessage());
        }
    }

    $commentsRes = ReviewCommentModel::listComments('post', $postId, 'best', 1, 80, $viewerId);
    $catLabel = $categories[(string) $post['category']] ?? (string) $post['category'];
    $pageTitle = (string) $post['title'] . ' | Komunitas Iro Komik';
    $pageDescription = iro_excerpt_utf8(
        preg_replace('/\|\|[\s\S]+?\|\|/', '[Spoiler]', (string) $post['body']) ?? (string) $post['body'],
        155
    );

    require __DIR__ . '/includes/head.php';
    require __DIR__ . '/includes/navbar.php';
    ?>
    <main class="container browse-shell" id="mainContent">
      <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

      <?php if ($flash !== null): ?>
        <div class="alert <?php echo $flash['type'] === 'error' ? 'alert-error' : 'alert-success'; ?>" style="margin-top:16px;" role="alert">
          <?php echo e((string) $flash['message']); ?>
        </div>
      <?php endif; ?>

      <div style="margin-top:16px;margin-bottom:10px;">
        <a class="section-link" href="<?php echo e(base_url('community.php')); ?>">&larr; Kembali ke Komunitas</a>
      </div>

      <article class="post-card">
        <div class="vote-col">
          <?php if ($iroCurrentUser !== null): ?>
            <form action="<?php echo e(base_url('community.php?post=' . $postId)); ?>" method="post">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="vote_post">
              <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
              <input type="hidden" name="vote" value="<?php echo (int) $post['user_vote'] === 1 ? '0' : '1'; ?>">
              <button type="submit" class="icon-btn<?php echo (int) $post['user_vote'] === 1 ? ' accent' : ''; ?>" aria-label="Dukung naik"><?php echo iro_icon('arrow_up', 'ico-md'); ?></button>
            </form>
            <span><?php echo (int) $post['upvotes_count']; ?></span>
            <form action="<?php echo e(base_url('community.php?post=' . $postId)); ?>" method="post">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="vote_post">
              <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
              <input type="hidden" name="vote" value="<?php echo (int) $post['user_vote'] === -1 ? '0' : '-1'; ?>">
              <button type="submit" class="icon-btn<?php echo (int) $post['user_vote'] === -1 ? ' accent' : ''; ?>" aria-label="Dukung turun"><?php echo iro_icon('arrow_down', 'ico-md'); ?></button>
            </form>
          <?php else: ?>
            <button type="button" class="icon-btn" data-modal-open="authModal" data-auth-mode="login" aria-label="Masuk untuk vote"><?php echo iro_icon('arrow_up', 'ico-md'); ?></button>
            <span><?php echo (int) $post['upvotes_count']; ?></span>
            <button type="button" class="icon-btn" data-modal-open="authModal" data-auth-mode="login" aria-label="Masuk untuk vote"><?php echo iro_icon('arrow_down', 'ico-md'); ?></button>
          <?php endif; ?>
        </div>

        <div style="min-width:0;flex:1;">
          <div class="chip-row" style="margin-bottom:8px;">
            <span class="badge badge-accent"><?php echo e($catLabel); ?></span>
            <?php if (!empty($post['is_pinned'])): ?><span class="badge badge-gold">Disematkan</span><?php endif; ?>
            <?php if (!empty($post['is_locked'])): ?><span class="badge badge-erotica">Terkunci</span><?php endif; ?>
          </div>
          <h1 style="margin:0 0 8px;font-size:1.5rem;line-height:1.3;"><?php echo e((string) $post['title']); ?></h1>
          <div class="muted" style="font-size:0.84rem;margin-bottom:14px;">
            Oleh <?php echo iro_render_author_link((string) $post['author_username'], (string) $post['author_display_name']); ?>
            &middot; <?php echo e(time_ago_id((string) $post['created_at'])); ?>
          </div>
          <div style="font-size:0.95rem;line-height:1.65;"><?php echo iro_render_spoilers((string) $post['body']); ?></div>

          <?php if (is_array($post['comic_preview'])): ?>
            <?php $cp = $post['comic_preview']; ?>
            <a class="compact-item" style="margin-top:16px;max-width:380px;" href="<?php echo e(base_url('comic.php?slug=' . rawurlencode((string) $cp['slug']))); ?>">
              <img src="<?php echo e(iro_cover_src((string) $cp['cover_path'])); ?>" alt="Sampul <?php echo e((string) $cp['title']); ?>" width="48" height="68" loading="lazy" decoding="async">
              <div class="compact-info">
                <div class="compact-title"><?php echo e((string) $cp['title']); ?></div>
                <div class="comic-meta"><?php echo e(iro_type_label((string) $cp['type'])); ?> &middot; <?php echo iro_icon('star', 'ico-sm'); ?> <?php echo number_format((float) $cp['avg_rating'], 1); ?></div>
              </div>
            </a>
          <?php endif; ?>

          <?php if (is_array($post['poll'])): ?>
            <?php $poll = $post['poll']; ?>
            <div class="panel" style="margin-top:18px;background:var(--bg-card);">
              <h2 style="margin:0 0 8px;font-size:1rem;">Polling: <?php echo e((string) $poll['question']); ?></h2>
              <div class="muted" style="font-size:0.8rem;margin-bottom:8px;"><?php echo (int) $poll['total_votes']; ?> total suara</div>
              <?php foreach ($poll['options'] as $opt): ?>
                <?php $pct = number_format((float) $opt['percent'], 1, '.', ''); ?>
                <?php if ($iroCurrentUser !== null && $poll['viewer_voted_option_id'] === null): ?>
                  <form action="<?php echo e(base_url('community.php?post=' . $postId)); ?>" method="post">
                    <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
                    <input type="hidden" name="action" value="vote_poll">
                    <input type="hidden" name="poll_id" value="<?php echo (int) $poll['id']; ?>">
                    <input type="hidden" name="option_id" value="<?php echo (int) $opt['id']; ?>">
                    <button type="submit" class="poll-option">
                      <span class="poll-fill" style="width:<?php echo $pct; ?>%;"></span>
                      <span><strong><?php echo e((string) $opt['option_text']); ?></strong><span><?php echo e($pct); ?>%</span></span>
                    </button>
                  </form>
                <?php else: ?>
                  <div class="poll-option"<?php echo (int) $poll['viewer_voted_option_id'] === (int) $opt['id'] ? ' style="border-color:var(--accent);"' : ''; ?>>
                    <span class="poll-fill" style="width:<?php echo $pct; ?>%;"></span>
                    <span><strong><?php echo e((string) $opt['option_text']); ?></strong><span><?php echo e($pct); ?>% (<?php echo (int) $opt['votes_count']; ?>)</span></span>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
              <?php if ($iroCurrentUser === null): ?>
                <button type="button" class="btn btn-primary btn-sm" style="margin-top:10px;" data-modal-open="authModal" data-auth-mode="login">Masuk untuk Vote</button>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </article>

      <section class="panel" id="postComments" style="margin-top:20px;" aria-label="Komentar diskusi">
        <h2 class="section-title" style="margin-bottom:14px;">Komentar (<?php echo (int) $post['comments_count']; ?>)</h2>
        <?php if (!empty($post['is_locked'])): ?>
          <div class="alert">Diskusi ini telah dikunci oleh moderator.</div>
        <?php elseif ($iroCurrentUser !== null): ?>
          <form action="<?php echo e(base_url('community.php?post=' . $postId)); ?>" method="post" style="margin-bottom:16px;">
            <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
            <input type="hidden" name="action" value="add_comment">
            <div class="form-field">
              <label class="form-label" for="postCommentBody">Tulis Komentar <span class="muted">(gunakan ||teks|| untuk spoiler)</span></label>
              <textarea class="textarea" id="postCommentBody" name="body" required placeholder="Ikut berdiskusi..."></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Kirim Komentar</button>
          </form>
        <?php else: ?>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
            <span class="muted">Masuk untuk ikut memberikan komentar pada thread ini.</span>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk untuk Berkomentar</button>
          </div>
        <?php endif; ?>

        <?php if (count($commentsRes['items']) === 0): ?>
          <p class="muted" style="margin:0;">Belum ada komentar pada thread ini.</p>
        <?php else: ?>
          <?php foreach ($commentsRes['items'] as $cm): ?>
            <article class="comment-card">
              <div style="display:flex;justify-content:space-between;gap:8px;">
                <?php echo iro_render_author_link((string) $cm['username'], (string) $cm['display_name']); ?>
                <span class="muted" style="font-size:0.78rem;"><?php echo e(time_ago_id((string) $cm['created_at'])); ?></span>
              </div>
              <p style="margin:8px 0 0;"><?php echo iro_render_comment_body((string) $cm['body'], !empty($cm['has_spoiler'])); ?></p>
              <?php if (!empty($cm['replies'])): ?>
                <div class="comment-replies">
                  <?php foreach ($cm['replies'] as $rep): ?>
                    <article class="comment-card">
                      <div style="display:flex;justify-content:space-between;gap:8px;">
                        <?php echo iro_render_author_link((string) $rep['username'], (string) $rep['display_name']); ?>
                        <span class="muted" style="font-size:0.76rem;"><?php echo e(time_ago_id((string) $rep['created_at'])); ?></span>
                      </div>
                      <p style="margin:6px 0 0;"><?php echo iro_render_comment_body((string) $rep['body'], !empty($rep['has_spoiler'])); ?></p>
                    </article>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <div style="margin-top:26px;">
        <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
      </div>
    </main>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$activeCat = strtolower(trim((string) ($_GET['cat'] ?? 'all')));
if ($activeCat !== 'all' && !isset($categories[$activeCat])) {
    $activeCat = 'all';
}
$sort = strtolower(trim((string) ($_GET['sort'] ?? 'hot')));
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));

$counts = CommunityModel::getCategoryCounts();
$postsRes = CommunityModel::listPosts($activeCat, $search, $sort, $page, 15, $viewerId);
$comicOptions = array();
if ($iroCurrentUser !== null) {
    $comicOptions = db()->query('SELECT id, title FROM comics ORDER BY title ASC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = 'Komunitas | Iro Komik';
$pageDescription = 'Diskusi teori, rekomendasi, pertanyaan, polling, dan pengumuman resmi komunitas pembaca Iro Komik.';
require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container" id="mainContent" style="padding-top:20px;">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <?php if ($flash !== null): ?>
    <div class="alert <?php echo $flash['type'] === 'error' ? 'alert-error' : 'alert-success'; ?>" style="margin-top:16px;" role="alert">
      <?php echo e((string) $flash['message']); ?>
    </div>
  <?php endif; ?>

  <div class="community-layout">
    <aside aria-label="Kategori komunitas">
      <div class="panel">
        <div class="community-cats">
          <a class="dropdown-item<?php echo $activeCat === 'all' ? ' is-active accent' : ''; ?>" href="<?php echo e(base_url('community.php?cat=all')); ?>">
            <span>Semua</span><span class="badge"><?php echo (int) ($counts['all'] ?? 0); ?></span>
          </a>
          <?php foreach ($categories as $ck => $cl): ?>
            <a class="dropdown-item<?php echo $activeCat === $ck ? ' is-active accent' : ''; ?>" href="<?php echo e(base_url('community.php?cat=' . rawurlencode($ck))); ?>">
              <span><?php echo e($cl); ?></span><span class="badge"><?php echo (int) ($counts[$ck] ?? 0); ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="panel nav-desktop-only" style="margin-top:14px;">
        <div class="stat-value accent"><?php echo (int) ($counts['all'] ?? 0); ?></div>
        <div class="stat-label">Total diskusi komunitas</div>
      </div>
    </aside>

    <section aria-label="Feed komunitas">
      <div class="section-head" style="flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.45rem;">Komunitas</h1>
        <div class="section-actions" style="flex-wrap:wrap;">
          <div class="tab-pills">
            <?php foreach (array('hot' => 'Hangat', 'new' => 'Terbaru', 'top' => 'Populer') as $sk => $sl): ?>
              <a class="tab-pill<?php echo $sort === $sk ? ' is-active' : ''; ?>" href="<?php echo e(base_url('community.php?' . http_build_query(array('cat' => $activeCat, 'sort' => $sk, 'q' => $search)))); ?>"><?php echo e($sl); ?></a>
            <?php endforeach; ?>
          </div>
          <?php if ($iroCurrentUser === null): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">+ Postingan baru</button>
          <?php endif; ?>
        </div>
      </div>

      <form action="<?php echo e(base_url('community.php')); ?>" method="get" style="display:flex;gap:8px;margin-bottom:14px;">
        <input type="hidden" name="cat" value="<?php echo e($activeCat); ?>">
        <input type="hidden" name="sort" value="<?php echo e($sort); ?>">
        <label class="sr-only" for="commSearch">Cari diskusi</label>
        <input class="input" type="search" id="commSearch" name="q" value="<?php echo e($search); ?>" placeholder="Cari topik atau penulis..." style="min-height:38px;">
        <button type="submit" class="btn btn-sm">Cari</button>
      </form>

      <?php if ($iroCurrentUser !== null): ?>
        <details class="panel" style="margin-bottom:16px;">
          <summary style="cursor:pointer;font-weight:700;color:var(--accent);">+ Postingan baru</summary>
          <form action="<?php echo e(base_url('community.php')); ?>" method="post" style="margin-top:12px;">
            <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
            <input type="hidden" name="action" value="create_post">
            <div class="form-grid-2">
              <div class="form-field">
                <label class="form-label" for="postCat">Kategori</label>
                <select class="select" id="postCat" name="category" required>
                  <?php foreach ($userCategories as $uck => $ucl): ?>
                    <option value="<?php echo e($uck); ?>"><?php echo e($ucl); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-field">
                <label class="form-label" for="postComic">Tautkan Komik (Opsional)</label>
                <select class="select" id="postComic" name="comic_id">
                  <option value="">- Tanpa tautan komik -</option>
                  <?php foreach ($comicOptions as $co): ?>
                    <option value="<?php echo (int) $co['id']; ?>"><?php echo e((string) $co['title']); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="postTitle">Judul Diskusi</label>
              <input class="input" type="text" id="postTitle" name="title" required maxlength="255">
            </div>
            <div class="form-field">
              <label class="form-label" for="postBody">Isi Postingan <span class="muted">(gunakan ||teks|| untuk spoiler)</span></label>
              <textarea class="textarea" id="postBody" name="body" required></textarea>
            </div>
            <details style="margin-bottom:12px;">
              <summary style="cursor:pointer;font-size:0.86rem;color:var(--text-muted);">Tambahkan Polling (Opsional)</summary>
              <div style="margin-top:10px;">
                <div class="form-field">
                  <label class="form-label" for="pollQuestion">Pertanyaan Polling</label>
                  <input class="input" type="text" id="pollQuestion" name="poll_question" maxlength="255">
                </div>
                <div class="form-field">
                  <label class="form-label" for="pollOptions">Opsi Polling (1 opsi per baris, min. 2)</label>
                  <textarea class="textarea" id="pollOptions" name="poll_options" style="min-height:72px;"></textarea>
                </div>
              </div>
            </details>
            <button type="submit" class="btn btn-primary btn-sm">Terbitkan Postingan</button>
          </form>
        </details>
      <?php endif; ?>

      <?php if (count($postsRes['items']) === 0): ?>
        <div class="empty-state muted">
          Belum ada postingan pada kategori atau kata kunci ini.
          <div class="empty-state-actions"><a class="btn btn-sm" href="<?php echo e(base_url('community.php')); ?>">Lihat Semua Diskusi</a></div>
        </div>
      <?php else: ?>
        <?php foreach ($postsRes['items'] as $p): ?>
          <?php $pUrl = base_url('community.php?post=' . (int) $p['id']); ?>
          <article class="post-card">
            <div class="vote-col">
              <?php if ($iroCurrentUser !== null): ?>
                <form action="<?php echo e(base_url('community.php')); ?>" method="post">
                  <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
                  <input type="hidden" name="action" value="vote_post">
                  <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                  <input type="hidden" name="vote" value="<?php echo (int) $p['user_vote'] === 1 ? '0' : '1'; ?>">
                  <button type="submit" class="icon-btn<?php echo (int) $p['user_vote'] === 1 ? ' accent' : ''; ?>" aria-label="Dukung naik"><?php echo iro_icon('arrow_up', 'ico-md'); ?></button>
                </form>
                <span><?php echo (int) $p['upvotes_count']; ?></span>
              <?php else: ?>
                <button type="button" class="icon-btn" data-modal-open="authModal" data-auth-mode="login" aria-label="Masuk untuk vote"><?php echo iro_icon('arrow_up', 'ico-md'); ?></button>
                <span><?php echo (int) $p['upvotes_count']; ?></span>
              <?php endif; ?>
            </div>
            <div style="min-width:0;flex:1;">
              <div class="chip-row" style="margin-bottom:6px;">
                <span class="badge badge-accent"><?php echo e($categories[(string) $p['category']] ?? (string) $p['category']); ?></span>
                <?php if (!empty($p['is_pinned'])): ?><span class="badge badge-gold">Disematkan</span><?php endif; ?>
                <?php if (!empty($p['has_poll'])): ?><span class="badge">Polling</span><?php endif; ?>
              </div>
              <h2 style="margin:0 0 6px;font-size:1.06rem;"><a href="<?php echo e($pUrl); ?>"><?php echo e((string) $p['title']); ?></a></h2>
              <p class="muted" style="margin:0 0 8px;font-size:0.86rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                <?php echo iro_redact_spoiler_snippet((string) $p['body']); ?>
              </p>
              <div class="muted" style="font-size:0.8rem;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <span>Oleh <?php echo iro_render_author_link((string) $p['author_username'], (string) $p['author_display_name']); ?></span>
                <span>&middot; <?php echo e(time_ago_id((string) $p['created_at'])); ?></span>
                <a class="section-link" href="<?php echo e($pUrl . '#postComments'); ?>"><?php echo (int) $p['comments_count']; ?> komentar</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
        <?php echo iro_render_pagination((int) $postsRes['page'], (int) $postsRes['total_pages'], array_filter(array('cat' => $activeCat, 'sort' => $sort, 'q' => $search)), 'community.php'); ?>
      <?php endif; ?>
    </section>
  </div>

  <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
