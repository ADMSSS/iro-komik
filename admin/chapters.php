<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';
require_once dirname(__DIR__) . '/models/ComicModel.php';
require_once dirname(__DIR__) . '/models/ChapterModel.php';
require_once dirname(__DIR__) . '/models/NotificationModel.php';

$admin = require_admin(false);
$comicsList = db()->query('SELECT id, title, cover_path FROM comics ORDER BY title ASC')->fetchAll(PDO::FETCH_ASSOC);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? 'upload');
    $comicId = (int) ($_POST['comic_id'] ?? 0);

    if ($action === 'delete') {
        $chapterId = (int) ($_POST['chapter_id'] ?? 0);
        if ($chapterId > 0 && ChapterModel::deleteChapter($chapterId)) {
            admin_flash('Bab berhasil dihapus.');
        } else {
            admin_flash('Bab tidak ditemukan atau gagal dihapus.', 'error');
        }
        admin_redirect('chapters.php' . ($comicId > 0 ? '?comic_id=' . $comicId : ''));
    }

    $rawChapterNum = isset($_POST['chapter_number']) ? trim((string) $_POST['chapter_number']) : '';
    if ($rawChapterNum === '' || !is_numeric($rawChapterNum)) {
        admin_flash('Nomor bab harus berupa angka yang valid.', 'error');
        admin_redirect('chapters.php' . ($comicId > 0 ? '?comic_id=' . $comicId : ''));
    }
    $chapterNum = (float) $rawChapterNum;
    $title = (string) ($_POST['chapter_title'] ?? '');
    $mode = (string) ($_POST['upload_mode'] ?? 'files');

    $comic = ComicModel::getById($comicId);
    if ($comic === null) {
        admin_flash('Pilih komik yang valid terlebih dahulu.', 'error');
        admin_redirect('chapters.php');
    }

    try {
        if ($mode === 'zip') {
            $zipFile = $_FILES['chapter_zip'] ?? array();
            if (!is_array($zipFile) || (int) ($zipFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Upload file ZIP gagal atau belum dipilih.');
            }
            $tmpZip = (string) ($zipFile['tmp_name'] ?? '');
            if ($tmpZip === '' || !is_uploaded_file($tmpZip)) {
                throw new InvalidArgumentException('Sumber file ZIP tidak sah.');
            }
            $chapterId = ChapterModel::createFromZip($comicId, $chapterNum, $title, $tmpZip, (int) $admin['id']);
        } elseif ($mode === 'urls') {
            $rawLines = (string) ($_POST['page_urls'] ?? '');
            $urls = preg_split('/\r\n|\r|\n/', $rawLines);
            $chapterId = ChapterModel::createFromUrlList(
                $comicId,
                $chapterNum,
                $title,
                is_array($urls) ? $urls : array(),
                (int) $admin['id']
            );
        } else {
            $files = isset($_FILES['page_files']) && is_array($_FILES['page_files']) ? $_FILES['page_files'] : array();
            $chapterId = ChapterModel::createFromUploadedFiles($comicId, $chapterNum, $title, $files, (int) $admin['id'], true, true);
        }

        $notified = NotificationModel::notifyChapterPublished(
            $comicId,
            $chapterId,
            (string) $comic['title'],
            $chapterNum,
            (string) ($comic['cover_path'] ?? '')
        );
        admin_flash('Bab ' . format_chapter_number($chapterNum) . ' berhasil diterbitkan (' . $notified . ' notifikasi dikirim).');
    } catch (Throwable $e) {
        admin_flash('Gagal menerbitkan bab: ' . $e->getMessage(), 'error');
    }
    admin_redirect('chapters.php?comic_id=' . $comicId);
}

$selectedComicId = isset($_GET['comic_id']) ? (int) $_GET['comic_id'] : (count($comicsList) > 0 ? (int) $comicsList[0]['id'] : 0);
$chapters = $selectedComicId > 0 ? ChapterModel::getAllChaptersSummary($selectedComicId) : array();
$chapters = array_reverse($chapters);

