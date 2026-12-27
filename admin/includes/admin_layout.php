<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/config/database.php';
require_once dirname(dirname(__DIR__)) . '/config/helpers.php';
require_once dirname(dirname(__DIR__)) . '/config/auth.php';
require_once dirname(dirname(__DIR__)) . '/models/AdminSystemModel.php';

function admin_flash(?string $message = null, string $type = 'success'): ?array
{
    start_app_session();
    if ($message !== null) {
        $_SESSION['_admin_flash'] = array('message' => $message, 'type' => $type);
        return $_SESSION['_admin_flash'];
    }
    if (isset($_SESSION['_admin_flash']) && is_array($_SESSION['_admin_flash'])) {
        $flash = $_SESSION['_admin_flash'];
        unset($_SESSION['_admin_flash']);
        return $flash;
    }

    return null;
}

function admin_redirect(string $relativePath): void
{
    header('Location: ' . base_url('admin/' . ltrim($relativePath, '/')));
    exit;
}

function admin_require_post_csrf(): void
{
    $token = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : '';
    if (!verify_csrf($token)) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo '403 Forbidden: Token CSRF tidak valid.';
        exit;
    }
}

function admin_safe_media_url(string $path): string
{
    $clean = trim($path);
    if ($clean === '' || strpos($clean, "\0") !== false) {
        return '';
    }
    $lower = strtolower(ltrim($clean));
    if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'vbscript:') === 0 || strpos($lower, 'data:') === 0 || strpos($clean, '//') === 0) {
        return '';
    }
    if (preg_match('#^https?://#i', $clean) === 1) {
        return filter_var($clean, FILTER_VALIDATE_URL) !== false ? $clean : '';
    }

    return base_url($clean);
}

function admin_store_uploaded_image(array $file, string $subDir, int $maxBytes): array
{
    $allowedDirs = array('covers', 'ads');
    if (!in_array($subDir, $allowedDirs, true)) {
        return array('ok' => false, 'path' => '', 'abs' => '', 'error' => 'Direktori upload tidak valid.');
    }

    $check = validate_image_upload($file, $maxBytes, true);
    if (!$check['ok']) {
        return array('ok' => false, 'path' => '', 'abs' => '', 'error' => (string) $check['error']);
    }

    $targetDir = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return array('ok' => false, 'path' => '', 'abs' => '', 'error' => 'Gagal menyiapkan folder upload.');
    }

    $filename = $subDir . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $check['ext'];
    $destAbs = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file((string) $file['tmp_name'], $destAbs) || !is_file($destAbs)) {
        if (is_file($destAbs)) {
            @unlink($destAbs);
        }
        return array('ok' => false, 'path' => '', 'abs' => '', 'error' => 'Gagal menyimpan file gambar.');
    }

    return array(
        'ok' => true,
        'path' => 'uploads/' . $subDir . '/' . $filename,
        'abs' => $destAbs,
        'error' => '',
    );
}

function admin_render_header(string $title, string $activeNav, array $admin): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
    }

    $isSuper = ((string) ($admin['role'] ?? '')) === 'super_admin';
    $navGeneral = array(
        'dashboard' => array('label' => 'Dashboard', 'href' => 'index.php'),
        'comics' => array('label' => 'Kelola Komik & API', 'href' => 'comics.php'),
        'chapters' => array('label' => 'Upload & Kelola Bab', 'href' => 'chapters.php'),
        'moderation' => array('label' => 'Moderasi & Laporan', 'href' => 'moderation.php'),
    );
    $navSuper = array(
        'announcements' => array('label' => 'Pengumuman & Strip', 'href' => 'announcements.php'),
        'ads_banner' => array('label' => 'Spotlight & Iklan', 'href' => 'ads_banner.php'),
        'titles' => array('label' => 'Misi & Gelar', 'href' => 'titles.php'),
        'users' => array('label' => 'User & Staf Admin', 'href' => 'users.php'),
        'settings' => array('label' => 'Maintenance & API', 'href' => 'settings.php'),
    );
    $flash = admin_flash();
    $roleBadge = $isSuper ? 'Super Admin' : 'Admin';
