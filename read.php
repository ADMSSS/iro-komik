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
$pageCount = count($chapter['pages']);
$pageTitle = (string) $chapter['comic_title'] . ' Ch. ' . $chapterLabel . ' | Iro Komik';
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
      <a class="btn btn-sm" href="<?php echo e($comicUrl); ?>"><?php echo e((string) $chapter['comic_title']); ?></a>
      <h1 style="margin:0;font-size:1rem;">Ch. <?php echo e($chapterLabel); ?><?php echo trim((string) $chapter['title']) !== '' ? ': ' . e((string) $chapter['title']) : ''; ?></h1>
    </div>

    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
      <?php if ($prevId !== null): ?>
        <a class="btn btn-sm reader-ch-arrow" href="<?php echo e(base_url('read.php?chapter_id=' . $prevId)); ?>" aria-label="Chapter sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></a>
      <?php endif; ?>
      <label class="sr-only" for="readerChapterSelect">Pilih chapter</label>
      <select class="select" id="readerChapterSelect" style="width:auto;min-height:36px;padding:2px 10px;font-size:0.84rem;">
        <?php foreach ($allChapters as $opt): ?>
          <?php $optUrl = base_url('read.php?chapter_id=' . (int) $opt['id']); ?>
          <option value="<?php echo e($optUrl); ?>"<?php echo (int) $opt['id'] === $chapterId ? ' selected' : ''; ?>>
            Ch. <?php echo e(format_chapter_number((float) $opt['chapter_number'])); ?><?php echo trim((string) $opt['title']) !== '' ? ': ' . e((string) $opt['title']) : ''; ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if ($nextId !== null): ?>
        <a class="btn btn-sm reader-ch-arrow" href="<?php echo e(base_url('read.php?chapter_id=' . $nextId)); ?>" aria-label="Chapter berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></a>
      <?php endif; ?>
      <button type="button" class="btn btn-sm btn-danger" data-report-comic="<?php echo $comicId; ?>" data-report-chapter="<?php echo $chapterId; ?>">Laporan</button>
    </div>
  </div>

  <?php if ($isQueueMode && $iroCurrentUser !== null): ?>
    <div class="reader-queue-bar">
      <span><strong>Mode Antrean Aktif</strong> &middot; <?php echo $iroQueueCount; ?> chapter di antrean baca</span>
      <span style="display:flex;gap:8px;align-items:center;">
        <a class="section-link" href="<?php echo e(base_url('user.php?tab=queue')); ?>">Kelola Antrean</a>
        <button type="button" class="btn btn-primary btn-sm" data-queue-next>Lanjut Antrean</button>
      </span>
    </div>
  <?php endif; ?>

  <div class="container" style="margin-top:16px;">
    <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>
  </div>

  <div class="reader-stage">
    <div id="readerCanvas" class="reader-canvas mode-long fit-width bg-default show-page-numbers" data-comic-id="<?php echo $comicId; ?>" data-chapter-id="<?php echo $chapterId; ?>" data-queue-mode="<?php echo $isQueueMode ? '1' : '0'; ?>">
      <?php if ($pageCount === 0): ?>
        <div class="empty-state" style="width:100%;">Halaman komik belum tersedia untuk chapter ini.</div>
      <?php else: ?>
        <?php foreach ($chapter['pages'] as $idx => $pg): ?>
          <?php $pageSrc = iro_asset_url((string) $pg['image_path']); ?>
          <?php if ($pageSrc !== ''): ?>
            <div class="reader-page-wrap<?php echo $idx === 0 ? ' is-current' : ''; ?>" data-page-index="<?php echo $idx; ?>">
              <span class="reader-page-num" aria-hidden="true"><?php echo (int) $pg['page_number']; ?></span>
              <img class="reader-page"
                   src="<?php echo e($pageSrc); ?>"
                   alt="Halaman <?php echo (int) $pg['page_number']; ?>, <?php echo e((string) $chapter['comic_title']); ?> Ch. <?php echo e($chapterLabel); ?>"
                   width="800" height="1200"
                   <?php echo $idx === 0 ? 'fetchpriority="high" decoding="async"' : 'loading="lazy" decoding="async"'; ?>>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="container" id="readerBottomAnchor">
    <div class="reader-nav-bottom">
      <?php if ($prevId !== null): ?>
        <a class="btn" href="<?php echo e(base_url('read.php?chapter_id=' . $prevId)); ?>"><?php echo iro_icon('arrow_left', 'ico-sm'); ?> Chapter Sebelumnya</a>
      <?php endif; ?>
      <a class="btn" href="<?php echo e($comicUrl); ?>">Detail</a>
      <?php if ($isQueueMode && $iroCurrentUser !== null): ?>
        <button type="button" class="btn btn-primary" data-queue-next>Lanjut Antrean <?php echo iro_icon('arrow_right', 'ico-sm'); ?></button>
      <?php elseif ($nextId !== null): ?>
        <a class="btn btn-primary" href="<?php echo e(base_url('read.php?chapter_id=' . $nextId)); ?>">Chapter Berikutnya <?php echo iro_icon('arrow_right', 'ico-sm'); ?></a>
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
              <?php echo iro_render_comment_body((string) $cm['body'], !empty($cm['has_spoiler'])); ?>
            </p>
            <?php if (!empty($cm['replies'])): ?>
              <div class="comment-replies">
                <?php foreach ($cm['replies'] as $rep): ?>
                  <article class="comment-card">
                    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">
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
  </div>
