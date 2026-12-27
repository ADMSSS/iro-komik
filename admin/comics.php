<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';
require_once dirname(__DIR__) . '/models/ComicModel.php';

$admin = require_admin(false);
$catalog = ComicModel::getFilterCatalog();

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $delId = (int) ($_POST['comic_id'] ?? 0);
        if ($delId > 0 && AdminSystemModel::deleteComic($delId)) {
            admin_flash('Komik berhasil dihapus.');
        } else {
            admin_flash('Komik tidak ditemukan atau gagal dihapus.', 'error');
        }
        admin_redirect('comics.php');
    }

    $editId = (int) ($_POST['comic_id'] ?? 0);
    $coverPath = trim((string) ($_POST['cover_url'] ?? ''));
    $uploadedAbs = '';

    if (isset($_FILES['cover_file']) && is_array($_FILES['cover_file']) && (int) ($_FILES['cover_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $upload = admin_store_uploaded_image($_FILES['cover_file'], 'covers', 3 * 1024 * 1024);
        if (!$upload['ok']) {
            admin_flash($upload['error'], 'error');
            admin_redirect($editId > 0 ? 'comics.php?edit=' . $editId : 'comics.php');
        }
        $coverPath = $upload['path'];
        $uploadedAbs = $upload['abs'];
    } elseif ($coverPath === '' && $editId > 0) {
        $existing = ComicModel::getById($editId);
        $coverPath = $existing !== null ? (string) ($existing['cover_path'] ?? '') : '';
    }

    $managedTrackerProviders = array('anilist', 'mal', 'mangaupdates');
    $trackers = array();
    foreach ($managedTrackerProviders as $prov) {
        $tid = trim((string) ($_POST['tracker_id_' . $prov] ?? ''));
        if ($tid === '') {
            continue;
        }
        $trackers[] = array(
            'provider' => $prov,
            'external_id' => $tid,
            'external_url' => trim((string) ($_POST['tracker_url_' . $prov] ?? '')),
            'external_score' => trim((string) ($_POST['tracker_score_' . $prov] ?? '')),
        );
    }

    $genreIds = isset($_POST['genre_ids']) && is_array($_POST['genre_ids']) ? $_POST['genre_ids'] : array();
    $formatIds = isset($_POST['format_ids']) && is_array($_POST['format_ids']) ? $_POST['format_ids'] : array();

    $payload = array(
        'title' => (string) ($_POST['title'] ?? ''),
        'slug' => (string) ($_POST['slug'] ?? ''),
        'alt_titles' => (string) ($_POST['alt_titles'] ?? ''),
        'synopsis' => (string) ($_POST['synopsis'] ?? ''),
        'cover_path' => $coverPath,
        'type' => (string) ($_POST['type'] ?? 'manga'),
        'status' => (string) ($_POST['status'] ?? 'releasing'),
        'content_rating' => (string) ($_POST['content_rating'] ?? 'safe'),
        'demographic' => (string) ($_POST['demographic'] ?? 'none'),
        'release_year' => (string) ($_POST['release_year'] ?? ''),
        'author' => (string) ($_POST['author'] ?? ''),
        'artist' => (string) ($_POST['artist'] ?? ''),
        'external_score' => (string) ($_POST['external_score'] ?? ''),
        'genre_ids' => $genreIds,
        'format_ids' => $formatIds,
        'tags_text' => (string) ($_POST['tags_text'] ?? ''),
        'trackers' => $trackers,
        'managed_tracker_providers' => $managedTrackerProviders,
    );

    try {
        $savedId = AdminSystemModel::saveComic($payload, (int) $admin['id'], $editId > 0 ? $editId : null);
        admin_flash($editId > 0 ? 'Data komik diperbarui.' : 'Komik baru berhasil ditambahkan (ID #' . $savedId . ').');
        admin_redirect('comics.php?edit=' . $savedId);
    } catch (Throwable $e) {
        if ($uploadedAbs !== '' && is_file($uploadedAbs)) {
            @unlink($uploadedAbs);
        }
        admin_flash('Gagal menyimpan komik: ' . $e->getMessage(), 'error');
        admin_redirect($editId > 0 ? 'comics.php?edit=' . $editId : 'comics.php');
    }
}

$editingComic = null;
$editParam = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
if ($editParam > 0) {
    $editingComic = ComicModel::getById($editParam);
}

$selectedGenres = array();
$selectedFormats = array();
$tagsText = '';
$trackerMap = array();
if ($editingComic !== null) {
    foreach ((array) ($editingComic['genres'] ?? array()) as $g) {
        $selectedGenres[] = (int) $g['id'];
    }
    foreach ((array) ($editingComic['formats'] ?? array()) as $f) {
        $selectedFormats[] = (int) $f['id'];
    }
    $tagNames = array();
    foreach ((array) ($editingComic['tags'] ?? array()) as $t) {
        $tagNames[] = (string) $t['name'];
    }
    $tagsText = implode(', ', $tagNames);
    foreach ((array) ($editingComic['trackers'] ?? array()) as $tr) {
        $trackerMap[(string) $tr['provider']] = $tr;
    }
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$list = AdminSystemModel::listComicsForAdmin($search, $page, 15);
$val = static function (string $key, string $default = '') use ($editingComic): string {
    if ($editingComic === null || !array_key_exists($key, $editingComic) || $editingComic[$key] === null) {
        return $default;
    }
    return (string) $editingComic[$key];
};

admin_render_header('Kelola Komik & API Pelacak', 'comics', $admin);
?>
<section class="admin-card" id="trackerPanel" data-endpoint="<?php echo e(base_url('admin/api_tracker.php')); ?>" data-csrf="<?php echo e(csrf_token()); ?>">
  <h2 class="admin-card-title">Tarik Metadata Otomatis (AniList / Jikan MAL / MangaUpdates)</h2>
  <p class="muted" style="margin:0 0 12px;font-size:0.84rem;">
    Secara default hanya mengisi field yang masih kosong agar judul dan sinopsis Bahasa Indonesia tetap aman.
  </p>
  <div class="field-row">
    <div class="field" style="min-width:170px;margin:0;">
      <label for="trackerProvider">Provider</label>
      <select id="trackerProvider" class="select">
        <option value="anilist">AniList (GraphQL)</option>
        <option value="mal">MyAnimeList (Jikan v4)</option>
        <option value="mangaupdates">MangaUpdates</option>
      </select>
    </div>
    <div class="field" style="flex:1;min-width:220px;margin:0;">
      <label for="trackerQuery">Judul, ID, atau URL Komik</label>
      <input type="text" id="trackerQuery" class="input" placeholder="Contoh: Solo Leveling atau https://anilist.co/manga/105398">
    </div>
    <div style="display:flex;gap:8px;align-items:flex-end;padding-top:18px;">
      <button type="button" class="btn btn-sm" id="trackerSearchBtn">Cari Judul</button>
      <button type="button" class="btn btn-primary btn-sm" id="trackerFetchBtn">Tarik ID/URL</button>
      <button type="button" class="btn btn-danger btn-sm" id="trackerOverwriteBtn" hidden>Timpa Field</button>
    </div>
  </div>
  <div id="trackerStatus" class="admin-alert" hidden style="margin-top:12px;"></div>
  <div id="trackerResults" class="tracker-results"></div>
</section>

<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:12px;">
    <h2 class="admin-card-title" style="margin:0;"><?php echo $editingComic !== null ? 'Edit Komik: ' . e($val('title')) : 'Tambah Komik Baru'; ?></h2>
    <?php if ($editingComic !== null): ?>
      <a class="btn btn-sm" href="<?php echo e(base_url('admin/comics.php')); ?>">+ Komik Baru</a>
    <?php endif; ?>
  </div>

  <form method="post" action="<?php echo e(base_url('admin/comics.php')); ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="comic_id" value="<?php echo $editingComic !== null ? (int) $editingComic['id'] : 0; ?>">

    <div class="admin-grid-2">
      <div class="field">
        <label for="comicTitle">Judul Utama *</label>
        <input type="text" id="comicTitle" name="title" class="input" value="<?php echo e($val('title')); ?>" required>
      </div>
      <div class="field">
        <label for="comicSlug">Slug (opsional, otomatis dibuat jika kosong)</label>
        <input type="text" id="comicSlug" name="slug" class="input" value="<?php echo e($val('slug')); ?>">
      </div>
    </div>

    <div class="field">
      <label for="comicAltTitles">Judul Alternatif</label>
      <input type="text" id="comicAltTitles" name="alt_titles" class="input" value="<?php echo e($val('alt_titles')); ?>">
    </div>

    <div class="field">
      <label for="comicSynopsis">Sinopsis</label>
      <textarea id="comicSynopsis" name="synopsis" class="textarea"><?php echo e($val('synopsis')); ?></textarea>
    </div>

    <div class="admin-grid-3">
      <div class="field">
        <label for="comicType">Tipe</label>
        <select id="comicType" name="type" class="select"<?php echo $editingComic === null ? ' data-pristine="1"' : ''; ?>>
          <?php foreach (array('manga' => 'Manga', 'manhwa' => 'Manhwa', 'manhua' => 'Manhua', 'other' => 'Lainnya') as $k => $lbl): ?>
            <option value="<?php echo e($k); ?>"<?php echo $val('type', 'manga') === $k ? ' selected' : ''; ?>><?php echo e($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="comicStatus">Status</label>
        <select id="comicStatus" name="status" class="select"<?php echo $editingComic === null ? ' data-pristine="1"' : ''; ?>>
          <?php foreach (array('releasing' => 'Releasing', 'finished' => 'Finished', 'hiatus' => 'Hiatus', 'discontinued' => 'Discontinued', 'not_yet_released' => 'Not Yet Released') as $k => $lbl): ?>
            <option value="<?php echo e($k); ?>"<?php echo $val('status', 'releasing') === $k ? ' selected' : ''; ?>><?php echo e($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="comicRating">Rating Konten</label>
        <select id="comicRating" name="content_rating" class="select">
          <?php foreach (array('safe' => 'Safe', 'suggestive' => 'Suggestive', 'erotica' => 'Erotica') as $k => $lbl): ?>
            <option value="<?php echo e($k); ?>"<?php echo $val('content_rating', 'safe') === $k ? ' selected' : ''; ?>><?php echo e($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="admin-grid-3">
      <div class="field">
        <label for="comicDemographic">Demografi</label>
        <select id="comicDemographic" name="demographic" class="select"<?php echo $editingComic === null ? ' data-pristine="1"' : ''; ?>>
          <?php foreach (array('none' => 'Umum', 'shounen' => 'Shounen', 'seinen' => 'Seinen', 'shoujo' => 'Shoujo', 'josei' => 'Josei') as $k => $lbl): ?>
            <option value="<?php echo e($k); ?>"<?php echo $val('demographic', 'none') === $k ? ' selected' : ''; ?>><?php echo e($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="comicReleaseYear">Tahun Rilis</label>
        <input type="number" id="comicReleaseYear" name="release_year" class="input" min="1900" max="2100" value="<?php echo e($val('release_year')); ?>">
      </div>
      <div class="field">
        <label for="comicExternalScore">Skor Eksternal (0–10)</label>
        <input type="number" id="comicExternalScore" name="external_score" class="input" step="0.01" min="0" max="10" value="<?php echo e($val('external_score')); ?>">
      </div>
    </div>

    <div class="admin-grid-2">
      <div class="field">
        <label for="comicAuthor">Author</label>
        <input type="text" id="comicAuthor" name="author" class="input" value="<?php echo e($val('author')); ?>">
      </div>
      <div class="field">
        <label for="comicArtist">Artist</label>
        <input type="text" id="comicArtist" name="artist" class="input" value="<?php echo e($val('artist')); ?>">
      </div>
    </div>

    <div class="admin-grid-2">
      <div class="field">
        <label for="comicCoverFile">Upload Cover Lokal (JPG/PNG/WEBP, maks 3MB)</label>
        <input type="file" id="comicCoverFile" name="cover_file" class="input" accept="image/jpeg,image/png,image/webp">
      </div>
      <div class="field">
        <label for="comicCoverUrl">Atau URL / Path Cover</label>
        <input type="text" id="comicCoverUrl" name="cover_url" class="input" value="<?php echo e($val('cover_path')); ?>" placeholder="https://... atau uploads/covers/...">
      </div>
    </div>

    <div class="field">
      <label for="comicTagsText">Tag (pisahkan dengan koma)</label>
      <input type="text" id="comicTagsText" name="tags_text" class="input" value="<?php echo e($tagsText); ?>" placeholder="Reinkarnasi, Sistem, Overpowered">
    </div>

    <div class="field">
      <span style="font-size:0.8rem;font-weight:600;color:var(--text-muted);">Genre</span>
      <div class="check-grid">
        <?php foreach ($catalog['genres'] as $g): ?>
          <label class="check-pill">
            <input type="checkbox" name="genre_ids[]" value="<?php echo (int) $g['id']; ?>"<?php echo in_array((int) $g['id'], $selectedGenres, true) ? ' checked' : ''; ?>>
            <span><?php echo e((string) $g['name']); ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="field">
      <span style="font-size:0.8rem;font-weight:600;color:var(--text-muted);">Format</span>
      <div class="check-grid">
        <?php foreach ($catalog['formats'] as $f): ?>
          <label class="check-pill">
            <input type="checkbox" name="format_ids[]" value="<?php echo (int) $f['id']; ?>"<?php echo in_array((int) $f['id'], $selectedFormats, true) ? ' checked' : ''; ?>>
            <span><?php echo e((string) $f['name']); ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <fieldset style="border:1px solid var(--border);border-radius:var(--radius-sm);padding:12px;margin-bottom:14px;">
      <legend style="font-size:0.8rem;font-weight:700;padding:0 6px;">Pelacak Eksternal (comic_trackers)</legend>
      <?php foreach (array('anilist' => 'AniList', 'mal' => 'MAL / Jikan', 'mangaupdates' => 'MangaUpdates') as $prov => $plbl): ?>
        <?php $tr = $trackerMap[$prov] ?? array(); ?>
        <div class="admin-grid-3">
          <div class="field">
            <label for="tracker_id_<?php echo e($prov); ?>"><?php echo e($plbl); ?> ID</label>
            <input type="text" id="tracker_id_<?php echo e($prov); ?>" name="tracker_id_<?php echo e($prov); ?>" class="input" value="<?php echo e((string) ($tr['external_id'] ?? '')); ?>">
          </div>
          <div class="field">
            <label for="tracker_url_<?php echo e($prov); ?>"><?php echo e($plbl); ?> URL</label>
            <input type="url" id="tracker_url_<?php echo e($prov); ?>" name="tracker_url_<?php echo e($prov); ?>" class="input" value="<?php echo e((string) ($tr['external_url'] ?? '')); ?>">
          </div>
          <div class="field">
            <label for="tracker_score_<?php echo e($prov); ?>">Skor (0–10)</label>
            <input type="number" step="0.01" min="0" max="10" id="tracker_score_<?php echo e($prov); ?>" name="tracker_score_<?php echo e($prov); ?>" class="input" value="<?php echo isset($tr['external_score']) && $tr['external_score'] !== null ? e((string) $tr['external_score']) : ''; ?>">
          </div>
        </div>
      <?php endforeach; ?>
    </fieldset>

    <button type="submit" class="btn btn-primary"><?php echo $editingComic !== null ? 'Simpan Perubahan Komik' : 'Tambah Komik'; ?></button>
  </form>
</section>

<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:12px;">
    <h2 class="admin-card-title" style="margin:0;">Daftar Komik (<?php echo (int) $list['total']; ?>)</h2>
    <form method="get" action="<?php echo e(base_url('admin/comics.php')); ?>" class="field-row">
      <label class="sr-only" for="comicSearchBox">Cari komik</label>
      <input type="search" id="comicSearchBox" name="q" class="input" style="width:220px;" value="<?php echo e($search); ?>" placeholder="Cari judul/slug...">
      <button type="submit" class="btn btn-sm">Cari</button>
    </form>
  </div>
  <div class="table-wrap">
    <table class="admin-table">
      <thead>
        <tr><th>Cover</th><th>Judul</th><th>Tipe</th><th>Status</th><th>Bab</th><th>Tracker</th><th>Aksi</th></tr>
      </thead>
      <tbody>
        <?php foreach ($list['items'] as $row): ?>
          <?php $thumb = admin_safe_media_url((string) ($row['cover_path'] ?? '')); ?>
          <tr>
            <td>
              <?php if ($thumb !== ''): ?>
                <img class="admin-thumb" src="<?php echo e($thumb); ?>" alt="Cover <?php echo e((string) $row['title']); ?>" width="40" height="60" loading="lazy" decoding="async">
              <?php else: ?>
                <span class="muted">-</span>
              <?php endif; ?>
            </td>
            <td>
              <strong><?php echo e((string) $row['title']); ?></strong>
              <div class="muted" style="font-size:0.75rem;"><?php echo e((string) $row['slug']); ?></div>
            </td>
            <td><?php echo e(strtoupper((string) $row['type'])); ?></td>
            <td><span class="badge"><?php echo e((string) $row['status']); ?></span></td>
            <td><?php echo (int) $row['chapter_count']; ?></td>
            <td><?php echo (int) $row['tracker_count']; ?></td>
            <td>
              <div class="field-row">
                <a class="btn btn-sm" href="<?php echo e(base_url('admin/comics.php?edit=' . (int) $row['id'])); ?>">Edit</a>
                <a class="btn btn-sm" href="<?php echo e(base_url('admin/chapters.php?comic_id=' . (int) $row['id'])); ?>">Bab</a>
                <form method="post" action="<?php echo e(base_url('admin/comics.php')); ?>">
                  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="comic_id" value="<?php echo (int) $row['id']; ?>">
                  <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus komik beserta seluruh babnya?">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ((int) $list['total_pages'] > 1): ?>
    <?php
    $totalPages = (int) $list['total_pages'];
    $currentPage = (int) $list['page'];
    $buildComicPageUrl = static function (int $p) use ($search): string {
        $params = array('page' => $p);
        if ($search !== '') {
            $params['q'] = $search;
        }
        return base_url('admin/comics.php') . '?' . http_build_query($params);
    };
    $startPage = max(1, $currentPage - 2);
    $endPage = min($totalPages, $currentPage + 2);
    ?>
    <nav class="pagination" aria-label="Paginasi daftar komik">
      <?php if ($currentPage > 1): ?>
        <a class="page-btn" href="<?php echo e($buildComicPageUrl($currentPage - 1)); ?>">&laquo; Sebelumnya</a>
      <?php endif; ?>
      <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
        <a class="page-btn<?php echo $p === $currentPage ? ' is-active' : ''; ?>" href="<?php echo e($buildComicPageUrl($p)); ?>"<?php echo $p === $currentPage ? ' aria-current="page"' : ''; ?>><?php echo $p; ?></a>
      <?php endfor; ?>
      <?php if ($currentPage < $totalPages): ?>
        <a class="page-btn" href="<?php echo e($buildComicPageUrl($currentPage + 1)); ?>">Berikutnya &raquo;</a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<?php
admin_render_footer();
