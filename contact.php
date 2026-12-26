<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap_public.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(isset($_POST['_csrf']) ? (string) $_POST['_csrf'] : null)) {
        iro_public_flash('Token keamanan tidak valid. Silakan coba lagi.', 'error');
        iro_redirect(base_url('contact.php'));
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($email === '' || strlen($email) > 180 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        iro_public_flash('Masukkan alamat email yang valid.', 'error');
    } elseif ($subject === '' || strlen($subject) > 200) {
        iro_public_flash('Subjek pesan wajib diisi (maksimal 200 karakter).', 'error');
    } elseif ($message === '' || strlen($message) > 4000) {
        iro_public_flash('Isi pesan wajib diisi (maksimal 4000 karakter).', 'error');
    } else {
        try {
            $stmt = db()->prepare(
                "INSERT INTO contact_messages (email, subject, message, status, created_at)
                 VALUES (:email, :subject, :message, 'unread', NOW())"
            );
            $stmt->execute(array(
                ':email' => $email,
                ':subject' => $subject,
                ':message' => $message,
            ));
            iro_public_flash('Pesan Anda berhasil dikirim. Terima kasih telah menghubungi Iro Komik!', 'success');
        } catch (PDOException $e) {
            error_log('Iro Komik contact insert failed: ' . $e->getMessage());
            iro_public_flash('Maaf, terjadi gangguan saat mengirim pesan.', 'error');
        }
    }
    iro_redirect(base_url('contact.php'));
}

$flash = iro_public_flash();
$channels = iro_social_links();
$pageTitle = 'Hubungi Kami — Iro Komik';
$pageDescription = 'Kirim pertanyaan, saran fitur, atau laporan kendala langsung kepada tim Iro Komik.';
$activeNav = '';

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="container browse-shell" id="mainContent">
  <?php $adSlot = 'top'; require __DIR__ . '/includes/ad_banner.php'; ?>

  <div class="standalone-shell" style="margin:24px auto;">
    <div class="prose-card">
      <h1 style="margin:0 0 8px;font-size:1.5rem;">Hubungi Kami</h1>
      <p style="margin:0 0 18px;">Punya pertanyaan, saran pengembangan, atau laporan kendala teknis? Kirim pesan melalui formulir di bawah ini.</p>

      <?php if ($flash !== null): ?>
        <div class="alert <?php echo $flash['type'] === 'error' ? 'alert-error' : 'alert-success'; ?>" role="alert">
          <?php echo e((string) $flash['message']); ?>
        </div>
      <?php endif; ?>

      <form action="<?php echo e(base_url('contact.php')); ?>" method="post">
        <input type="hidden" name="_csrf" value="<?php echo e($iroCsrfToken); ?>">
        <div class="form-field">
          <label class="form-label" for="contactEmail">Email Anda</label>
          <input class="input" type="email" id="contactEmail" name="email" required maxlength="180" value="<?php echo e($iroCurrentUser !== null ? (string) $iroCurrentUser['email'] : ''); ?>" placeholder="nama@email.com">
        </div>
        <div class="form-field">
          <label class="form-label" for="contactSubject">Subjek</label>
          <input class="input" type="text" id="contactSubject" name="subject" required maxlength="200" placeholder="Misal: Saran fitur atau laporan bug">
        </div>
        <div class="form-field">
          <label class="form-label" for="contactMessage">Pesan</label>
          <textarea class="textarea" id="contactMessage" name="message" required maxlength="4000" style="min-height:130px;" placeholder="Tuliskan pesan Anda secara jelas..."></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Kirim Pesan</button>
      </form>

      <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border);">
        <h2 style="margin:0 0 10px;">Kanal Darurat Resmi</h2>
        <div class="chip-row">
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
  </div>

  <?php $adSlot = 'bottom'; require __DIR__ . '/includes/ad_banner.php'; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
