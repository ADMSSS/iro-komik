(function () {
  'use strict';

  function initCoverflow(root) {
    var track = root.querySelector('.coverflow-track');
    var slides = Array.prototype.slice.call(root.querySelectorAll('.coverflow-slide'));
    if (!track || !slides.length) return;

    var current = Math.min(Math.floor(slides.length / 2), slides.length - 1);
    var autoTimer = null;
    var hoverTimer = null;
    var isEdgeHovering = false;
    var edgeHoverDir = 0;
    var prefersReduced = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    var programmaticUntil = 0;
    var AUTO_DELAY_MS = 4000;
    var EDGE_DELAY_MS = 900;
    var counter = root.querySelector('[data-coverflow-counter]');

    function syncCounter() {
      if (!counter) return;
      counter.textContent = (current + 1) + ' / ' + slides.length;
    }

    function setActive(index) {
      current = Math.max(0, Math.min(slides.length - 1, index));
      slides.forEach(function (slide, idx) {
        slide.classList.toggle('is-active', idx === current);
      });
      var activeSlide = slides[current];
      var left = activeSlide.offsetLeft - (track.clientWidth / 2) + (activeSlide.offsetWidth / 2);
      programmaticUntil = Date.now() + 750;
      track.scrollTo({ left: Math.max(0, left), behavior: prefersReduced ? 'auto' : 'smooth' });
      syncCounter();
    }

    function step(dir) {
      var next = current + dir;
      if (next >= slides.length) next = 0;
      if (next < 0) next = slides.length - 1;
      setActive(next);
    }

    function stopAutoPlay() {
      if (autoTimer) {
        clearInterval(autoTimer);
        autoTimer = null;
      }
    }

    function startAutoPlay() {
      stopAutoPlay();
      if (slides.length <= 1 || isEdgeHovering || prefersReduced || document.hidden) return;
      autoTimer = setInterval(function () {
        if (isEdgeHovering || prefersReduced || document.hidden) return;
        step(1);
      }, AUTO_DELAY_MS);
    }

    function stopEdgeHover() {
      if (hoverTimer) {
        clearInterval(hoverTimer);
        hoverTimer = null;
      }
      isEdgeHovering = false;
      edgeHoverDir = 0;
    }

    function startEdgeHover(dir) {
      if (slides.length <= 1) return;
      stopAutoPlay();
      if (hoverTimer) clearInterval(hoverTimer);
      isEdgeHovering = true;
      edgeHoverDir = dir;
      hoverTimer = setInterval(function () {
        if (!isEdgeHovering) return;
        step(dir);
      }, EDGE_DELAY_MS);
    }

    var prevBtn = root.querySelector('[data-carousel-prev]');
    var nextBtn = root.querySelector('[data-carousel-next]');
    if (prevBtn) prevBtn.addEventListener('click', function () {
      step(-1);
      if (isEdgeHovering && edgeHoverDir !== 0) {
        startEdgeHover(edgeHoverDir);
      } else {
        startAutoPlay();
      }
    });
    if (nextBtn) nextBtn.addEventListener('click', function () {
      step(1);
      if (isEdgeHovering && edgeHoverDir !== 0) {
        startEdgeHover(edgeHoverDir);
      } else {
        startAutoPlay();
      }
    });

    // Desktop edge-hover auto-scroll (180px left/right edge pauses idle autoplay countdown)
    var leftEdge = root.querySelector('.coverflow-edge-prev');
    var rightEdge = root.querySelector('.coverflow-edge-next');
    function bindEdge(el, dir) {
      if (!el) return;
      el.addEventListener('mouseenter', function () {
        if (window.innerWidth <= 768) return;
        startEdgeHover(dir);
      });
      el.addEventListener('mouseleave', function () {
        stopEdgeHover();
        startAutoPlay();
      });
    }
    bindEdge(leftEdge, -1);
    bindEdge(rightEdge, 1);

    track.addEventListener('wheel', function (ev) {
      if (Math.abs(ev.deltaY) > Math.abs(ev.deltaX) && window.innerWidth > 768) {
        ev.preventDefault();
        step(ev.deltaY > 0 ? 1 : -1);
        if (!isEdgeHovering) startAutoPlay();
      }
    }, { passive: false });

    var scrollTick = null;
    track.addEventListener('scroll', function () {
      if (isEdgeHovering || Date.now() < programmaticUntil) return;
      clearTimeout(scrollTick);
      scrollTick = setTimeout(function () {
        if (isEdgeHovering || Date.now() < programmaticUntil) return;
        var center = track.scrollLeft + track.clientWidth / 2;
        var bestIdx = current;
        var bestDist = Infinity;
        slides.forEach(function (s, idx) {
          var sCenter = s.offsetLeft + s.offsetWidth / 2;
          var d = Math.abs(sCenter - center);
          if (d < bestDist) { bestDist = d; bestIdx = idx; }
        });
        current = bestIdx;
        slides.forEach(function (s, idx) { s.classList.toggle('is-active', idx === current); });
        syncCounter();
        startAutoPlay();
      }, 140);
    }, { passive: true });

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopAutoPlay();
        stopEdgeHover();
      } else if (!isEdgeHovering) {
        startAutoPlay();
      }
    });

    window.addEventListener('blur', function () {
      if (isEdgeHovering) {
        stopEdgeHover();
        startAutoPlay();
      }
    });

    setActive(current);
    startAutoPlay();
  }

  function initRowCarousel(root) {
    var track = root.querySelector('.carousel-track');
    if (!track) return;
    var dotsWrap = root.querySelector('.carousel-dots');
    var dotCount = 5;

    if (dotsWrap && !dotsWrap.children.length) {
      for (var i = 0; i < dotCount; i++) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'carousel-dot' + (i === 0 ? ' is-active' : '');
        dot.setAttribute('aria-label', 'Halaman carousel ' + (i + 1));
        dot.setAttribute('data-dot-index', String(i));
        dotsWrap.appendChild(dot);
      }
    }
    var dots = dotsWrap ? Array.prototype.slice.call(dotsWrap.querySelectorAll('.carousel-dot')) : [];

    function pageSize() { return Math.max(220, Math.floor(track.clientWidth * 0.82)); }
    function updateDots() {
      if (!dots.length) return;
      var maxScroll = Math.max(1, track.scrollWidth - track.clientWidth);
      var ratio = Math.max(0, Math.min(1, track.scrollLeft / maxScroll));
      var activeIdx = Math.round(ratio * (dots.length - 1));
      dots.forEach(function (d, idx) { d.classList.toggle('is-active', idx === activeIdx); });
    }

    var prevBtn = root.querySelector('[data-carousel-prev]');
    var nextBtn = root.querySelector('[data-carousel-next]');
    if (prevBtn) prevBtn.addEventListener('click', function () { track.scrollBy({ left: -pageSize(), behavior: 'smooth' }); });
    if (nextBtn) nextBtn.addEventListener('click', function () { track.scrollBy({ left: pageSize(), behavior: 'smooth' }); });

    dots.forEach(function (dot, idx) {
      dot.addEventListener('click', function () {
        var maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
        track.scrollTo({ left: (idx / Math.max(1, dots.length - 1)) * maxScroll, behavior: 'smooth' });
      });
    });

    track.addEventListener('wheel', function (ev) {
      if (window.innerWidth <= 768) return;
      if (Math.abs(ev.deltaY) <= Math.abs(ev.deltaX)) return;
      var maxScroll = track.scrollWidth - track.clientWidth;
      if (maxScroll <= 0) return;
      var atStart = track.scrollLeft <= 1 && ev.deltaY < 0;
      var atEnd = track.scrollLeft >= maxScroll - 1 && ev.deltaY > 0;
      if (!atStart && !atEnd) {
        ev.preventDefault();
        track.scrollLeft += ev.deltaY * 1.1;
      }
    }, { passive: false });

    // Click card clipped at right edge to scroll right (do not navigate)
    track.addEventListener('click', function (ev) {
      if (window.innerWidth <= 768) return;
      var card = ev.target.closest('.comic-card');
      if (!card || !track.contains(card)) return;
      if (ev.target.closest('button, .btn')) return;
      var trackRect = track.getBoundingClientRect();
      var cardRect = card.getBoundingClientRect();
      var isRightEdge = cardRect.right > trackRect.right + 12 && cardRect.left < trackRect.right;
      var hasMore = track.scrollLeft + track.clientWidth < track.scrollWidth - 8;
      if (isRightEdge && hasMore) {
        ev.preventDefault();
        ev.stopPropagation();
        track.scrollBy({ left: pageSize(), behavior: 'smooth' });
      }
    }, true);

    track.addEventListener('scroll', updateDots, { passive: true });
    window.addEventListener('resize', updateDots, { passive: true });
    updateDots();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-carousel="coverflow"]').forEach(initCoverflow);
    document.querySelectorAll('[data-carousel="row"]').forEach(initRowCarousel);
  });
})();
