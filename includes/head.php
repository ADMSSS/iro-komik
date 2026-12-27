<?php

declare(strict_types=1);

$pageTitle = isset($pageTitle) && trim((string) $pageTitle) !== ''
    ? trim((string) $pageTitle)
    : 'Iro Komik | Baca Komik Bahasa Indonesia';
$pageDescription = isset($pageDescription) && trim((string) $pageDescription) !== ''
    ? trim((string) $pageDescription)
    : 'Katalog baca komik manga, manhwa, dan manhua Bahasa Indonesia dengan mode baca long strip, webtoon, dan single page.';
$bodyClass = isset($bodyClass) ? trim((string) $bodyClass) : '';
$configJson = json_encode(
    $iroClientConfig,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);
if ($configJson === false) {
    $configJson = '{}';
}
?><!doctype html>
<html lang="id" data-mode="dark" data-theme="main">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#13171b">
  <title><?php echo e($pageTitle); ?></title>
  <meta name="description" content="<?php echo e($pageDescription); ?>">
  <meta property="og:site_name" content="Iro Komik">
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?php echo e($pageTitle); ?>">
  <meta property="og:description" content="<?php echo e($pageDescription); ?>">
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/img/favicon.png')); ?>">
  <script>
    (function () {
      var presets = ['main','dark','midnight','nord','dusk','plum','rose','mocha','gruvbox','moss','forest','deep-teal'];
      try {
        var mode = localStorage.getItem('iro_theme_mode') === 'light' ? 'light' : 'dark';
        var preset = localStorage.getItem('iro_theme_preset') || 'main';
        if (presets.indexOf(preset) < 0) preset = 'main';
        document.documentElement.setAttribute('data-mode', mode);
        document.documentElement.setAttribute('data-theme', preset);
        var tc = document.querySelector('meta[name="theme-color"]');
        if (tc) tc.setAttribute('content', mode === 'light' ? '#f8fafc' : '#13171b');
      } catch (e) {}
    })();
    window.IRO_CONFIG = <?php echo $configJson; ?>;
  </script>
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/themes.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/app.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/mobile.css')); ?>">
</head>
<body<?php echo $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : ''; ?>>
<?php
unset($configJson);
