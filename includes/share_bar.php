<?php

declare(strict_types=1);

$shareUrl = isset($shareUrl) && trim((string) $shareUrl) !== ''
    ? trim((string) $shareUrl)
    : iro_current_url('index.php');
$shareTitle = isset($shareTitle) && trim((string) $shareTitle) !== ''
    ? trim((string) $shareTitle)
    : 'Iro Komik';
$shareCount = isset($shareCount) ? max(0, (int) $shareCount) : 0;
$shareComicId = isset($shareComicId) ? max(0, (int) $shareComicId) : 0;
?>
<div class="share-bar" data-share-url="<?php echo e($shareUrl); ?>" data-share-title="<?php echo e($shareTitle); ?>" data-comic-id="<?php echo $shareComicId; ?>">
  <?php if ($shareComicId > 0): ?>
    <span class="share-label">Bagikan &middot; <span class="share-count"><?php echo $shareCount; ?></span></span>
  <?php else: ?>
    <span class="share-label">Bagikan</span>
  <?php endif; ?>
  <button type="button" class="share-btn share-fb" data-share-network="fb" aria-label="Bagikan ke Facebook" title="Facebook">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 9h3V6h-3c-2.2 0-4 1.8-4 4v2H7v3h3v6h3v-6h3l1-3h-4v-2c0-.6.4-1 1-1z"></path></svg>
  </button>
  <button type="button" class="share-btn share-x" data-share-network="x" aria-label="Bagikan ke X" title="X">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18.9 4H21l-4.6 5.3L22 20h-4.4l-3.4-4.5L10.3 20H8.1l4.9-5.6L7.6 4H12l3.1 4.1L18.9 4zm-.8 14.3h1.2L11.5 5.6H10.2l7.9 12.7z"></path></svg>
  </button>
  <button type="button" class="share-btn share-messenger" data-share-network="messenger" aria-label="Bagikan ke Messenger" title="Messenger">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3C7 3 3 6.7 3 11.3c0 2.6 1.3 4.9 3.3 6.4V21l3.1-1.7c.8.2 1.7.3 2.6.3 5 0 9-3.7 9-8.3S17 3 12 3zm1 11.1l-2.3-2.5-4.4 2.5 4.9-5.2 2.3 2.5 4.4-2.5-4.9 5.2z"></path></svg>
  </button>
  <button type="button" class="share-btn share-reddit" data-share-network="reddit" aria-label="Bagikan ke Reddit" title="Reddit">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5a1.8 1.8 0 0 0-3-.8 8.7 8.7 0 0 0-4.4-1.3l.9-3.4 2.6.6a1.3 1.3 0 1 0 .2-1l-3.1-.7a.5.5 0 0 0-.6.4l-1 4.1a8.8 8.8 0 0 0-4.5 1.3A1.8 1.8 0 1 0 5.4 14a3.9 3.9 0 0 0 0 .6c0 2.9 3 5.2 6.6 5.2s6.6-2.3 6.6-5.2c0-.2 0-.4-.1-.6a1.8 1.8 0 0 0 1.5-2.5zM9.2 14a1.1 1.1 0 1 1 0-2.2 1.1 1.1 0 0 1 0 2.2zm5.6 0a1.1 1.1 0 1 1 0-2.2 1.1 1.1 0 0 1 0 2.2zm.2 2.9c-.8.7-2.2.9-3 .9s-2.2-.2-3-.9a.5.5 0 1 1 .7-.7c.5.5 1.5.6 2.3.6s1.8-.1 2.3-.6a.5.5 0 1 1 .7.7z"></path></svg>
  </button>
  <button type="button" class="share-btn share-wa" data-share-network="wa" aria-label="Bagikan ke WhatsApp" title="WhatsApp">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a8.8 8.8 0 0 0-7.6 13.3L3 21l4.9-1.3A8.8 8.8 0 1 0 12 3zm4.8 12.2c-.2.6-1.2 1.1-1.6 1.1-.4.1-1 .1-1.6-.1-1.7-.5-3.4-1.7-4.5-3.4-.6-.8-1-1.9-.9-2.8 0-.6.4-1.1.8-1.4.2-.1.5-.2.7-.2h.5c.2 0 .4.1.5.4l.7 1.6c.1.2.1.4-.1.6l-.4.5c-.1.1-.2.3-.1.5a6.6 6.6 0 0 0 3.1 2.6c.2.1.4.1.5-.1l.6-.7c.1-.2.4-.2.6-.1l1.5.7c.2.1.3.3.3.5 0 .2 0 .5-.1.7z"></path></svg>
  </button>
  <button type="button" class="share-btn share-tg" data-share-network="tg" aria-label="Bagikan ke Telegram" title="Telegram">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 5L3 12l6.2 2.1L17 8.4l-5.7 7.1 5.6 4.1c.6.3 1.2.1 1.4-.6L21 5z"></path></svg>
  </button>
  <button type="button" class="share-btn share-copy" data-share-network="copy" aria-label="Salin tautan" title="Salin tautan">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M10 13a5 5 0 0 0 7.5.5l2.5-2.5a5 5 0 0 0-7-7L11.5 5.5"></path>
      <path d="M14 11a5 5 0 0 0-7.5-.5L4 13a5 5 0 0 0 7 7l1.5-1.5"></path>
    </svg>
  </button>
</div>
