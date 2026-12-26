<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(true);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_strip') {
            AdminSystemModel::saveEmergencyStrip(
                $admin,
                !empty($_POST['strip_enabled']),
                (string) ($_POST['strip_text'] ?? ''),
                (string) ($_POST['strip_link'] ?? '')
            );
            admin_flash('Strip Info Darurat berhasil disimpan.');
        } elseif ($action === 'save_announcement') {
            $postId = (int) ($_POST['post_id'] ?? 0);
            AdminSystemModel::saveAnnouncement(
                $admin,
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['body'] ?? ''),
                !empty($_POST['is_pinned']),
                $postId > 0 ? $postId : null
            );
            admin_flash($postId > 0 ? 'Pengumuman diperbarui.' : 'Pengumuman baru diterbitkan.');
        } elseif ($action === 'delete_announcement') {
            AdminSystemModel::moderateCommunityPost((int) ($_POST['post_id'] ?? 0), 'delete', $admin);
            admin_flash('Pengumuman dihapus.');
        }
    } catch (Throwable $e) {
        admin_flash('Gagal: ' . $e->getMessage(), 'error');
    }
    admin_redirect('announcements.php');
}

$announcements = AdminSystemModel::listCommunityPostsForAdmin('announcement', '');
$editing = null;
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
if ($editId > 0) {
    foreach ($announcements as $item) {
        if ((int) $item['id'] === $editId) {
            $editing = $item;
            break;
        }
    }
}

$stripEnabled = get_setting('emergency_strip_enabled', '0') === '1';
$stripText = get_setting('emergency_strip_text', '');
$stripLink = get_setting('emergency_strip_link', '');

admin_render_header('Pengumuman & Strip Info Darurat', 'announcements', $admin);
?>
<section class="admin-card">
  <h2 class="admin-card-title">Strip Info Darurat di Beranda</h2>
  <form method="post" action="<?php echo e(base_url('admin/announcements.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_strip">
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="strip_enabled" value="1"<?php echo $stripEnabled ? ' checked' : ''; ?>>
        <span>Aktifkan Strip Info Darurat di halaman Home</span>
      </label>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="stripText">Teks Pemberitahuan</label>
        <input type="text" id="stripText" name="strip_text" class="input" maxlength="255" value="<?php echo e($stripText); ?>" placeholder="Contoh: Pemeliharaan rutin Minggu pukul 02.00 WIB.">
      </div>
      <div class="field">
        <label for="stripLink">Link Tujuan (opsional)</label>
        <input type="text" id="stripLink" name="strip_link" class="input" value="<?php echo e($stripLink); ?>" placeholder="community.php atau https://...">
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Simpan Strip Darurat</button>
  </form>
</section>

<section class="admin-card">
  <div class="field-row" style="justify-content:space-between;margin-bottom:10px;">
    <h2 class="admin-card-title" style="margin:0;"><?php echo $editing !== null ? 'Edit Pengumuman' : 'Buat Pengumuman Resmi'; ?></h2>
    <?php if ($editing !== null): ?>
      <a class="btn btn-sm" href="<?php echo e(base_url('admin/announcements.php')); ?>">+ Baru</a>
    <?php endif; ?>
  </div>
  <form method="post" action="<?php echo e(base_url('admin/announcements.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_announcement">
    <input type="hidden" name="post_id" value="<?php echo $editing !== null ? (int) $editing['id'] : 0; ?>">
    <div class="field">
      <label for="annTitle">Judul Pengumuman *</label>
      <input type="text" id="annTitle" name="title" class="input" maxlength="255" value="<?php echo e((string) ($editing['title'] ?? '')); ?>" required>
    </div>
    <div class="field">
      <label for="annBody">Isi Pengumuman *</label>
      <textarea id="annBody" name="body" class="textarea" rows="5" required><?php echo e((string) ($editing['body'] ?? '')); ?></textarea>
    </div>
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="is_pinned" value="1"<?php echo ($editing === null || ((int) $editing['is_pinned']) === 1) ? ' checked' : ''; ?>>
        <span>Sematkan (Pin) di atas feed Komunitas</span>
      </label>
    </div>
    <button type="submit" class="btn btn-primary"><?php echo $editing !== null ? 'Simpan Perubahan' : 'Terbitkan Pengumuman'; ?></button>
  </form>
</section>

<section class="admin-card">
  <h2 class="admin-card-title">Daftar Pengumuman (<?php echo count($announcements); ?>)</h2>
  <?php if (count($announcements) === 0): ?>
    <p class="muted" style="margin:0;">Belum ada pengumuman resmi.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Judul</th><th>Pin</th><th>Waktu</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($announcements as $ann): ?>
            <tr>
              <td><strong><?php echo e((string) $ann['title']); ?></strong></td>
              <td><?php echo ((int) $ann['is_pinned']) === 1 ? 'Disematkan' : 'Biasa'; ?></td>
              <td><?php echo e(time_ago_id((string) $ann['created_at'])); ?></td>
              <td>
                <div class="field-row">
                  <a class="btn btn-sm" href="<?php echo e(base_url('admin/announcements.php?edit=' . (int) $ann['id'])); ?>">Edit</a>
                  <form method="post" action="<?php echo e(base_url('admin/announcements.php')); ?>">
                    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete_announcement">
                    <input type="hidden" name="post_id" value="<?php echo (int) $ann['id']; ?>">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus pengumuman ini?">Hapus</button>
                  </form>
                </div>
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
