/*
 * Tema tercihini sayfa çizilmeden önce uygular (beyaz/siyah yanıp sönmeyi önler).
 * Tercih yalnızca tarayıcıya özeldir ve localStorage'da tutulur.
 */
(function () {
  'use strict';
  var theme = null;
  try {
    theme = window.localStorage.getItem('gelirGiderTakip.theme');
  } catch (e) {
    theme = null;
  }
  if (theme !== 'light' && theme !== 'dark') {
    theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  document.documentElement.setAttribute('data-theme', theme);
})();
