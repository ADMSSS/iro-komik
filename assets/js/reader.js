(function () {
  'use strict';

  function app() { return window.IroApp; }

  document.addEventListener('DOMContentLoaded', function () {
    var canvas = document.getElementById('readerCanvas');
    if (!canvas) return;

    var pages = Array.prototype.slice.call(canvas.querySelectorAll('.reader-page'));
    var comicId = Number(canvas.getAttribute('data-comic-id') || 0);
    var chapterId = Number(canvas.getAttribute('data-chapter-id') || 0);
    var isQueueMode = canvas.getAttribute('data-queue-mode') === '1';
    var mode = 'long';
    var currentPage = 0;

    try { mode = localStorage.getItem('iro_reader_mode') || 'long'; } catch (e) {}
    var savedWidth = 'is-fit';
    try { savedWidth = localStorage.getItem('iro_reader_width') || 'is-fit'; } catch (e) {}

    function saveProgress(pageNum, completed) {
      if (!app().config.isLoggedIn || !comicId || !chapterId) return;
      app().apiFetch('api/library.php', {
        method: 'POST', silentAuth: true,
        body: { action: 'read_progress', comic_id: comicId, chapter_id: chapterId, last_page: pageNum, completed: !!completed }
      });
    }

    function applyWidth(cls) {
      canvas.classList.remove('is-fit', 'is-medium', 'is-full');
      canvas.classList.add(cls);
      try { localStorage.setItem('iro_reader_width', cls); } catch (e) {}
      document.querySelectorAll('[data-reader-width]').forEach(function (btn) {
        btn.classList.toggle('is-active', btn.getAttribute('data-reader-width') === cls);
      });
    }

    function showPage(index) {
      if (!pages.length) return;
      currentPage = Math.max(0, Math.min(pages.length - 1, index));
      pages.forEach(function (img, idx) { img.classList.toggle('is-current', idx === currentPage); });
      var indicator = document.getElementById('readerPageIndicator');
      if (indicator) indicator.textContent = (currentPage + 1) + ' / ' + pages.length;
      window.scrollTo({ top: 0, behavior: 'auto' });
      saveProgress(currentPage + 1, currentPage === pages.length - 1);
    }

    function applyMode(nextMode) {
      mode = nextMode === 'paged' ? 'paged' : 'long';
      canvas.classList.toggle('is-paged', mode === 'paged');
      try { localStorage.setItem('iro_reader_mode', mode); } catch (e) {}
      document.querySelectorAll('[data-reader-mode]').forEach(function (btn) {
        btn.classList.toggle('is-active', btn.getAttribute('data-reader-mode') === mode);
      });
      var indicator = document.getElementById('readerPageIndicator');
      if (indicator) indicator.hidden = mode !== 'paged';
      if (mode === 'paged') showPage(currentPage);
    }

    applyWidth(savedWidth);
    applyMode(mode);
    saveProgress(1, pages.length <= 1);

    document.addEventListener('click', function (ev) {
      var mBtn = ev.target.closest('[data-reader-mode]');
      if (mBtn) { applyMode(mBtn.getAttribute('data-reader-mode')); return; }

      var wBtn = ev.target.closest('[data-reader-width]');
      if (wBtn) { applyWidth(wBtn.getAttribute('data-reader-width')); return; }

      var qNext = ev.target.closest('[data-queue-next]');
      if (qNext && isQueueMode) {
        ev.preventDefault();
        app().apiFetch('api/queue.php', {
          method: 'POST', body: { action: 'next', current_chapter_id: chapterId }
        }).then(function (r) {
          if (r.ok && r.data && r.data.next_url) location.href = app().url(r.data.next_url);
          else location.href = app().url('user.php?tab=queue');
        });
      }
    });

    canvas.addEventListener('click', function (ev) {
      if (mode !== 'paged') return;
      var rect = canvas.getBoundingClientRect();
      var x = ev.clientX - rect.left;
      if (x < rect.width * 0.35) showPage(currentPage - 1);
      else showPage(currentPage + 1);
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.target.tagName === 'INPUT' || ev.target.tagName === 'TEXTAREA' || ev.target.tagName === 'SELECT') return;
      if (mode === 'paged') {
        if (ev.key === 'ArrowRight') showPage(currentPage + 1);
        else if (ev.key === 'ArrowLeft') showPage(currentPage - 1);
      }
    });

    var chSelect = document.getElementById('readerChapterSelect');
    if (chSelect) {
      chSelect.addEventListener('change', function () {
        if (chSelect.value) location.href = chSelect.value;
      });
    }

    var markedComplete = false;
    window.addEventListener('scroll', function () {
      if (mode !== 'long' || markedComplete) return;
      if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 160) {
        markedComplete = true;
        saveProgress(pages.length || 1, true);
      }
    }, { passive: true });
  });
})();
