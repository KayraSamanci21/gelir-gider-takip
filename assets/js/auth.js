/*
 * Giriş ve hesap oluşturma sayfaları: tema düğmesi, şifreyi göster/gizle
 * ve formun iki kez gönderilmesini önleme. Formlar JavaScript olmadan da çalışır.
 */
(function () {
  'use strict';

  var THEME_KEY = 'gelirGiderTakip.theme';

  // Tema
  var themeBtn = document.getElementById('themeToggle');
  function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
  function updateThemeButton() {
    if (!themeBtn) return;
    themeBtn.setAttribute('aria-label', isDark() ? 'Açık temaya geç' : 'Koyu temaya geç');
  }
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var next = isDark() ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { window.localStorage.setItem(THEME_KEY, next); } catch (e) { /* yok say */ }
      updateThemeButton();
    });
    updateThemeButton();
  }

  // Şifreyi göster / gizle
  var toggles = document.querySelectorAll('[data-toggle-password]');
  Array.prototype.forEach.call(toggles, function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
      btn.classList.toggle('is-visible', show);
      input.focus();
    });
  });

  // Hatalı alan düzeltilince hata işaretini kaldır
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (t && t.getAttribute && t.getAttribute('aria-invalid') === 'true') {
      t.removeAttribute('aria-invalid');
      var err = document.getElementById('err-' + t.name);
      if (err) err.hidden = true;
    }
  });

  // Çift gönderimi önle
  var forms = document.querySelectorAll('[data-auth-form]');
  Array.prototype.forEach.call(forms, function (form) {
    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-submitting') === '1') {
        e.preventDefault();
        return;
      }
      form.setAttribute('data-submitting', '1');
      var btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.setAttribute('aria-busy', 'true');
        btn.classList.add('is-loading');
        var sp = btn.querySelector('.spinner');
        if (sp) sp.hidden = false;
      }
    });
  });

  // İlk hatalı alana odaklan
  var firstInvalid = document.querySelector('[aria-invalid="true"]');
  if (firstInvalid) firstInvalid.focus();
})();
