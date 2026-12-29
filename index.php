<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/includes/comic_card.php';
require_once __DIR__ . '/models/ComicModel.php';

$pageTitle = 'Iro Komik | Baca Komik Manga, Manhwa & Manhua Bahasa Indonesia';
$pageDescription = 'Katalog baca komik manga, manhwa, dan manhua Bahasa Indonesia dengan mode long strip, webtoon, dan single page.';
$bodyClass = 'page-home';
$activeNav = 'home';

$latestPage = max(1, (int) ($_GET['page'] ?? 1));

$heroSpotlight = ComicModel::getHeroSpotlight(10);
$popularComics = ComicModel::getHomePopular(20);
$newComics = ComicModel::getHomeNewComics(20);
$latestResult = ComicModel::getLatestUpdates('new', $latestPage, 25);
$completeSeries = ComicModel::getCompleteSeries(8);
$genreCatalog = ComicModel::getFilterCatalog()['genres'];

$followedNew = array();
$historyItems = array();
$recommendedComics = array();
if ($iroCurrentUser !== null) {
    $uid = (int) $iroCurrentUser['id'];
    $followedNew = UserLibraryModel::getFollowedNewChapters($uid, 20);
    $historyRes = UserLibraryModel::getReadHistory($uid, 1, 20);
    $historyItems = $historyRes['items'];
    $recommendedComics = ComicModel::getRecommendedForUser($uid, 20);
}

