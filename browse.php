<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';
require_once __DIR__ . '/includes/comic_card.php';
require_once __DIR__ . '/models/ComicModel.php';

if (isset($_GET['random']) && $_GET['random'] === '1') {
    $randomSlug = ComicModel::getRandomSlug();
    if ($randomSlug !== null) {
        iro_redirect(base_url('comic.php?slug=' . rawurlencode($randomSlug)));
    }
    iro_redirect(base_url('browse.php'));
}

$query = trim((string) ($_GET['q'] ?? ''));
$navSearchValue = $query;
$sort = trim((string) ($_GET['sort'] ?? ($query !== '' ? 'best_match' : 'latest_update')));
$view = (isset($_GET['view']) && $_GET['view'] === 'list') ? 'list' : 'grid';
$page = max(1, (int) ($_GET['page'] ?? 1));
$match = (isset($_GET['match']) && strtolower((string) $_GET['match']) === 'or') ? 'or' : 'and';

$getList = static function (string $key): array {
    $raw = $_GET[$key] ?? array();
    if (is_string($raw)) {
        $raw = trim($raw) !== '' ? array($raw) : array();
    }
    if (!is_array($raw)) {
        return array();
    }
    $clean = array();
    foreach ($raw as $item) {
        if (is_string($item) || is_int($item)) {
            $t = trim((string) $item);
            if ($t !== '') {
                $clean[] = $t;
            }
        }
    }
    return $clean;
};

$selectedTypes = $getList('types');
$selectedStatuses = $getList('statuses');
$selectedRatings = $getList('content_ratings');
$selectedDemos = $getList('demographics');
$selectedGenres = $getList('genres');
$selectedFormats = $getList('formats');
$selectedTags = $getList('tags');
$yearFrom = trim((string) ($_GET['year_from'] ?? ''));
$yearTo = trim((string) ($_GET['year_to'] ?? ''));
$chaptersMin = trim((string) ($_GET['chapters_min'] ?? ''));
$chaptersMax = trim((string) ($_GET['chapters_max'] ?? ''));
$author = trim((string) ($_GET['author'] ?? ''));
$artist = trim((string) ($_GET['artist'] ?? ''));

$filters = array(
    'q' => $query,
    'sort' => $sort,
    'match' => $match,
    'types' => $selectedTypes,
    'statuses' => $selectedStatuses,
    'content_ratings' => $selectedRatings,
    'demographics' => $selectedDemos,
    'genres' => $selectedGenres,
    'formats' => $selectedFormats,
    'tags' => $selectedTags,
    'year_from' => $yearFrom,
    'year_to' => $yearTo,
    'chapters_min' => $chaptersMin,
    'chapters_max' => $chaptersMax,
    'author' => $author,
    'artist' => $artist,
);

$catalog = ComicModel::getFilterCatalog();
$perPage = $view === 'list' ? 16 : 28;
$result = ComicModel::browse($filters, $page, $perPage);

$typeLabels = array('manga' => 'Manga', 'manhwa' => 'Manhwa', 'manhua' => 'Manhua', 'other' => 'Lainnya');
$statusLabels = array(
    'releasing' => 'Berjalan',
    'finished' => 'Tamat',
    'hiatus' => 'Hiatus',
    'discontinued' => 'Dihentikan',
    'not_yet_released' => 'Belum Rilis',
);
$ratingLabels = array('safe' => 'Safe', 'suggestive' => 'Suggestive', 'erotica' => 'Erotica');
$demoLabels = array('shounen' => 'Shounen', 'seinen' => 'Seinen', 'shoujo' => 'Shoujo', 'josei' => 'Josei');

$sortLabels = array(
    'best_match' => 'Paling Cocok',
    'latest_update' => 'Pembaruan Terbaru',
    'recently_added' => 'Baru Ditambahkan',
    'highest_rated' => 'Rating Tertinggi',
    'most_viewed_7d' => 'Populer 7 Hari',
    'most_viewed_30d' => 'Populer 30 Hari',
    'most_viewed_90d' => 'Populer 90 Hari',
    'most_viewed_all' => 'Populer Sepanjang Waktu',
    'most_followed' => 'Paling Banyak Diikuti',
    'title_az' => 'Judul A-Z',
    'title_za' => 'Judul Z-A',
    'year_newest' => 'Tahun Terbaru',
    'year_oldest' => 'Tahun Terlama',
);

