<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/models/ChapterModel.php';
require_once __DIR__ . '/models/ReviewCommentModel.php';

$chapterId = (int) ($_GET['chapter_id'] ?? 0);
$chapter = $chapterId > 0 ? ChapterModel::getChapterWithPages($chapterId) : null;
if ($chapter === null) {
    require __DIR__ . '/404.php';
    exit;
}

$comicId = (int) $chapter['comic_id'];
$isQueueMode = isset($_GET['queue']) && $_GET['queue'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_chapter_comment') {
    if ($iroCurrentUser === null) {
        iro_public_flash('Silakan masuk terlebih dahulu untuk berkomentar.', 'error');
    } elseif (!verify_csrf(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null)) {
        iro_public_flash('Token keamanan tidak valid. Muat ulang halaman.', 'error');
    } else {
        try {
            $body = trim((string) ($_POST['body'] ?? ''));
            $parentId = (int) ($_POST['parent_id'] ?? 0);
            ReviewCommentModel::addComment(
                (int) $iroCurrentUser['id'],
                'chapter',
                $chapterId,
                $body,
                $parentId > 0 ? $parentId : null
            );
            iro_public_flash('Komentar bab berhasil dikirim.', 'success');
        } catch (InvalidArgumentException $e) {
            iro_public_flash($e->getMessage(), 'error');
        } catch (RuntimeException $e) {
            iro_public_flash($e->getMessage(), 'error');
        }
    }
    $redirectUrl = base_url('read.php?chapter_id=' . $chapterId . ($isQueueMode ? '&queue=1' : '') . '#chapterComments');
    iro_redirect($redirectUrl);
}

try {
    ChapterModel::incrementViews($chapterId);
    if ($iroCurrentUser !== null) {
        UserLibraryModel::recordReadProgress(
            (int) $iroCurrentUser['id'],
            $comicId,
            $chapterId,
            1,
            count($chapter['pages']) <= 1
        );
    }
} catch (PDOException $e) {
    error_log('Iro Komik reader tracking error: ' . $e->getMessage());
}

