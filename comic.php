<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/includes/comic_card.php';
require_once __DIR__ . '/models/ComicModel.php';
require_once __DIR__ . '/models/ChapterModel.php';
require_once __DIR__ . '/models/ReviewCommentModel.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$comic = null;
if ($slug !== '') {
    $comic = ComicModel::getBySlug($slug);
} elseif (isset($_GET['id']) && (int) $_GET['id'] > 0) {
    $comic = ComicModel::getById((int) $_GET['id']);
}

if ($comic === null) {
    require __DIR__ . '/404.php';
    exit;
}

$comicId = (int) $comic['id'];
$viewerId = $iroCurrentUser !== null ? (int) $iroCurrentUser['id'] : null;

try {
    ComicModel::recordView($comicId, $viewerId);
    $comic['views_count'] = (int) $comic['views_count'] + 1;
} catch (PDOException $e) {
    error_log('Iro Komik recordView failed: ' . $e->getMessage());
}

$chPage = max(1, (int) ($_GET['ch_page'] ?? 1));
$chOrder = (isset($_GET['ch_order']) && $_GET['ch_order'] === 'asc') ? 'asc' : 'desc';
$chaptersPage = ChapterModel::listByComic($comicId, '', $chOrder, $chPage, 30, $viewerId);
$allChapters = ChapterModel::getAllChaptersSummary($comicId, $viewerId);
$similarComics = ComicModel::getSimilarComics($comicId, 10);
$verdictSummary = ReviewCommentModel::getVerdictSummary($comicId);
$commentCount = iro_count_table_rows(
    "SELECT COUNT(*) FROM comments WHERE target_type = 'comic' AND target_id = :cid AND parent_id IS NULL",
    array(':cid' => $comicId)
);

$userState = $viewerId !== null
    ? UserLibraryModel::getUserComicState($viewerId, $comicId)
    : array(
        'following' => false,
        'folder_status' => null,
        'notify_enabled' => false,
        'user_rating' => null,
        'note_text' => '',
        'last_read_chapter_id' => null,
        'last_read_chapter_number' => null,
    );

$remainingQueueSlots = max(0, UserLibraryModel::MAX_QUEUE_SIZE - $iroQueueCount);
$folderLabels = iro_folder_labels();
$currentFolderLabel = $userState['following'] && isset($folderLabels[$userState['folder_status']])
    ? $folderLabels[$userState['folder_status']]
    : 'Bookmark / Ikuti';

$startChapter = null;
$startLabel = 'Belum ada bab';
if ($userState['last_read_chapter_id'] !== null) {
    $startChapter = (int) $userState['last_read_chapter_id'];
    $startLabel = 'Lanjutkan Bab ' . format_chapter_number((float) $userState['last_read_chapter_number']);
} elseif (count($allChapters) > 0) {
    $firstCh = $allChapters[0];
    $startChapter = (int) $firstCh['id'];
    $startLabel = 'Mulai Bab ' . format_chapter_number((float) $firstCh['chapter_number']);
}

$displayRating = (float) ($comic['display_rating'] ?? $comic['avg_rating'] ?? 0);
$ratingClass = 'badge-safe';
if ($comic['content_rating'] === 'suggestive') {
    $ratingClass = 'badge-suggestive';
} elseif ($comic['content_rating'] === 'erotica') {
    $ratingClass = 'badge-erotica';
}

$trackerLabels = array(
    'anilist' => 'AL',
    'mal' => 'MAL',
    'mangaupdates' => 'MU',
    'mangadex' => 'MD',
    'other' => 'EXT',
);

$pageTitle = (string) $comic['title'] . ' | Iro Komik';
$pageDescription = trim((string) ($comic['synopsis'] ?? '')) !== ''
    ? iro_excerpt_utf8((string) $comic['synopsis'], 155)
    : 'Baca ' . (string) $comic['title'] . ' Bahasa Indonesia di Iro Komik.';
$bodyClass = 'page-detail';
$activeNav = 'browse';
$pageScripts = array('assets/js/comic-detail.js');

