(function () {
  'use strict';

  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function initConfirmForms() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-confirm]');
      if (!btn) return;
      var msg = btn.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
      if (!window.confirm(msg)) ev.preventDefault();
    });
  }

  function initSidebarToggle() {
    var btn = qs('[data-admin-menu]');
    var sidebar = qs('#adminSidebar');
    var backdrop = qs('#adminSidebarBackdrop');
    var closeBtn = qs('[data-admin-menu-close]');
    if (!btn || !sidebar) return;

    function setOpen(open, restoreFocus) {
      sidebar.classList.toggle('is-open', open);
      if (backdrop) backdrop.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open && closeBtn) {
        setTimeout(function () { closeBtn.focus(); }, 30);
      } else if (!open && restoreFocus) {
        btn.focus();
      }
    }

    btn.addEventListener('click', function () {
      setOpen(!sidebar.classList.contains('is-open'), false);
    });
    if (closeBtn) {
      closeBtn.addEventListener('click', function () { setOpen(false, true); });
    }
    if (backdrop) {
      backdrop.addEventListener('click', function () { setOpen(false, true); });
    }
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && sidebar.classList.contains('is-open')) {
        setOpen(false, true);
      }
    });
  }

  function initTabs() {
    qsa('[data-tab-group]').forEach(function (group) {
      var btns = qsa('[data-tab-target]', group);
      var panes = qsa('[data-tab-pane]', group);
      btns.forEach(function (btn) {
        btn.addEventListener('click', function () {
          var target = btn.getAttribute('data-tab-target');
          btns.forEach(function (b) {
            var active = b === btn;
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-selected', active ? 'true' : 'false');
          });
          panes.forEach(function (p) {
            p.hidden = p.getAttribute('data-tab-pane') !== target;
          });
          var modeInput = qs('#uploadModeInput');
          if (modeInput && target) modeInput.value = target;
        });
      });
    });
  }

  function initChapterUploader() {
    var zone = qs('#chapterDropzone');
    var input = qs('#chapterFilesInput');
    var preview = qs('#chapterPreviewGrid');
    var sortBtn = qs('#chapterNatSortBtn');
    var form = qs('#chapterUploadForm');
    if (!zone || !input || !preview) return;

    var files = [];
    var dragIndex = -1;

    function syncInput() {
      if (typeof DataTransfer === 'undefined') return;
      var dt = new DataTransfer();
      files.forEach(function (f) { dt.items.add(f); });
      input.files = dt.files;
    }

    function render() {
      preview.innerHTML = '';
      files.forEach(function (file, idx) {
        var card = document.createElement('div');
        card.className = 'preview-item';
        card.draggable = true;
        var img = document.createElement('img');
        img.alt = file.name;
        img.src = URL.createObjectURL(file);
        img.addEventListener('load', function () { URL.revokeObjectURL(img.src); });
        var meta = document.createElement('div');
        meta.className = 'preview-meta';
        var label = document.createElement('span');
        label.textContent = (idx + 1) + '. ' + file.name.slice(0, 14);
        var rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'btn btn-ghost btn-sm';
        rm.textContent = '×';
        rm.setAttribute('aria-label', 'Hapus ' + file.name);
        rm.addEventListener('click', function () {
          files.splice(idx, 1);
          syncInput();
          render();
        });
        meta.appendChild(label);
        meta.appendChild(rm);
        card.appendChild(img);
        card.appendChild(meta);
        card.addEventListener('dragstart', function () { dragIndex = idx; });
        card.addEventListener('dragover', function (e) { e.preventDefault(); });
        card.addEventListener('drop', function (e) {
          e.preventDefault();
          if (dragIndex < 0 || dragIndex === idx) return;
          var moved = files.splice(dragIndex, 1)[0];
          files.splice(idx, 0, moved);
          dragIndex = -1;
          syncInput();
          render();
        });
        preview.appendChild(card);
      });
    }

    function addFiles(list) {
      var wasEmpty = files.length === 0;
      Array.prototype.slice.call(list || []).forEach(function (f) {
        if (/image\/(jpeg|png|webp)/.test(f.type) || /\.(jpe?g|png|webp)$/i.test(f.name)) {
          files.push(f);
        }
      });
      if (wasEmpty) {
        files.sort(function (a, b) {
          return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
        });
      }
      syncInput();
      render();
    }

    input.addEventListener('change', function () {
      files = [];
      addFiles(input.files);
    });
    zone.addEventListener('dragover', function (e) {
      e.preventDefault();
      zone.classList.add('is-dragover');
    });
    zone.addEventListener('dragleave', function () { zone.classList.remove('is-dragover'); });
    zone.addEventListener('drop', function (e) {
      e.preventDefault();
      zone.classList.remove('is-dragover');
      addFiles(e.dataTransfer ? e.dataTransfer.files : []);
    });
    if (sortBtn) {
      sortBtn.addEventListener('click', function () {
        files.sort(function (a, b) {
          return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
        });
        syncInput();
        render();
      });
    }
    if (form) {
      form.addEventListener('submit', function () { syncInput(); });
    }
  }

  function applyTrackerData(data, overwrite) {
    var fieldMap = {
      title: '#comicTitle',
      alt_titles: '#comicAltTitles',
      synopsis: '#comicSynopsis',
      author: '#comicAuthor',
      artist: '#comicArtist',
      cover_url: '#comicCoverUrl',
      release_year: '#comicReleaseYear',
      external_score: '#comicExternalScore',
      type: '#comicType',
      status: '#comicStatus',
      demographic: '#comicDemographic'
    };
    Object.keys(fieldMap).forEach(function (key) {
      var el = qs(fieldMap[key]);
      if (!el || data[key] === undefined || data[key] === null || String(data[key]).trim() === '') return;
      var isPristine = el.getAttribute('data-pristine') === '1';
      if (overwrite || isPristine || String(el.value || '').trim() === '') {
        el.value = String(data[key]);
        if (isPristine) el.removeAttribute('data-pristine');
      }
    });
    if (data.provider && data.external_id) {
      var idEl = qs('#tracker_id_' + data.provider);
      var urlEl = qs('#tracker_url_' + data.provider);
      var scEl = qs('#tracker_score_' + data.provider);
      if (idEl && (overwrite || !idEl.value.trim())) idEl.value = String(data.external_id);
      if (urlEl && data.external_url && (overwrite || !urlEl.value.trim())) urlEl.value = String(data.external_url);
      if (scEl && data.external_score !== null && (overwrite || !scEl.value.trim())) scEl.value = String(data.external_score);
    }
    if (Array.isArray(data.genres)) {
      data.genres.forEach(function (g) {
        var box = qs('input[name="genre_ids[]"][value="' + String(g.id) + '"]');
        if (box) box.checked = true;
      });
    }
  }

  function initTrackerPanel() {
    var panel = qs('#trackerPanel');
    if (!panel) return;
    qsa('select[data-pristine]').forEach(function (sel) {
      sel.addEventListener('change', function () { sel.removeAttribute('data-pristine'); });
    });
    var endpoint = panel.getAttribute('data-endpoint') || 'api_tracker.php';
    var csrf = panel.getAttribute('data-csrf') || '';
    var provEl = qs('#trackerProvider', panel);
    var queryEl = qs('#trackerQuery', panel);
    var statusEl = qs('#trackerStatus', panel);
    var resultsEl = qs('#trackerResults', panel);
    var searchBtn = qs('#trackerSearchBtn', panel);
    var fetchBtn = qs('#trackerFetchBtn', panel);
    var overwriteBtn = qs('#trackerOverwriteBtn', panel);
    var lastFetched = null;

    function setStatus(msg, isErr) {
      if (!statusEl) return;
      statusEl.textContent = msg;
      statusEl.className = 'admin-alert ' + (isErr ? 'is-error' : 'is-success');
      statusEl.hidden = !msg;
    }

    function postTracker(payload) {
      return fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload)
      }).then(function (r) { return r.json(); });
    }

    if (searchBtn) {
      searchBtn.addEventListener('click', function () {
        var q = queryEl ? queryEl.value.trim() : '';
        if (!q) { setStatus('Masukkan judul untuk dicari.', true); return; }
        setStatus('Mencari di API...', false);
        postTracker({ action: 'search', provider: provEl.value, query: q }).then(function (res) {
          if (!res.ok) { setStatus(res.error || 'Gagal mencari.', true); return; }
          resultsEl.innerHTML = '';
          var items = (res.data && res.data.items) ? res.data.items : [];
          setStatus('Ditemukan ' + items.length + ' hasil.', false);
          items.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'tracker-item';
            var info = document.createElement('div');
            var strong = document.createElement('strong');
            strong.textContent = item.title || '(Tanpa judul)';
            var sub = document.createElement('div');
            sub.className = 'muted';
            sub.style.fontSize = '0.78rem';
            sub.textContent = [item.type, item.release_year, 'ID: ' + item.external_id].filter(Boolean).join(' · ');
            info.appendChild(strong);
            info.appendChild(sub);
            var pick = document.createElement('button');
            pick.type = 'button';
            pick.className = 'btn btn-primary btn-sm';
            pick.textContent = 'Tarik';
            pick.addEventListener('click', function () {
              queryEl.value = String(item.external_id);
              if (fetchBtn) fetchBtn.click();
            });
            row.appendChild(info);
            row.appendChild(pick);
            resultsEl.appendChild(row);
          });
        }).catch(function () { setStatus('Gagal menghubungi server admin.', true); });
      });
    }

    if (fetchBtn) {
      fetchBtn.addEventListener('click', function () {
        var ref = queryEl ? queryEl.value.trim() : '';
        if (!ref) { setStatus('Masukkan ID atau URL komik.', true); return; }
        setStatus('Menarik detail...', false);
        postTracker({ action: 'fetch', provider: provEl.value, id_or_url: ref }).then(function (res) {
          if (!res.ok) { setStatus(res.error || 'Gagal menarik metadata.', true); return; }
          lastFetched = res.data ? res.data.item : null;
          if (!lastFetched) { setStatus('Data kosong.', true); return; }
          applyTrackerData(lastFetched, false);
          if (overwriteBtn) overwriteBtn.hidden = false;
          setStatus('Metadata diterapkan ke field kosong (field Indonesia yang terisi tetap aman).' + (res.data.cached ? ' [cache]' : ''), false);
        }).catch(function () { setStatus('Gagal menghubungi server admin.', true); });
      });
    }

    if (overwriteBtn) {
      overwriteBtn.addEventListener('click', function () {
        if (!lastFetched) return;
        applyTrackerData(lastFetched, true);
        setStatus('Semua field terisi telah ditimpa dengan hasil API.', false);
      });
    }
  }

  function initSpotlightOrder() {
    var list = qs('#spotlightList');
    if (!list) return;
    list.addEventListener('click', function (ev) {
      var up = ev.target.closest('[data-move-up]');
      var down = ev.target.closest('[data-move-down]');
      if (up) {
        var row = up.closest('.spotlight-row');
        if (row && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
      } else if (down) {
        var rowD = down.closest('.spotlight-row');
        if (rowD && rowD.nextElementSibling) list.insertBefore(rowD.nextElementSibling, rowD);
      }
    });
  }

  function initTitleMissionForm() {
    var form = qs('#titleMissionForm');
    if (!form) return;
    var typeSel = qs('#missionCondType', form);
    var genreWrap = qs('#missionGenreWrap', form);
    var genreSel = qs('#missionGenre', form);
    var comicTypeWrap = qs('#missionComicTypeWrap', form);
    var thresholdWrap = qs('#missionThresholdWrap', form);
    var thresholdInput = qs('#missionThreshold', form);
    if (!typeSel) return;

    function syncFields() {
      var opt = typeSel.options[typeSel.selectedIndex];
      var kind = opt ? (opt.getAttribute('data-target-kind') || 'none') : 'none';
      var isAccountActive = typeSel.value === 'account_active';
      if (genreWrap) genreWrap.hidden = kind !== 'genre';
      if (genreSel) genreSel.required = kind === 'genre';
      if (comicTypeWrap) comicTypeWrap.hidden = kind !== 'comic_type';
      if (thresholdWrap) thresholdWrap.hidden = isAccountActive;
      if (thresholdInput) {
        thresholdInput.required = !isAccountActive;
        if (isAccountActive) thresholdInput.value = '1';
      }
    }

    typeSel.addEventListener('change', syncFields);
    syncFields();
  }

  document.addEventListener('DOMContentLoaded', function () {
    initConfirmForms();
    initSidebarToggle();
    initTabs();
    initChapterUploader();
    initTrackerPanel();
    initSpotlightOrder();
    initTitleMissionForm();
  });
})();