$allChapters = ChapterModel::getAllChaptersSummary($comicId, $iroCurrentUser !== null ? (int) $iroCurrentUser['id'] : null);
$commentsRes = ReviewCommentModel::listComments('chapter', $chapterId, 'best', 1, 50, $iroCurrentUser !== null ? (int) $iroCurrentUser['id'] : null);
$flash = iro_public_flash();
$chapterLabel = format_chapter_number((float) $chapter['chapter_number']);
$prevId = $chapter['prev_chapter_id'] !== null ? (int) $chapter['prev_chapter_id'] : null;
$nextId = $chapter['next_chapter_id'] !== null ? (int) $chapter['next_chapter_id'] : null;
$comicUrl = base_url('comic.php?slug=' . rawurlencode((string) $chapter['comic_slug']));
$pageTitle = (string) $chapter['comic_title'] . ' Ch. ' . $chapterLabel . ' — Iro Komik';
$pageDescription = 'Baca ' . (string) $chapter['comic_title'] . ' Chapter ' . $chapterLabel . ' Bahasa Indonesia di Iro Komik.';
$bodyClass = 'page-reader';
$activeNav = 'browse';
$pageScripts = array('assets/js/comic-detail.js', 'assets/js/reader.js');

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main id="mainContent">
  <div class="reader-bar">
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <a class="btn btn-sm" href="<?php echo e($comicUrl); ?>">&larr; <?php echo e((string) $chapter['comic_title']); ?></a>
      <h1 style="margin:0;font-size:1rem;">Ch. <?php echo e($chapterLabel); ?><?php echo trim((string) $chapter['title']) !== '' ? ' — ' . e((string) $chapter['title']) : ''; ?></h1>
    </div>

    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
      <?php if ($prevId !== null): ?>
        <a class="btn btn-sm" href="<?php echo e(base_url('read.php?chapter_id=' . $prevId)); ?>" aria-label="Chapter sebelumnya">&lsaquo;</a>
      <?php endif; ?>
      <label class="sr-only" for="readerChapterSelect">Pilih chapter</label>
      <select class="select" id="readerChapterSelect" style="width:auto;min-height:32px;padding:2px 10px;font-size:0.84rem;">
        <?php foreach ($allChapters as $opt): ?>
          <?php $optUrl = base_url('read.php?chapter_id=' . (int) $opt['id']); ?>
          <option value="<?php echo e($optUrl); ?>"<?php echo (int) $opt['id'] === $chapterId ? ' selected' : ''; ?>>
            Ch. <?php echo e(format_chapter_number((float) $opt['chapter_number'])); ?><?php echo trim((string) $opt['title']) !== '' ? ' — ' . e((string) $opt['title']) : ''; ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($nextId !== null): ?>
        <a class="btn btn-sm" href="<?php echo e(base_url('read.php?chapter_id=' . $nextId)); ?>" aria-label="Chapter berikutnya">&rsaquo;</a>
      <?php endif; ?>

      <div class="tab-pills" role="group" aria-label="Mode baca">
        <button type="button" class="tab-pill is-active" data-reader-mode="long">Scroll Vertikal</button>
        <button type="button" class="tab-pill" data-reader-mode="paged">Per Halaman</button>
      </div>
      <span class="badge" id="readerPageIndicator" hidden>1 / <?php echo count($chapter['pages']); ?></span>

      <div class="tab-pills" role="group" aria-label="Lebar gambar">
        <button type="button" class="tab-pill is-active" data-reader-width="is-fit">Pas Layar</button>
        <button type="button" class="tab-pill" data-reader-width="is-medium">Sedang</button>
        <button type="button" class="tab-pill" data-reader-width="is-full">Penuh</button>
      </div>

      <button type="button" class="btn btn-sm btn-danger" data-report-comic="<?php echo $comicId; ?>" data-report-chapter="<?php echo $chapterId; ?>">Laporan</button>
    </div>
  </div>

  <?php if ($isQueueMode && $iroCurrentUser !== null): ?>
    <div class="reader-queue-bar">
      <span><strong>Mode Antrean Aktif</strong> &middot; <?php echo $iroQueueCount; ?> chapter di antrean baca</span>
      <span style="display:flex;gap:8px;align-items:center;">
        <a class="section-link" href="<?php echo e(base_url('user.php?tab=queue')); ?>">Kelola Antrean</a>
        <button type="button" class="btn btn-primary btn-sm" data-queue-next>Lanjut Antrean &rarr;</button>
      </span>
    </div>
  <?php endif; ?>

  <div class="container" style="margin-top:16px;">
    <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>
  </div>

  <div id="readerCanvas" class="reader-canvas is-fit" data-comic-id="<?php echo $comicId; ?>" data-chapter-id="<?php echo $chapterId; ?>" data-queue-mode="<?php echo $isQueueMode ? '1' : '0'; ?>">
    <?php if (count($chapter['pages']) === 0): ?>
      <div class="empty-state" style="width:100%;">Halaman komik belum tersedia untuk chapter ini.</div>
    <?php else: ?>
      <?php foreach ($chapter['pages'] as $idx => $pg): ?>
        <?php $pageSrc = iro_asset_url((string) $pg['image_path']); ?>
        <?php if ($pageSrc !== ''): ?>
          <img class="reader-page<?php echo $idx === 0 ? ' is-current' : ''; ?>"
               src="<?php echo e($pageSrc); ?>"
               alt="Halaman <?php echo (int) $pg['page_number']; ?> — <?php echo e((string) $chapter['comic_title']); ?> Ch. <?php echo e($chapterLabel); ?>"
               loading="lazy" decoding="async">
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="container">
    <div class="reader-nav-bottom">
      <?php if ($prevId !== null): ?>
        <a class="btn" href="<?php echo e(base_url('read.php?chapter_id=' . $prevId)); ?>">&laquo; Chapter Sebelumnya</a>
      <?php endif; ?>
      <a class="btn" href="<?php echo e($comicUrl); ?>">Kembali ke Detail</a>
      <?php if ($isQueueMode && $iroCurrentUser !== null): ?>
        <button type="button" class="btn btn-primary" data-queue-next>Lanjut Antrean &raquo;</button>
      <?php elseif ($nextId !== null): ?>
        <a class="btn btn-primary" href="<?php echo e(base_url('read.php?chapter_id=' . $nextId)); ?>">Chapter Berikutnya &raquo;</a>
      <?php endif; ?>
    </div>

    <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>

    <section class="panel" id="chapterComments" style="margin-top:24px;" aria-label="Komentar bab">
      <h2 class="section-title" style="margin-bottom:14px;">Komentar Bab <?php echo e($chapterLabel); ?> (<?php echo (int) $commentsRes['total']; ?>)</h2>

      <?php if ($flash !== null): ?>
        <div class="alert <?php echo $flash['type'] === 'error' ? 'alert-error' : 'alert-success'; ?>" role="alert">
          <?php echo e((string) $flash['message']); ?>
        </div>
      <?php endif; ?>

      <?php if ($iroCurrentUser !== null): ?>
        <form action="<?php echo e(base_url('read.php?chapter_id=' . $chapterId . ($isQueueMode ? '&queue=1' : ''))); ?>" method="post" style="margin-bottom:16px;">
          <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
          <input type="hidden" name="action" value="add_chapter_comment">
          <div class="form-field">
            <label class="form-label" for="chapterCommentBody">Tulis Komentar Bab <span class="muted">(gunakan ||teks|| untuk spoiler)</span></label>
            <textarea class="textarea" id="chapterCommentBody" name="body" required placeholder="Bagaimana menurutmu chapter ini?"></textarea>
          </div>
          <button type="submit" class="btn btn-primary btn-sm">Kirim Komentar</button>
        </form>
      <?php else: ?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
          <span class="muted">Masuk untuk berdiskusi mengenai chapter ini.</span>
          <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk untuk Berkomentar</button>
        </div>
      <?php endif; ?>

      <?php if (count($commentsRes['items']) === 0): ?>
        <p class="muted" style="margin:0;">Belum ada komentar pada bab ini.</p>
      <?php else: ?>
        <?php foreach ($commentsRes['items'] as $cm): ?>
          <article class="comment-card">
            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">
              <?php echo iro_render_author_link((string) $cm['username'], (string) $cm['display_name']); ?>
              <span class="muted" style="font-size:0.78rem;"><?php echo e(time_ago_id((string) $cm['created_at'])); ?></span>
            </div>
            <p style="margin:8px 0;">
              <?php echo (!empty($cm['has_spoiler']) && strpos((string) $cm['body'], '||') === false)
                  ? '<span class="spoiler" role="button" tabindex="0" title="Klik untuk melihat spoiler">' . nl2br(e((string) $cm['body']), false) . '</span>'
                  : iro_render_spoilers((string) $cm['body']); ?>
            </p>
            <?php if (!empty($cm['replies'])): ?>
              <div class="comment-replies">
                <?php foreach ($cm['replies'] as $rep): ?>
                  <article class="comment-card">
                    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                      <?php echo iro_render_author_link((string) $rep['username'], (string) $rep['display_name']); ?>
                      <span class="muted" style="font-size:0.76rem;"><?php echo e(time_ago_id((string) $rep['created_at'])); ?></span>
                    </div>
                    <p style="margin:6px 0 0;"><?php echo iro_render_spoilers((string) $rep['body']); ?></p>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
