/*
 * Hesap ve veriler sayfası (account.php)
 *
 * - Şifre değiştirme, özel kategoriler, CSV/JSON dışa aktarma, yedekten geri yükleme ve hesabı silme.
 * - Tüm işlemler PHP API'leri üzerinden yapılır; veri tarayıcıda saklanmaz (yalnızca tema tercihi localStorage'dadır).
 * - Kullanıcı metinleri DOM'a textContent ile eklenir.
 */
(function () {
  'use strict';

  var CONFIG = JSON.parse(document.getElementById('accountConfig').textContent);
  var THEME_KEY = 'gelirGiderTakip.theme';

  function $(id) { return document.getElementById(id); }
  function createEl(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  var dateTimeFmt = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });

  // ------------------------------------------------------------------
  // API
  // ------------------------------------------------------------------
  function ApiError(message, errors, status) {
    this.message = message;
    this.errors = errors || {};
    this.status = status || 0;
  }

  function api(url, method, body) {
    var init = { method: method, headers: { 'Accept': 'application/json' }, cache: 'no-store', credentials: 'same-origin' };
    if (body) {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-Requested-With'] = 'fetch';
      init.headers['X-CSRF-Token'] = CONFIG.csrfToken;
      init.body = JSON.stringify(body);
    }
    return fetch(url, init).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
        if (res.status === 401) {
          window.location.href = (data && data.login_url) || CONFIG.loginUrl;
          throw new ApiError('Oturumunuz sona erdi. Giriş sayfasına yönlendiriliyorsunuz…', null, 401);
        }
        if (!data) throw new ApiError('Sunucudan beklenmeyen bir yanıt alındı (HTTP ' + res.status + ').', null, res.status);
        if (!res.ok || data.ok !== true) throw new ApiError(data.message || 'İşlem tamamlanamadı.', data.errors, res.status);
        return data;
      });
    }, function () {
      throw new ApiError('Sunucuya ulaşılamadı. XAMPP Control Panel\'de Apache\'nin çalıştığından emin olun.');
    });
  }

  // ------------------------------------------------------------------
  // Bildirim, form hataları, yükleniyor durumu
  // ------------------------------------------------------------------
  function toast(message, kind) {
    var t = createEl('div', 'toast' + (kind === 'error' ? ' toast--error' : ''));
    t.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    t.appendChild(createEl('span', 'toast__msg', message));
    $('toasts').appendChild(t);
    setTimeout(function () {
      t.classList.add('is-leaving');
      setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 220);
    }, kind === 'error' ? 6000 : 4000);
  }

  function clearErrors(form) {
    var alert = form.querySelector('[data-form-alert]');
    if (alert) { alert.hidden = true; alert.textContent = ''; }
    Array.prototype.forEach.call(form.querySelectorAll('[data-error-for]'), function (b) { b.hidden = true; b.textContent = ''; });
    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid="true"]'), function (i) { i.removeAttribute('aria-invalid'); });
  }

  function showErrors(form, message, errors) {
    var first = null;
    Object.keys(errors || {}).forEach(function (field) {
      var box = form.querySelector('[data-error-for="' + field + '"]');
      var input = form.querySelector('[name="' + field + '"]');
      if (box) { box.textContent = errors[field]; box.hidden = false; }
      if (input) {
        input.setAttribute('aria-invalid', 'true');
        if (box) {
          if (!box.id) box.id = 'err-' + form.id + '-' + field;
          input.setAttribute('aria-describedby', ((input.getAttribute('aria-describedby') || '') + ' ' + box.id).trim());
        }
        if (!first) first = input;
      }
    });
    var alert = form.querySelector('[data-form-alert]');
    if (alert && message && (!errors || !Object.keys(errors).length || !first)) {
      alert.textContent = message;
      alert.hidden = false;
    }
    if (first) first.focus();
  }

  function bindErrorReset(form) {
    function reset(e) {
      if (!e.target.name) return;
      e.target.removeAttribute('aria-invalid');
      var box = form.querySelector('[data-error-for="' + e.target.name + '"]');
      if (box) box.hidden = true;
    }
    form.addEventListener('input', reset);
    form.addEventListener('change', reset);
  }

  function setLoading(btn, loading) {
    btn.disabled = loading;
    var sp = btn.querySelector('.spinner');
    if (sp) sp.hidden = !loading;
  }

  // ------------------------------------------------------------------
  // Onay penceresi
  // ------------------------------------------------------------------
  var confirmDialog = $('confirmDialog');
  var confirmBtn = $('confirmBtn');
  var pending = null;

  function confirmAction(opts, run) {
    pending = run;
    $('confirmTitle').textContent = opts.title;
    var text = $('confirmText');
    text.textContent = '';
    opts.lines.forEach(function (line, i) {
      if (i > 0) text.appendChild(document.createElement('br'));
      if (typeof line === 'object') text.appendChild(createEl('strong', null, line.strong));
      else text.appendChild(document.createTextNode(line));
    });
    confirmBtn.querySelector('.btn__text').textContent = opts.confirmLabel;
    delete confirmDialog.dataset.busy;
    if (typeof confirmDialog.showModal === 'function') confirmDialog.showModal();
    else confirmDialog.setAttribute('open', '');
    setTimeout(function () { confirmDialog.querySelector('[data-close-dialog]').focus(); }, 30);
  }

  function closeConfirm() {
    if (typeof confirmDialog.close === 'function') confirmDialog.close();
    else confirmDialog.removeAttribute('open');
  }

  confirmBtn.addEventListener('click', function () {
    if (!pending || confirmDialog.dataset.busy === '1') return;
    var run = pending;
    confirmDialog.dataset.busy = '1';
    setLoading(confirmBtn, true);
    Promise.resolve().then(run).then(function () {
      setLoading(confirmBtn, false);
      delete confirmDialog.dataset.busy;
      pending = null;
      closeConfirm();
    }, function () {
      setLoading(confirmBtn, false);
      delete confirmDialog.dataset.busy;
      pending = null;
      closeConfirm();
    });
  });
  confirmDialog.querySelector('[data-close-dialog]').addEventListener('click', function () {
    if (confirmDialog.dataset.busy !== '1') { pending = null; closeConfirm(); }
  });
  confirmDialog.addEventListener('cancel', function (e) {
    if (confirmDialog.dataset.busy === '1') e.preventDefault();
    else pending = null;
  });

  // ------------------------------------------------------------------
  // Tema ve şifreyi göster/gizle
  // ------------------------------------------------------------------
  var themeBtn = $('themeToggle');
  function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
  function updateThemeButton() { themeBtn.setAttribute('aria-label', isDark() ? 'Açık temaya geç' : 'Koyu temaya geç'); }
  themeBtn.addEventListener('click', function () {
    var next = isDark() ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    try { window.localStorage.setItem(THEME_KEY, next); } catch (e) { /* yok say */ }
    updateThemeButton();
  });
  updateThemeButton();

  Array.prototype.forEach.call(document.querySelectorAll('[data-toggle-password]'), function (btn) {
    btn.addEventListener('click', function () {
      var input = $(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
      btn.classList.toggle('is-visible', show);
      input.focus();
    });
  });

  // ------------------------------------------------------------------
  // Hesap bilgileri
  // ------------------------------------------------------------------
  function formatDateTime(iso) {
    if (!iso) return '—';
    var d = new Date(iso);
    return isNaN(d.getTime()) ? '—' : dateTimeFmt.format(d);
  }

  function loadInfo() {
    return api(CONFIG.apiUrls.account, 'GET').then(function (data) {
      $('infoCreated').textContent = formatDateTime(data.user.created_at);
      $('infoLastLogin').textContent = formatDateTime(data.user.last_login_at);
      var list = $('dataCounts');
      list.textContent = '';
      [['records', 'kayıt'], ['budgets', 'bütçe limiti'], ['goals', 'hedef'], ['recurring', 'tekrarlayan tanım'], ['categories', 'özel kategori']].forEach(function (p) {
        var li = createEl('li');
        li.appendChild(createEl('strong', null, String(data.counts[p[0]])));
        li.appendChild(createEl('span', null, p[1]));
        list.appendChild(li);
      });
    }).catch(function (err) {
      toast(err.message, 'error');
    });
  }

  // ------------------------------------------------------------------
  // Şifre değiştirme
  // ------------------------------------------------------------------
  var passwordForm = $('passwordForm');
  passwordForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = passwordForm.querySelector('[data-submit]');
    if (btn.disabled) return;
    clearErrors(passwordForm);
    var body = {
      action: 'change_password',
      current_password: $('currentPassword').value,
      password: $('newPassword').value,
      password_confirm: $('newPasswordConfirm').value
    };
    var errors = {};
    if (!body.current_password) errors.current_password = 'Lütfen mevcut şifreni gir.';
    if (!body.password) errors.password = 'Lütfen yeni şifreni gir.';
    else if (body.password !== body.password_confirm) errors.password_confirm = 'Şifreler birbiriyle eşleşmiyor.';
    if (Object.keys(errors).length) { showErrors(passwordForm, null, errors); return; }

    setLoading(btn, true);
    api(CONFIG.apiUrls.account, 'POST', body).then(function (res) {
      passwordForm.reset();
      toast(res.message, 'success');
    }).catch(function (err) {
      showErrors(passwordForm, err.message, err.errors);
    }).then(function () {
      setLoading(btn, false);
    });
  });
  bindErrorReset(passwordForm);

  // ------------------------------------------------------------------
  // Kategoriler
  // ------------------------------------------------------------------
  var categoryForm = $('categoryForm');
  var categoryView = $('categoryView');

  function usageText(u) {
    var parts = [];
    if (u.records) parts.push(u.records + ' kayıt');
    if (u.budgets) parts.push(u.budgets + ' limit');
    if (u.recurring) parts.push(u.recurring + ' tekrarlayan');
    return parts.length ? parts.join(', ') + ' içinde kullanılıyor' : 'Kullanılmıyor';
  }

  function renderCategories(cats) {
    categoryView.setAttribute('data-state', 'ready');
    [['expense', $('expenseCategories')], ['income', $('incomeCategories')]].forEach(function (pair) {
      var list = pair[1];
      list.textContent = '';
      cats[pair[0]].forEach(function (c) {
        var li = createEl('li', 'category-list__item' + (c.custom ? ' is-custom' : ''));
        var main = createEl('span', 'category-list__main');
        main.appendChild(createEl('span', 'category-list__name', c.name));
        if (c.custom) {
          main.appendChild(createEl('span', 'category-list__usage', usageText(c.usage || {})));
        } else {
          main.appendChild(createEl('span', 'category-list__usage', 'Varsayılan'));
        }
        li.appendChild(main);
        if (c.custom) {
          var used = c.usage && (c.usage.records || c.usage.budgets || c.usage.recurring);
          var del = createEl('button', 'icon-btn icon-btn--danger');
          del.type = 'button';
          del.setAttribute('aria-label', c.name + ' kategorisini sil');
          del.title = used ? 'Kullanımda olduğu için silinemez' : 'Sil';
          del.disabled = !!used;
          del.dataset.type = pair[0];
          del.dataset.name = c.name;
          del.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 002 2h6a2 2 0 002-2l1-12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
          li.appendChild(del);
        }
        list.appendChild(li);
      });
    });
  }

  function loadCategories() {
    categoryView.setAttribute('aria-busy', 'true');
    return api(CONFIG.apiUrls.categories, 'GET').then(function (data) {
      renderCategories(data.categories);
    }).catch(function (err) {
      categoryView.setAttribute('data-state', 'error');
      toast(err.message, 'error');
    }).then(function () {
      categoryView.setAttribute('aria-busy', 'false');
    });
  }

  categoryForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = categoryForm.querySelector('[data-submit]');
    if (btn.disabled) return;
    clearErrors(categoryForm);
    var type = categoryForm.querySelector('input[name="type"]:checked').value;
    var name = $('categoryName').value.trim();
    if (name.length < 2) { showErrors(categoryForm, null, { name: 'Kategori adı en az 2 karakter olmalıdır.' }); return; }
    setLoading(btn, true);
    api(CONFIG.apiUrls.categories, 'POST', { action: 'add', type: type, name: name }).then(function (res) {
      $('categoryName').value = '';
      renderCategories(res.categories);
      toast(res.message + ' Panelde kayıt eklerken kullanabilirsin.', 'success');
      loadInfo();
    }).catch(function (err) {
      showErrors(categoryForm, err.message, err.errors);
    }).then(function () {
      setLoading(btn, false);
    });
  });
  bindErrorReset(categoryForm);

  categoryView.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-name]');
    if (!btn || btn.disabled) return;
    var type = btn.dataset.type;
    var name = btn.dataset.name;
    confirmAction({
      title: 'Kategori silinsin mi?',
      lines: [{ strong: name + ' (' + (type === 'income' ? 'gelir' : 'gider') + ')' }, 'Bu kategori artık listelerde görünmez.'],
      confirmLabel: 'Evet, sil'
    }, function () {
      return api(CONFIG.apiUrls.categories, 'POST', { action: 'delete', type: type, name: name }).then(function (res) {
        renderCategories(res.categories);
        toast(res.message, 'success');
        loadInfo();
      }).catch(function (err) {
        toast(err.message, 'error');
        loadCategories();
        throw err;
      });
    });
  });

  // ------------------------------------------------------------------
  // CSV dışa aktarma
  // ------------------------------------------------------------------
  var csvForm = $('csvForm');
  csvForm.addEventListener('submit', function (e) {
    e.preventDefault();
    clearErrors(csvForm);
    var from = $('csvFrom').value;
    var to = $('csvTo').value;
    if (from && to && from > to) { showErrors(csvForm, null, { to: 'Bitiş tarihi başlangıç tarihinden önce olamaz.' }); return; }
    var params = new URLSearchParams({ format: 'csv' });
    if (from) params.set('from', from);
    if (to) params.set('to', to);
    window.location.href = CONFIG.exportUrl + '?' + params.toString();
  });
  bindErrorReset(csvForm);

  // ------------------------------------------------------------------
  // Yedekten geri yükleme
  // ------------------------------------------------------------------
  var restoreForm = $('restoreForm');
  restoreForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = restoreForm.querySelector('[data-submit]');
    if (btn.disabled) return;
    clearErrors(restoreForm);
    var file = $('restoreFile').files[0];
    if (!file) { showErrors(restoreForm, null, { backup: 'Lütfen bir yedek dosyası seç.' }); return; }
    if (file.size > CONFIG.maxBackupBytes) { showErrors(restoreForm, null, { backup: 'Dosya çok büyük (en fazla 10 MB).' }); return; }

    var reader = new FileReader();
    reader.onerror = function () { showErrors(restoreForm, null, { backup: 'Dosya okunamadı.' }); };
    reader.onload = function () {
      var backup;
      try { backup = JSON.parse(String(reader.result).replace(/^﻿/, '')); } catch (err) {
        showErrors(restoreForm, null, { backup: 'Bu dosya geçerli bir JSON yedeği değil.' });
        return;
      }
      if (!backup || backup.app !== 'gelir-gider-takip' || !backup.data) {
        showErrors(restoreForm, null, { backup: 'Bu dosya bir Gelir-Gider Takip yedeği değil.' });
        return;
      }
      var d = backup.data;
      var n = function (part, key) { return part && Array.isArray(part[key]) ? part[key].length : 0; };
      var lines = [
        { strong: file.name },
        'Yedekte ' + n(d.records, 'records') + ' kayıt, ' + n(d.budgets, 'budgets') + ' limit, ' + n(d.goals, 'goals') + ' hedef, ' + n(d.recurring, 'items') + ' tekrarlayan tanım var.'
      ];
      if (backup.exported_at) lines.push('Oluşturulma: ' + formatDateTime(backup.exported_at));
      lines.push('Bu hesaptaki mevcut verilerin tamamı bunlarla değiştirilecek.');
      confirmAction({ title: 'Yedek geri yüklensin mi?', lines: lines, confirmLabel: 'Evet, geri yükle' }, function () {
        setLoading(btn, true);
        return api(CONFIG.apiUrls.account, 'POST', { action: 'restore', backup: backup }).then(function (res) {
          restoreForm.reset();
          toast(res.message, 'success');
          loadInfo();
          loadCategories();
        }).catch(function (err) {
          var fieldErr = err.errors && err.errors.backup;
          showErrors(restoreForm, fieldErr ? null : err.message, fieldErr ? { backup: fieldErr } : {});
          throw err;
        }).then(function () {
          setLoading(btn, false);
        }, function (err) {
          setLoading(btn, false);
          throw err;
        });
      });
    };
    reader.readAsText(file, 'utf-8');
  });
  bindErrorReset(restoreForm);

  // ------------------------------------------------------------------
  // Hesabı silme
  // ------------------------------------------------------------------
  var deleteForm = $('deleteForm');
  deleteForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = deleteForm.querySelector('[data-submit]');
    if (btn.disabled) return;
    clearErrors(deleteForm);
    var password = $('deletePassword').value;
    var errors = {};
    if (!password) errors.password = 'Lütfen şifreni gir.';
    if (!$('deleteUnderstand').checked) errors.understand = 'Devam etmek için kutuyu işaretle.';
    if (Object.keys(errors).length) { showErrors(deleteForm, null, errors); return; }

    confirmAction({
      title: 'Hesap kalıcı olarak silinsin mi?',
      lines: ['Hesabın ve tüm verilerin silinecek.', { strong: 'Bu işlem geri alınamaz.' }],
      confirmLabel: 'Evet, hesabımı sil'
    }, function () {
      setLoading(btn, true);
      return api(CONFIG.apiUrls.account, 'POST', { action: 'delete_account', password: password }).then(function (res) {
        window.location.href = res.login_url || CONFIG.loginUrl;
      }).catch(function (err) {
        setLoading(btn, false);
        showErrors(deleteForm, err.message, err.errors);
        throw err;
      });
    });
  });
  bindErrorReset(deleteForm);

  // ------------------------------------------------------------------
  // Başlat
  // ------------------------------------------------------------------
  (CONFIG.flashes || []).forEach(function (f) { toast(f.message, f.type === 'error' ? 'error' : 'success'); });
  loadInfo();
  loadCategories();
})();
