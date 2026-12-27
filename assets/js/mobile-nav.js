(function () {
  'use strict';

  var EXPAND_DELAY_MS = 2000;

  document.addEventListener('DOMContentLoaded', function () {
    var nav = document.getElementById('mobileBottomNav') || document.querySelector('.bottom-nav');
    if (!nav) return;

    var timer = null;
    var lastY = window.scrollY || 0;

    function expand() {
      nav.classList.remove('is-collapsed');
      var fallback = nav.querySelector('.is-fallback-active');
      if (fallback) fallback.classList.remove('is-fallback-active');
    }

    function collapse() {
      if (!nav.querySelector('.bottom-nav-item.is-active')) {
        var first = nav.querySelector('.bottom-nav-item');
        if (first) first.classList.add('is-fallback-active');
      }
      nav.classList.add('is-collapsed');
    }

    window.addEventListener('scroll', function () {
      var y = window.scrollY || 0;
      if (Math.abs(y - lastY) < 4) return;
      lastY = y;

      if (y <= 12) {
        clearTimeout(timer);
        expand();
        return;
      }

      collapse();
      clearTimeout(timer);
      timer = setTimeout(expand, EXPAND_DELAY_MS);
    }, { passive: true });
  });
})();
