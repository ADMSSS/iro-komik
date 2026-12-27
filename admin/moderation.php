<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(false);
$isSuper = ((string) ($admin['role'] ?? '')) === 'super_admin';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'report_status') {
            AdminSystemModel::updateReportStatus((int) ($_POST['report_id'] ?? 0), (string) ($_POST['status'] ?? ''), (int) $admin['id']);
            admin_flash('Status laporan diperbarui.');
            admin_redirect('moderation.php?tab=reports');
        }
        if ($action === 'contact_status') {
            AdminSystemModel::updateContactStatus((int) ($_POST['msg_id'] ?? 0), (string) ($_POST['status'] ?? ''));
            admin_flash('Status pesan diperbarui.');
            admin_redirect('moderation.php?tab=contacts');
        }
        if (in_array($action, array('post_lock', 'post_unlock', 'post_delete'), true)) {
            $postAction = substr($action, 5);
            AdminSystemModel::moderateCommunityPost((int) ($_POST['post_id'] ?? 0), $postAction, $admin);
            admin_flash('Moderasi postingan berhasil diterapkan.');
            admin_redirect('moderation.php?tab=posts');
        }
        if ($action === 'post_edit') {
            AdminSystemModel::editCommunityPost(
                (int) ($_POST['post_id'] ?? 0),
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['body'] ?? ''),
                $admin
            );
            admin_flash('Postingan berhasil diperbarui.');
            admin_redirect('moderation.php?tab=posts');
        }
        if ($action === 'comment_delete') {
            AdminSystemModel::deleteComment((int) ($_POST['comment_id'] ?? 0));
            admin_flash('Komentar berhasil dihapus.');
            admin_redirect('moderation.php?tab=comments');
        }
    } catch (RuntimeException $e) {
        if ((int) $e->getCode() === 403) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo '403 Forbidden: ' . $e->getMessage();
            exit;
        }
        admin_flash($e->getMessage(), 'error');
    } catch (Throwable $e) {
        admin_flash($e->getMessage(), 'error');
    }
    admin_redirect('moderation.php');
}

$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? $_GET['tab'] : 'reports';
if (!in_array($tab, array('reports', 'posts', 'comments', 'contacts'), true)) {
    $tab = 'reports';
}

$reports = $tab === 'reports' ? AdminSystemModel::listReports('all') : array();
$posts = $tab === 'posts' ? AdminSystemModel::listCommunityPostsForAdmin('all', '') : array();
$comments = $tab === 'comments' ? AdminSystemModel::listCommentsForAdmin('', 100) : array();
$contacts = $tab === 'contacts' ? AdminSystemModel::listContactMessages('all') : array();

admin_render_header('Moderasi Komunitas & Laporan', 'moderation', $admin);
?>
<nav class="admin-tabs" aria-label="Tab moderasi">
  <a class="admin-tab<?php echo $tab === 'reports' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/moderation.php?tab=reports')); ?>">Laporan Komik</a>
  <a class="admin-tab<?php echo $tab === 'posts' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/moderation.php?tab=posts')); ?>">Postingan Komunitas</a>
  <a class="admin-tab<?php echo $tab === 'comments' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/moderation.php?tab=comments')); ?>">Komentar</a>
  <a class="admin-tab<?php echo $tab === 'contacts' ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/moderation.php?tab=contacts')); ?>">Pesan Contact Us</a>
</nav>

