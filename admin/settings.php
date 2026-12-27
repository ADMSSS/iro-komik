<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin(true);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    admin_require_post_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_maintenance') {
            AdminSystemModel::saveMaintenanceConfig(
                $admin,
                !empty($_POST['maintenance_mode']),
                (string) ($_POST['maintenance_message'] ?? ''),
                (string) ($_POST['maintenance_eta'] ?? ''),
                array(
                    'telegram' => (string) ($_POST['social_telegram'] ?? ''),
                    'discord' => (string) ($_POST['social_discord'] ?? ''),
                    'instagram' => (string) ($_POST['social_instagram'] ?? ''),
                )
            );
            admin_flash('Pengaturan Mode Maintenance & kanal darurat disimpan.');
        } elseif ($action === 'save_api') {
            AdminSystemModel::saveApiSettings($admin, array(
                'tracker_anilist_enabled' => !empty($_POST['tracker_anilist_enabled']),
                'tracker_mal_enabled' => !empty($_POST['tracker_mal_enabled']),
                'tracker_mangaupdates_enabled' => !empty($_POST['tracker_mangaupdates_enabled']),
                'tracker_cache_ttl_min' => (int) ($_POST['tracker_cache_ttl_min'] ?? 15),
                'site_name' => (string) ($_POST['site_name'] ?? 'Iro Komik'),
                'site_tagline' => (string) ($_POST['site_tagline'] ?? ''),
            ));
            admin_flash('Pengaturan situs & API pelacak berhasil disimpan.');
        }
    } catch (Throwable $e) {
        admin_flash('Gagal: ' . $e->getMessage(), 'error');
    }
    admin_redirect('settings.php');
}

$maintOn = get_setting('maintenance_mode', '0') === '1';
$maintMsg = get_setting('maintenance_message', 'Iro Komik sedang menjalani pemeliharaan singkat.');
$maintEta = get_setting('maintenance_eta', 'Segera kembali');
$tg = get_setting('social_telegram', '');
$dc = get_setting('social_discord', '');
$ig = get_setting('social_instagram', '');

$siteName = get_setting('site_name', 'Iro Komik');
$siteTagline = get_setting('site_tagline', 'Baca Komik Bahasa Indonesia');
$aniOn = get_setting('tracker_anilist_enabled', '1') === '1';
$malOn = get_setting('tracker_mal_enabled', '1') === '1';
$muOn = get_setting('tracker_mangaupdates_enabled', '1') === '1';
$cacheTtl = max(1, min(1440, (int) get_setting('tracker_cache_ttl_min', '15')));

admin_render_header('Maintenance & Pengaturan API', 'settings', $admin);
?>
<section class="admin-card">
  <h2 class="admin-card-title">Mode Maintenance (HTTP 503) &amp; Kanal Darurat</h2>
  <form method="post" action="<?php echo e(base_url('admin/settings.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_maintenance">
    <div class="field">
      <label class="check-pill" style="width:fit-content;">
        <input type="checkbox" name="maintenance_mode" value="1"<?php echo $maintOn ? ' checked' : ''; ?>>
        <span>Aktifkan Mode Maintenance untuk seluruh halaman publik (Panel Admin tetap aktif)</span>
      </label>
    </div>
    <div class="field">
      <label for="maintMsg">Pesan Pemeliharaan</label>
      <textarea id="maintMsg" name="maintenance_message" class="textarea" rows="3"><?php echo e($maintMsg); ?></textarea>
    </div>
    <div class="field">
      <label for="maintEta">Perkiraan Selesai (ETA)</label>
      <input type="text" id="maintEta" name="maintenance_eta" class="input" value="<?php echo e($maintEta); ?>">
    </div>
    <div class="admin-grid-3">
      <div class="field">
        <label for="socTg">URL Telegram</label>
        <input type="url" id="socTg" name="social_telegram" class="input" value="<?php echo e($tg); ?>" placeholder="https://t.me/...">
      </div>
      <div class="field">
        <label for="socDc">URL Discord</label>
        <input type="url" id="socDc" name="social_discord" class="input" value="<?php echo e($dc); ?>" placeholder="https://discord.gg/...">
      </div>
      <div class="field">
        <label for="socIg">URL Instagram</label>
        <input type="url" id="socIg" name="social_instagram" class="input" value="<?php echo e($ig); ?>" placeholder="https://instagram.com/...">
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Simpan Pengaturan Maintenance</button>
  </form>
</section>

<section class="admin-card">
  <h2 class="admin-card-title">Identitas Situs &amp; Provider API Pelacak</h2>
  <form method="post" action="<?php echo e(base_url('admin/settings.php')); ?>">
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_api">
    <div class="admin-grid-2">
      <div class="field">
        <label for="siteName">Nama Situs</label>
        <input type="text" id="siteName" name="site_name" class="input" value="<?php echo e($siteName); ?>" required>
      </div>
      <div class="field">
        <label for="siteTagline">Tagline</label>
        <input type="text" id="siteTagline" name="site_tagline" class="input" value="<?php echo e($siteTagline); ?>">
      </div>
    </div>
    <div class="field">
      <span style="font-size:0.8rem;font-weight:600;color:var(--text-muted);">Provider API Eksternal (Gratis tanpa API key)</span>
      <div class="check-grid">
        <label class="check-pill">
          <input type="checkbox" name="tracker_anilist_enabled" value="1"<?php echo $aniOn ? ' checked' : ''; ?>>
          <span>AniList GraphQL</span>
        </label>
        <label class="check-pill">
          <input type="checkbox" name="tracker_mal_enabled" value="1"<?php echo $malOn ? ' checked' : ''; ?>>
          <span>MyAnimeList (Jikan v4)</span>
        </label>
        <label class="check-pill">
          <input type="checkbox" name="tracker_mangaupdates_enabled" value="1"<?php echo $muOn ? ' checked' : ''; ?>>
          <span>MangaUpdates v1</span>
        </label>
      </div>
    </div>
    <div class="field" style="max-width:260px;">
      <label for="cacheTtl">Durasi Cache Tracker (menit, 1–1440)</label>
      <input type="number" id="cacheTtl" name="tracker_cache_ttl_min" class="input" min="1" max="1440" value="<?php echo $cacheTtl; ?>">
    </div>
    <button type="submit" class="btn btn-primary">Simpan Pengaturan Situs &amp; API</button>
  </form>
</section>
<?php
admin_render_footer();
