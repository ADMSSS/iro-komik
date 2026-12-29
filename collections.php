<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/includes/comic_card.php';
require_once __DIR__ . '/models/CollectionModel.php';
require_once __DIR__ . '/models/ReviewCommentModel.php';

$viewerId = $iroCurrentUser !== null ? (int) $iroCurrentUser['id'] : null;
$detailId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = strtolower(trim((string) ($_POST['action'] ?? '')));
    if ($iroCurrentUser === null) {
        iro_public_flash('Silakan masuk terlebih dahulu.', 'error');
        iro_redirect(base_url('collections.php' . ($detailId > 0 ? '?id=' . $detailId : '')));
    }
    if (!verify_csrf(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null)) {
        iro_public_flash('Token keamanan tidak valid.', 'error');
        iro_redirect(base_url('collections.php' . ($detailId > 0 ? '?id=' . $detailId : '')));
    }

    try {
        if ($action === 'create') {
            $newId = CollectionModel::create(
                (int) $iroCurrentUser['id'],
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['description'] ?? ''),
                !empty($_POST['is_public'])
            );
            iro_public_flash('Koleksi berhasil dibuat.', 'success');
            iro_redirect(base_url('collections.php?id=' . $newId));
        }
        if ($action === 'update' && $detailId > 0) {
            CollectionModel::update(
                $detailId,
                (int) $iroCurrentUser['id'],
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['description'] ?? ''),
                !empty($_POST['is_public'])
            );
            iro_public_flash('Koleksi diperbarui.', 'success');
            iro_redirect(base_url('collections.php?id=' . $detailId));
        }
        if ($action === 'delete' && $detailId > 0) {
            CollectionModel::delete($detailId, (int) $iroCurrentUser['id']);
            iro_public_flash('Koleksi telah dihapus.', 'success');
            iro_redirect(base_url('collections.php'));
        }
        if ($action === 'toggle_like' && $detailId > 0) {
            CollectionModel::toggleLike($detailId, (int) $iroCurrentUser['id']);
            iro_redirect(base_url('collections.php?id=' . $detailId));
        }
        if ($action === 'add_comment' && $detailId > 0) {
            ReviewCommentModel::addComment(
                (int) $iroCurrentUser['id'],
                'collection',
                $detailId,
                (string) ($_POST['body'] ?? '')
            );
            iro_public_flash('Komentar berhasil dikirim.', 'success');
            iro_redirect(base_url('collections.php?id=' . $detailId . '#collectionComments'));
        }
        if ($action === 'remove_item' && $detailId > 0) {
            $rmComicId = (int) ($_POST['comic_id'] ?? 0);
            if ($rmComicId > 0) {
                CollectionModel::toggleItem($detailId, (int) $iroCurrentUser['id'], $rmComicId);
                iro_public_flash('Komik dihapus dari koleksi.', 'success');
            }
            iro_redirect(base_url('collections.php?id=' . $detailId));
        }
    } catch (InvalidArgumentException $e) {
        iro_public_flash($e->getMessage(), 'error');
    } catch (RuntimeException $e) {
        iro_public_flash($e->getMessage(), 'error');
    }
    iro_redirect(base_url('collections.php' . ($detailId > 0 ? '?id=' . $detailId : '')));
}

$flash = iro_public_flash();
$activeNav = 'collections';
$pageScripts = array('assets/js/comic-detail.js');