?><!doctype html>
<html lang="id" data-mode="dark" data-theme="main">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#13171b">
  <title><?php echo e($title); ?> | Panel Admin Iro Komik</title>
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/img/favicon.png')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/themes.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/app.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/admin.css')); ?>">
</head>
<body class="admin-body">
  <a class="skip-link" href="#adminMainContent">Lewati ke konten utama</a>
  <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" aria-hidden="true"></div>
  <div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar" aria-label="Navigasi Panel Admin">
      <div class="admin-brand">
        <div style="display:flex;flex-direction:column;align-items:flex-start;gap:4px;">
          <img src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" style="height:26px;width:auto;display:block;" width="108" height="26">
          <div class="muted" style="font-size:0.75rem;font-weight:500;">Panel <?php echo e($roleBadge); ?></div>
        </div>
        <button type="button" class="icon-btn admin-sidebar-close" data-admin-menu-close aria-label="Tutup menu admin">&times;</button>
      </div>

      <div class="admin-nav-group">Operasional</div>
      <?php foreach ($navGeneral as $key => $item): ?>
        <a class="admin-nav-link<?php echo $activeNav === $key ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/' . $item['href'])); ?>"<?php echo $activeNav === $key ? ' aria-current="page"' : ''; ?>>
          <span><?php echo e($item['label']); ?></span>
        </a>
      <?php endforeach; ?>

      <?php if ($isSuper): ?>
        <div class="admin-nav-group">Super Admin Only</div>
        <?php foreach ($navSuper as $key => $item): ?>
          <a class="admin-nav-link<?php echo $activeNav === $key ? ' is-active' : ''; ?>" href="<?php echo e(base_url('admin/' . $item['href'])); ?>"<?php echo $activeNav === $key ? ' aria-current="page"' : ''; ?>>
            <span><?php echo e($item['label']); ?></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>

      <div class="admin-sidebar-foot">
        <div style="padding:0 10px 8px;">
          <div style="font-size:0.85rem;font-weight:600;"><?php echo e((string) ($admin['display_name'] ?? 'Admin')); ?></div>
          <div class="muted" style="font-size:0.75rem;">@<?php echo e((string) ($admin['username'] ?? '')); ?> &middot; <?php echo e($roleBadge); ?></div>
        </div>
        <a class="admin-nav-link" href="<?php echo e(base_url('index.php')); ?>" target="_blank" rel="noopener noreferrer">Lihat Situs Publik</a>
        <form method="post" action="<?php echo e(base_url('admin/logout.php')); ?>" style="margin-top:6px;">
          <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
          <button type="submit" class="btn btn-danger btn-sm btn-block">Keluar Panel Admin</button>
        </form>
      </div>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <div class="field-row">
          <button type="button" class="btn btn-sm admin-menu-btn" data-admin-menu aria-controls="adminSidebar" aria-expanded="false">Menu</button>
          <h1 class="admin-topbar-title"><?php echo e($title); ?></h1>
        </div>
        <span class="badge <?php echo $isSuper ? 'badge-gold' : 'badge-accent'; ?>"><?php echo e($roleBadge); ?></span>
      </header>
      <main class="admin-content" id="adminMainContent">
        <?php if ($flash !== null): ?>
          <div class="admin-alert <?php echo ($flash['type'] ?? 'success') === 'error' ? 'is-error' : 'is-success'; ?>" role="status">
            <?php echo e((string) ($flash['message'] ?? '')); ?>
          </div>
        <?php endif; ?>
<?php
}

function admin_render_footer(): void
{
?>
      </main>
    </div>
  </div>
  <script src="<?php echo e(asset_url('assets/js/admin.js')); ?>" defer></script>
</body>
</html>
<?php
}
