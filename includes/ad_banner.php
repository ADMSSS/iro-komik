<?php

declare(strict_types=1);

$adSlot = (isset($adSlot) && $adSlot === 'bottom') ? 'bottom' : 'top';
$adEnabled = get_setting('ad_' . $adSlot . '_enabled', '1') === '1';

if ($adEnabled):
    $adImg = iro_asset_url(get_setting('ad_' . $adSlot . '_image', ''));
    $adUrl = iro_safe_external_url(get_setting('ad_' . $adSlot . '_url', ''));
    $adAlt = trim(get_setting('ad_' . $adSlot . '_alt', 'Banner iklan Iro Komik'));
    if ($adAlt === '') {
        $adAlt = 'Banner iklan Iro Komik';
    }
    $slotLabel = $adSlot === 'bottom' ? 'Slot Banner Bawah' : 'Slot Banner Atas';
?>
<aside class="ad-banner ad-banner-<?php echo e($adSlot); ?>" aria-label="Iklan <?php echo $adSlot === 'bottom' ? 'bawah' : 'atas'; ?>">
  <span class="ad-tag">Iklan</span>
  <?php if ($adImg !== ''): ?>
    <?php if ($adUrl !== ''): ?>
      <a href="<?php echo e($adUrl); ?>" target="_blank" rel="noopener noreferrer nofollow" class="ad-link">
        <img src="<?php echo e($adImg); ?>" alt="<?php echo e($adAlt); ?>" width="1200" height="140" loading="lazy" decoding="async">
      </a>
    <?php else: ?>
      <img src="<?php echo e($adImg); ?>" alt="<?php echo e($adAlt); ?>" width="1200" height="140" loading="lazy" decoding="async">
    <?php endif; ?>
  <?php else: ?>
    <div class="ad-placeholder">
      <span class="muted">Ruang Sponsor Iro Komik (<?php echo e($slotLabel); ?>)</span>
    </div>
  <?php endif; ?>
</aside>
<?php endif; ?>
