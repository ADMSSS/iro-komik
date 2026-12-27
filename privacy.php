<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';

$pageTitle = 'Kebijakan Privasi | Iro Komik';
$pageDescription = 'Penjelasan penggunaan data akun, riwayat baca, cookie sesi, dan preferensi tema di Iro Komik.';
$activeNav = '';

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container browse-shell" id="mainContent">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <article class="standalone-shell" style="margin:24px auto;max-width:820px;">
    <div class="prose-card">
      <h1 style="margin:0 0 8px;font-size:1.6rem;">Kebijakan Privasi</h1>
      <p class="muted" style="margin:0 0 18px;">Terakhir diperbarui: 2026</p>

      <h2>1. Data yang Kami Simpan</h2>
      <p>Saat Anda mendaftar akun pembaca, kami menyimpan nama tampilan, username, alamat email, kata sandi ter-hash aman, serta foto avatar atau banner yang Anda unggah. Kami tidak pernah menyimpan kata sandi dalam bentuk teks biasa.</p>

      <h2>2. Privasi Profil Publik</h2>
      <p>Halaman profil publik pembaca (<code>user.php?u=username</code>) hanya menampilkan nama tampilan, username, avatar, banner, statistik aktivitas, <strong>Iro XP</strong>, <strong>Gelar</strong>, bookmark, postingan, dan komentar publik. Alamat email Anda tidak pernah ditampilkan kepada pengunjung lain.</p>

      <h2>3. Cookie Sesi &amp; Penyimpanan Lokal</h2>
      <p>Iro Komik menggunakan cookie sesi HttpOnly (<code>IROKOMIKSESSID</code>) untuk menjaga sesi masuk serta perlindungan CSRF. Preferensi tema (Dark/Light dan 12 preset warna), mode baca, dan jeda iklan sponsor disimpan langsung di peramban Anda melalui <code>localStorage</code>.</p>

      <h2>4. Aktivitas Komunitas &amp; Riwayat Baca</h2>
      <p>Ulasan, komentar, koleksi publik, dan postingan komunitas dapat dilihat oleh pembaca lain. Riwayat baca, antrean baca, serta catatan pribadi (<em>My Note</em>) bersifat khusus untuk akun Anda sendiri.</p>

      <h2>5. Banner Sponsor</h2>
      <p>Iklan banner ditempatkan di area khusus di luar panel gambar komik agar tidak mengganggu kenyamanan membaca. Kami tidak menjual alamat email Anda kepada pihak ketiga.</p>

      <h2>6. Pertanyaan &amp; Permintaan Penghapusan Data</h2>
      <p>Jika Anda ingin mengajukan pertanyaan terkait privasi atau penghapusan akun, silakan hubungi kami melalui halaman <a class="author-link" href="<?php echo e(base_url('contact.php')); ?>">Hubungi Kami</a>.</p>
    </div>
  </article>

  <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