</main>

<nav class="reader-pager" id="readerPager" hidden aria-label="Navigasi halaman">
  <button type="button" class="reader-pager-btn" id="readerPrevPage"><?php echo iro_icon('arrow_left', 'ico-sm'); ?> Halaman</button>
  <span class="reader-pager-count" id="readerPageIndicator">Hal. 1 / <?php echo max(1, $pageCount); ?></span>
  <button type="button" class="reader-pager-btn" id="readerNextPage">Halaman <?php echo iro_icon('arrow_right', 'ico-sm'); ?></button>
</nav>

<div class="reader-panel-backdrop" id="readerChapterModal" aria-hidden="true">
  <div class="reader-modal-card" role="dialog" aria-modal="true" aria-labelledby="readerChapterTitle">
    <div class="reader-panel-head">
      <h2 class="reader-panel-title" id="readerChapterTitle">Daftar Chapter</h2>
      <button type="button" class="reader-panel-close" data-reader-close aria-label="Tutup daftar chapter"><?php echo iro_icon('close', 'ico-md'); ?></button>
    </div>
    <div class="reader-chapter-search-wrap">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="11" cy="11" r="7"></circle>
        <path d="M20 20l-3.5-3.5"></path>
      </svg>
      <label class="sr-only" for="readerChapterSearch">Cari chapter</label>
      <input type="search" id="readerChapterSearch" class="reader-chapter-search" placeholder="Cari chapter..." autocomplete="off">
    </div>
    <div class="reader-chapter-list" id="readerChapterList">
      <?php foreach ($allChapters as $opt): ?>
        <?php
          $optNum = format_chapter_number((float) $opt['chapter_number']);
          $optTitle = trim((string) $opt['title']);
          $optUrl = base_url('read.php?chapter_id=' . (int) $opt['id']);
          $isCurr = (int) $opt['id'] === $chapterId;
          $searchKey = strtolower('chapter ' . $optNum . ' ' . $optTitle);
        ?>
        <a class="reader-chapter-item<?php echo $isCurr ? ' is-current' : ''; ?>"
           href="<?php echo e($optUrl); ?>"
           data-chapter-search="<?php echo e($searchKey); ?>"<?php echo $isCurr ? ' aria-current="page"' : ''; ?>>
          <span>
            <strong>Chapter <?php echo e($optNum); ?></strong>
            <?php if ($optTitle !== ''): ?>
              <span class="muted" style="font-size:0.8rem;margin-left:6px;"><?php echo e($optTitle); ?></span>
            <?php endif; ?>
          </span>
          <span class="reader-chapter-arrow"><?php echo iro_icon('arrow_right', 'ico-sm'); ?></span>
        </a>
      <?php endforeach; ?>
      <div class="muted" id="readerChapterEmpty" style="text-align:center;padding:18px 8px;font-size:0.86rem;" hidden>Chapter tidak ditemukan.</div>
    </div>
  </div>
