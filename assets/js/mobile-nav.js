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

      nav.classList.add('is-collapsed');
      clearTimeout(timer);
      timer = setTimeout(expand, EXPAND_DELAY_MS);
    }, { passive: true });
  });
})();
