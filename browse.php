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

$pageTitle = 'Jelajah Semua Komik | Iro Komik';
$pageDescription = 'Cari dan saring seluruh katalog komik berdasarkan genre, tipe, status, demografi, rating konten, tahun rilis, dan jumlah bab.';
$activeNav = 'browse';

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
    'title_az' => 'Judul A–Z',
    'title_za' => 'Judul Z–A',
    'year_newest' => 'Tahun Terbaru',
    'year_oldest' => 'Tahun Terlama',
);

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

$gridUrl = base_url('browse.php') . '?' . http_build_query(array_merge($persistParams, array('view' => 'grid', 'page' => 1)));
$listUrl = base_url('browse.php') . '?' . http_build_query(array_merge($persistParams, array('view' => 'list', 'page' => 1)));

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container browse-shell" id="mainContent">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <div class="section-head" style="margin-top:18px;flex-wrap:wrap;">
    <div>
      <h1 style="margin:0;font-size:1.5rem;">Jelajah Semua Komik</h1>
      <p class="muted" style="margin:4px 0 0;font-size:0.88rem;"><?php echo (int) $result['total']; ?> judul ditemukan</p>
    </div>
    <div class="section-actions" style="flex-wrap:wrap;">
      <a class="btn btn-sm" href="<?php echo e(base_url('browse.php?random=1')); ?>">Random Komik</a>
      <div class="tab-pills" role="group" aria-label="Mode tampilan">
        <a class="tab-pill<?php echo $view === 'grid' ? ' is-active' : ''; ?>" href="<?php echo e($gridUrl); ?>">Grid</a>
        <a class="tab-pill<?php echo $view === 'list' ? ' is-active' : ''; ?>" href="<?php echo e($listUrl); ?>">List</a>
      </div>
    </div>
  </div>

  <form class="filter-panel" action="<?php echo e(base_url('browse.php')); ?>" method="get">
    <input type="hidden" name="view" value="<?php echo e($view); ?>">
    <div class="form-grid-2">
      <div class="form-field" style="margin:0;">
        <label class="filter-label" for="browseQ">Kata Kunci</label>
        <input class="input" type="search" id="browseQ" name="q" value="<?php echo e($query); ?>" placeholder="Judul, sinopsis, author, atau artist...">
      </div>
      <div class="form-field" style="margin:0;">
        <label class="filter-label" for="browseSort">Urutkan</label>
        <select class="select" id="browseSort" name="sort">
          <?php foreach ($sortLabels as $sortKey => $sortLabel): ?>
            <option value="<?php echo e($sortKey); ?>"<?php echo $sort === $sortKey ? ' selected' : ''; ?>><?php echo e($sortLabel); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="filter-grid">
      <div>
        <span class="filter-label">Tipe</span>
        <div class="chip-row">
          <?php foreach (array('manga' => 'Manga', 'manhwa' => 'Manhwa', 'manhua' => 'Manhua', 'other' => 'Lainnya') as $k => $lbl): ?>
            <label class="chip<?php echo in_array($k, $selectedTypes, true) ? ' is-active' : ''; ?>" style="cursor:pointer;">
              <input type="checkbox" name="types[]" value="<?php echo e($k); ?>"<?php echo in_array($k, $selectedTypes, true) ? ' checked' : ''; ?>>
              <?php echo e($lbl); ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <span class="filter-label">Status</span>
        <div class="chip-row">
          <?php foreach (array('releasing' => 'Berjalan', 'finished' => 'Tamat', 'hiatus' => 'Hiatus', 'discontinued' => 'Dihentikan', 'not_yet_released' => 'Belum Rilis') as $k => $lbl): ?>
            <label class="chip<?php echo in_array($k, $selectedStatuses, true) ? ' is-active' : ''; ?>" style="cursor:pointer;">
              <input type="checkbox" name="statuses[]" value="<?php echo e($k); ?>"<?php echo in_array($k, $selectedStatuses, true) ? ' checked' : ''; ?>>
              <?php echo e($lbl); ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <span class="filter-label">Rating Konten</span>
        <div class="chip-row">
          <?php foreach (array('safe' => 'Safe', 'suggestive' => 'Suggestive', 'erotica' => 'Erotica') as $k => $lbl): ?>
            <label class="chip<?php echo in_array($k, $selectedRatings, true) ? ' is-active' : ''; ?>" style="cursor:pointer;">
              <input type="checkbox" name="content_ratings[]" value="<?php echo e($k); ?>"<?php echo in_array($k, $selectedRatings, true) ? ' checked' : ''; ?>>
              <?php echo e($lbl); ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <span class="filter-label">Demografi</span>
        <div class="chip-row">
          <?php foreach (array('shounen' => 'Shounen', 'seinen' => 'Seinen', 'shoujo' => 'Shoujo', 'josei' => 'Josei') as $k => $lbl): ?>
            <label class="chip<?php echo in_array($k, $selectedDemos, true) ? ' is-active' : ''; ?>" style="cursor:pointer;">
              <input type="checkbox" name="demographics[]" value="<?php echo e($k); ?>"<?php echo in_array($k, $selectedDemos, true) ? ' checked' : ''; ?>>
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
        <span class="filter-label">Author / Artist &amp; Mode Taksonomi</span>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <input class="input" type="text" name="author" placeholder="Author..." value="<?php echo e($author); ?>" aria-label="Author">
          <input class="input" type="text" name="artist" placeholder="Artist..." value="<?php echo e($artist); ?>" aria-label="Artist">
        </div>
        <div style="margin-top:8px;">
          <label class="sr-only" for="browseMatch">Mode pencocokan genre/tag/format</label>
          <select class="select" id="browseMatch" name="match">
            <option value="and"<?php echo $match === 'and' ? ' selected' : ''; ?>>Cocokkan SEMUA (AND)</option>
            <option value="or"<?php echo $match === 'or' ? ' selected' : ''; ?>>Cocokkan SALAH SATU (OR)</option>
          </select>
        </div>
      </div>
    </div>

    <details style="margin-top:14px;"<?php echo (count($selectedGenres) + count($selectedFormats) + count($selectedTags)) > 0 ? ' open' : ''; ?>>
      <summary style="cursor:pointer;font-weight:600;font-size:0.9rem;color:var(--accent);">Filter Genre, Format &amp; Tag</summary>
      <div style="margin-top:12px;display:flex;flex-direction:column;gap:12px;">
        <?php if (count($catalog['genres']) > 0): ?>
          <div>
            <span class="filter-label">Genre</span>
            <div class="chip-row">
              <?php foreach ($catalog['genres'] as $g): ?>
                <?php $checked = in_array((string) $g['slug'], $selectedGenres, true) || in_array((string) $g['id'], $selectedGenres, true); ?>
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>" style="cursor:pointer;">
                  <input type="checkbox" name="genres[]" value="<?php echo e((string) $g['slug']); ?>"<?php echo $checked ? ' checked' : ''; ?>>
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
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>" style="cursor:pointer;">
                  <input type="checkbox" name="formats[]" value="<?php echo e((string) $f['slug']); ?>"<?php echo $checked ? ' checked' : ''; ?>>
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
                <label class="chip<?php echo $checked ? ' is-active' : ''; ?>" style="cursor:pointer;">
                  <input type="checkbox" name="tags[]" value="<?php echo e((string) $t['slug']); ?>"<?php echo $checked ? ' checked' : ''; ?>>
                  <?php echo e((string) $t['name']); ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </details>

    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;flex-wrap:wrap;">
      <a class="btn btn-sm" href="<?php echo e(base_url('browse.php')); ?>">Reset Filter</a>
      <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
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
                <?php if ($cRating > 0): ?><span class="badge badge-gold">&#9733; <?php echo number_format($cRating, 1); ?></span><?php endif; ?>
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
