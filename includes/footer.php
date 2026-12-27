<?php

declare(strict_types=1);

$footerChannels = iro_social_links();
$extraScripts = isset($pageScripts) && is_array($pageScripts) ? $pageScripts : array();
?>
<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <a class="brand" href="<?php echo e(base_url('index.php')); ?>" style="margin-bottom:10px;" aria-label="Iro Komik — Beranda">
          <img class="brand-logo brand-logo-dark" src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" width="116" height="28" decoding="async">
          <img class="brand-logo brand-logo-light" src="<?php echo e(asset_url('assets/img/logo-light.png')); ?>" alt="Iro Komik" width="116" height="28" decoding="async">
        </a>
        <p class="muted" style="font-size:0.86rem;margin:0;max-width:320px;">
          Baca komik manga, manhwa, dan manhua Bahasa Indonesia dengan tampilan cepat, rapi, dan ramah mobile.
        </p>
      </div>
      <div>
        <h3 style="margin:0 0 10px;font-size:0.9rem;">Jelajah</h3>
        <div class="footer-links">
          <a href="<?php echo e(base_url('index.php')); ?>">Beranda</a>
          <a href="<?php echo e(base_url('browse.php')); ?>">Jelajah Semua</a>
          <a href="<?php echo e(base_url('collections.php')); ?>">Koleksi</a>
          <a href="<?php echo e(base_url('community.php')); ?>">Komunitas</a>
        </div>
      </div>
      <div>
        <h3 style="margin:0 0 10px;font-size:0.9rem;">Informasi</h3>
        <div class="footer-links">
          <a href="<?php echo e(base_url('contact.php')); ?>">Hubungi Kami</a>
          <a href="<?php echo e(base_url('privacy.php')); ?>">Kebijakan Privasi</a>
          <a href="<?php echo e(base_url('user.php')); ?>">Pustaka &amp; Profil</a>
        </div>
      </div>
      <div>
        <h3 style="margin:0 0 10px;font-size:0.9rem;">Kanal Darurat</h3>
        <div class="footer-links">
          <?php foreach ($footerChannels as $ch): ?>
            <?php if ($ch['url'] !== ''): ?>
              <a href="<?php echo e($ch['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($ch['label']); ?></a>
            <?php else: ?>
              <span class="muted"><?php echo e($ch['label']); ?> (segera hadir)</span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div style="margin-top:24px;padding-top:16px;border-top:1px solid var(--border);font-size:0.8rem;" class="muted">
      &copy; <?php echo date('Y'); ?> Iro Komik. Seluruh hak cipta dilindungi.
    </div>
  </div>
</footer>

<?php require __DIR__ . '/bottom_nav.php'; ?>
<?php require __DIR__ . '/modals.php'; ?>

<script src="<?php echo e(asset_url('assets/js/theme.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('assets/js/app.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('assets/js/carousel.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('assets/js/context-queue.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('assets/js/mobile-nav.js')); ?>" defer></script>
<?php foreach ($extraScripts as $scriptPath): ?>
<script src="<?php echo e(asset_url((string) $scriptPath)); ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php unset($footerChannels, $extraScripts); ?>