</div>

<div class="reader-settings-pop" id="readerSettingsPanel" role="dialog" aria-labelledby="readerSettingsTitle" hidden>
  <div class="reader-panel-head">
    <h2 class="reader-panel-title" id="readerSettingsTitle">Pengaturan Baca</h2>
    <button type="button" class="reader-panel-close" data-reader-close aria-label="Tutup pengaturan baca"><?php echo iro_icon('close', 'ico-md'); ?></button>
  </div>

  <div class="reader-settings-body">
    <div class="reader-setting-group">
      <div class="reader-setting-label">Mode baca</div>
      <div class="reader-btn-grid cols-3" role="group" aria-label="Mode baca">
        <button type="button" class="reader-opt-btn is-active" data-reader-mode="long">Long strip</button>
        <button type="button" class="reader-opt-btn" data-reader-mode="webtoon">Webtoon</button>
        <button type="button" class="reader-opt-btn" data-reader-mode="paged">Single page</button>
      </div>
    </div>

    <div class="reader-setting-group">
      <div class="reader-setting-label">Skala gambar</div>
      <div class="reader-btn-grid cols-3" role="group" aria-label="Skala gambar">
        <button type="button" class="reader-opt-btn is-active" data-reader-fit="fit-width">Pas lebar</button>
        <button type="button" class="reader-opt-btn" data-reader-fit="fit-height">Pas tinggi</button>
        <button type="button" class="reader-opt-btn" data-reader-fit="original">Asli</button>
      </div>
    </div>

    <div class="reader-setting-group" id="readerWidthControls">
      <div class="reader-slider-row">
        <label class="reader-setting-label" for="readerPageWidthRange">Lebar halaman</label>
        <span class="reader-slider-val" id="readerPageWidthVal">100%</span>
      </div>
      <input type="range" class="reader-range" id="readerPageWidthRange" min="30" max="100" step="5" value="100">

      <div class="reader-slider-row" style="margin-top:10px;">
        <label class="reader-setting-label" for="readerMaxWidthRange">Lebar maksimal</label>
        <span class="reader-slider-val" id="readerMaxWidthVal">920 px</span>
      </div>
      <input type="range" class="reader-range" id="readerMaxWidthRange" min="480" max="1600" step="20" value="920">
    </div>

    <div class="reader-setting-group" id="readerHeightControls" hidden>
      <div class="reader-slider-row">
        <label class="reader-setting-label" for="readerMaxHeightRange">Tinggi maksimal</label>
        <span class="reader-slider-val" id="readerMaxHeightVal">92 vh</span>
      </div>
      <input type="range" class="reader-range" id="readerMaxHeightRange" min="50" max="100" step="2" value="92">
    </div>

    <div class="reader-setting-group" id="readerGapControls">
      <div class="reader-slider-row">
        <label class="reader-setting-label" for="readerPageGapRange">Jarak antar gambar</label>
        <span class="reader-slider-val" id="readerPageGapVal">8 px</span>
      </div>
      <input type="range" class="reader-range" id="readerPageGapRange" min="0" max="32" step="2" value="8">
    </div>

    <div class="reader-setting-group">
      <div class="reader-setting-label">Latar jarak <span class="muted" style="font-weight:400;font-size:0.75rem;">(antar gambar)</span></div>
      <div class="reader-btn-grid cols-4" role="group" aria-label="Latar jarak komik">
        <button type="button" class="reader-opt-btn is-active" data-reader-bg="default">Bawaan</button>
        <button type="button" class="reader-opt-btn" data-reader-bg="black">Hitam</button>
        <button type="button" class="reader-opt-btn" data-reader-bg="gray">Abu</button>
        <button type="button" class="reader-opt-btn" data-reader-bg="white">Putih</button>
      </div>
    </div>

    <div class="reader-setting-group">
      <div class="reader-slider-row">
        <label class="reader-setting-label" for="readerAutoSpeedRange">Kecepatan auto-scroll</label>
        <span class="reader-slider-val" id="readerAutoSpeedVal">3x</span>
      </div>
      <input type="range" class="reader-range" id="readerAutoSpeedRange" min="1" max="10" step="1" value="3">
    </div>

    <div class="reader-setting-group" style="margin-bottom:0;">
      <div class="reader-setting-label">Preferensi baca</div>
      <label class="reader-check-row">
        <span>Sembunyikan panel saat gulir turun</span>
        <input type="checkbox" id="readerPrefHideControls" checked>
      </label>
      <label class="reader-check-row">
        <span>Tampilkan nomor halaman</span>
        <input type="checkbox" id="readerPrefPageNumbers" checked>
      </label>
      <label class="reader-check-row">
        <span>Muat awal halaman berikutnya</span>
        <input type="checkbox" id="readerPrefPreload" checked>
      </label>
    </div>
  </div>
