(function () {
  'use strict';

  var MODE_KEY = 'iro_theme_mode';
  var PRESET_KEY = 'iro_theme_preset';
  var PRESETS = [
    'main', 'dark', 'midnight', 'nord', 'dusk', 'plum',
    'rose', 'mocha', 'gruvbox', 'moss', 'forest', 'deep-teal'
  ];

  function safeGet(key, fallback) {
    try { return localStorage.getItem(key) || fallback; } catch (e) { return fallback; }
  }
  function safeSet(key, val) {
    try { localStorage.setItem(key, val); } catch (e) {}
  }

  function normalizeMode(mode) { return mode === 'light' ? 'light' : 'dark'; }
  function normalizePreset(preset) { return PRESETS.indexOf(preset) >= 0 ? preset : 'main'; }

  function applyTheme(mode, preset) {
    var m = normalizeMode(mode);
    var p = normalizePreset(preset);
    var root = document.documentElement;
    root.setAttribute('data-mode', m);
    root.setAttribute('data-theme', p);
    var tc = document.querySelector('meta[name="theme-color"]');
    if (tc) tc.setAttribute('content', m === 'light' ? '#fbfaf8' : '#111114');
    safeSet(MODE_KEY, m);
    safeSet(PRESET_KEY, p);
    syncControls(m, p);
  }

  function syncControls(mode, preset) {
    document.querySelectorAll('[data-theme-mode]').forEach(function (btn) {
      var active = btn.getAttribute('data-theme-mode') === mode;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    document.querySelectorAll('[data-theme-preset]').forEach(function (btn) {
      var active = btn.getAttribute('data-theme-preset') === preset;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    document.querySelectorAll('[data-theme-label]').forEach(function (el) {
      el.textContent = mode === 'light' ? 'Terang' : 'Gelap';
    });
  }

  function getState() {
    return {
      mode: normalizeMode(safeGet(MODE_KEY, document.documentElement.getAttribute('data-mode') || 'dark')),
      preset: normalizePreset(safeGet(PRESET_KEY, document.documentElement.getAttribute('data-theme') || 'main'))
    };
  }

  applyTheme(getState().mode, getState().preset);

  document.addEventListener('DOMContentLoaded', function () {
    var state = getState();
    syncControls(state.mode, state.preset);

    document.addEventListener('click', function (ev) {
      var modeBtn = ev.target.closest('[data-theme-mode]');
      if (modeBtn) {
        applyTheme(modeBtn.getAttribute('data-theme-mode'), getState().preset);
        return;
      }
      var presetBtn = ev.target.closest('[data-theme-preset]');
      if (presetBtn) {
        applyTheme(getState().mode, presetBtn.getAttribute('data-theme-preset'));
        return;
      }
      if (ev.target.closest('[data-theme-reset]')) {
        applyTheme('dark', 'main');
        return;
      }
      if (ev.target.closest('[data-theme-toggle]')) {
        var cur = getState();
        applyTheme(cur.mode === 'dark' ? 'light' : 'dark', cur.preset);
      }
    });
  });

  window.IroTheme = { apply: applyTheme, getState: getState, presets: PRESETS };
})();
