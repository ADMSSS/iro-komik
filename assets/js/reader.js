(function () {
  'use strict';

  var STORAGE_KEY = 'iro_reader_settings_v2';
  var DEFAULTS = {
    mode: 'long',
    fit: 'fit-width',
    pageWidth: 100,
    maxWidth: 920,
    maxHeight: 92,
    gap: 8,
    bg: 'default',
    autoSpeed: 3,
    hideOnScroll: true,
    showPageNumbers: true,
    preloadNext: true
  };

  function app() { return window.IroApp; }

  function loadSettings() {
    var s = Object.assign({}, DEFAULTS);
    try {
      var raw = localStorage.getItem(STORAGE_KEY);
      if (raw) {
        var parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
          Object.keys(DEFAULTS).forEach(function (k) {
            if (parsed[k] !== undefined) s[k] = parsed[k];
          });
        }
      } else {
        var legacyMode = localStorage.getItem('iro_reader_mode');
        if (legacyMode === 'paged' || legacyMode === 'long' || legacyMode === 'webtoon') s.mode = legacyMode;
      }
    } catch (e) {}

    if (['long', 'webtoon', 'paged'].indexOf(s.mode) < 0) s.mode = 'long';
    if (['fit-width', 'fit-height', 'original'].indexOf(s.fit) < 0) s.fit = 'fit-width';
    if (['default', 'black', 'gray', 'white'].indexOf(s.bg) < 0) s.bg = 'default';
    s.pageWidth = Math.max(30, Math.min(100, Number(s.pageWidth) || 100));
    s.maxWidth = Math.max(480, Math.min(1600, Number(s.maxWidth) || 920));
    s.maxHeight = Math.max(50, Math.min(100, Number(s.maxHeight) || 92));
    s.gap = Math.max(0, Math.min(32, Number(s.gap) || 0));
    s.autoSpeed = Math.max(1, Math.min(10, Number(s.autoSpeed) || 3));
    s.hideOnScroll = !!s.hideOnScroll;
    s.showPageNumbers = !!s.showPageNumbers;
    s.preloadNext = !!s.preloadNext;
    return s;
  }

  function saveSettings(s) {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(s)); } catch (e) {}
  }

  document.addEventListener('DOMContentLoaded', function () {
    var canvas = document.getElementById('readerCanvas');
    if (!canvas) return;

    var pageWraps = Array.prototype.slice.call(canvas.querySelectorAll('.reader-page-wrap'));
    var pageImgs = Array.prototype.slice.call(canvas.querySelectorAll('.reader-page'));
    var comicId = Number(canvas.getAttribute('data-comic-id') || 0);
    var chapterId = Number(canvas.getAttribute('data-chapter-id') || 0);
    var isQueueMode = canvas.getAttribute('data-queue-mode') === '1';

    var dock = document.getElementById('readerDock');
    var pager = document.getElementById('readerPager');
    var prevPageBtn = document.getElementById('readerPrevPage');
    var nextPageBtn = document.getElementById('readerNextPage');
    var pageIndicator = document.getElementById('readerPageIndicator');

    var chaptersBtn = document.getElementById('readerChaptersBtn');
    var chapterModal = document.getElementById('readerChapterModal');
    var chapterSearch = document.getElementById('readerChapterSearch');
    var chapterItems = Array.prototype.slice.call(document.querySelectorAll('.reader-chapter-item'));
    var chapterEmpty = document.getElementById('readerChapterEmpty');

    var settingsBtn = document.getElementById('readerSettingsBtn');
    var settingsPanel = document.getElementById('readerSettingsPanel');
    var widthControls = document.getElementById('readerWidthControls');
    var heightControls = document.getElementById('readerHeightControls');
    var gapControls = document.getElementById('readerGapControls');

    var pageWidthRange = document.getElementById('readerPageWidthRange');
    var pageWidthVal = document.getElementById('readerPageWidthVal');
    var maxWidthRange = document.getElementById('readerMaxWidthRange');
    var maxWidthVal = document.getElementById('readerMaxWidthVal');
    var maxHeightRange = document.getElementById('readerMaxHeightRange');
    var maxHeightVal = document.getElementById('readerMaxHeightVal');
    var pageGapRange = document.getElementById('readerPageGapRange');
    var pageGapVal = document.getElementById('readerPageGapVal');
    var autoSpeedRange = document.getElementById('readerAutoSpeedRange');
    var autoSpeedVal = document.getElementById('readerAutoSpeedVal');

    var prefHide = document.getElementById('readerPrefHideControls');
    var prefNums = document.getElementById('readerPrefPageNumbers');
    var prefPreload = document.getElementById('readerPrefPreload');

    var autoBtn = document.getElementById('readerAutoScrollBtn');
    var autoLabel = document.getElementById('readerAutoScrollLabel');
    var scrollTopBtn = document.getElementById('readerScrollTopBtn');
    var scrollBottomBtn = document.getElementById('readerScrollBottomBtn');

    var stage = canvas.closest('.reader-stage') || canvas;
    var settings = loadSettings();
    var currentPage = 0;
    var preloadedSet = {};
    var autoRaf = null;
    var autoLastTs = 0;
    var markedComplete = false;
    var manualHidden = false;
    var lastScrollY = window.scrollY || 0;

    function saveProgress(pageNum, completed) {
      if (!app() || !app().config || !app().config.isLoggedIn || !comicId || !chapterId) return;
      app().apiFetch('api/library.php', {
        method: 'POST', silentAuth: true,
        body: { action: 'read_progress', comic_id: comicId, chapter_id: chapterId, last_page: pageNum, completed: !!completed }
      });
    }

    function preloadAhead(fromIdx) {
      if (!settings.preloadNext || !pageImgs.length) return;
      var end = Math.min(pageImgs.length - 1, fromIdx + 3);
      for (var i = Math.max(0, fromIdx); i <= end; i++) {
        if (preloadedSet[i]) continue;
        preloadedSet[i] = true;
        var img = pageImgs[i];
        img.setAttribute('loading', 'eager');
        if (img.src && !img.complete) {
          var pre = new Image();
          pre.src = img.src;
        }
      }
    }

    function setControlsVisible(visible) {
      if (dock) {
        if (!visible && document.activeElement && dock.contains(document.activeElement)) {
          document.activeElement.blur();
        }
        dock.classList.toggle('is-hidden', !visible);
        dock.setAttribute('aria-hidden', visible ? 'false' : 'true');
      }
      if (pager) {
        if (!visible && document.activeElement && pager.contains(document.activeElement)) {
          document.activeElement.blur();
        }
        pager.classList.toggle('is-hidden', !visible);
        pager.setAttribute('aria-hidden', visible ? 'false' : 'true');
      }
    }

    function stopAutoScroll() {
      if (autoRaf !== null) {
        cancelAnimationFrame(autoRaf);
        autoRaf = null;
      }
      autoLastTs = 0;
      if (autoBtn) {
        autoBtn.classList.remove('is-active');
        autoBtn.setAttribute('aria-pressed', 'false');
        var playIco = autoBtn.querySelector('.icon-play');
        var pauseIco = autoBtn.querySelector('.icon-pause');
        if (playIco) playIco.hidden = false;
        if (pauseIco) pauseIco.hidden = true;
      }
      if (autoLabel) autoLabel.textContent = 'Auto-scroll';
    }

    function startAutoScroll() {
      if (settings.mode === 'paged') {
        if (app() && app().toast) app().toast('Auto-scroll aktif di mode Long strip atau Webtoon.');
        return;
      }
      if (autoRaf !== null) return;
      if (autoBtn) {
        autoBtn.classList.add('is-active');
        autoBtn.setAttribute('aria-pressed', 'true');
        var playIco = autoBtn.querySelector('.icon-play');
        var pauseIco = autoBtn.querySelector('.icon-pause');
        if (playIco) playIco.hidden = true;
        if (pauseIco) pauseIco.hidden = false;
      }
      if (autoLabel) autoLabel.textContent = 'Pause';

      function tick(ts) {
        if (!autoLastTs) autoLastTs = ts;
        var dt = Math.min(0.1, (ts - autoLastTs) / 1000);
        autoLastTs = ts;
        var pxPerSec = 25 + settings.autoSpeed * 22;
        window.scrollBy(0, pxPerSec * dt);
        if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 4) {
          stopAutoScroll();
          return;
        }
        autoRaf = requestAnimationFrame(tick);
      }
      autoRaf = requestAnimationFrame(tick);
    }

    function isAnyPanelOpen() {
      var chOpen = chapterModal && chapterModal.classList.contains('is-open');
      var stOpen = settingsPanel && !settingsPanel.hidden;
      return !!(chOpen || stOpen);
    }

    function closeChapterModal() {
      if (!chapterModal) return;
      chapterModal.classList.remove('is-open');
      chapterModal.setAttribute('aria-hidden', 'true');
      if (chaptersBtn) {
        chaptersBtn.classList.remove('is-active');
        chaptersBtn.setAttribute('aria-expanded', 'false');
      }
    }

    function openChapterModal() {
      closeSettingsPanel();
      stopAutoScroll();
      if (!chapterModal) return;
      chapterModal.classList.add('is-open');
      chapterModal.setAttribute('aria-hidden', 'false');
      if (chaptersBtn) {
        chaptersBtn.classList.add('is-active');
        chaptersBtn.setAttribute('aria-expanded', 'true');
      }
      manualHidden = false;
      setControlsVisible(true);
      if (chapterSearch) {
        chapterSearch.value = '';
        filterChapters('');
        setTimeout(function () { chapterSearch.focus(); }, 40);
      }
      var curItem = chapterModal.querySelector('.reader-chapter-item.is-current');
      if (curItem && typeof curItem.scrollIntoView === 'function') {
        curItem.scrollIntoView({ block: 'center', behavior: 'auto' });
      }
    }

    function closeSettingsPanel() {
      if (!settingsPanel) return;
      settingsPanel.hidden = true;
      if (settingsBtn) {
        settingsBtn.classList.remove('is-active');
        settingsBtn.setAttribute('aria-expanded', 'false');
      }
    }

    function toggleSettingsPanel() {
      closeChapterModal();
      if (!settingsPanel) return;
      var willOpen = settingsPanel.hidden;
      settingsPanel.hidden = !willOpen;
      if (settingsBtn) {
        settingsBtn.classList.toggle('is-active', willOpen);
        settingsBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      }
      if (willOpen) {
        manualHidden = false;
        setControlsVisible(true);
      }
    }

    function filterChapters(query) {
      var q = String(query || '').trim().toLowerCase();
      var shown = 0;
      chapterItems.forEach(function (item) {
        var hay = item.getAttribute('data-chapter-search') || '';
        var match = q === '' || hay.indexOf(q) >= 0;
        item.hidden = !match;
        if (match) shown++;
      });
      if (chapterEmpty) chapterEmpty.hidden = shown > 0;
    }

    function showPage(index, shouldScroll) {
      if (!pageWraps.length) return;
      currentPage = Math.max(0, Math.min(pageWraps.length - 1, index));
      pageWraps.forEach(function (wrap, idx) {
        wrap.classList.toggle('is-current', idx === currentPage);
      });
      if (pageIndicator) pageIndicator.textContent = 'Hal. ' + (currentPage + 1) + ' / ' + pageWraps.length;
      if (prevPageBtn) prevPageBtn.disabled = currentPage <= 0;
      if (nextPageBtn) nextPageBtn.disabled = currentPage >= pageWraps.length - 1;
      preloadAhead(currentPage);
      if (shouldScroll) window.scrollTo({ top: 0, behavior: 'auto' });
      saveProgress(currentPage + 1, currentPage === pageWraps.length - 1);
    }

    function applyAllSettings() {
      canvas.classList.remove(
        'mode-long', 'mode-webtoon', 'mode-paged',
        'fit-width', 'fit-height', 'fit-original',
        'bg-default', 'bg-black', 'bg-gray', 'bg-white'
      );
      canvas.classList.add('mode-' + settings.mode);
      canvas.classList.add(settings.fit === 'original' ? 'fit-original' : settings.fit);
      canvas.classList.add('bg-' + settings.bg);
      canvas.classList.toggle('show-page-numbers', settings.showPageNumbers);

      var effectiveGap = settings.mode === 'webtoon' ? 0 : settings.gap;
      canvas.style.setProperty('--reader-page-width', settings.pageWidth + '%');
      canvas.style.setProperty('--reader-max-width', settings.maxWidth + 'px');
      canvas.style.setProperty('--reader-max-height', settings.maxHeight + 'vh');
      canvas.style.setProperty('--reader-gap', effectiveGap + 'px');

      document.querySelectorAll('[data-reader-mode]').forEach(function (b) {
        b.classList.toggle('is-active', b.getAttribute('data-reader-mode') === settings.mode);
      });
      document.querySelectorAll('[data-reader-fit]').forEach(function (b) {
        b.classList.toggle('is-active', b.getAttribute('data-reader-fit') === settings.fit);
      });
      document.querySelectorAll('[data-reader-bg]').forEach(function (b) {
        b.classList.toggle('is-active', b.getAttribute('data-reader-bg') === settings.bg);
      });

      if (widthControls) widthControls.hidden = settings.fit !== 'fit-width';
      if (heightControls) heightControls.hidden = settings.fit !== 'fit-height';
      if (gapControls) {
        gapControls.classList.toggle('is-disabled', settings.mode === 'webtoon');
      }

      if (pageWidthRange) pageWidthRange.value = String(settings.pageWidth);
      if (pageWidthVal) pageWidthVal.textContent = settings.pageWidth + '%';
      if (maxWidthRange) maxWidthRange.value = String(settings.maxWidth);
      if (maxWidthVal) maxWidthVal.textContent = settings.maxWidth + ' px';
      if (maxHeightRange) maxHeightRange.value = String(settings.maxHeight);
      if (maxHeightVal) maxHeightVal.textContent = settings.maxHeight + ' vh';
      if (pageGapRange) pageGapRange.value = String(settings.gap);
      if (pageGapVal) pageGapVal.textContent = settings.mode === 'webtoon' ? '0 px (Webtoon)' : (settings.gap + ' px');
      if (autoSpeedRange) autoSpeedRange.value = String(settings.autoSpeed);
      if (autoSpeedVal) autoSpeedVal.textContent = settings.autoSpeed + 'x';

      if (prefHide) prefHide.checked = settings.hideOnScroll;
      if (prefNums) prefNums.checked = settings.showPageNumbers;
      if (prefPreload) prefPreload.checked = settings.preloadNext;

      if (pager) pager.hidden = settings.mode !== 'paged';
      if (settings.mode === 'paged') {
        stopAutoScroll();
        showPage(currentPage, false);
      } else {
        preloadAhead(0);
      }
      if (!settings.hideOnScroll && !manualHidden) setControlsVisible(true);

      saveSettings(settings);
    }

    applyAllSettings();
    saveProgress(1, pageWraps.length <= 1);

    if (chaptersBtn) {
      chaptersBtn.addEventListener('click', function () {
        if (chapterModal && chapterModal.classList.contains('is-open')) closeChapterModal();
        else openChapterModal();
      });
    }
    if (settingsBtn) {
      settingsBtn.addEventListener('click', toggleSettingsPanel);
    }
    if (autoBtn) {
      autoBtn.addEventListener('click', function () {
        if (autoRaf !== null) stopAutoScroll();
        else startAutoScroll();
      });
    }
    if (scrollTopBtn) {
      scrollTopBtn.addEventListener('click', function () {
        stopAutoScroll();
        window.scrollTo({ top: 0, behavior: 'smooth' });
      });
    }
    if (scrollBottomBtn) {
      scrollBottomBtn.addEventListener('click', function () {
        stopAutoScroll();
        var anchor = document.getElementById('readerBottomAnchor');
        if (anchor) anchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
        else window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });
      });
    }
    if (prevPageBtn) prevPageBtn.addEventListener('click', function () { showPage(currentPage - 1, true); });
    if (nextPageBtn) nextPageBtn.addEventListener('click', function () { showPage(currentPage + 1, true); });
    if (chapterSearch) {
      chapterSearch.addEventListener('input', function () { filterChapters(chapterSearch.value); });
    }
    if (chapterModal) {
      chapterModal.addEventListener('click', function (ev) {
        if (ev.target === chapterModal) closeChapterModal();
      });
    }

    document.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-reader-close]')) {
        closeChapterModal();
        closeSettingsPanel();
        return;
      }

      var mBtn = ev.target.closest('[data-reader-mode]');
      if (mBtn) { settings.mode = mBtn.getAttribute('data-reader-mode') || 'long'; applyAllSettings(); return; }

      var fBtn = ev.target.closest('[data-reader-fit]');
      if (fBtn) { settings.fit = fBtn.getAttribute('data-reader-fit') || 'fit-width'; applyAllSettings(); return; }

      var bgBtn = ev.target.closest('[data-reader-bg]');
      if (bgBtn) { settings.bg = bgBtn.getAttribute('data-reader-bg') || 'default'; applyAllSettings(); return; }

      var qNext = ev.target.closest('[data-queue-next]');
      if (qNext && isQueueMode) {
        ev.preventDefault();
        app().apiFetch('api/queue.php', {
          method: 'POST', body: { action: 'next', current_chapter_id: chapterId }
        }).then(function (r) {
          if (r.ok && r.data && r.data.next_url) location.href = app().url(r.data.next_url);
          else location.href = app().url('user.php?tab=queue');
        });
        return;
      }

      if (settingsPanel && !settingsPanel.hidden) {
        if (!ev.target.closest('#readerSettingsPanel') && !ev.target.closest('#readerSettingsBtn')) {
          closeSettingsPanel();
        }
      }
    });

    if (pageWidthRange) pageWidthRange.addEventListener('input', function () { settings.pageWidth = Number(pageWidthRange.value); applyAllSettings(); });
    if (maxWidthRange) maxWidthRange.addEventListener('input', function () { settings.maxWidth = Number(maxWidthRange.value); applyAllSettings(); });
    if (maxHeightRange) maxHeightRange.addEventListener('input', function () { settings.maxHeight = Number(maxHeightRange.value); applyAllSettings(); });
    if (pageGapRange) pageGapRange.addEventListener('input', function () { settings.gap = Number(pageGapRange.value); applyAllSettings(); });
    if (autoSpeedRange) autoSpeedRange.addEventListener('input', function () { settings.autoSpeed = Number(autoSpeedRange.value); applyAllSettings(); });

    if (prefHide) {
      prefHide.addEventListener('change', function () {
        settings.hideOnScroll = prefHide.checked;
        if (!settings.hideOnScroll) manualHidden = false;
        applyAllSettings();
      });
    }
    if (prefNums) prefNums.addEventListener('change', function () { settings.showPageNumbers = prefNums.checked; applyAllSettings(); });
    if (prefPreload) prefPreload.addEventListener('change', function () { settings.preloadNext = prefPreload.checked; applyAllSettings(); });

    // Stage click: paged left/right edges flip page, middle or scroll-mode click toggles controls
    stage.addEventListener('click', function (ev) {
      if (isAnyPanelOpen()) return;
      if (ev.target.closest('a, button, input, select, textarea, label')) return;
      var sel = window.getSelection ? String(window.getSelection()) : '';
      if (sel.trim() !== '') return;

      if (settings.mode === 'paged') {
        var rect = stage.getBoundingClientRect();
        var x = ev.clientX - rect.left;
        if (x < rect.width * 0.25) {
          showPage(currentPage - 1, true);
          return;
        }
        if (x > rect.width * 0.75) {
          showPage(currentPage + 1, true);
          return;
        }
      }

      if (dock) {
        var willShow = dock.classList.contains('is-hidden');
        manualHidden = !willShow;
        setControlsVisible(willShow);
      }
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') {
        closeChapterModal();
        closeSettingsPanel();
        return;
      }
      if (ev.target.tagName === 'INPUT' || ev.target.tagName === 'TEXTAREA' || ev.target.tagName === 'SELECT') return;
      if (settings.mode === 'paged') {
        if (ev.key === 'ArrowRight') showPage(currentPage + 1, true);
        else if (ev.key === 'ArrowLeft') showPage(currentPage - 1, true);
      }
    });

    var chSelect = document.getElementById('readerChapterSelect');
    if (chSelect) {
      chSelect.addEventListener('change', function () {
        if (chSelect.value) location.href = chSelect.value;
      });
    }

    // Scroll listener: auto-hide controls, preload next pages, mark chapter complete at end
    window.addEventListener('scroll', function () {
      var y = window.scrollY || 0;
      var delta = y - lastScrollY;

      if (settings.hideOnScroll && !manualHidden && !isAnyPanelOpen()) {
        if (y > 120 && delta > 10) setControlsVisible(false);
        else if (delta < -8 || y <= 80) setControlsVisible(true);
      }
      lastScrollY = y;

      if (settings.mode !== 'paged') {
        if (settings.preloadNext && pageWraps.length) {
          var vpMid = window.innerHeight * 0.5;
          for (var i = 0; i < pageWraps.length; i++) {
            var r = pageWraps[i].getBoundingClientRect();
            if (r.top <= vpMid && r.bottom >= 0) {
              preloadAhead(i);
              break;
            }
          }
        }
        if (!markedComplete && y + window.innerHeight >= document.documentElement.scrollHeight - 160) {
          markedComplete = true;
          saveProgress(pageWraps.length || 1, true);
        }
      }
    }, { passive: true });
  });
})();