if ($detailId > 0) {
    $detail = CollectionModel::getDetail($detailId, $viewerId);
    if ($detail === null) {
        require __DIR__ . '/404.php';
        exit;
    }
    $commentsRes = ReviewCommentModel::listComments('collection', $detailId, 'best', 1, 50, $viewerId);
    $pageTitle = (string) $detail['title'] . ' | Koleksi Iro Komik';
    $pageDescription = trim((string) $detail['description']) !== ''
        ? iro_excerpt_utf8((string) $detail['description'], 155)
        : 'Koleksi kurasi komik di Iro Komik.';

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

      <div class="panel" style="margin-top:18px;">
        <div style="display:flex;justify-content:space-between;align-items:start;gap:16px;flex-wrap:wrap;">
          <div>
            <a class="section-link" href="<?php echo e(base_url('collections.php')); ?>"><?php echo iro_icon('arrow_left', 'ico-sm'); ?> Semua Koleksi</a>
            <h1 style="margin:6px 0 6px;font-size:1.6rem;"><?php echo e((string) $detail['title']); ?></h1>
            <div class="muted" style="font-size:0.86rem;">
              Oleh <?php echo iro_render_author_link((string) $detail['owner_username'], (string) $detail['owner_display_name']); ?>
              &middot; <?php echo (int) $detail['item_count']; ?> komik
              &middot; <?php echo $detail['is_public'] ? 'Publik' : 'Privat'; ?>
            </div>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <?php if ($iroCurrentUser !== null): ?>
              <form action="<?php echo e(base_url('collections.php?id=' . $detailId)); ?>" method="post">
                <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
                <input type="hidden" name="action" value="toggle_like">
                <button type="submit" class="btn btn-sm<?php echo !empty($detail['liked_by_viewer']) ? ' btn-primary' : ''; ?>">
                  <?php echo iro_icon('heart', 'ico-sm'); ?> <?php echo (int) $detail['likes_count']; ?>
                </button>
              </form>
            <?php else: ?>
              <button type="button" class="btn btn-sm" data-modal-open="authModal" data-auth-mode="login">
                <?php echo iro_icon('heart', 'ico-sm'); ?> <?php echo (int) $detail['likes_count']; ?>
              </button>
            <?php endif; ?>
          </div>
        </div>

        <?php if (trim((string) $detail['description']) !== ''): ?>
          <p style="margin:12px 0 0;"><?php echo nl2br(e((string) $detail['description']), false); ?></p>
        <?php endif; ?>

        <?php if (!empty($detail['stats']['main_genres'])): ?>
          <div class="chip-row" style="margin-top:12px;">
            <?php foreach ($detail['stats']['main_genres'] as $mg): ?>
              <a class="chip" href="<?php echo e(base_url('browse.php?genres%5B%5D=' . rawurlencode((string) $mg['slug']))); ?>">
                <?php echo e((string) $mg['name']); ?> (<?php echo (int) $mg['count']; ?>)
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($detail['is_owner'])): ?>
          <details style="margin-top:16px;">
            <summary style="cursor:pointer;font-weight:600;color:var(--accent);font-size:0.88rem;">Edit atau Hapus Koleksi</summary>
            <form action="<?php echo e(base_url('collections.php?id=' . $detailId)); ?>" method="post" style="margin-top:12px;">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="update">
              <div class="form-field">
                <label class="form-label" for="editColTitle">Judul Koleksi</label>
                <input class="input" type="text" id="editColTitle" name="title" value="<?php echo e((string) $detail['title']); ?>" required maxlength="180">
              </div>
              <div class="form-field">
                <label class="form-label" for="editColDesc">Deskripsi</label>
                <textarea class="textarea" id="editColDesc" name="description"><?php echo e((string) $detail['description']); ?></textarea>
              </div>
              <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                <label style="display:flex;align-items:center;gap:8px;font-size:0.86rem;cursor:pointer;">
                  <input type="checkbox" name="is_public" value="1"<?php echo !empty($detail['is_public']) ? ' checked' : ''; ?>> Tampilkan untuk publik
                </label>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
              </div>
            </form>
            <form action="<?php echo e(base_url('collections.php?id=' . $detailId)); ?>" method="post" style="margin-top:10px;">
              <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="btn btn-danger btn-sm">Hapus Koleksi Ini</button>
            </form>
          </details>
        <?php endif; ?>
      </div>

      <section style="margin-top:22px;" aria-label="Daftar komik dalam koleksi">
        <h2 class="section-title" style="margin-bottom:14px;">Daftar Komik (<?php echo count($detail['items']); ?>)</h2>
        <?php if (count($detail['items']) === 0): ?>
          <div class="empty-state muted">
            Koleksi ini belum memiliki komik.
            <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Cari Komik</a></div>
          </div>
        <?php else: ?>
          <div class="latest-grid">
            <?php foreach ($detail['items'] as $item): ?>
              <div>
                <?php echo iro_render_comic_card(array_merge($item, array('id' => (int) $item['comic_id']))); ?>
                <?php if (!empty($detail['is_owner'])): ?>
                  <form action="<?php echo e(base_url('collections.php?id=' . $detailId)); ?>" method="post" style="margin-top:6px;">
                    <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
                    <input type="hidden" name="action" value="remove_item">
                    <input type="hidden" name="comic_id" value="<?php echo (int) $item['comic_id']; ?>">
                    <button type="submit" class="btn btn-sm btn-danger btn-block">Hapus</button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel" id="collectionComments" style="margin-top:26px;" aria-label="Komentar koleksi">
        <h2 class="section-title" style="margin-bottom:14px;">Komentar (<?php echo (int) $commentsRes['total']; ?>)</h2>
        <?php if ($iroCurrentUser !== null): ?>
          <form action="<?php echo e(base_url('collections.php?id=' . $detailId)); ?>" method="post" style="margin-bottom:14px;">
            <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
            <input type="hidden" name="action" value="add_comment">
            <div class="form-field">
              <label class="form-label" for="colCommentBody">Tulis Komentar</label>
              <textarea class="textarea" id="colCommentBody" name="body" required placeholder="Beri masukan atau rekomendasi tambahan..."></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Kirim Komentar</button>
          </form>
        <?php else: ?>
          <div style="margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
            <span class="muted">Masuk untuk berkomentar pada koleksi ini.</span>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk untuk Berkomentar</button>
          </div>
        <?php endif; ?>
        <?php if (count($commentsRes['items']) === 0): ?>
          <p class="muted" style="margin:0;">Belum ada komentar.</p>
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

$search = trim((string) ($_GET['q'] ?? ''));
$sort = trim((string) ($_GET['sort'] ?? 'popular'));
$page = max(1, (int) ($_GET['page'] ?? 1));
$publicRes = CollectionModel::listPublic($search, $sort, $page, 12);

