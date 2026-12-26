<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(true);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_hero') {
            $orderedIds = isset($_POST['hero_ids']) && is_array($_POST['hero_ids']) ? $_POST['hero_ids'] : array();
            AdminSystemModel::saveHeroSpotlight($admin, $orderedIds);
            admin_flash('Urutan Hero Spotlight (maks 10 komik) diperbarui.');
        } elseif ($action === 'save_ads') {
            $uploadedAbs = array();
            $topImg = trim((string) ($_POST['ad_top_image'] ?? ''));
            $bottomImg = trim((string) ($_POST['ad_bottom_image'] ?? ''));

            foreach (array('top' => 'ad_top_file', 'bottom' => 'ad_bottom_file') as $slot => $fileKey) {
                if (isset($_FILES[$fileKey]) && is_array($_FILES[$fileKey]) && (int) ($_FILES[$fileKey]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $up = admin_store_uploaded_image($_FILES[$fileKey], 'ads', 3 * 1024 * 1024);
                    if (!$up['ok']) {
                        foreach ($uploadedAbs as $prev) {
                            if (is_file($prev)) {
                                @unlink($prev);
                            }
                        }
                        throw new InvalidArgumentException($up['error']);
                    }
                    $uploadedAbs[] = $up['abs'];
                    if ($slot === 'top') {
                        $topImg = $up['path'];
                    } else {
                        $bottomImg = $up['path'];
                    }
                }
            }

            try {
                AdminSystemModel::saveAdsConfig($admin, array(
                    'ad_top_enabled' => !empty($_POST['ad_top_enabled']),
                    'ad_top_image' => $topImg,
                    'ad_top_url' => (string) ($_POST['ad_top_url'] ?? ''),
                    'ad_top_alt' => (string) ($_POST['ad_top_alt'] ?? ''),
                    'ad_bottom_enabled' => !empty($_POST['ad_bottom_enabled']),
                    'ad_bottom_image' => $bottomImg,
                    'ad_bottom_url' => (string) ($_POST['ad_bottom_url'] ?? ''),
                    'ad_bottom_alt' => (string) ($_POST['ad_bottom_alt'] ?? ''),
                    'poptab_enabled' => !empty($_POST['pop_tab_enabled']),
                    'poptab_url' => (string) ($_POST['pop_tab_url'] ?? ''),
                    'poptab_cooldown_min' => (int) ($_POST['pop_tab_cooldown_min'] ?? 4),
                ));
            } catch (Throwable $saveErr) {
                foreach ($uploadedAbs as $prev) {
                    if (is_file($prev)) {
                        @unlink($prev);
                    }
                }
                throw $saveErr;
            }
            admin_flash('Konfigurasi iklan & Pop-Tab Ad berhasil disimpan.');
        }
    } catch (Throwable $e) {
        admin_flash('Gagal menyimpan: ' . $e->getMessage(), 'error');
    }
    admin_redirect('ads_banner.php');
}

$comics = db()->query(
    'SELECT id, title, type, is_featured_hero, hero_order FROM comics ORDER BY is_featured_hero DESC, hero_order ASC, views_count DESC, title ASC LIMIT 80'
)->fetchAll(PDO::FETCH_ASSOC);

$adTopEnabled = get_setting('ad_top_enabled', '1') === '1';
$adTopImg = get_setting('ad_top_image', '');
$adTopUrl = get_setting('ad_top_url', '');
$adTopAlt = get_setting('ad_top_alt', 'Banner iklan atas Iro Komik');
$adBotEnabled = get_setting('ad_bottom_enabled', '1') === '1';
$adBotImg = get_setting('ad_bottom_image', '');
$adBotUrl = get_setting('ad_bottom_url', '');
$adBotAlt = get_setting('ad_bottom_alt', 'Banner iklan bawah Iro Komik');
$popEnabled = get_setting('poptab_enabled', '0') === '1';
$popUrl = get_setting('poptab_url', '');
$popCooldown = max(3, min(5, (int) get_setting('poptab_cooldown_min', '4')));