$shareUrl = iro_current_url('index.php');
$shareTitle = 'Iro Komik | Baca Komik Bahasa Indonesia';
$shareCount = iro_site_shares_count();
$shareComicId = 0;

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main id="mainContent">
  <h1 class="sr-only">Iro Komik: Baca Komik Manga, Manhwa &amp; Manhua Bahasa Indonesia</h1>

  <section class="hero-spotlight" data-carousel="coverflow" aria-label="Sorotan utama">
    <div class="coverflow-wrap">
      <?php if (count($heroSpotlight) > 0): ?>
        <div class="coverflow-edge coverflow-edge-prev">
          <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Geser sorotan ke kiri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
        </div>
        <div class="coverflow-track">
          <?php foreach ($heroSpotlight as $idx => $hero): ?>
            <?php
              $heroSlug = (string) $hero['slug'];
              $heroTitle = (string) $hero['title'];
              $heroCover = iro_cover_src((string) $hero['cover_path']);
              $heroRating = (float) ($hero['display_rating'] ?? $hero['avg_rating'] ?? 0);
              $heroCh = isset($hero['latest_chapter']) && is_array($hero['latest_chapter'])
                  ? 'Ch. ' . format_chapter_number((float) $hero['latest_chapter']['chapter_number'])
                  : (int) ($hero['chapter_count'] ?? 0) . ' bab';
            ?>
            <a class="coverflow-slide<?php echo $idx === 0 ? ' is-active' : ''; ?>" href="<?php echo e(base_url('comic.php?slug=' . rawurlencode($heroSlug))); ?>">
              <img src="<?php echo e($heroCover); ?>" alt="Sorotan <?php echo e($heroTitle); ?>" width="212" height="318"<?php echo $idx < 3 ? ' fetchpriority="high" decoding="async"' : ' loading="lazy" decoding="async"'; ?>>
              <div class="coverflow-info">
                <div class="coverflow-title"><?php echo e($heroTitle); ?></div>
                <div class="coverflow-meta">
                  <?php echo e(iro_type_label((string) $hero['type'])); ?> &middot; <?php echo e($heroCh); ?>
                  <?php if ($heroRating > 0): ?> &middot; <?php echo iro_icon('star', 'ico-sm'); ?> <?php echo number_format($heroRating, 1); ?><?php endif; ?>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
        <div class="coverflow-edge coverflow-edge-next">
          <button type="button" class="carousel-arrow" data-carousel-next aria-label="Geser sorotan ke kanan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
        </div>
        <div class="coverflow-caption" data-coverflow-counter>1 / <?php echo count($heroSpotlight); ?></div>
      <?php else: ?>
        <div class="empty-state">
          <p class="muted" style="margin:0;">Belum ada komik sorotan yang ditayangkan.</p>
          <div class="empty-state-actions"><a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Buka Daftar Komik</a></div>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <?php echo iro_render_emergency_strip(); ?>

  <div class="container">
    <div class="home-layout">
      <div class="home-main">
        <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

        <?php if ($iroCurrentUser !== null && count($followedNew) > 0): ?>
          <section class="row-carousel" data-carousel="row" aria-label="Bab baru dari komik yang diikuti">
            <div class="section-head">
              <h2 class="section-title">Bab Baru dari Komik Diikuti</h2>
              <div class="section-actions">
                <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                <a class="section-link" href="<?php echo e(base_url('user.php?tab=library')); ?>">Lihat semua</a>
              </div>
            </div>
            <div class="carousel-track">
              <?php foreach ($followedNew as $item): ?>
                <?php echo iro_render_comic_card($item); ?>
              <?php endforeach; ?>
            </div>
            <div class="carousel-dots" aria-hidden="true"></div>
          </section>
        <?php endif; ?>

        <?php if ($iroCurrentUser !== null && count($historyItems) > 0): ?>
          <section class="row-carousel" data-carousel="row" aria-label="Riwayat baca">
            <div class="section-head">
              <h2 class="section-title">Riwayat Baca</h2>
              <div class="section-actions">
                <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                <a class="section-link" href="<?php echo e(base_url('user.php?tab=history')); ?>">Lihat semua</a>
              </div>
            </div>
            <div class="carousel-track">
              <?php foreach ($historyItems as $hist): ?>
                <?php
                  $lastChLabel = format_chapter_number((float) ($hist['last_chapter_number'] ?? 0));
                  $totalCh = (int) ($hist['total_chapters'] ?? 0);
                  $readSub = 'Ch. ' . $lastChLabel . ($totalCh > 0 ? '/' . $totalCh : '');
                  echo iro_render_comic_card($hist, array(
                      'subtitle' => $readSub,
                      'read_url' => base_url('read.php?chapter_id=' . (int) $hist['last_chapter_id']),
                      'show_progress' => true,
                      'progress_percent' => (float) ($hist['progress_percent'] ?? 0),
                  ));
                ?>
              <?php endforeach; ?>
            </div>
            <div class="carousel-dots" aria-hidden="true"></div>
          </section>
        <?php endif; ?>

        <?php if ($iroCurrentUser !== null && count($recommendedComics) > 0): ?>
          <section class="row-carousel" data-carousel="row" aria-label="Rekomendasi untukmu">
            <div class="section-head">
              <h2 class="section-title">Rekomendasi Untukmu</h2>
              <div class="section-actions">
                <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
              </div>
            </div>
            <div class="carousel-track">
              <?php foreach ($recommendedComics as $rec): ?>
                <?php echo iro_render_comic_card($rec); ?>
              <?php endforeach; ?>
            </div>
            <div class="carousel-dots" aria-hidden="true"></div>
          </section>
        <?php endif; ?>

        <section class="row-carousel" data-carousel="row" aria-label="Komik populer terbaru">
          <div class="section-head">
            <h2 class="section-title">Populer Pekan Ini</h2>
            <div class="section-actions">
              <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
              <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
            </div>
          </div>
          <?php if (count($popularComics) > 0): ?>
            <div class="carousel-track">
              <?php foreach ($popularComics as $idx => $pop): ?>
                <?php echo iro_render_comic_card($pop, array('rank' => $idx + 1)); ?>
              <?php endforeach; ?>
            </div>
            <div class="carousel-dots" aria-hidden="true"></div>
          <?php else: ?>
            <div class="empty-state muted">
              Belum ada komik populer saat ini.
              <div class="empty-state-actions"><a class="btn btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Jelajahi Daftar Komik</a></div>
            </div>
          <?php endif; ?>
        </section>

        <section class="row-carousel" data-carousel="row" aria-label="Komik baru">
          <div class="section-head">
            <h2 class="section-title">Komik Baru</h2>
            <div class="section-actions">
              <button type="button" class="carousel-arrow" data-carousel-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
              <button type="button" class="carousel-arrow" data-carousel-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
            </div>
          </div>
          <?php if (count($newComics) > 0): ?>
            <div class="carousel-track">
              <?php foreach ($newComics as $nc): ?>
                <?php echo iro_render_comic_card($nc); ?>
              <?php endforeach; ?>
            </div>
            <div class="carousel-dots" aria-hidden="true"></div>
          <?php else: ?>
            <div class="empty-state muted">
              Belum ada komik baru yang ditambahkan.
              <div class="empty-state-actions"><a class="btn btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Jelajahi Daftar Komik</a></div>
            </div>
          <?php endif; ?>
        </section>

        <section aria-label="Pembaruan terbaru">
          <div class="section-head">
            <h2 class="section-title">Pembaruan Terbaru</h2>
          </div>
          <?php if (count($latestResult['items']) > 0): ?>
            <div class="latest-grid">
              <?php foreach ($latestResult['items'] as $upd): ?>
                <?php echo iro_render_comic_card($upd); ?>
              <?php endforeach; ?>
            </div>
            <?php echo iro_render_pagination((int) $latestResult['page'], (int) $latestResult['total_pages'], array(), 'index.php'); ?>
          <?php else: ?>
            <div class="empty-state muted">
              Belum ada pembaruan bab pada filter ini.
              <div class="empty-state-actions"><a class="btn btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Lihat Daftar Komik</a></div>
            </div>
          <?php endif; ?>
        </section>

        <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
      </div>

      <aside class="home-sidebar" aria-label="Sidebar kanan">
        <section class="panel" aria-label="Seri tamat">
          <div class="section-head">
            <h2 class="section-title">Seri Tamat</h2>
          </div>
          <?php if (count($completeSeries) > 0): ?>
            <div class="compact-list">
              <?php foreach ($completeSeries as $cs): ?>
                <?php
                  $csUrl = base_url('comic.php?slug=' . rawurlencode((string) $cs['slug']));
                  $csRating = (float) ($cs['display_rating'] ?? $cs['avg_rating'] ?? 0);
                ?>
                <a class="compact-item" href="<?php echo e($csUrl); ?>">
                  <img src="<?php echo e(iro_cover_src((string) $cs['cover_path'])); ?>" alt="Sampul <?php echo e((string) $cs['title']); ?>" width="48" height="68" loading="lazy" decoding="async">
                  <div class="compact-info">
                    <div class="compact-title"><?php echo e((string) $cs['title']); ?></div>
                    <div class="comic-meta">
                      <?php echo e(iro_type_label((string) $cs['type'])); ?>
                      &middot; <?php echo (int) ($cs['chapter_count'] ?? 0); ?> bab
                      <?php if ($csRating > 0): ?> &middot; <?php echo iro_icon('star', 'ico-sm'); ?> <?php echo number_format($csRating, 1); ?><?php endif; ?>
                    </div>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="muted" style="margin:0;font-size:0.86rem;">Belum ada seri tamat.</p>
          <?php endif; ?>
        </section>

        <?php require __DIR__ . '/includes/share_bar.php'; ?>

        <section class="panel" aria-label="Jelajah berdasarkan genre">
          <div class="section-head">
            <h2 class="section-title">Jelajah Genre</h2>
          </div>
          <?php if (count($genreCatalog) > 0): ?>
            <div class="chip-row">
              <?php foreach ($genreCatalog as $genre): ?>
                <a class="chip" href="<?php echo e(base_url('browse.php?genres%5B%5D=' . rawurlencode((string) $genre['slug']))); ?>">
                  <?php echo e((string) $genre['name']); ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="muted" style="margin:0;font-size:0.86rem;">Daftar genre belum tersedia.</p>
          <?php endif; ?>
        </section>
      </aside>
    </div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