$pageTitle = 'Koleksi Pembaca | Iro Komik';
$pageDescription = 'Jelajahi daftar koleksi komik pilihan komunitas pembaca Iro Komik.';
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

  <div class="section-head" style="margin-top:18px;flex-wrap:wrap;">
    <div>
      <h1 style="margin:0;font-size:1.5rem;">Koleksi Pembaca</h1>
      <p class="muted" style="margin:4px 0 0;font-size:0.88rem;">Daftar kurasi komik dari komunitas Iro Komik</p>
    </div>
    <form action="<?php echo e(base_url('collections.php')); ?>" method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
      <label class="sr-only" for="colSearchInput">Cari koleksi</label>
      <input class="input" type="search" id="colSearchInput" name="q" value="<?php echo e($search); ?>" placeholder="Cari koleksi..." style="width:200px;min-height:36px;">
      <label class="sr-only" for="colSortSelect">Urutkan koleksi</label>
      <select class="select" id="colSortSelect" name="sort" style="width:auto;min-height:36px;">
        <option value="popular"<?php echo $sort === 'popular' ? ' selected' : ''; ?>>Terpopuler</option>
        <option value="newest"<?php echo $sort === 'newest' ? ' selected' : ''; ?>>Terbaru</option>
        <option value="most_items"<?php echo $sort === 'most_items' ? ' selected' : ''; ?>>Terbanyak</option>
      </select>
      <button type="submit" class="btn btn-sm">Cari</button>
    </form>
  </div>

  <?php if ($iroCurrentUser !== null): ?>
    <details class="panel" style="margin-bottom:18px;">
      <summary style="cursor:pointer;font-weight:700;color:var(--accent);">+ Buat Koleksi Baru</summary>
      <form action="<?php echo e(base_url('collections.php')); ?>" method="post" style="margin-top:12px;">
        <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-field">
          <label class="form-label" for="newColTitle">Judul Koleksi</label>
          <input class="input" type="text" id="newColTitle" name="title" required maxlength="180" placeholder="Misal: Manhwa Aksi Terbaik">
        </div>
        <div class="form-field">
          <label class="form-label" for="newColDesc">Deskripsi</label>
          <textarea class="textarea" id="newColDesc" name="description" placeholder="Ceritakan tema koleksi ini..."></textarea>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
          <label style="display:flex;align-items:center;gap:8px;font-size:0.86rem;cursor:pointer;">
            <input type="checkbox" name="is_public" value="1" checked> Publik (dapat dilihat semua pembaca)
          </label>
          <button type="submit" class="btn btn-primary btn-sm">Buat Koleksi</button>
        </div>
      </form>
    </details>
  <?php endif; ?>

  <section aria-label="Daftar koleksi publik">
    <h2 class="sr-only">Daftar Koleksi</h2>
    <?php if (count($publicRes['items']) === 0): ?>
      <div class="empty-state muted">
        Belum ada koleksi publik yang sesuai dengan pencarian ini.
        <div class="empty-state-actions"><a class="btn btn-sm" href="<?php echo e(base_url('collections.php')); ?>">Tampilkan Semua Koleksi</a></div>
      </div>
    <?php else: ?>
      <div class="collection-grid">
        <?php foreach ($publicRes['items'] as $col): ?>
          <?php $colUrl = base_url('collections.php?id=' . (int) $col['id']); ?>
          <article class="panel" style="display:flex;flex-direction:column;gap:10px;">
            <a href="<?php echo e($colUrl); ?>" class="collection-mosaic" aria-label="Lihat koleksi <?php echo e((string) $col['title']); ?>">
              <?php for ($m = 0; $m < 4; $m++): ?>
                <?php $preview = $col['preview_covers'][$m] ?? ''; ?>
                <img src="<?php echo e(iro_cover_src($preview)); ?>" alt="" width="160" height="120" loading="lazy" decoding="async">
              <?php endfor; ?>
            </a>
            <h3 style="margin:0;font-size:1.02rem;"><a href="<?php echo e($colUrl); ?>"><?php echo e((string) $col['title']); ?></a></h3>
            <?php if (trim((string) $col['description']) !== ''): ?>
              <p class="muted" style="margin:0;font-size:0.84rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;"><?php echo e((string) $col['description']); ?></p>
            <?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:0.8rem;" class="muted">
              <span>Oleh <?php echo iro_render_author_link((string) $col['owner_username'], (string) $col['owner_display_name']); ?></span>
              <span style="display:inline-flex;align-items:center;gap:4px;"><?php echo (int) $col['item_count']; ?> komik &middot; <?php echo iro_icon('heart', 'ico-sm'); ?> <?php echo (int) $col['likes_count']; ?></span>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <?php echo iro_render_pagination((int) $publicRes['page'], (int) $publicRes['total_pages'], array_filter(array('q' => $search, 'sort' => $sort)), 'collections.php'); ?>
    <?php endif; ?>
  </section>

  <div style="margin-top:28px;">
    <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