<?php if ($tab === 'reports'): ?>
  <section class="admin-card">
    <h2 class="admin-card-title">Laporan Komik &amp; Bab</h2>
    <?php if (count($reports) === 0): ?>
      <p class="muted" style="margin:0;">Belum ada laporan masuk.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>Komik</th><th>Pelapor</th><th>Alasan &amp; Detail</th><th>Status</th><th>Tindakan</th></tr></thead>
          <tbody>
            <?php foreach ($reports as $r): ?>
              <tr>
                <td>
                  <strong><?php echo e((string) $r['comic_title']); ?></strong>
                  <?php if ($r['chapter_number'] !== null): ?>
                    <div class="muted" style="font-size:0.75rem;">Ch. <?php echo e(format_chapter_number((float) $r['chapter_number'])); ?></div>
                  <?php endif; ?>
                </td>
                <td>@<?php echo e((string) $r['reporter_username']); ?></td>
                <td>
                  <strong><?php echo e((string) $r['reason']); ?></strong>
                  <div class="muted" style="font-size:0.8rem;"><?php echo e((string) ($r['details'] ?? '')); ?></div>
                </td>
                <td><span class="badge"><?php echo e((string) $r['status']); ?></span></td>
                <td>
                  <div class="field-row">
                    <?php foreach (array('resolved' => 'Selesai', 'dismissed' => 'Abaikan') as $st => $lbl): ?>
                      <form method="post" action="<?php echo e(base_url('admin/moderation.php')); ?>">
                        <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="report_status">
                        <input type="hidden" name="report_id" value="<?php echo (int) $r['id']; ?>">
                        <input type="hidden" name="status" value="<?php echo e($st); ?>">
                        <button type="submit" class="btn btn-sm"><?php echo e($lbl); ?></button>
                      </form>
                    <?php endforeach; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($tab === 'posts'): ?>
  <section class="admin-card">
    <h2 class="admin-card-title">Postingan Komunitas</h2>
    <p class="muted" style="margin:0 0 12px;font-size:0.82rem;">Admin biasa tidak dapat mengedit, mengunci, atau menghapus thread berkategori Pengumuman.</p>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Judul</th><th>Kategori</th><th>Penulis</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>
          <?php foreach ($posts as $p): ?>
            <?php $isAnn = ((string) $p['category']) === 'announcement'; ?>
            <tr>
              <td>
                <strong><?php echo e((string) $p['title']); ?></strong>
                <div class="muted" style="font-size:0.75rem;"><?php echo e(time_ago_id((string) $p['created_at'])); ?></div>
              </td>
              <td><span class="badge <?php echo $isAnn ? 'badge-gold' : ''; ?>"><?php echo e((string) $p['category']); ?></span></td>
              <td>@<?php echo e((string) $p['author_username']); ?></td>
              <td><?php echo ((int) $p['is_locked']) === 1 ? 'Terkunci' : 'Aktif'; ?></td>
              <td>
                <?php if ($isAnn && !$isSuper): ?>
                  <span class="muted" style="font-size:0.78rem;">Khusus Super Admin</span>
                <?php else: ?>
                  <div class="field-row">
                    <form method="post" action="<?php echo e(base_url('admin/moderation.php')); ?>">
                      <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="<?php echo ((int) $p['is_locked']) === 1 ? 'post_unlock' : 'post_lock'; ?>">
                      <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                      <button type="submit" class="btn btn-sm"><?php echo ((int) $p['is_locked']) === 1 ? 'Buka' : 'Kunci'; ?></button>
                    </form>
                    <form method="post" action="<?php echo e(base_url('admin/moderation.php')); ?>">
                      <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="post_delete">
                      <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                      <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus postingan ini?">Hapus</button>
                    </form>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php elseif ($tab === 'comments'): ?>
  <section class="admin-card">
    <h2 class="admin-card-title">Komentar Terbaru</h2>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Pengguna</th><th>Target</th><th>Isi</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php foreach ($comments as $cm): ?>
            <tr>
              <td>@<?php echo e((string) $cm['username']); ?></td>
              <td><?php echo e((string) $cm['target_type']); ?> #<?php echo (int) $cm['target_id']; ?></td>
              <td><?php echo e(function_exists('mb_substr') ? mb_substr((string) $cm['body'], 0, 140, 'UTF-8') : substr((string) $cm['body'], 0, 140)); ?></td>
              <td>
                <form method="post" action="<?php echo e(base_url('admin/moderation.php')); ?>">
                  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="comment_delete">
                  <input type="hidden" name="comment_id" value="<?php echo (int) $cm['id']; ?>">
                  <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus komentar ini?">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php else: ?>
  <section class="admin-card">
    <h2 class="admin-card-title">Pesan Contact Us</h2>
    <?php if (count($contacts) === 0): ?>
      <p class="muted" style="margin:0;">Belum ada pesan masuk.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead><tr><th>Email</th><th>Subjek &amp; Pesan</th><th>Status</th><th>Tindakan</th></tr></thead>
          <tbody>
            <?php foreach ($contacts as $msg): ?>
              <tr>
                <td><?php echo e((string) $msg['email']); ?></td>
                <td>
                  <strong><?php echo e((string) $msg['subject']); ?></strong>
                  <div class="muted" style="font-size:0.8rem;"><?php echo e((string) $msg['message']); ?></div>
                </td>
                <td><span class="badge"><?php echo e((string) $msg['status']); ?></span></td>
                <td>
                  <div class="field-row">
                    <?php foreach (array('read' => 'Dibaca', 'replied' => 'Dibalas') as $st => $lbl): ?>
                      <form method="post" action="<?php echo e(base_url('admin/moderation.php')); ?>">
                        <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
                        <input type="hidden" name="action" value="contact_status">
                        <input type="hidden" name="msg_id" value="<?php echo (int) $msg['id']; ?>">
                        <input type="hidden" name="status" value="<?php echo e($st); ?>">
                        <button type="submit" class="btn btn-sm"><?php echo e($lbl); ?></button>
                      </form>
                    <?php endforeach; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php
admin_render_footer();