</div>

<nav class="reader-dock" id="readerDock" aria-label="Kontrol baca komik">
  <button type="button" class="reader-dock-btn" id="readerChaptersBtn" aria-haspopup="dialog" aria-controls="readerChapterModal" aria-expanded="false">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
      <line x1="4" y1="6" x2="20" y2="6"></line>
      <line x1="4" y1="12" x2="16" y2="12"></line>
      <line x1="4" y1="18" x2="12" y2="18"></line>
    </svg>
    <span>Chapter</span>
  </button>

  <button type="button" class="reader-dock-btn" id="readerAutoScrollBtn" aria-pressed="false">
    <svg class="icon-play" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
      <polygon points="6 4 20 12 6 20 6 4"></polygon>
    </svg>
    <svg class="icon-pause" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" hidden>
      <rect x="6" y="4" width="4" height="16" rx="1"></rect>
      <rect x="14" y="4" width="4" height="16" rx="1"></rect>
    </svg>
    <span id="readerAutoScrollLabel">Auto-scroll</span>
  </button>

  <button type="button" class="reader-dock-btn" id="readerSettingsBtn" aria-haspopup="dialog" aria-controls="readerSettingsPanel" aria-expanded="false">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
      <line x1="4" y1="7" x2="20" y2="7"></line>
      <circle cx="9" cy="7" r="2.2" fill="currentColor"></circle>
      <line x1="4" y1="17" x2="20" y2="17"></line>
      <circle cx="15" cy="17" r="2.2" fill="currentColor"></circle>
    </svg>
    <span>Pengaturan</span>
  </button>

  <span class="reader-dock-sep" aria-hidden="true"></span>

  <button type="button" class="reader-dock-btn is-icon" id="readerScrollTopBtn" aria-label="Gulir ke atas" title="Ke atas">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <line x1="5" y1="5" x2="19" y2="5"></line>
      <polyline points="7 14 12 9 17 14"></polyline>
      <line x1="12" y1="9" x2="12" y2="20"></line>
    </svg>
  </button>

  <button type="button" class="reader-dock-btn is-icon" id="readerScrollBottomBtn" aria-label="Gulir ke bawah" title="Ke bawah">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="7 11 12 16 17 11"></polyline>
      <line x1="12" y1="4" x2="12" y2="16"></line>
      <line x1="5" y1="20" x2="19" y2="20"></line>
    </svg>
  </button>
</nav>
<?php require __DIR__ . '/includes/footer.php'; ?>