$genreNameMap = array();
foreach ($catalog['genres'] as $g) {
    $genreNameMap[(string) $g['slug']] = (string) $g['name'];
    $genreNameMap[(string) $g['id']] = (string) $g['name'];
}
$formatNameMap = array();
foreach ($catalog['formats'] as $f) {
    $formatNameMap[(string) $f['slug']] = (string) $f['name'];
    $formatNameMap[(string) $f['id']] = (string) $f['name'];
}
$tagNameMap = array();
foreach ($catalog['tags'] as $t) {
    $tagNameMap[(string) $t['slug']] = (string) $t['name'];
    $tagNameMap[(string) $t['id']] = (string) $t['name'];
}

$persistParams = array_filter(array(
    'q' => $query,
    'sort' => $sort,
    'view' => $view,
    'match' => $match,
    'types' => $selectedTypes,
    'statuses' => $selectedStatuses,
    'content_ratings' => $selectedRatings,
    'demographics' => $selectedDemos,
    'genres' => $selectedGenres,
    'formats' => $selectedFormats,
    'tags' => $selectedTags,
    'year_from' => $yearFrom,
    'year_to' => $yearTo,
    'chapters_min' => $chaptersMin,
    'chapters_max' => $chaptersMax,
    'author' => $author,
    'artist' => $artist,
), static function ($v): bool {
    return is_array($v) ? count($v) > 0 : $v !== '';
});

$buildRemoveUrl = static function (string $key, ?string $removeVal = null) use ($persistParams): string {
    $next = $persistParams;
    unset($next['page']);
    if ($removeVal === null) {
        unset($next[$key]);
    } elseif (isset($next[$key]) && is_array($next[$key])) {
        $next[$key] = array_values(array_filter($next[$key], static function ($item) use ($removeVal): bool {
            return (string) $item !== $removeVal;
        }));
        if (count($next[$key]) === 0) {
            unset($next[$key]);
        }
    }
    $qs = http_build_query($next);
    return base_url('browse.php') . ($qs !== '' ? '?' . $qs : '');
};

$activeChips = array();
if ($query !== '') {
    $activeChips[] = array('label' => 'Cari: ' . $query, 'remove' => $buildRemoveUrl('q'));
}
foreach ($selectedTypes as $v) {
    $activeChips[] = array('label' => 'Tipe: ' . ($typeLabels[$v] ?? $v), 'remove' => $buildRemoveUrl('types', $v));
}
foreach ($selectedStatuses as $v) {
    $activeChips[] = array('label' => 'Status: ' . ($statusLabels[$v] ?? $v), 'remove' => $buildRemoveUrl('statuses', $v));
}
foreach ($selectedRatings as $v) {
    $activeChips[] = array('label' => 'Rating: ' . ($ratingLabels[$v] ?? $v), 'remove' => $buildRemoveUrl('content_ratings', $v));
}
foreach ($selectedDemos as $v) {
    $activeChips[] = array('label' => 'Demografi: ' . ($demoLabels[$v] ?? $v), 'remove' => $buildRemoveUrl('demographics', $v));
}
foreach ($selectedGenres as $v) {
    $activeChips[] = array('label' => 'Genre: ' . ($genreNameMap[$v] ?? $v), 'remove' => $buildRemoveUrl('genres', $v));
}
foreach ($selectedFormats as $v) {
    $activeChips[] = array('label' => 'Format: ' . ($formatNameMap[$v] ?? $v), 'remove' => $buildRemoveUrl('formats', $v));
}
foreach ($selectedTags as $v) {
    $activeChips[] = array('label' => 'Tag: ' . ($tagNameMap[$v] ?? $v), 'remove' => $buildRemoveUrl('tags', $v));
}
if ($yearFrom !== '') {
    $activeChips[] = array('label' => 'Tahun >= ' . $yearFrom, 'remove' => $buildRemoveUrl('year_from'));
}
if ($yearTo !== '') {
    $activeChips[] = array('label' => 'Tahun <= ' . $yearTo, 'remove' => $buildRemoveUrl('year_to'));
}
if ($chaptersMin !== '') {
    $activeChips[] = array('label' => 'Bab >= ' . $chaptersMin, 'remove' => $buildRemoveUrl('chapters_min'));
}
if ($chaptersMax !== '') {
    $activeChips[] = array('label' => 'Bab <= ' . $chaptersMax, 'remove' => $buildRemoveUrl('chapters_max'));
}
if ($author !== '') {
    $activeChips[] = array('label' => 'Penulis: ' . $author, 'remove' => $buildRemoveUrl('author'));
}
if ($artist !== '') {
    $activeChips[] = array('label' => 'Ilustrator: ' . $artist, 'remove' => $buildRemoveUrl('artist'));
}

