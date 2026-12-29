<?php

declare(strict_types=1);

$iroThemePresets = array(
    'main' => 'Main',
    'dark' => 'Dark',
    'midnight' => 'Midnight',
    'nord' => 'Nord',
    'dusk' => 'Dusk',
    'plum' => 'Plum',
    'rose' => 'Rose',
    'mocha' => 'Mocha',
    'gruvbox' => 'Gruvbox',
    'moss' => 'Moss',
    'forest' => 'Forest',
    'deep-teal' => 'Deep Teal',
);
?>
<div class="modal-backdrop" id="authModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="authModalTitle">
  <div class="modal-dialog">
    <div class="modal-head">
      <div style="display:flex;align-items:center;gap:8px;">
        <img class="brand-logo brand-logo-dark" src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" style="height:26px;width:auto;" width="108" height="26" decoding="async">
        <img class="brand-logo brand-logo-light" src="<?php echo e(asset_url('assets/img/logo-light.png')); ?>" alt="Iro Komik" style="height:26px;width:auto;" width="108" height="26" decoding="async">
        <h2 class="modal-title sr-only" id="authModalTitle">Akun Iro Komik</h2>
      </div>
      <button type="button" class="icon-btn" data-modal-close aria-label="Tutup"><?php echo iro_icon('close', 'ico-md'); ?></button>
    </div>
    <div class="notif-tabs" style="margin-bottom:14px;">
      <button type="button" class="notif-tab is-active" data-auth-tab="login">Masuk</button>
      <button type="button" class="notif-tab" data-auth-tab="register">Daftar</button>
    </div>

    <form id="loginForm" novalidate>
      <div class="form-field">
        <label class="form-label" for="loginIdentifier">Email atau Username</label>
        <input class="input" type="text" id="loginIdentifier" name="identifier" required autocomplete="username">
      </div>
      <div class="form-field">
        <label class="form-label" for="loginPassword">Kata Sandi</label>
        <input class="input" type="password" id="loginPassword" name="password" required autocomplete="current-password">
      </div>
      <div class="form-error" role="alert"></div>
      <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>

    <form id="registerForm" hidden novalidate>
      <div class="form-field">
        <label class="form-label" for="regDisplayName">Nama Tampilan</label>
        <input class="input" type="text" id="regDisplayName" name="display_name" required maxlength="100">
      </div>
      <div class="form-field">
        <label class="form-label" for="regUsername">Username</label>
        <input class="input" type="text" id="regUsername" name="username" required minlength="3" maxlength="30" autocomplete="username">
      </div>
      <div class="form-field">
        <label class="form-label" for="regEmail">Email</label>
        <input class="input" type="email" id="regEmail" name="email" required maxlength="180" autocomplete="email">
      </div>
      <div class="form-field">
        <label class="form-label" for="regPassword">Kata Sandi</label>
        <input class="input" type="password" id="regPassword" name="password" required minlength="6" autocomplete="new-password">
      </div>
      <div class="form-field">
        <label class="form-label" for="regPasswordConfirm">Konfirmasi Kata Sandi</label>
        <input class="input" type="password" id="regPasswordConfirm" name="password_confirm" required minlength="6" autocomplete="new-password">
      </div>
      <div class="form-error" role="alert"></div>
      <button type="submit" class="btn btn-primary btn-block">Daftar Akun Pembaca</button>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="themeModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="themeModalTitle">
  <div class="modal-dialog is-wide">
    <div class="modal-head">
      <h2 class="modal-title" id="themeModalTitle">Tema Tampilan</h2>
      <button type="button" class="icon-btn" data-modal-close aria-label="Tutup"><?php echo iro_icon('close', 'ico-md'); ?></button>
    </div>
    <div class="tab-pills" role="group" aria-label="Mode warna">
      <button type="button" class="tab-pill is-active" data-theme-mode="dark" aria-pressed="true">Gelap (Dark)</button>
      <button type="button" class="tab-pill" data-theme-mode="light" aria-pressed="false">Terang (Light)</button>
    </div>
    <div class="theme-grid">
      <?php foreach ($iroThemePresets as $presetKey => $presetLabel): ?>
        <button type="button" class="theme-swatch<?php echo $presetKey === 'main' ? ' is-active' : ''; ?>" data-preset="<?php echo e($presetKey); ?>" data-theme-preset="<?php echo e($presetKey); ?>" aria-pressed="<?php echo $presetKey === 'main' ? 'true' : 'false'; ?>">
          <span class="theme-swatch-bar" aria-hidden="true"><span class="theme-swatch-dot"></span></span>
          <span class="theme-swatch-name"><?php echo e($presetLabel); ?></span>
        </button>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px;">
      <button type="button" class="btn btn-sm" data-theme-reset>Reset tema bawaan</button>
      <button type="button" class="btn btn-primary btn-sm" data-modal-close>Selesai</button>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="reportModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="reportModalTitle">
  <div class="modal-dialog">
    <div class="modal-head">
      <h2 class="modal-title" id="reportModalTitle">Laporkan Masalah</h2>
      <button type="button" class="icon-btn" data-modal-close aria-label="Tutup"><?php echo iro_icon('close', 'ico-md'); ?></button>
    </div>
    <form id="reportForm">
      <input type="hidden" name="comic_id" value="">
      <input type="hidden" name="chapter_id" value="">
      <div class="form-field">
        <label class="form-label" for="reportReason">Alasan Laporan</label>
        <select class="select" id="reportReason" name="reason" required>
          <option value="Gambar rusak / tidak muncul">Gambar rusak / tidak muncul</option>
          <option value="Urutan halaman terbalik">Urutan halaman terbalik</option>
          <option value="Terjemahan atau metadata salah">Terjemahan atau metadata salah</option>
          <option value="Chapter duplikat">Chapter duplikat</option>
          <option value="Konten melanggar aturan">Konten melanggar aturan</option>
          <option value="Lainnya">Lainnya</option>
        </select>
      </div>
      <div class="form-field">
        <label class="form-label" for="reportDetails">Detail Tambahan <span class="muted" data-char-count>0/1000</span></label>
        <textarea class="textarea" id="reportDetails" name="details" maxlength="1000" placeholder="Jelaskan singkat kendala yang ditemukan..."></textarea>
      </div>
      <div class="form-error" role="alert"></div>
      <button type="submit" class="btn btn-primary btn-block">Kirim Laporan</button>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="queuePickerModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="queuePickerTitle">
  <div class="modal-dialog is-wide">
    <div class="modal-head">
      <h2 class="modal-title" id="queuePickerTitle">Pilih Chapter Untuk Antrean</h2>
      <button type="button" class="icon-btn" data-modal-close aria-label="Tutup"><?php echo iro_icon('close', 'ico-md'); ?></button>
    </div>
    <div class="muted" style="font-size:0.86rem;margin-bottom:6px;" data-queue-title></div>
    <div class="queue-toolbar">
      <span style="font-size:0.82rem;" data-queue-slots>Sisa tempat antrean: 30 dari 30</span>
      <span style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn btn-sm" data-queue-select-unread>Pilih yang belum dibaca</button>
        <button type="button" class="btn btn-sm btn-ghost" data-queue-reset>Reset</button>
      </span>
    </div>
    <div style="display:flex;flex-direction:column;gap:6px;max-height:50vh;overflow-y:auto;" data-queue-list></div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px;">
      <button type="button" class="btn btn-sm" data-modal-close>Batal</button>
      <button type="button" class="btn btn-primary btn-sm" data-queue-submit>Tambah 0 chapter ke Antrean</button>
    </div>
  </div>
</div>
<?php unset($iroThemePresets); ?>