$shareUrl = base_url('comic.php?slug=' . rawurlencode((string) $comic['slug']));
if (strpos($shareUrl, 'http') !== 0) {
    $shareUrl = iro_current_url('comic.php?slug=' . rawurlencode((string) $comic['slug']));
}
$shareTitle = (string) $comic['title'];
$shareCount = (int) ($comic['shares_count'] ?? 0);
$shareComicId = $comicId;

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="detail-shell" id="mainContent">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <div data-comic-detail data-comic-id="<?php echo $comicId; ?>">
    <section class="detail-hero" id="detailInfo" aria-label="Informasi komik">
      <div class="detail-cover-col">
        <div class="detail-cover">
          <img src="<?php echo e(iro_cover_src((string) $comic['cover_path'])); ?>" alt="Sampul <?php echo e((string) $comic['title']); ?>" width="240" height="360" fetchpriority="high" decoding="async">
        </div>

        <div class="detail-actions">
          <?php if ($startChapter !== null): ?>
            <a class="btn btn-primary btn-block" href="<?php echo e(base_url('read.php?chapter_id=' . $startChapter)); ?>"><?php echo e($startLabel); ?></a>
          <?php else: ?>
            <button type="button" class="btn btn-block muted" disabled><?php echo e($startLabel); ?></button>
          <?php endif; ?>

          <div style="position:relative;">
            <button type="button" class="btn btn-block" data-dropdown-toggle="folderDropdown">
              <span data-folder-label><?php echo e($currentFolderLabel); ?></span>
              <span aria-hidden="true">&#9662;</span>
            </button>
            <div class="dropdown-panel dropdown-left" id="folderDropdown" style="width:100%;" role="menu" aria-label="Pilih folder pustaka">
              <?php foreach ($folderLabels as $fKey => $fLbl): ?>
                <button type="button" class="dropdown-item" data-folder="<?php echo e($fKey); ?>" role="menuitem"><?php echo e($fLbl); ?></button>
              <?php endforeach; ?>
              <div class="dropdown-divider" role="separator"></div>
              <button type="button" class="dropdown-item is-danger" data-folder="unfollow" role="menuitem">Berhenti mengikuti</button>
            </div>
          </div>

          <div class="detail-actions-row">
            <button type="button" class="btn btn-sm<?php echo !empty($userState['notify_enabled']) ? ' btn-primary' : ''; ?>" data-toggle-notify>Notif</button>
            <div style="position:relative;">
              <button type="button" class="btn btn-sm btn-block" data-dropdown-toggle="collectionDropdown">Koleksi +</button>
              <div class="dropdown-panel dropdown-right" id="collectionDropdown" style="width:270px;padding:10px;" role="region" aria-label="Tambahkan ke koleksi">
                <?php if ($iroCurrentUser === null): ?>
                  <p class="muted" style="font-size:0.84rem;margin:0 0 8px;">Masuk untuk menyimpan komik ke koleksimu.</p>
                  <button type="button" class="btn btn-primary btn-sm btn-block" data-modal-open="authModal" data-auth-mode="login">Masuk</button>
                <?php else: ?>
                  <label class="sr-only" for="collectionFilterInput">Saring koleksi</label>
                  <input class="input" type="search" id="collectionFilterInput" placeholder="Cari koleksi..." style="min-height:34px;margin-bottom:8px;">
                  <div id="collectionDropdownList" style="max-height:180px;overflow-y:auto;"></div>
                  <div class="dropdown-divider"></div>
                  <form id="quickCollectionForm" style="display:flex;gap:6px;">
                    <label class="sr-only" for="quickCollectionTitle">Buat koleksi baru</label>
                    <input class="input" type="text" id="quickCollectionTitle" name="title" placeholder="Koleksi baru..." required style="min-height:34px;">
                    <button type="submit" class="btn btn-primary btn-sm">+</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div>
        <div class="chip-row" style="margin-bottom:8px;">
          <span class="badge badge-accent"><?php echo e(iro_type_label((string) $comic['type'])); ?></span>
          <span class="badge"><?php echo e(iro_status_label((string) $comic['status'])); ?></span>
          <span class="badge <?php echo e($ratingClass); ?>"><?php echo e(iro_rating_label((string) $comic['content_rating'])); ?></span>
          <?php if (($comic['demographic'] ?? 'none') !== 'none'): ?>
            <span class="badge"><?php echo e(iro_demographic_label((string) $comic['demographic'])); ?></span>
          <?php endif; ?>
          <?php if (!empty($comic['release_year'])): ?>
            <span class="badge"><?php echo (int) $comic['release_year']; ?></span>
          <?php endif; ?>
        </div>

        <h1 style="margin:0;font-size:1.75rem;line-height:1.25;"><?php echo e((string) $comic['title']); ?></h1>

        <div class="stat-cards">
          <div class="stat-card">
            <div class="stat-value accent" data-avg-rating><?php echo $displayRating > 0 ? number_format($displayRating, 1) : '-'; ?></div>
            <div class="stat-label">Rating</div>
          </div>
          <div class="stat-card">
            <div class="stat-value"><?php echo e(format_compact_number((int) $comic['followers_count'])); ?></div>
            <div class="stat-label">Bookmark</div>
          </div>
          <div class="stat-card">
            <div class="stat-value"><?php echo e(format_compact_number((int) $comic['views_count'])); ?></div>
            <div class="stat-label">Views</div>
          </div>
          <div class="stat-card">
            <div class="stat-value">#<?php echo (int) ($comic['rank'] ?? 0); ?></div>
            <div class="stat-label">Rank</div>
          </div>
        </div>

        <div class="detail-meta-list">
          <?php if (trim((string) $comic['author']) !== ''): ?>
            <div><span class="muted">Author:</span> <strong><?php echo e((string) $comic['author']); ?></strong></div>
          <?php endif; ?>
          <?php if (trim((string) $comic['artist']) !== ''): ?>
            <div><span class="muted">Artist:</span> <strong><?php echo e((string) $comic['artist']); ?></strong></div>
          <?php endif; ?>
        </div>

        <p style="margin:12px 0;color:var(--text);font-size:0.95rem;">
          <?php echo trim((string) ($comic['synopsis'] ?? '')) !== '' ? nl2br(e((string) $comic['synopsis']), false) : 'Sinopsis belum tersedia untuk judul ini.'; ?>
        </p>

        <?php if (trim((string) ($comic['alt_titles'] ?? '')) !== ''): ?>
          <p class="muted" style="font-size:0.84rem;margin:0 0 12px;">
            <strong>Judul Alternatif:</strong> <?php echo e((string) $comic['alt_titles']); ?>
          </p>
        <?php endif; ?>

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin:12px 0;">
          <div style="display:flex;align-items:center;gap:8px;">
            <span class="muted" style="font-size:0.85rem;">Beri Rating:</span>
            <div class="star-rating" role="group" aria-label="Beri rating 1 sampai 5 bintang">
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <button type="button" class="star-btn<?php echo ($userState['user_rating'] !== null && (int) $userState['user_rating'] >= $s) ? ' is-active' : ''; ?>" data-rate-score="<?php echo $s; ?>" aria-label="<?php echo $s; ?> bintang">&#9733;</button>
              <?php endfor; ?>
            </div>
          </div>
          <button type="button" class="btn btn-sm btn-danger" data-report-comic="<?php echo $comicId; ?>">Laporan</button>
        </div>

        <?php require __DIR__ . '/includes/share_bar.php'; ?>

        <div class="chip-row" style="margin-top:12px;">
          <?php foreach ($comic['genres'] as $g): ?>
            <a class="chip is-active" href="<?php echo e(base_url('browse.php?genres%5B%5D=' . rawurlencode((string) $g['slug']))); ?>"><?php echo e((string) $g['name']); ?></a>
          <?php endforeach; ?>
          <?php foreach ($comic['formats'] as $f): ?>
            <a class="chip" href="<?php echo e(base_url('browse.php?formats%5B%5D=' . rawurlencode((string) $f['slug']))); ?>"><?php echo e((string) $f['name']); ?></a>
          <?php endforeach; ?>
          <?php foreach ($comic['tags'] as $t): ?>
            <a class="chip" href="<?php echo e(base_url('browse.php?tags%5B%5D=' . rawurlencode((string) $t['slug']))); ?>"><?php echo e((string) $t['name']); ?></a>
          <?php endforeach; ?>
        </div>

        <?php if (!empty($comic['trackers'])): ?>
          <div class="chip-row" style="margin-top:10px;align-items:center;">
            <span class="muted" style="font-size:0.8rem;">Pelacak Eksternal:</span>
            <?php foreach ($comic['trackers'] as $tr): ?>
              <?php
                $tUrl = iro_safe_external_url((string) ($tr['external_url'] ?? ''));
                $tLbl = $trackerLabels[strtolower((string) $tr['provider'])] ?? strtoupper((string) $tr['provider']);
                $tScore = $tr['external_score'] !== null ? ' · ' . number_format((float) $tr['external_score'], 1) : '';
              ?>
              <?php if ($tUrl !== ''): ?>
                <a class="badge" href="<?php echo e($tUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($tLbl . $tScore); ?> &nearr;</a>
              <?php else: ?>
                <span class="badge"><?php echo e($tLbl . $tScore); ?></span>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="my-note-box">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
            <label for="myNoteInput" style="font-size:0.86rem;font-weight:700;">My Note</label>
            <span class="muted" id="myNoteStatus" style="font-size:0.78rem;">
              <?php echo $iroCurrentUser !== null ? 'Tersimpan otomatis' : 'Masuk untuk menulis catatan pribadi'; ?>
            </span>
          </div>
          <?php if ($iroCurrentUser !== null): ?>
            <textarea class="textarea" id="myNoteInput" style="min-height:68px;" maxlength="2000" placeholder="Tulis catatan pribadi tentang komik ini..."><?php echo e((string) $userState['note_text']); ?></textarea>
          <?php else: ?>
            <button type="button" class="btn btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk untuk memakai My Note</button>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <nav class="mobile-quick-tabs" style="margin-top:16px;" aria-label="Akses cepat seluler">
      <a class="btn btn-sm" href="#detailInfo"># Detail Komik</a>
      <button type="button" class="btn btn-sm" data-quick-tab="comments">Komentar</button>
      <button type="button" class="btn btn-sm" data-quick-tab="reviews">Review</button>
    </nav>

    <?php if (count($similarComics) > 0): ?>
      <section class="row-carousel" data-carousel="row" style="margin-top:24px;" aria-label="Komik serupa">
        <div class="section-head">
          <h2 class="section-title">Komik Serupa</h2>
          <div class="section-actions">
            <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
            <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
          </div>
        </div>
        <div class="carousel-track">
          <?php foreach ($similarComics as $sim): ?>
            <?php echo iro_render_comic_card($sim); ?>
          <?php endforeach; ?>
        </div>
        <div class="carousel-dots" aria-hidden="true"></div>
      </section>
    <?php endif; ?>

    <section style="margin-top:26px;" aria-label="Chapter, ulasan, dan komentar">
      <div class="detail-tabs" role="tablist" aria-label="Bagian detail komik">
        <button type="button" class="detail-tab is-active" data-detail-tab="chapters" role="tab" aria-selected="true" aria-controls="tabChapters">Chapter (<?php echo (int) $chaptersPage['total']; ?>)</button>
        <button type="button" class="detail-tab" data-detail-tab="reviews" role="tab" aria-selected="false" aria-controls="tabReviews">Review (<?php echo (int) $verdictSummary['total']; ?>)</button>
        <button type="button" class="detail-tab" data-detail-tab="comments" role="tab" aria-selected="false" aria-controls="tabComments">Komentar (<?php echo $commentCount; ?>)</button>
      </div>

      <div id="tabChapters" role="tabpanel">
        <div class="chapter-toolbar">
          <label class="sr-only" for="chapterSearchInput">Cari chapter</label>
          <input class="input" type="search" id="chapterSearchInput" data-chapter-search placeholder="Cari chapter..." style="max-width:260px;min-height:36px;">
          <button type="button" class="btn btn-sm" data-batch-toggle>&#9745; Pilih</button>
          <button type="button" class="btn btn-sm" data-chapter-order><?php echo $chOrder === 'asc' ? 'Terlama' : 'Terbaru'; ?></button>
        </div>

        <div class="queue-toolbar" hidden>
          <span style="font-size:0.84rem;" data-inline-slots>Sisa tempat antrean: <?php echo $remainingQueueSlots; ?> dari <?php echo UserLibraryModel::MAX_QUEUE_SIZE; ?></span>
          <span style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-sm" data-batch-unread>Pilih yang belum dibaca</button>
            <button type="button" class="btn btn-sm btn-ghost" data-batch-clear>Batal Pilih</button>
            <button type="button" class="btn btn-primary btn-sm" data-batch-submit>Tambah 0 chapter ke Antrean</button>
          </span>
        </div>

        <div class="chapter-grid" data-chapters-list>
          <?php if (count($chaptersPage['items']) === 0): ?>
            <div class="muted" style="padding:14px;">Belum ada chapter yang diterbitkan.</div>
          <?php else: ?>
            <?php foreach ($chaptersPage['items'] as $ch): ?>
              <?php $isRead = !empty($ch['is_read']); ?>
              <div class="chapter-item<?php echo $isRead ? ' is-read' : ''; ?>">
                <span style="display:flex;align-items:center;gap:10px;min-width:0;">
                  <input type="checkbox" class="chapter-check" value="<?php echo (int) $ch['id']; ?>" aria-label="Pilih Chapter <?php echo e(format_chapter_number((float) $ch['chapter_number'])); ?>">
                  <a href="<?php echo e(base_url('read.php?chapter_id=' . (int) $ch['id'])); ?>">
                    <strong>Ch. <?php echo e(format_chapter_number((float) $ch['chapter_number'])); ?></strong>
                    <?php if (trim((string) $ch['title']) !== ''): ?>
                      <span class="muted"><?php echo e((string) $ch['title']); ?></span>
                    <?php endif; ?>
                  </a>
                </span>
                <span class="muted" style="font-size:0.78rem;white-space:nowrap;">
                  <?php echo $isRead ? '&#10003; ' : ''; ?><?php echo e(time_ago_id((string) $ch['published_at'])); ?>
                </span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <?php
          if ((int) $chaptersPage['total_pages'] > 1) {
              $chParams = array('slug' => (string) $comic['slug'], 'ch_order' => $chOrder);
              echo '<nav class="pagination" aria-label="Halaman daftar chapter">';
              for ($p = 1; $p <= (int) $chaptersPage['total_pages']; $p++) {
                  $chParams['ch_page'] = $p;
                  $active = $p === (int) $chaptersPage['page'] ? ' is-active' : '';
                  echo '<a class="page-btn' . $active . '" href="' . e(base_url('comic.php') . '?' . http_build_query($chParams)) . '">' . $p . '</a>';
              }
              echo '</nav>';
          }
        ?>
      </div>

      <div id="tabReviews" role="tabpanel" hidden>
        <?php if ($iroCurrentUser !== null): ?>
          <form id="reviewForm" class="panel" style="margin-top:14px;">
            <h2 style="margin:0 0 12px;font-size:1rem;">Tulis Ulasan</h2>
            <div class="form-grid-2">
              <div class="form-field">
                <label class="form-label" for="reviewVerdict">Putusan</label>
                <select class="select" id="reviewVerdict" name="verdict" required>
                  <option value="recommended">Direkomendasikan</option>
                  <option value="mixed">Campuran</option>
                  <option value="not_recommended">Tidak disarankan</option>
                </select>
              </div>
              <div class="form-field">
                <label class="form-label" for="reviewScore">Skor (1–10)</label>
                <input class="input" type="number" id="reviewScore" name="score" min="1" max="10" value="8" required>
              </div>
            </div>
            <div class="form-field">
              <label class="form-label" for="reviewBody">Isi Ulasan</label>
              <textarea class="textarea" id="reviewBody" name="body" required placeholder="Ceritakan kelebihan, kekurangan, atau daya tarik komik ini..."></textarea>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
              <label style="display:flex;align-items:center;gap:8px;font-size:0.86rem;cursor:pointer;">
                <input type="checkbox" name="is_spoiler" value="1"> Mengandung spoiler
              </label>
              <button type="submit" class="btn btn-primary btn-sm">Simpan Ulasan</button>
            </div>
          </form>
        <?php else: ?>
          <div class="panel" style="margin-top:14px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
            <span class="muted">Masuk untuk menulis ulasan dan memberi suara ulasan.</span>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk</button>
          </div>
        <?php endif; ?>
        <div class="chapter-toolbar" style="justify-content:space-between;">
          <div class="chip-row" role="group" aria-label="Filter ulasan">
            <button type="button" class="chip is-active" data-review-filter="all">Semua</button>
            <button type="button" class="chip" data-review-filter="recommended">Direkomendasikan</button>
            <button type="button" class="chip" data-review-filter="mixed">Campuran</button>
            <button type="button" class="chip" data-review-filter="not_recommended">Tidak disarankan</button>
          </div>
          <div class="tab-pills" role="group" aria-label="Urutkan ulasan">
            <button type="button" class="tab-pill is-active" data-review-sort="helpful">Paling membantu</button>
            <button type="button" class="tab-pill" data-review-sort="newest">Terbaru</button>
          </div>
        </div>
        <div id="reviewsContainer"></div>
      </div>

      <div id="tabComments" role="tabpanel" hidden>
        <?php if ($iroCurrentUser !== null): ?>
          <form id="commentForm" class="panel" style="margin-top:14px;">
            <input type="hidden" name="target_type" value="comic">
            <input type="hidden" name="target_id" value="<?php echo $comicId; ?>">
            <div class="form-field">
              <label class="form-label" for="comicCommentBody">Tulis Komentar <span class="muted">(gunakan ||teks|| untuk spoiler)</span></label>
              <textarea class="textarea" id="comicCommentBody" name="body" required placeholder="Bagikan pendapatmu tentang komik ini..."></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Kirim Komentar</button>
          </form>
        <?php else: ?>
          <div class="panel" style="margin-top:14px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
            <span class="muted">Masuk untuk ikut berdiskusi di kolom komentar.</span>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="authModal" data-auth-mode="login">Masuk</button>
          </div>
        <?php endif; ?>
        <div id="commentsContainer"></div>
      </div>
    </section>
  </div>

  <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
