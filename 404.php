<?php

declare(strict_types=1);

if (!isset($iroClientConfig)) {
    require_once __DIR__ . '/includes/bootstrap_public.php';
}

if (!headers_sent()) {
    http_response_code(404);
}

$pageTitle = 'Halaman Tidak Ditemukan (404) | Iro Komik';
$pageDescription = 'Halaman yang kamu cari tidak tersedia atau telah dipindahkan.';
$bodyClass = '';
$activeNav = '';
$pageScripts = array();

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="standalone-shell" id="mainContent">
  <section class="empty-state">
    <div class="stat-value accent" style="font-size:3rem;margin-bottom:6px;">404</div>
    <h1 style="margin:0 0 8px;font-size:1.5rem;">Halaman Tidak Ditemukan</h1>
    <p class="muted" style="margin:0 auto 20px;max-width:440px;">
      Komik, chapter, atau halaman yang kamu cari mungkin sudah dihapus atau alamatnya kurang tepat.
    </p>
    <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
      <a class="btn btn-primary" href="<?php echo e(base_url('index.php')); ?>">Kembali ke Beranda</a>
      <a class="btn" href="<?php echo e(base_url('browse.php')); ?>">Jelajah Semua</a>
      <a class="btn" href="<?php echo e(base_url('community.php')); ?>">Komunitas</a>
    </div>
  </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