admin_render_header('Hero Spotlight & Iklan', 'ads_banner', $admin);
?>
<section class="admin-card">
  <h2 class="admin-card-title">Hero Spotlight Coverflow (Maks. 10 Komik)</h2>
  <p class="muted" style="margin:0 0 12px;font-size:0.84rem;">Centang hingga 10 komik dan atur urutan tampil menggunakan tombol naik/turun.</p>
  <form method="post" action="<?php echo e(base_url('admin/ads_banner.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_hero">
    <div id="spotlightList">
      <?php foreach ($comics as $c): ?>
        <div class="spotlight-row">
          <input type="checkbox" name="hero_ids[]" id="hero_<?php echo (int) $c['id']; ?>" value="<?php echo (int) $c['id']; ?>"<?php echo ((int) $c['is_featured_hero']) === 1 ? ' checked' : ''; ?>>
          <label for="hero_<?php echo (int) $c['id']; ?>" style="flex:1;cursor:pointer;">
            <strong><?php echo e((string) $c['title']); ?></strong>
            <span class="muted" style="font-size:0.76rem;">(<?php echo e(strtoupper((string) $c['type'])); ?>)</span>
          </label>
          <button type="button" class="btn btn-sm" data-move-up aria-label="Geser naik">&uarr;</button>
          <button type="button" class="btn btn-sm" data-move-down aria-label="Geser turun">&darr;</button>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary" style="margin-top:10px;">Simpan Urutan Spotlight</button>
  </form>
</section>

<section class="admin-card">
  <h2 class="admin-card-title">Banner Iklan Atas / Bawah &amp; Pop-Tab Ad</h2>
  <p class="muted" style="margin:0 0 12px;font-size:0.82rem;">Iklan tidak pernah ditampilkan di dalam Panel Admin.</p>
  <form method="post" action="<?php echo e(base_url('admin/ads_banner.php')); ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_ads">

    <h3 style="font-size:0.95rem;margin:0 0 8px;">Slot Banner Atas</h3>
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="ad_top_enabled" value="1"<?php echo $adTopEnabled ? ' checked' : ''; ?>>
        <span>Aktifkan Banner Atas</span>
      </label>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="adTopFile">Upload Gambar Banner Atas (maks 3MB)</label>
        <input type="file" id="adTopFile" name="ad_top_file" class="input" accept="image/jpeg,image/png,image/webp">
      </div>
      <div class="field">
        <label for="adTopImg">URL / Path Gambar Saat Ini</label>
        <input type="text" id="adTopImg" name="ad_top_image" class="input" value="<?php echo e($adTopImg); ?>">
      </div>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="adTopUrl">URL Tujuan Klik</label>
        <input type="text" id="adTopUrl" name="ad_top_url" class="input" value="<?php echo e($adTopUrl); ?>" placeholder="https://...">
      </div>
      <div class="field">
        <label for="adTopAlt">Teks Alt Gambar</label>
        <input type="text" id="adTopAlt" name="ad_top_alt" class="input" value="<?php echo e($adTopAlt); ?>">
      </div>
    </div>

    <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">

    <h3 style="font-size:0.95rem;margin:0 0 8px;">Slot Banner Bawah</h3>
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="ad_bottom_enabled" value="1"<?php echo $adBotEnabled ? ' checked' : ''; ?>>
        <span>Aktifkan Banner Bawah</span>
      </label>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="adBotFile">Upload Gambar Banner Bawah (maks 3MB)</label>
        <input type="file" id="adBotFile" name="ad_bottom_file" class="input" accept="image/jpeg,image/png,image/webp">
      </div>
      <div class="field">
        <label for="adBotImg">URL / Path Gambar Saat Ini</label>
        <input type="text" id="adBotImg" name="ad_bottom_image" class="input" value="<?php echo e($adBotImg); ?>">
      </div>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="adBotUrl">URL Tujuan Klik</label>
        <input type="text" id="adBotUrl" name="ad_bottom_url" class="input" value="<?php echo e($adBotUrl); ?>" placeholder="https://...">
      </div>
      <div class="field">
        <label for="adBotAlt">Teks Alt Gambar</label>
        <input type="text" id="adBotAlt" name="ad_bottom_alt" class="input" value="<?php echo e($adBotAlt); ?>">
      </div>
    </div>

    <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">

    <h3 style="font-size:0.95rem;margin:0 0 8px;">Pop-Tab Ad (Cooldown 3–5 Menit)</h3>
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="pop_tab_enabled" value="1"<?php echo $popEnabled ? ' checked' : ''; ?>>
        <span>Aktifkan Pop-Tab Ad di halaman publik</span>
      </label>
    </div>
    <div class="admin-grid-2">
      <div class="field">
        <label for="popTabUrl">URL Tujuan Pop-Tab</label>
        <input type="url" id="popTabUrl" name="pop_tab_url" class="input" value="<?php echo e($popUrl); ?>" placeholder="https://...">
      </div>
      <div class="field">
        <label for="popTabCooldown">Cooldown (menit, dikunci 3–5)</label>
        <input type="number" id="popTabCooldown" name="pop_tab_cooldown_min" class="input" min="3" max="5" value="<?php echo $popCooldown; ?>">
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Simpan Pengaturan Iklan</button>
  </form>
</section>
<?php
admin_render_footer();