admin_render_header('Upload & Kelola Bab', 'chapters', $admin);
?>
<section class="admin-card" data-tab-group="upload">
  <h2 class="admin-card-title">Terbitkan Bab Baru (3 Mode Upload)</h2>
  <div class="admin-tabs" role="tablist" aria-label="Mode upload bab">
    <button type="button" class="admin-tab is-active" role="tab" aria-selected="true" data-tab-target="files">1. Drag &amp; Drop Multi-File</button>
    <button type="button" class="admin-tab" role="tab" aria-selected="false" data-tab-target="zip">2. Upload Arsip ZIP</button>
    <button type="button" class="admin-tab" role="tab" aria-selected="false" data-tab-target="urls">3. Daftar URL Gambar</button>
  </div>

  <form method="post" action="<?php echo e(base_url('admin/chapters.php')); ?>" enctype="multipart/form-data" id="chapterUploadForm">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="upload">
    <input type="hidden" name="upload_mode" id="uploadModeInput" value="files">

    <div class="admin-grid-3">
      <div class="field">
        <label for="chapterComicId">Komik *</label>
        <select id="chapterComicId" name="comic_id" class="select" required>
          <?php foreach ($comicsList as $c): ?>
            <option value="<?php echo (int) $c['id']; ?>"<?php echo $selectedComicId === (int) $c['id'] ? ' selected' : ''; ?>><?php echo e((string) $c['title']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="chapterNumber">Nomor Bab *</label>
        <input type="number" step="0.01" min="0" id="chapterNumber" name="chapter_number" class="input" required placeholder="Contoh: 10 atau 10.5">
      </div>
      <div class="field">
        <label for="chapterTitle">Judul Bab (opsional)</label>
        <input type="text" id="chapterTitle" name="chapter_title" class="input" placeholder="Opsional">
      </div>
    </div>

    <div data-tab-pane="files">
      <div class="dropzone" id="chapterDropzone">
        <p style="margin:0 0 8px;"><strong>Tarik &amp; lepas gambar halaman di sini</strong></p>
        <label for="chapterFilesInput" class="btn btn-sm">Pilih File JPG/PNG/WEBP</label>
        <input type="file" id="chapterFilesInput" name="page_files[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
        <button type="button" class="btn btn-sm btn-ghost" id="chapterNatSortBtn">Urutkan Natural</button>
      </div>
      <div id="chapterPreviewGrid" class="preview-grid"></div>
    </div>

    <div data-tab-pane="zip" hidden>
      <div class="field">
        <label for="chapterZipInput">Pilih 1 File .zip berisi gambar JPG/PNG/WEBP (anti Zip-Slip &amp; cek MIME)</label>
        <input type="file" id="chapterZipInput" name="chapter_zip" class="input" accept=".zip,application/zip">
      </div>
    </div>

    <div data-tab-pane="urls" hidden>
      <div class="field">
        <label for="chapterUrlsInput">Daftar URL Gambar (1 URL http/https per baris)</label>
        <textarea id="chapterUrlsInput" name="page_urls" class="textarea" rows="6" placeholder="https://cdn.example.com/ch1/001.jpg&#10;https://cdn.example.com/ch1/002.jpg"></textarea>
      </div>
    </div>

    <div style="margin-top:14px;">
      <button type="submit" class="btn btn-primary">Terbitkan Bab &amp; Kirim Notifikasi</button>
    </div>
  </form>
</section>

<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:12px;">
    <h2 class="admin-card-title" style="margin:0;">Daftar Bab Komik (<?php echo count($chapters); ?>)</h2>
    <form method="get" action="<?php echo e(base_url('admin/chapters.php')); ?>" class="field-row">
      <label class="sr-only" for="filterComicSelect">Filter komik</label>
      <select id="filterComicSelect" name="comic_id" class="select" style="width:240px;">
        <?php foreach ($comicsList as $c): ?>
          <option value="<?php echo (int) $c['id']; ?>"<?php echo $selectedComicId === (int) $c['id'] ? ' selected' : ''; ?>><?php echo e((string) $c['title']); ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-sm">Tampilkan</button>
    </form>
  </div>

  <?php if (count($chapters) === 0): ?>
    <p class="muted" style="margin:0;">Belum ada bab pada komik ini.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Bab</th><th>Judul</th><th>Views</th><th>Terbit</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <?php foreach ($chapters as $ch): ?>
            <tr>
              <td><strong>Ch. <?php echo e(format_chapter_number((float) $ch['chapter_number'])); ?></strong></td>
              <td><?php echo e((string) ($ch['title'] !== '' ? $ch['title'] : '-')); ?></td>
              <td><?php echo (int) $ch['views_count']; ?></td>
              <td><?php echo e(time_ago_id((string) $ch['published_at'])); ?></td>
              <td>
                <form method="post" action="<?php echo e(base_url('admin/chapters.php')); ?>">
                  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="comic_id" value="<?php echo $selectedComicId; ?>">
                  <input type="hidden" name="chapter_id" value="<?php echo (int) $ch['id']; ?>">
                  <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus bab ini?">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php
admin_render_footer();
