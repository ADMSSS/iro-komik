(function () {
  'use strict';

  var cfg = window.IRO_CONFIG || {};
  cfg.baseUrl = cfg.baseUrl || '';
  cfg.csrfToken = cfg.csrfToken || '';

  function url(path) {
    var raw = String(path == null ? '' : path).trim();
    if (!raw || /[\u0000-\u001F\u007F]/.test(raw)) return '';
    if (raw === '#') return '#';
    var lower = raw.toLowerCase();
    if (
      lower.indexOf('javascript:') === 0 ||
      lower.indexOf('vbscript:') === 0 ||
      lower.indexOf('data:') === 0 ||
      raw.indexOf('//') === 0
    ) {
      return '';
    }
    if (/^https?:\/\//i.test(raw)) {
      return /^https?:\/\/[^\/\s]+/i.test(raw) ? raw : '';
    }
    var base = String(cfg.baseUrl || '').replace(/\/+$/, '');
    var clean = raw.replace(/^\/+/, '');
    return base ? base + '/' + clean : clean;
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  function toast(msg, isError) {
    var stack = document.getElementById('iroToastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'iroToastStack';
      stack.className = 'toast-stack';
      document.body.appendChild(stack);
    }
    var el = document.createElement('div');
    el.className = 'toast' + (isError ? ' is-error' : '');
    el.textContent = msg;
    stack.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('is-show'); });
    setTimeout(function () {
      el.classList.remove('is-show');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 220);
    }, 3000);
  }

  function apiFetch(endpoint, options) {
    var opts = options || {};
    var method = (opts.method || 'GET').toUpperCase();
    var headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
    var fetchOpts = { method: method, credentials: 'same-origin', headers: headers };

    if (method !== 'GET') {
      headers['X-CSRF-Token'] = cfg.csrfToken || '';
      var body = Object.assign({}, opts.body || {}, { _csrf: cfg.csrfToken || '' });
      headers['Content-Type'] = 'application/json; charset=utf-8';
      fetchOpts.body = JSON.stringify(body);
    }

    return fetch(url(endpoint), fetchOpts).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, error: 'Respons server tidak valid.' };
      }).then(function (json) {
        if (json && json.data && json.data.csrf_token) {
          cfg.csrfToken = json.data.csrf_token;
        }
        if (res.status === 401 && !opts.silentAuth) {
          openAuthModal('login');
        }
        return { status: res.status, ok: res.ok && !!json.ok, data: json.data || null, error: json.error || '' };
      });
    });
  }

  function openModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    closeDropdowns();
    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');
    var firstInput = el.querySelector('input:not([type="hidden"]), textarea, button');
    if (firstInput) setTimeout(function () { firstInput.focus(); }, 60);
  }

  function closeModal(elOrId) {
    var el = typeof elOrId === 'string' ? document.getElementById(elOrId) : elOrId;
    if (!el) return;
    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');
  }

  function openAuthModal(tab) {
    switchAuthTab(tab === 'register' ? 'register' : 'login');
    openModal('authModal');
  }

  function switchAuthTab(tab) {
    document.querySelectorAll('[data-auth-tab]').forEach(function (btn) {
      btn.classList.toggle('is-active', btn.getAttribute('data-auth-tab') === tab);
    });
    var loginForm = document.getElementById('loginForm');
    var regForm = document.getElementById('registerForm');
    if (loginForm) loginForm.hidden = tab !== 'login';
    if (regForm) regForm.hidden = tab !== 'register';
  }

  function openReportModal(comicId, chapterId) {
    if (!cfg.isLoggedIn) { openAuthModal('login'); return; }
    var form = document.getElementById('reportForm');
    if (!form) return;
    form.querySelector('[name="comic_id"]').value = comicId || '';
    var chInput = form.querySelector('[name="chapter_id"]');
    if (chInput) chInput.value = chapterId || '';
    var err = form.querySelector('.form-error');
    if (err) err.textContent = '';
    openModal('reportModal');
  }

  function closeDropdowns(except) {
    document.querySelectorAll('.dropdown-panel.is-open').forEach(function (panel) {
      if (panel !== except) {
        panel.classList.remove('is-open');
        document.querySelectorAll('[data-dropdown-toggle="' + panel.id + '"]').forEach(function (btn) {
          btn.setAttribute('aria-expanded', 'false');
        });
      }
    });
  }

  function updateUnreadDots(total) {
    var hasUnread = total > 0;
    document.querySelectorAll('[data-notif-dot]').forEach(function (dot) {
      dot.hidden = !hasUnread;
    });
    document.querySelectorAll('[data-notif-count]').forEach(function (el) {
      el.textContent = total > 0 ? String(total) : '';
    });
  }

  function loadNotifications(tab) {
    var list = document.getElementById('notifPopupList');
    if (!list) return;
    list.innerHTML = '<div class="muted" style="padding:14px;text-align:center;">Memuat notifikasi...</div>';
    apiFetch('api/notifications.php?tab=' + encodeURIComponent(tab) + '&limit=12', { silentAuth: true }).then(function (res) {
      if (!res.ok || !res.data) {
        list.innerHTML = '<div class="muted" style="padding:14px;text-align:center;">Gagal memuat notifikasi.</div>';
        return;
      }
      var counts = res.data.counts || { comic: 0, community: 0, total: 0 };
      updateUnreadDots(counts.total || 0);
      var cBadge = document.getElementById('notifComicBadge');
      var mBadge = document.getElementById('notifCommunityBadge');
      if (cBadge) cBadge.textContent = counts.comic > 0 ? ' (' + counts.comic + ')' : '';
      if (mBadge) mBadge.textContent = counts.community > 0 ? ' (' + counts.community + ')' : '';

      var items = res.data.items || [];
      if (!items.length) {
        list.innerHTML = '<div class="muted" style="padding:18px;text-align:center;">Belum ada notifikasi.</div>';
        return;
      }
      list.innerHTML = items.map(function (it) {
        var thumb = it.thumbnail_path ? '<img class="notif-thumb" src="' + esc(url(it.thumbnail_path)) + '" alt="" width="40" height="56" loading="lazy">' : '<div class="notif-thumb"></div>';
        return '<a class="notif-item' + (it.is_read ? '' : ' is-unread') + '" href="' + esc(url(it.link_url) || '#') + '"' +
          ' data-notif-id="' + esc(it.id) + '" data-notif-ann="' + (it.is_announcement ? '1' : '0') + '">' +
          thumb + '<div class="search-result-meta"><div class="search-result-title">' + esc(it.title) + '</div>' +
          '<div class="search-result-sub">' + esc(it.subtitle) + ' · ' + esc(it.time_ago || '') + '</div></div></a>';
      }).join('');
    });
  }

  function initNavbar() {
    var activeNotifTab = 'comic';
    var navbar = document.querySelector('.navbar');
    if (navbar && document.body.classList.contains('page-home')) {
      var onScroll = function () { navbar.classList.toggle('is-scrolled', window.scrollY > 8); };
      window.addEventListener('scroll', onScroll, { passive: true });
      onScroll();
    }

    document.addEventListener('click', function (ev) {
      var toggle = ev.target.closest('[data-dropdown-toggle]');
      if (toggle) {
        ev.preventDefault();
        var target = document.getElementById(toggle.getAttribute('data-dropdown-toggle'));
        if (!target) return;
        var willOpen = !target.classList.contains('is-open');
        closeDropdowns(target);
        target.classList.toggle('is-open', willOpen);
        toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (willOpen && target.id === 'notifPopup') {
          activeNotifTab = 'comic';
          document.querySelectorAll('[data-notif-tab]').forEach(function (b) {
            b.classList.toggle('is-active', b.getAttribute('data-notif-tab') === activeNotifTab);
          });
          loadNotifications(activeNotifTab);
        }
        return;
      }
      if (!ev.target.closest('.dropdown-panel') && !ev.target.closest('.nav-search')) closeDropdowns();

      var modalOpen = ev.target.closest('[data-modal-open]');
      if (modalOpen) {
        ev.preventDefault();
        var mid = modalOpen.getAttribute('data-modal-open');
        if (mid === 'authModal') openAuthModal(modalOpen.getAttribute('data-auth-mode') || 'login');
        else openModal(mid);
        return;
      }
      var modalClose = ev.target.closest('[data-modal-close]');
      if (modalClose) {
        closeModal(modalClose.closest('.modal-backdrop'));
        return;
      }
      if (ev.target.classList && ev.target.classList.contains('modal-backdrop')) {
        closeModal(ev.target);
        return;
      }
      var authTab = ev.target.closest('[data-auth-tab]');
      if (authTab) { switchAuthTab(authTab.getAttribute('data-auth-tab')); return; }

      var notifTab = ev.target.closest('[data-notif-tab]');
      if (notifTab) {
        activeNotifTab = notifTab.getAttribute('data-notif-tab') || 'comic';
        document.querySelectorAll('[data-notif-tab]').forEach(function (b) { b.classList.toggle('is-active', b === notifTab); });
        loadNotifications(activeNotifTab);
        return;
      }
      if (ev.target.closest('[data-notif-mark-all]')) {
        apiFetch('api/notifications.php', { method: 'POST', body: { action: 'mark_all_read' } }).then(function (r) {
          if (r.ok) { toast('Semua notifikasi ditandai dibaca.'); loadNotifications(activeNotifTab); }
        });
        return;
      }
      var notifLink = ev.target.closest('[data-notif-id]');
      if (notifLink) {
        apiFetch('api/notifications.php', {
          method: 'POST', silentAuth: true,
          body: { action: 'mark_one_read', notification_id: Number(notifLink.getAttribute('data-notif-id')), is_announcement: notifLink.getAttribute('data-notif-ann') === '1' }
        });
        return;
      }
      if (ev.target.closest('[data-action="logout"]')) {
        ev.preventDefault();
        apiFetch('api/auth.php', { method: 'POST', body: { action: 'logout' } }).then(function (r) {
          if (r.ok) location.reload();
        });
        return;
      }
      var reportTrigger = ev.target.closest('[data-report-comic]');
      if (reportTrigger) {
        openReportModal(reportTrigger.getAttribute('data-report-comic'), reportTrigger.getAttribute('data-report-chapter'));
        return;
      }
      if (ev.target.closest('[data-dismiss-strip]')) {
        var strip = document.querySelector('.emergency-strip');
        if (strip) strip.hidden = true;
        try { sessionStorage.setItem('iro_strip_closed', '1'); } catch (e) {}
      }
    });

    var strip = document.querySelector('.emergency-strip');
    try { if (strip && sessionStorage.getItem('iro_strip_closed') === '1') strip.hidden = true; } catch (e) {}

    document.addEventListener('keydown', function (ev) {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
        var si = document.getElementById('navSearchInput');
        if (si) { ev.preventDefault(); si.focus(); si.select(); }
      }
      if (ev.key === 'Escape') {
        closeDropdowns();
        document.querySelectorAll('.modal-backdrop.is-open').forEach(closeModal);
      }
    });
  }

  function initLiveSearch() {
    var input = document.getElementById('navSearchInput');
    var panel = document.getElementById('searchDropdown');
    if (!input || !panel) return;
    var timer = null;

    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { panel.classList.remove('is-open'); return; }
      timer = setTimeout(function () {
        apiFetch('api/search.php?q=' + encodeURIComponent(q), { silentAuth: true }).then(function (res) {
          if (!res.ok || !res.data) return;
          var items = res.data.items || [];
          var html = items.map(function (it) {
            return '<a class="search-result" href="' + esc(url(it.url)) + '">' +
              '<img src="' + esc(url(it.cover_path)) + '" alt="" width="40" height="60" loading="lazy">' +
              '<div class="search-result-meta"><div class="search-result-title">' + esc(it.title) + '</div>' +
              '<div class="search-result-sub">' + esc(it.type.toUpperCase()) +
              (it.latest_chapter_number ? ' · Ch. ' + esc(it.latest_chapter_number) : '') +
              ' · ★ ' + esc(it.display_rating) + '</div></div></a>';
          }).join('');
          if (!html) html = '<div class="muted" style="padding:10px;text-align:center;">Komik tidak ditemukan.</div>';
          html += '<a class="notif-foot" href="' + esc(url('browse.php?q=' + encodeURIComponent(q) + '&sort=best_match')) + '">Lihat semua hasil untuk &ldquo;' + esc(q) + '&rdquo;</a>';
          panel.innerHTML = html;
          panel.classList.add('is-open');
        });
      }, 250);
    });
  }

  function initForms() {
    var loginForm = document.getElementById('loginForm');
    if (loginForm) {
      loginForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var err = loginForm.querySelector('.form-error');
        err.textContent = '';
        apiFetch('api/auth.php', {
          method: 'POST', silentAuth: true,
          body: {
            action: 'login',
            identifier: loginForm.identifier.value.trim(),
            password: loginForm.password.value
          }
        }).then(function (r) {
          if (!r.ok) { err.textContent = r.error || 'Gagal masuk.'; return; }
          toast('Berhasil masuk.');
          location.reload();
        });
      });
    }

    var regForm = document.getElementById('registerForm');
    if (regForm) {
      regForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var err = regForm.querySelector('.form-error');
        err.textContent = '';
        var regBody = {
          action: 'register',
          display_name: regForm.display_name.value.trim(),
          username: regForm.username.value.trim(),
          email: regForm.email.value.trim(),
          password: regForm.password.value
        };
        if (regForm.password_confirm) regBody.password_confirm = regForm.password_confirm.value;
        apiFetch('api/auth.php', { method: 'POST', silentAuth: true, body: regBody }).then(function (r) {
          if (!r.ok) { err.textContent = r.error || 'Gagal mendaftar.'; return; }
          toast('Akun berhasil dibuat.');
          location.reload();
        });
      });
    }

    var reportForm = document.getElementById('reportForm');
    if (reportForm) {
      var det = reportForm.querySelector('[name="details"]');
      var ctr = reportForm.querySelector('[data-char-count]');
      if (det && ctr) {
        det.addEventListener('input', function () { ctr.textContent = det.value.length + '/1000'; });
      }
      reportForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var err = reportForm.querySelector('.form-error');
        err.textContent = '';
        apiFetch('api/report.php', {
          method: 'POST',
          body: {
            comic_id: Number(reportForm.comic_id.value || 0),
            chapter_id: Number(reportForm.chapter_id.value || 0) || null,
            reason: reportForm.reason.value.trim(),
            details: reportForm.details.value.trim()
          }
        }).then(function (r) {
          if (!r.ok) { err.textContent = r.error || 'Laporan gagal dikirim.'; return; }
          closeModal('reportModal');
          reportForm.reset();
          toast('Laporan terkirim. Terima kasih.');
        });
      });
    }
  }

  function initShareBars() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-share-network]');
      if (!btn) return;
      var bar = btn.closest('.share-bar');
      var net = btn.getAttribute('data-share-network');
      var shareUrl = (bar && bar.getAttribute('data-share-url')) || location.href;
      var shareTitle = (bar && bar.getAttribute('data-share-title')) || document.title;
      var comicId = Number((bar && bar.getAttribute('data-comic-id')) || 0);
      var encUrl = encodeURIComponent(shareUrl);
      var encTitle = encodeURIComponent(shareTitle);

      if (net === 'copy') {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(shareUrl).then(function () { toast('Tautan disalin.'); });
        } else {
          var tmp = document.createElement('input');
          tmp.value = shareUrl;
          document.body.appendChild(tmp);
          tmp.select();
          try { document.execCommand('copy'); toast('Tautan disalin.'); } catch (e) {}
          document.body.removeChild(tmp);
        }
      } else {
        var map = {
          fb: 'https://www.facebook.com/sharer/sharer.php?u=' + encUrl,
          x: 'https://twitter.com/intent/tweet?url=' + encUrl + '&text=' + encTitle,
          messenger: 'https://www.facebook.com/dialog/send?link=' + encUrl + '&redirect_uri=' + encUrl,
          reddit: 'https://www.reddit.com/submit?url=' + encUrl + '&title=' + encTitle,
          wa: 'https://wa.me/?text=' + encTitle + '%20' + encUrl,
          tg: 'https://t.me/share/url?url=' + encUrl + '&text=' + encTitle
        };
        if (map[net]) window.open(map[net], '_blank', 'noopener,noreferrer');
      }

      apiFetch('api/library.php', {
        method: 'POST', silentAuth: true,
        body: comicId > 0 ? { action: 'share', comic_id: comicId } : { action: 'share', scope: 'site' }
      }).then(function (r) {
        if (r.ok && r.data && bar) {
          var countEl = bar.querySelector('.share-count');
          if (countEl) countEl.textContent = String(r.data.shares_count);
        }
      });
    });
  }

  function initPopTabAd() {
    var popTab = cfg.popTab;
    if (!popTab || !popTab.enabled || !popTab.url) return;
    if (!/^https?:\/\//i.test(String(popTab.url))) return;
    if (/\/admin(\/|$)/i.test(String(location.pathname || ''))) return;

    var rawCd = Number(popTab.cooldownMinutes);
    var cooldownMin = isFinite(rawCd) ? Math.max(3, Math.min(5, rawCd)) : 4;
    var cooldownMs = cooldownMin * 60 * 1000;
    var key = 'iro_poptab_last_ts';

    document.addEventListener('click', function (ev) {
      if (ev.target.closest('button, input, select, textarea, .modal-dialog, .context-menu')) return;
      var last = 0;
      try { last = Number(localStorage.getItem(key) || 0); } catch (e) {}
      var now = Date.now();
      if (now - last < cooldownMs) return;
      try { localStorage.setItem(key, String(now)); } catch (e) {}
      window.open(popTab.url, '_blank', 'noopener,noreferrer');
    }, { capture: true });
  }

  function initBrowseFilters() {
    var form = document.querySelector('[data-auto-submit-form]');
    if (!form) return;
    var toggle = document.getElementById('browseFilterToggle');
    var drawer = document.getElementById('browseFilterDrawer');

    if (toggle && drawer) {
      toggle.addEventListener('click', function () {
        var willOpen = drawer.hidden;
        drawer.hidden = !willOpen;
        toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
      document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !drawer.hidden) {
          drawer.hidden = true;
          toggle.setAttribute('aria-expanded', 'false');
          toggle.focus();
        }
      });
    }

    function navigateClean() {
      var fd = new FormData(form);
      var params = new URLSearchParams();
      var qVal = String(fd.get('q') || '').trim();
      fd.forEach(function (val, key) {
        var s = String(val || '').trim();
        if (!s) return;
        if (key === 'view' && s === 'grid') return;
        if (key === 'match' && s === 'and') return;
        if (key === 'sort' && s === 'latest_update' && !qVal) return;
        params.append(key, s);
      });
      var qs = params.toString();
      var base = form.getAttribute('action') || location.pathname;
      location.href = qs ? (base + '?' + qs) : base;
    }

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      navigateClean();
    });

    form.addEventListener('change', function (ev) {
      var target = ev.target;
      if (!target || !target.hasAttribute('data-auto-submit')) return;
      navigateClean();
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initNavbar();
    initLiveSearch();
    initForms();
    initShareBars();
    initPopTabAd();
    initBrowseFilters();
  });

  window.IroApp = {
    config: cfg, url: url, esc: esc, toast: toast, apiFetch: apiFetch,
    openModal: openModal, closeModal: closeModal, openAuthModal: openAuthModal,
    openReportModal: openReportModal, updateUnreadDots: updateUnreadDots
  };
})();
