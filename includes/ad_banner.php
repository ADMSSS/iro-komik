<?php

declare(strict_types=1);

$adSlot = (isset($adSlot) && $adSlot === 'bottom') ? 'bottom' : 'top';
$adEnabled = get_setting('ad_' . $adSlot . '_enabled', '1') === '1';

if ($adEnabled):
    $adImgRaw = trim(get_setting('ad_' . $adSlot . '_image', ''));
    $adImg = iro_asset_url($adImgRaw);
    $adUrl = iro_safe_external_url(get_setting('ad_' . $adSlot . '_url', ''));
    $adAlt = trim(get_setting('ad_' . $adSlot . '_alt', 'Banner iklan Iro Komik'));
    if ($adAlt === '') {
        $adAlt = 'Banner iklan Iro Komik';
    }
    $slotLabel = $adSlot === 'bottom' ? 'Slot Banner Bawah' : 'Slot Banner Atas';
    $isSeedPromo = ($adImgRaw === 'uploads/seed/ads/banner-top.svg' || $adImgRaw === 'uploads/seed/ads/banner-bottom.svg');
    $houseTitle = $adSlot === 'bottom'
        ? 'Ruang Komunitas Pembaca Iro Komik'
        : 'Dukung Kreator Komik Indonesia';
    $houseDesc = $adSlot === 'bottom'
        ? 'Ikut diskusi teori, polling mingguan, ulasan judul favorit, dan kumpulkan Iro XP.'
        : 'Jelajahi 28 judul original bebas hak cipta dengan pengalaman baca cepat di Iro Komik.';
    $houseCta = $adSlot === 'bottom' ? 'Buka Komunitas' : 'Lihat Katalog';
    $houseHref = $adUrl !== '' ? $adUrl : base_url($adSlot === 'bottom' ? 'community.php' : 'browse.php');
    $houseExt = $adUrl !== '';
?>
<aside class="ad-banner ad-banner-<?php echo e($adSlot); ?>" aria-label="Iklan <?php echo $adSlot === 'bottom' ? 'bawah' : 'atas'; ?>">
  <span class="ad-tag">Iklan</span>
  <?php if ($isSeedPromo): ?>
    <a href="<?php echo e($houseHref); ?>"<?php echo $houseExt ? ' target="_blank" rel="noopener noreferrer nofollow"' : ''; ?> class="ad-house">
      <div class="ad-house-copy">
        <span class="ad-house-title"><?php echo e($houseTitle); ?></span>
        <span class="ad-house-desc"><?php echo e($houseDesc); ?></span>
      </div>
      <span class="btn btn-primary btn-sm ad-house-cta"><?php echo e($houseCta); ?></span>
    </a>
  <?php elseif ($adImg !== ''): ?>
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
