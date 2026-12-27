(function () {
  'use strict';

  var menuEl = null;
  var longPressTimer = null;
  var suppressNextClick = false;
  var suppressTimer = null;
  var pickerComicId = 0;

  function markSuppressClick() {
    suppressNextClick = true;
    clearTimeout(suppressTimer);
    suppressTimer = setTimeout(function () { suppressNextClick = false; }, 600);
  }

  function app() { return window.IroApp; }

  function closeMenu() {
    if (menuEl && menuEl.parentNode) menuEl.parentNode.removeChild(menuEl);
    menuEl = null;
  }

  function showCardMenu(card, clientX, clientY) {
    closeMenu();
    var comicId = Number(card.getAttribute('data-comic-id') || 0);
    var comicUrl = card.getAttribute('data-comic-url') || '';
    var comicTitle = card.getAttribute('data-comic-title') || 'Komik';
    if (!comicId) return;

    menuEl = document.createElement('div');
    menuEl.className = 'context-menu';
    menuEl.setAttribute('role', 'menu');
    menuEl.innerHTML =
      '<a class="dropdown-item" href="' + app().esc(comicUrl) + '" target="_blank" rel="noopener">Buka di tab baru</a>' +
      '<button type="button" class="dropdown-item" data-ctx="bookmark">Bookmark / Ikuti</button>' +
      '<button type="button" class="dropdown-item" data-ctx="queue-latest">Tambah chapter terbaru ke Antrean</button>' +
      '<button type="button" class="dropdown-item" data-ctx="queue-pick">Pilih Chapter Untuk Antrean...</button>';

    document.body.appendChild(menuEl);
    var rect = menuEl.getBoundingClientRect();
    var left = Math.min(window.innerWidth - rect.width - 10, Math.max(10, clientX));
    var top = Math.min(window.innerHeight - rect.height - 10, Math.max(10, clientY));
    menuEl.style.left = left + 'px';
    menuEl.style.top = top + 'px';

    menuEl.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-ctx]');
      if (!btn) return;
      var act = btn.getAttribute('data-ctx');
      closeMenu();
      if (act === 'bookmark') {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        app().apiFetch('api/library.php', {
          method: 'POST', body: { action: 'follow', comic_id: comicId, folder: 'reading' }
        }).then(function (r) {
          if (r.ok) app().toast('Ditambahkan ke folder Membaca.');
          else app().toast(r.error || 'Gagal menyimpan bookmark.', true);
        });
      } else if (act === 'queue-latest') {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        app().apiFetch('api/queue.php', {
          method: 'POST', body: { action: 'add', latest_comic_id: comicId }
        }).then(function (r) {
          if (r.ok && r.data) {
            app().toast('Antrean: +' + r.data.added + ' · sisa ' + r.data.remaining_slots + '/30');
          } else {
            app().toast(r.error || 'Gagal menambah ke antrean.', true);
          }
        });
      } else if (act === 'queue-pick') {
        openQueuePicker(comicId, comicTitle);
      }
    });
  }

  function openQueuePicker(comicId, title) {
    if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
    pickerComicId = comicId;
    var modal = document.getElementById('queuePickerModal');
    if (!modal) return;
    var titleEl = modal.querySelector('[data-queue-title]');
    var listEl = modal.querySelector('[data-queue-list]');
    var slotEl = modal.querySelector('[data-queue-slots]');
    if (titleEl) titleEl.textContent = title || 'Pilih Chapter';
    if (listEl) listEl.innerHTML = '<div class="muted" style="padding:14px;">Memuat daftar chapter...</div>';
    app().openModal('queuePickerModal');

    app().apiFetch('api/queue.php?comic_id=' + encodeURIComponent(comicId)).then(function (r) {
      if (!r.ok || !r.data) {
        if (listEl) listEl.innerHTML = '<div class="muted" style="padding:14px;">Gagal memuat chapter.</div>';
        return;
      }
      if (slotEl) slotEl.textContent = 'Sisa tempat antrean: ' + r.data.remaining_slots + ' dari ' + r.data.max_size + ' · urut dari chapter terlama';
      var chapters = r.data.chapters || [];
      if (!chapters.length) {
        listEl.innerHTML = '<div class="muted" style="padding:14px;">Belum ada chapter.</div>';
        return;
      }
      listEl.innerHTML = chapters.map(function (ch) {
        var meta = (ch.is_read ? 'Sudah dibaca' : 'Belum dibaca') + (ch.in_queue ? ' · Di antrean' : '');
        return '<label class="chapter-item' + (ch.is_read ? ' is-read' : '') + '" style="cursor:pointer;">' +
          '<span style="display:flex;align-items:center;gap:10px;min-width:0;">' +
          '<input type="checkbox" value="' + app().esc(ch.id) + '" data-unread="' + (ch.is_read ? '0' : '1') + '"' + (ch.in_queue ? ' disabled checked' : '') + '>' +
          '<span><strong>Ch. ' + app().esc(ch.chapter_label) + '</strong>' + (ch.title ? ' — ' + app().esc(ch.title) : '') + '</span></span>' +
          '<span class="muted" style="font-size:0.75rem;">' + app().esc(meta) + '</span></label>';
      }).join('');
      updatePickerCount();
    });
  }

  function updatePickerCount() {
    var modal = document.getElementById('queuePickerModal');
    if (!modal) return;
    var count = modal.querySelectorAll('[data-queue-list] input[type="checkbox"]:checked:not(:disabled)').length;
    var btn = modal.querySelector('[data-queue-submit]');
    if (btn) btn.textContent = 'Tambah ' + count + ' chapter ke Antrean';
  }

  function submitChapterIds(ids, onDone) {
    if (!ids.length) { app().toast('Pilih minimal satu chapter.', true); return; }
    app().apiFetch('api/queue.php', {
      method: 'POST', body: { action: 'add', chapter_ids: ids }
    }).then(function (r) {
      if (!r.ok || !r.data) { app().toast(r.error || 'Gagal menambah antrean.', true); return; }
      var msg = 'Ditambahkan: ' + r.data.added + ' chapter. Sisa tempat: ' + r.data.remaining_slots + '/30.';
      if (r.data.skipped_cap > 0) msg += ' (' + r.data.skipped_cap + ' dilewati karena batas 30)';
      app().toast(msg);
      if (typeof onDone === 'function') onDone(r.data);
    });
  }

  function initBatchChapterMode() {
    var chapterSection = document.getElementById('tabChapters');
    if (!chapterSection) return;

    function syncInlineCount() {
      var checked = chapterSection.querySelectorAll('.chapter-check:checked');
      chapterSection.querySelectorAll('.chapter-item').forEach(function (item) {
        var cb = item.querySelector('.chapter-check');
        item.classList.toggle('is-selected', !!(cb && cb.checked));
      });
      var btn = chapterSection.querySelector('[data-batch-submit]');
      if (btn) btn.textContent = 'Tambah ' + checked.length + ' chapter ke Antrean';
    }

    document.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-batch-toggle]')) {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        var active = chapterSection.classList.toggle('is-select-mode');
        var bar = chapterSection.querySelector('.queue-toolbar');
        if (bar) bar.hidden = !active;
        syncInlineCount();
        return;
      }
      if (ev.target.closest('[data-batch-unread]')) {
        chapterSection.querySelectorAll('.chapter-item:not(.is-read) .chapter-check').forEach(function (cb) { cb.checked = true; });
        syncInlineCount();
        return;
      }
      if (ev.target.closest('[data-batch-clear]')) {
        chapterSection.querySelectorAll('.chapter-check').forEach(function (cb) { cb.checked = false; });
        syncInlineCount();
        return;
      }
      if (ev.target.closest('[data-batch-submit]')) {
        var ids = Array.prototype.map.call(chapterSection.querySelectorAll('.chapter-check:checked'), function (cb) { return Number(cb.value); });
        submitChapterIds(ids, function (data) {
          chapterSection.classList.remove('is-select-mode');
          var bar = chapterSection.querySelector('.queue-toolbar');
          if (bar) bar.hidden = true;
          var info = chapterSection.querySelector('[data-inline-slots]');
          if (info) info.textContent = 'Sisa tempat antrean: ' + data.remaining_slots + ' dari 30';
        });
      }
    });
    chapterSection.addEventListener('change', function (ev) {
      if (ev.target.classList.contains('chapter-check')) syncInlineCount();
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('click', function (ev) {
      if (menuEl && !menuEl.contains(ev.target)) closeMenu();
      var modal = document.getElementById('queuePickerModal');
      if (!modal) return;
      if (ev.target.closest('[data-queue-select-unread]')) {
        modal.querySelectorAll('[data-queue-list] input[data-unread="1"]:not(:disabled)').forEach(function (cb) { cb.checked = true; });
        updatePickerCount();
      } else if (ev.target.closest('[data-queue-reset]')) {
        modal.querySelectorAll('[data-queue-list] input[type="checkbox"]:not(:disabled)').forEach(function (cb) { cb.checked = false; });
        updatePickerCount();
      } else if (ev.target.closest('[data-queue-submit]')) {
        var ids = Array.prototype.map.call(modal.querySelectorAll('[data-queue-list] input[type="checkbox"]:checked:not(:disabled)'), function (cb) { return Number(cb.value); });
        submitChapterIds(ids, function () { app().closeModal('queuePickerModal'); });
      }
    });

    document.addEventListener('change', function (ev) {
      if (ev.target.closest('#queuePickerModal [data-queue-list]')) updatePickerCount();
    });

    document.addEventListener('contextmenu', function (ev) {
      var card = ev.target.closest('.comic-card');
      if (card) {
        ev.preventDefault();
        showCardMenu(card, ev.clientX, ev.clientY);
        return;
      }
      var chItem = ev.target.closest('#tabChapters .chapter-item');
      if (chItem) {
        ev.preventDefault();
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        var sec = document.getElementById('tabChapters');
        sec.classList.add('is-select-mode');
        var bar = sec.querySelector('.queue-toolbar');
        if (bar) bar.hidden = false;
        var cb = chItem.querySelector('.chapter-check');
        if (cb) { cb.checked = true; cb.dispatchEvent(new Event('change', { bubbles: true })); }
      }
    });

    document.addEventListener('click', function (ev) {
      if (suppressNextClick) {
        suppressNextClick = false;
        clearTimeout(suppressTimer);
        ev.preventDefault();
        ev.stopPropagation();
        return;
      }
    }, true);

    document.addEventListener('touchstart', function (ev) {
      clearTimeout(longPressTimer);
      if (ev.touches.length !== 1) return;
      var t = ev.touches[0];
      var card = ev.target.closest('.comic-card');
      if (card) {
        longPressTimer = setTimeout(function () {
          markSuppressClick();
          showCardMenu(card, t.clientX, t.clientY);
        }, 500);
        return;
      }
      var chItem = ev.target.closest('#tabChapters .chapter-item');
      if (chItem) {
        longPressTimer = setTimeout(function () {
          markSuppressClick();
          if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
          var sec = document.getElementById('tabChapters');
          if (!sec) return;
          sec.classList.add('is-select-mode');
          var bar = sec.querySelector('.queue-toolbar');
          if (bar) bar.hidden = false;
          var cb = chItem.querySelector('.chapter-check');
          if (cb) { cb.checked = true; cb.dispatchEvent(new Event('change', { bubbles: true })); }
        }, 500);
      }
    }, { passive: true });
    document.addEventListener('touchmove', function () { clearTimeout(longPressTimer); }, { passive: true });
    document.addEventListener('touchend', function () { clearTimeout(longPressTimer); }, { passive: true });
    document.addEventListener('touchcancel', function () { clearTimeout(longPressTimer); }, { passive: true });
    document.addEventListener('scroll', closeMenu, { passive: true });

    initBatchChapterMode();
  });

  window.IroQueue = { openPicker: openQueuePicker, closeMenu: closeMenu };
})();
