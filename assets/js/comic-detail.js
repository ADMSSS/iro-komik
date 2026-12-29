(function () {
  'use strict';

  function app() { return window.IroApp; }

  function renderSpoilers(text) {
    return app().esc(text).replace(/\|\|([\s\S]+?)\|\|/g, '<span class="spoiler" role="button" tabindex="0" aria-expanded="false" title="Klik untuk melihat spoiler">$1</span>');
  }

  function folderLabel(folder) {
    var labels = {
      reading: 'Membaca', completed: 'Selesai', on_hold: 'Ditangguhkan',
      plan_to_read: 'Rencanakan', dropped: 'Dijatuhkan', marinating: 'Menabung Bab'
    };
    return labels[folder] || 'Bookmark / Ikuti';
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.spoiler').forEach(function (sp) {
      if (!sp.hasAttribute('aria-expanded')) sp.setAttribute('aria-expanded', sp.classList.contains('is-revealed') ? 'true' : 'false');
    });
    // Global spoiler toggle (Comic Detail, Community, Reader)
    document.addEventListener('click', function (ev) {
      var sp = ev.target.closest('.spoiler');
      if (sp) {
        var open = sp.classList.toggle('is-revealed');
        sp.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
    });
    document.addEventListener('keydown', function (ev) {
      if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.classList && ev.target.classList.contains('spoiler')) {
        ev.preventDefault();
        var open = ev.target.classList.toggle('is-revealed');
        ev.target.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
    });

    var root = document.querySelector('[data-comic-detail]');
    if (!root) return;
    var comicId = Number(root.getAttribute('data-comic-id') || 0);
    var loaded = { chapters: true, reviews: false, comments: false };
    var chState = { q: '', order: 'desc', page: 1 };
    var revState = { filter: 'all', sort: 'newest', page: 1 };

    var starGroup = root.querySelector('.star-rating');
    function clearStarPreview() {
      if (!starGroup) return;
      starGroup.classList.remove('is-previewing');
      starGroup.querySelectorAll('[data-rate-score]').forEach(function (b) { b.classList.remove('is-preview'); });
    }
    if (starGroup) {
      var starBtns = Array.prototype.slice.call(starGroup.querySelectorAll('[data-rate-score]'));
      function previewStars(score) {
        starGroup.classList.add('is-previewing');
        starBtns.forEach(function (b) {
          b.classList.toggle('is-preview', Number(b.getAttribute('data-rate-score')) <= score);
        });
      }
      starBtns.forEach(function (b) {
        var sc = Number(b.getAttribute('data-rate-score'));
        b.addEventListener('mouseenter', function () { previewStars(sc); });
        b.addEventListener('focus', function () { previewStars(sc); });
      });
      starGroup.addEventListener('mouseleave', clearStarPreview);
      starGroup.addEventListener('focusout', function (ev) {
        if (!ev.relatedTarget || !starGroup.contains(ev.relatedTarget)) clearStarPreview();
      });
    }

    function switchTab(tab) {
      document.querySelectorAll('[data-detail-tab]').forEach(function (b) {
        var active = b.getAttribute('data-detail-tab') === tab;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      ['chapters', 'reviews', 'comments'].forEach(function (name) {
        var panel = document.getElementById('tab' + name.charAt(0).toUpperCase() + name.slice(1));
        if (panel) panel.hidden = name !== tab;
      });
      if (tab === 'reviews' && !loaded.reviews) loadReviews(revState.filter, revState.sort, revState.page);
      if (tab === 'comments' && !loaded.comments) loadComments('comic', comicId, 'best', 1);
    }

    function loadChapters() {
      var list = root.querySelector('[data-chapters-list]');
      if (!list) return;
      var q = 'api/comic_tabs.php?tab=chapters&comic_id=' + comicId + '&order=' + chState.order + '&page=' + chState.page + '&q=' + encodeURIComponent(chState.q);
      app().apiFetch(q, { silentAuth: true }).then(function (r) {
        if (!r.ok || !r.data) return;
        var items = r.data.items || [];
        if (!items.length) {
          list.innerHTML = '<div class="muted" style="padding:14px;">Chapter tidak ditemukan.</div>';
          return;
        }
        var icoChk = '<svg class="ico-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
        list.innerHTML = items.map(function (ch) {
          return '<div class="chapter-item' + (ch.is_read ? ' is-read' : '') + '">' +
            '<span style="display:flex;align-items:center;gap:10px;min-width:0;">' +
            '<input type="checkbox" class="chapter-check" value="' + app().esc(ch.id) + '">' +
            '<span class="ch-dot" aria-hidden="true"></span>' +
            '<a href="' + app().esc(app().url('read.php?chapter_id=' + ch.id)) + '"><strong>Ch. ' + app().esc(ch.chapter_label) + '</strong>' +
            (ch.title ? ' <span class="muted">' + app().esc(ch.title) + '</span>' : '') + '</a></span>' +
            '<span class="muted" style="font-size:0.78rem;white-space:nowrap;display:inline-flex;align-items:center;gap:4px;">' + (ch.is_read ? icoChk : '') + app().esc(ch.time_ago) + '</span></div>';
        }).join('');
      });
    }

    function loadReviews(filter, sort, page) {
      var wrap = document.getElementById('reviewsContainer');
      if (!wrap) return;
      wrap.innerHTML = '<div class="muted" style="padding:16px;">Memuat ulasan...</div>';
      var q = 'api/comic_tabs.php?tab=reviews&comic_id=' + comicId + '&filter=' + encodeURIComponent(filter) + '&sort=' + encodeURIComponent(sort) + '&page=' + page;
      app().apiFetch(q, { silentAuth: true }).then(function (r) {
        if (!r.ok || !r.data) { wrap.innerHTML = '<div class="muted" style="padding:16px;">Gagal memuat ulasan.</div>'; return; }
        loaded.reviews = true;
        var s = r.data.summary || { total: 0, recommended_count: 0, mixed_count: 0, not_recommended_count: 0, positive_percent: 0 };
        var tot = Math.max(1, s.total || 0);
        var recW = (s.recommended_count / tot) * 100;
        var mixW = (s.mixed_count / tot) * 100;
        var notW = (s.not_recommended_count / tot) * 100;
        var items = (r.data.reviews && r.data.reviews.items) || [];
        var html = '<div class="verdict-summary">' +
          '<div><div class="stat-value accent">' + app().esc(s.positive_percent) + '%</div><div class="stat-label">Direkomendasikan (' + app().esc(s.total) + ' ulasan)</div></div>' +
          '<div><div class="verdict-bar">' +
          '<span style="width:' + recW + '%;background:var(--success)"></span>' +
          '<span style="width:' + mixW + '%;background:var(--warn)"></span>' +
          '<span style="width:' + notW + '%;background:var(--danger)"></span></div>' +
          '<div class="muted" style="font-size:0.8rem;">Direkomendasikan: ' + s.recommended_count + ' · Campuran: ' + s.mixed_count + ' · Tidak disarankan: ' + s.not_recommended_count + '</div></div></div>';
        html += items.map(function (rv) {
          var label = rv.verdict === 'recommended' ? 'Direkomendasikan' : (rv.verdict === 'mixed' ? 'Campuran' : 'Tidak disarankan');
          return '<article class="review-card"><div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">' +
            '<a href="' + app().esc(app().url('user.php?u=' + encodeURIComponent(rv.username))) + '"><strong>' + app().esc(rv.display_name) + '</strong> <span class="muted">@' + app().esc(rv.username) + '</span></a>' +
            '<span class="badge badge-accent">' + app().esc(label) + ' · ' + app().esc(rv.score) + '/10</span></div>' +
            '<p style="margin:10px 0;">' + (rv.is_spoiler ? '<span class="spoiler" role="button" tabindex="0" aria-expanded="false" title="Klik untuk melihat spoiler">' + app().esc(rv.body) + '</span>' : renderSpoilers(rv.body)) + '</p>' +
            '</article>';
        }).join('') || '<div class="muted" style="padding:14px;">Belum ada ulasan.</div>';
        wrap.innerHTML = html;
      });
    }

    function renderCommentItem(c) {
      var replies = (c.replies || []).map(renderCommentItem).join('');
      var rawBody = String(c.body || '');
      var hasInlineSpoiler = /\|\|[\s\S]+?\|\|/.test(rawBody);
      var bodyHtml = (c.has_spoiler && !hasInlineSpoiler)
        ? '<span class="spoiler" role="button" tabindex="0" aria-expanded="false" title="Klik untuk melihat spoiler">' + app().esc(rawBody) + '</span>'
        : renderSpoilers(rawBody);
      return '<article class="comment-card"><div style="display:flex;justify-content:space-between;gap:8px;">' +
        '<a href="' + app().esc(app().url('user.php?u=' + encodeURIComponent(c.username))) + '"><strong>' + app().esc(c.display_name) + '</strong></a>' +
        '<span class="muted" style="font-size:0.78rem;">' + app().esc(c.time_ago || '') + '</span></div>' +
        '<p style="margin:8px 0;">' + bodyHtml + '</p>' +
        '<div style="display:flex;gap:8px;">' +
        '<button type="button" class="btn btn-sm" data-vote-comment="' + c.id + '" data-vote="1" aria-label="Dukung naik"><svg class="ico-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"/></svg> ' + c.likes_count + '</button>' +
        '<button type="button" class="btn btn-sm" data-vote-comment="' + c.id + '" data-vote="-1" aria-label="Dukung turun"><svg class="ico-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg> ' + c.dislikes_count + '</button></div>' +
        (replies ? '<div class="comment-replies">' + replies + '</div>' : '') + '</article>';
    }

    function loadComments(type, targetId, sort, page) {
      var wrap = document.getElementById('commentsContainer');
      if (!wrap) return;
      wrap.innerHTML = '<div class="muted" style="padding:16px;">Memuat komentar...</div>';
      app().apiFetch('api/comic_tabs.php?tab=comments&target_type=' + encodeURIComponent(type) + '&target_id=' + targetId + '&sort=' + encodeURIComponent(sort) + '&page=' + page, { silentAuth: true }).then(function (r) {
        if (!r.ok || !r.data) { wrap.innerHTML = '<div class="muted" style="padding:16px;">Gagal memuat komentar.</div>'; return; }
        loaded.comments = true;
        var items = r.data.items || [];
        wrap.innerHTML = items.map(renderCommentItem).join('') || '<div class="muted" style="padding:14px;">Belum ada komentar.</div>';
      });
    }

    function loadCollectionsDropdown() {
      var list = document.getElementById('collectionDropdownList');
      if (!list || !app().config.isLoggedIn) return;
      app().apiFetch('api/collections.php?comic_id=' + comicId).then(function (r) {
        if (!r.ok || !r.data) return;
        var cols = r.data.collections || [];
        if (!cols.length) {
          list.innerHTML = '<div class="muted" style="padding:8px;font-size:0.82rem;">Belum ada koleksi.</div>';
          return;
        }
        list.innerHTML = cols.map(function (col) {
          return '<label class="dropdown-item" style="cursor:pointer;" data-col-title="' + app().esc(col.title.toLowerCase()) + '">' +
            '<span><input type="checkbox" data-col-toggle="' + col.id + '"' + (col.has_comic ? ' checked' : '') + '> ' + app().esc(col.title) + '</span>' +
            '<span class="muted" style="font-size:0.75rem;">' + col.item_count + '</span></label>';
        }).join('');
      });
    }

    root.addEventListener('click', function (ev) {
      var tabBtn = ev.target.closest('[data-detail-tab]');
      if (tabBtn) { switchTab(tabBtn.getAttribute('data-detail-tab')); return; }

      var folderBtn = ev.target.closest('[data-folder]');
      if (folderBtn) {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        var folder = folderBtn.getAttribute('data-folder');
        app().apiFetch('api/library.php', {
          method: 'POST', body: { action: 'follow', comic_id: comicId, folder: folder === 'unfollow' ? null : folder }
        }).then(function (r) {
          if (!r.ok || !r.data) return;
          var lbl = root.querySelector('[data-folder-label]');
          if (lbl) lbl.textContent = r.data.following ? folderLabel(r.data.folder_status) : 'Bookmark / Ikuti';
          app().toast(r.data.following ? 'Disimpan ke ' + folderLabel(r.data.folder_status) : 'Berhenti mengikuti.');
        });
        return;
      }

      if (ev.target.closest('[data-toggle-notify]')) {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        app().apiFetch('api/library.php', { method: 'POST', body: { action: 'toggle_notify', comic_id: comicId } }).then(function (r) {
          if (!r.ok || !r.data) return;
          var btn = root.querySelector('[data-toggle-notify]');
          if (btn) {
            btn.classList.toggle('btn-primary', r.data.notify_enabled);
            btn.setAttribute('aria-pressed', r.data.notify_enabled ? 'true' : 'false');
            var bell = btn.querySelector('.bell-ico');
            if (bell) {
              bell.classList.remove('is-ringing');
              void bell.getBoundingClientRect();
              bell.classList.add('is-ringing');
              setTimeout(function () { bell.classList.remove('is-ringing'); }, 900);
            }
          }
          app().toast(r.data.notify_enabled ? 'Notifikasi bab diaktifkan.' : 'Notifikasi bab dimatikan.');
        });
        return;
      }

      var star = ev.target.closest('[data-rate-score]');
      if (star) {
        if (!app().config.isLoggedIn) { app().openAuthModal('login'); return; }
        var score = Number(star.getAttribute('data-rate-score'));
        app().apiFetch('api/library.php', { method: 'POST', body: { action: 'rate', comic_id: comicId, score: score } }).then(function (r) {
          if (!r.ok || !r.data) return;
          root.querySelectorAll('[data-rate-score]').forEach(function (s) {
            s.classList.toggle('is-active', Number(s.getAttribute('data-rate-score')) <= score);
          });
          clearStarPreview();
          var avgEl = root.querySelector('[data-avg-rating]');
          if (avgEl) avgEl.textContent = Number(r.data.avg_rating).toFixed(1);
          app().toast('Rating disimpan: ' + score + '/5');
        });
        return;
      }

      if (ev.target.closest('[data-dropdown-toggle="collectionDropdown"]')) loadCollectionsDropdown();

      var revFilter = ev.target.closest('[data-review-filter]');
      if (revFilter) {
        revState.filter = revFilter.getAttribute('data-review-filter') || 'all';
        revState.page = 1;
        root.querySelectorAll('[data-review-filter]').forEach(function (btn) {
          btn.classList.toggle('is-active', btn === revFilter);
        });
        loadReviews(revState.filter, revState.sort, revState.page);
        return;
      }
      var vCom = ev.target.closest('[data-vote-comment]');
      if (vCom) {
        app().apiFetch('api/comic_tabs.php', {
          method: 'POST', body: { action: 'vote_comment', comment_id: Number(vCom.getAttribute('data-vote-comment')), vote: Number(vCom.getAttribute('data-vote')) }
        }).then(function (r) { if (r.ok) loadComments('comic', comicId, 'best', 1); });
        return;
      }
      var chOrder = ev.target.closest('[data-chapter-order]');
      if (chOrder) {
        chState.order = chState.order === 'desc' ? 'asc' : 'desc';
        chOrder.textContent = chState.order === 'desc' ? 'Terbaru' : 'Terlama';
        loadChapters();
        return;
      }
    });

    root.addEventListener('change', function (ev) {
      var cb = ev.target.closest('[data-col-toggle]');
      if (!cb) return;
      app().apiFetch('api/collections.php', {
        method: 'POST', body: { action: 'toggle_item', collection_id: Number(cb.getAttribute('data-col-toggle')), comic_id: comicId }
      }).then(function (r) {
        if (r.ok && r.data) app().toast(r.data.in_collection ? 'Ditambahkan ke koleksi.' : 'Dihapus dari koleksi.');
      });
    });

    var colFilter = document.getElementById('collectionFilterInput');
    if (colFilter) {
      colFilter.addEventListener('input', function () {
        var term = colFilter.value.trim().toLowerCase();
        document.querySelectorAll('#collectionDropdownList [data-col-title]').forEach(function (el) {
          el.hidden = term !== '' && el.getAttribute('data-col-title').indexOf(term) === -1;
        });
      });
    }

    var chSearch = root.querySelector('[data-chapter-search]');
    if (chSearch) {
      var chTimer = null;
      chSearch.addEventListener('input', function () {
        clearTimeout(chTimer);
        chTimer = setTimeout(function () { chState.q = chSearch.value.trim(); chState.page = 1; loadChapters(); }, 250);
      });
    }

    var noteEl = document.getElementById('myNoteInput');
    if (noteEl) {
      var noteTimer = null;
      var statusEl = document.getElementById('myNoteStatus');
      noteEl.addEventListener('input', function () {
        if (!app().config.isLoggedIn) return;
        if (statusEl) statusEl.textContent = 'Menyimpan...';
        clearTimeout(noteTimer);
        noteTimer = setTimeout(function () {
          app().apiFetch('api/library.php', {
            method: 'POST', body: { action: 'save_note', comic_id: comicId, note: noteEl.value }
          }).then(function (r) {
            if (statusEl) statusEl.textContent = r.ok ? 'Tersimpan' : 'Gagal menyimpan';
          });
        }, 600);
      });
    }

    var colCreateForm = document.getElementById('quickCollectionForm');
    if (colCreateForm) {
      colCreateForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var title = colCreateForm.title.value.trim();
        if (!title) return;
        app().apiFetch('api/collections.php', {
          method: 'POST', body: { action: 'create', title: title, is_public: true, comic_id: comicId }
        }).then(function (r) {
          if (r.ok) { colCreateForm.reset(); loadCollectionsDropdown(); app().toast('Koleksi dibuat & komik ditambahkan.'); }
        });
      });
    }

    var reviewForm = document.getElementById('reviewForm');
    if (reviewForm) {
      reviewForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        app().apiFetch('api/comic_tabs.php', {
          method: 'POST',
          body: {
            action: 'save_review', comic_id: comicId,
            verdict: reviewForm.verdict.value, score: Number(reviewForm.score.value),
            body: reviewForm.body.value.trim(), is_spoiler: !!(reviewForm.is_spoiler && reviewForm.is_spoiler.checked)
          }
        }).then(function (r) {
          if (!r.ok) { app().toast(r.error || 'Gagal menyimpan ulasan.', true); return; }
          app().toast('Ulasan disimpan.');
          revState.page = 1;
          loadReviews(revState.filter, revState.sort, revState.page);
        });
      });
    }

    var commentForm = document.getElementById('commentForm');
    if (commentForm) {
      commentForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        app().apiFetch('api/comic_tabs.php', {
          method: 'POST',
          body: {
            action: 'add_comment',
            target_type: commentForm.target_type ? commentForm.target_type.value : 'comic',
            target_id: commentForm.target_id ? Number(commentForm.target_id.value) : comicId,
            body: commentForm.body.value.trim()
          }
        }).then(function (r) {
          if (!r.ok) { app().toast(r.error || 'Gagal mengirim komentar.', true); return; }
          commentForm.reset();
          app().toast('Komentar terkirim.');
          loadComments(commentForm.target_type ? commentForm.target_type.value : 'comic', commentForm.target_id ? Number(commentForm.target_id.value) : comicId, 'best', 1);
        });
      });
    }
  });
})();
