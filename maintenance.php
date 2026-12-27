<?php

declare(strict_types=1);

if (!defined('IRO_ALLOW_MAINTENANCE')) {
    define('IRO_ALLOW_MAINTENANCE', true);
}

require_once __DIR__ . '/includes/bootstrap_public.php';

if (!headers_sent()) {
    http_response_code(503);
    header('Retry-After: 3600');
}

$maintenanceMessage = trim(get_setting(
    'maintenance_message',
    'Iro Komik sedang menjalani pemeliharaan singkat untuk meningkatkan kenyamanan membaca. Kami akan segera kembali.'
));
$maintenanceEta = trim(get_setting('maintenance_eta', 'Segera kembali'));
$channels = iro_social_links();
?><!doctype html>
<html lang="id" data-mode="dark" data-theme="main">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#13171b">
  <title>Sedang Pemeliharaan | Iro Komik</title>
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/img/favicon.png')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/themes.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/app.css')); ?>">
</head>
<body>
  <main class="standalone-shell" style="text-align:center;">
    <div class="prose-card">
      <div style="display:flex;justify-content:center;margin-bottom:16px;">
        <img class="brand-logo brand-logo-dark" src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" style="height:40px;width:auto;" width="166" height="40">
        <img class="brand-logo brand-logo-light" src="<?php echo e(asset_url('assets/img/logo-light.png')); ?>" alt="Iro Komik" style="height:40px;width:auto;" width="166" height="40">
      </div>
      <span class="badge badge-accent">HTTP 503 &middot; Maintenance</span>
      <h1 style="margin:14px 0 8px;font-size:1.6rem;">Kami Sedang Pemeliharaan</h1>
      <p style="margin:0 auto 16px;max-width:480px;"><?php echo e($maintenanceMessage); ?></p>
      <div class="panel" style="display:inline-block;padding:10px 18px;margin-bottom:20px;">
        <span class="muted" style="font-size:0.84rem;">Perkiraan selesai:</span>
        <strong><?php echo e($maintenanceEta !== '' ? $maintenanceEta : 'Segera kembali'); ?></strong>
      </div>
      <div>
        <div class="muted" style="font-size:0.84rem;margin-bottom:10px;">Pantau pembaruan lewat kanal darurat kami:</div>
        <div class="chip-row" style="justify-content:center;">
          <?php foreach ($channels as $ch): ?>
            <?php if ($ch['url'] !== ''): ?>
              <a class="chip is-active" href="<?php echo e($ch['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($ch['label']); ?></a>
            <?php else: ?>
              <span class="chip"><?php echo e($ch['label']); ?></span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
