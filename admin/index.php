<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(false);
$metrics = AdminSystemModel::getDashboardMetrics();
$recentReports = array_slice(AdminSystemModel::listReports('open'), 0, 5);
$recentContacts = array_slice(AdminSystemModel::listContactMessages('unread'), 0, 5);

admin_render_header('Dashboard Operasional', 'dashboard', $admin);
?>
<section class="admin-metrics" aria-label="Ringkasan statistik">
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Total Komik</div>
    <div class="metric-val"><?php echo e(number_format($metrics['total_comics'])); ?></div>
  </div>
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Total Bab</div>
    <div class="metric-val"><?php echo e(number_format($metrics['total_chapters'])); ?></div>
  </div>
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Total Pembaca</div>
    <div class="metric-val"><?php echo e(number_format($metrics['total_users'])); ?></div>
  </div>
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Total Views</div>
    <div class="metric-val"><?php echo e(format_compact_number($metrics['total_views'])); ?></div>
  </div>
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Laporan Terbuka</div>
    <div class="metric-val" style="color:var(--warn);"><?php echo e(number_format($metrics['open_reports'])); ?></div>
  </div>
  <div class="admin-card" style="margin:0;">
    <div class="metric-lbl">Pesan Belum Dibaca</div>
    <div class="metric-val" style="color:var(--accent);"><?php echo e(number_format($metrics['unread_contacts'])); ?></div>
  </div>
</section>

<div class="admin-grid-2">
  <section class="admin-card">
    <h2 class="admin-card-title">Laporan Komik Terbuka</h2>
    <?php if (count($recentReports) === 0): ?>
      <p class="muted" style="margin:0;">Tidak ada laporan terbuka saat ini.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>Komik</th><th>Alasan</th><th>Pelapor</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentReports as $rep): ?>
              <tr>
                <td><?php echo e((string) $rep['comic_title']); ?></td>
                <td><?php echo e((string) $rep['reason']); ?></td>
                <td>@<?php echo e((string) $rep['reporter_username']); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <div style="margin-top:12px;">
      <a class="btn btn-sm" href="<?php echo e(base_url('admin/moderation.php?tab=reports')); ?>">Buka Moderasi &rsaquo;</a>
    </div>
  </section>

  <section class="admin-card">
    <h2 class="admin-card-title">Pesan Contact Us Terbaru</h2>
    <?php if (count($recentContacts) === 0): ?>
      <p class="muted" style="margin:0;">Semua pesan masuk sudah dibaca.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>Subjek</th><th>Email</th><th>Waktu</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentContacts as $msg): ?>
              <tr>
                <td><?php echo e((string) $msg['subject']); ?></td>
                <td><?php echo e((string) $msg['email']); ?></td>
                <td><?php echo e(time_ago_id((string) $msg['created_at'])); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <div style="margin-top:12px;">
      <a class="btn btn-sm" href="<?php echo e(base_url('admin/moderation.php?tab=contacts')); ?>">Kelola Pesan &rsaquo;</a>
    </div>
  </section>
</div>
<?php
admin_render_footer();