$activeFilterCount = count($activeChips) - ($query !== '' ? 1 : 0);
$headingTitle = 'Daftar Komik';
if (count($activeChips) === 1 && $query === '') {
    $headingTitle = $activeChips[0]['label'];
}

$pageTitle = ($headingTitle !== 'Daftar Komik' ? $headingTitle . ' | Daftar Komik' : 'Jelajah Semua Komik') . ' | Iro Komik';
$pageDescription = 'Cari dan saring seluruh katalog komik berdasarkan genre, tipe, status, demografi, rating konten, tahun rilis, dan jumlah bab.';
$activeNav = 'browse';

$gridUrl = base_url('browse.php') . '?' . http_build_query(array_merge($persistParams, array('view' => 'grid', 'page' => 1)));
$listUrl = base_url('browse.php') . '?' . http_build_query(array_merge($persistParams, array('view' => 'list', 'page' => 1)));

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container browse-shell" id="mainContent">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <div class="section-head" style="margin-top:20px;flex-wrap:wrap;">
    <div>
      <h1 style="margin:0;font-size:1.5rem;"><?php echo e($headingTitle); ?></h1>
      <p class="muted" style="margin:4px 0 0;font-size:0.875rem;font-variant-numeric:tabular-nums;"><?php echo (int) $result['total']; ?> judul ditemukan</p>
    </div>
    <div class="section-actions" style="flex-wrap:wrap;">
      <a class="btn btn-sm" href="<?php echo e(base_url('browse.php?random=1')); ?>">Komik Acak</a>
      <div class="tab-pills" role="group" aria-label="Mode tampilan">
        <a class="tab-pill<?php echo $view === 'grid' ? ' is-active' : ''; ?>" href="<?php echo e($gridUrl); ?>">Grid</a>
        <a class="tab-pill<?php echo $view === 'list' ? ' is-active' : ''; ?>" href="<?php echo e($listUrl); ?>">Daftar</a>
      </div>
    </div>
  </div>

  <form class="browse-filter-form" id="browseFilterForm" action="<?php echo e(base_url('browse.php')); ?>" method="get" data-auto-submit-form>
    <input type="hidden" name="view" value="<?php echo e($view); ?>">

    <div class="browse-toolbar">
      <div class="browse-search-field">
        <label class="sr-only" for="browseQ">Kata Kunci</label>
        <input class="input" type="search" id="browseQ" name="q" value="<?php echo e($query); ?>" placeholder="Cari judul, penulis, atau ilustrator...">
      </div>
      <div class="browse-toolbar-actions">
        <label class="sr-only" for="browseSort">Urutkan</label>
        <select class="select browse-sort-select" id="browseSort" name="sort" data-auto-submit>
          <?php foreach ($sortLabels as $sortKey => $sortLabel): ?>
            <option value="<?php echo e($sortKey); ?>"<?php echo $sort === $sortKey ? ' selected' : ''; ?>><?php echo e($sortLabel); ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button"
                class="btn btn-sm<?php echo $activeFilterCount > 0 ? ' btn-primary' : ''; ?>"
                id="browseFilterToggle"
                aria-expanded="false"
                aria-controls="browseFilterDrawer">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <line x1="4" y1="7" x2="20" y2="7"></line>
            <circle cx="9" cy="7" r="2"></circle>
            <line x1="4" y1="17" x2="20" y2="17"></line>
            <circle cx="15" cy="17" r="2"></circle>
          </svg>
          <span>Filter<?php echo $activeFilterCount > 0 ? ' (' . $activeFilterCount . ')' : ''; ?></span>
        </button>
      </div>
    </div>

    <?php if (count($activeChips) > 0): ?>
      <div class="active-filters-bar">
        <div class="chip-row">
          <?php foreach ($activeChips as $ac): ?>
            <a class="chip is-active active-filter-chip" href="<?php echo e($ac['remove']); ?>" aria-label="Hapus filter <?php echo e($ac['label']); ?>">
              <span><?php echo e($ac['label']); ?></span>
              <?php echo iro_icon('close', 'ico-sm'); ?>
            </a>
          <?php endforeach; ?>
          <a class="btn btn-ghost btn-sm" href="<?php echo e(base_url('browse.php?view=' . rawurlencode($view))); ?>">Reset semua</a>
        </div>
      </div>
    <?php endif; ?>

    <div class="filter-panel filter-drawer" id="browseFilterDrawer" hidden>
      <div class="filter-grid" style="margin-top:0;">
        <div>
          <span class="filter-label">Tipe</span>
          <div class="chip-row">
            <?php foreach ($typeLabels as $k => $lbl): ?>
              <label class="chip<?php echo in_array($k, $selectedTypes, true) ? ' is-active' : ''; ?>">
                <input type="checkbox" name="types[]" value="<?php echo e($k); ?>" data-auto-submit<?php echo in_array($k, $selectedTypes, true) ? ' checked' : ''; ?>>
                <?php echo e($lbl); ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <span class="filter-label">Status</span>
          <div class="chip-row">
            <?php foreach ($statusLabels as $k => $lbl): ?>
              <label class="chip<?php echo in_array($k, $selectedStatuses, true) ? ' is-active' : ''; ?>">
                <input type="checkbox" name="statuses[]" value="<?php echo e($k); ?>" data-auto-submit<?php echo in_array($k, $selectedStatuses, true) ? ' checked' : ''; ?>>
                <?php echo e($lbl); ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <span class="filter-label">Rating Konten</span>
          <div class="chip-row">
            <?php foreach ($ratingLabels as $k => $lbl): ?>
              <label class="chip<?php echo in_array($k, $selectedRatings, true) ? ' is-active' : ''; ?>">
                <input type="checkbox" name="content_ratings[]" value="<?php echo e($k); ?>" data-auto-submit<?php echo in_array($k, $selectedRatings, true) ? ' checked' : ''; ?>>
                <?php echo e($lbl); ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <span class="filter-label">Demografi</span>
          <div class="chip-row">
            <?php foreach ($demoLabels as $k => $lbl): ?>
              <label class="chip<?php echo in_array($k, $selectedDemos, true) ? ' is-active' : ''; ?>">
                <input type="checkbox" name="demographics[]" value="<?php echo e($k); ?>" data-auto-submit<?php echo in_array($k, $selectedDemos, true) ? ' checked' : ''; ?>>
                <?php echo e($lbl); ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <span class="filter-label">Tahun Rilis &amp; Jumlah Bab</span>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <input class="input" type="number" name="year_from" placeholder="Tahun dari" value="<?php echo e($yearFrom); ?>" aria-label="Tahun rilis dari" min="1950" max="2035">
            <input class="input" type="number" name="year_to" placeholder="Tahun sampai" value="<?php echo e($yearTo); ?>" aria-label="Tahun rilis sampai" min="1950" max="2035">
            <input class="input" type="number" name="chapters_min" placeholder="Min bab" value="<?php echo e($chaptersMin); ?>" aria-label="Minimal jumlah bab" min="0">
            <input class="input" type="number" name="chapters_max" placeholder="Maks bab" value="<?php echo e($chaptersMax); ?>" aria-label="Maksimal jumlah bab" min="0">
          </div>
        </div>

        <div>
          <span class="filter-label">Penulis / Ilustrator &amp; Mode Taksonomi</span>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <input class="input" type="text" name="author" placeholder="Penulis..." value="<?php echo e($author); ?>" aria-label="Penulis">
            <input class="input" type="text" name="artist" placeholder="Ilustrator..." value="<?php echo e($artist); ?>" aria-label="Ilustrator">
          </div>
          <div style="margin-top:8px;">
            <label class="sr-only" for="browseMatch">Mode pencocokan genre/tag/format</label>
            <select class="select" id="browseMatch" name="match" data-auto-submit>
              <option value="and"<?php echo $match === 'and' ? ' selected' : ''; ?>>Cocokkan semua (AND)</option>
              <option value="or"<?php echo $match === 'or' ? ' selected' : ''; ?>>Cocokkan salah satu (OR)</option>
            </select>
          </div>
        </div>
      </div>

      <div style="margin-top:16px;display:flex;flex-direction:column;gap:12px;">
        <?php if (count($catalog['genres']) > 0): ?>
          <div>
            <span class="filter-label">Genre</span>
            <div class="chip-row">
              <?php foreach ($catalog['genres'] as $g): ?>
                <?php $checked = in_array((string) $g['slug'], $selectedGenres, true) || in_array((string) $g['id'], $selectedGenres, true); ?>
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>">
                  <input type="checkbox" name="genres[]" value="<?php echo e((string) $g['slug']); ?>" data-auto-submit<?php echo $checked ? ' checked' : ''; ?>>
                  <?php echo e((string) $g['name']); ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if (count($catalog['formats']) > 0): ?>
          <div>
            <span class="filter-label">Format</span>
            <div class="chip-row">
              <?php foreach ($catalog['formats'] as $f): ?>
                <?php $checked = in_array((string) $f['slug'], $selectedFormats, true) || in_array((string) $f['id'], $selectedFormats, true); ?>
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>">
                  <input type="checkbox" name="formats[]" value="<?php echo e((string) $f['slug']); ?>" data-auto-submit<?php echo $checked ? ' checked' : ''; ?>>
                  <?php echo e((string) $f['name']); ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if (count($catalog['tags']) > 0): ?>
          <div>
            <span class="filter-label">Tag</span>
            <div class="chip-row">
              <?php foreach ($catalog['tags'] as $t): ?>
                <?php $checked = in_array((string) $t['slug'], $selectedTags, true) || in_array((string) $t['id'], $selectedTags, true); ?>
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>">
                  <input type="checkbox" name="tags[]" value="<?php echo e((string) $t['slug']); ?>" data-auto-submit<?php echo $checked ? ' checked' : ''; ?>>
                  <?php echo e((string) $t['name']); ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px;flex-wrap:wrap;">
        <a class="btn btn-sm" href="<?php echo e(base_url('browse.php?view=' . rawurlencode($view))); ?>">Reset Filter</a>
        <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
      </div>
    </div>
  </form>

  <section aria-label="Hasil pencarian komik">
    <h2 class="sr-only">Daftar Komik</h2>
    <?php if (count($result['items']) === 0): ?>
      <div class="empty-state">
        <p style="margin:0 0 12px;">Tidak ada komik yang sesuai dengan filter pilihanmu.</p>
        <a class="btn btn-primary btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Tampilkan semua komik</a>
      </div>
    <?php elseif ($view === 'list'): ?>
      <div class="browse-list">
        <?php foreach ($result['items'] as $comic): ?>
          <?php
            $cUrl = base_url('comic.php?slug=' . rawurlencode((string) $comic['slug']));
            $cRating = (float) ($comic['display_rating'] ?? $comic['avg_rating'] ?? 0);
            $cSyn = trim((string) ($comic['synopsis'] ?? ''));
          ?>
          <article class="list-card">
            <a href="<?php echo e($cUrl); ?>">
              <img src="<?php echo e(iro_cover_src((string) $comic['cover_path'])); ?>" alt="Sampul <?php echo e((string) $comic['title']); ?>" width="92" height="138" loading="lazy" decoding="async">
            </a>
            <div class="list-card-body">
              <div style="display:flex;justify-content:space-between;gap:8px;align-items:start;">
                <h3 style="margin:0;font-size:1rem;"><a href="<?php echo e($cUrl); ?>"><?php echo e((string) $comic['title']); ?></a></h3>
                <?php if ($cRating > 0): ?><span class="badge badge-gold"><?php echo iro_icon('star', 'ico-sm'); ?> <?php echo number_format($cRating, 1); ?></span><?php endif; ?>
              </div>
              <div class="chip-row">
                <span class="badge"><?php echo e(iro_type_label((string) $comic['type'])); ?></span>
                <span class="badge"><?php echo e(iro_status_label((string) $comic['status'])); ?></span>
                <span class="badge"><?php echo (int) ($comic['chapter_count'] ?? 0); ?> bab</span>
              </div>
              <p class="muted" style="margin:0;font-size:0.84rem;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;">
                <?php echo e($cSyn !== '' ? $cSyn : 'Belum ada sinopsis.'); ?>
              </p>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="browse-grid">
        <?php foreach ($result['items'] as $comic): ?>
          <?php echo iro_render_comic_card($comic); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php echo iro_render_pagination((int) $result['page'], (int) $result['total_pages'], $persistParams, 'browse.php'); ?>
  </section>

  <div style="margin-top:28px;">
    <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
