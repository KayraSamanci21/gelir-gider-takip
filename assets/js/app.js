/*
 * Kişisel Gelir-Gider Takip – arayüz çekirdeği ve Panel sekmesi
 *
 * - Tüm veriler yalnızca PHP API'leri üzerinden (storage/ altındaki JSON dosyaları) okunur ve yazılır.
 * - localStorage yalnızca tarayıcıya özel tercihler için kullanılır:
 *   son seçilen ay, tür/kategori filtreleri ve tema. Bütçe, hedef ve gider verisi burada tutulmaz.
 * - Kullanıcı metinleri DOM'a her zaman textContent ile eklenir (HTML olarak yorumlanmaz).
 * - Bütçe, hedef, tekrarlayan kayıt ve rapor modülleri (budgets.js, goals.js, recurring.js, reports.js)
 *   buradaki ortak yardımcıları window.GGT üzerinden kullanır.
 */
(function () {
  'use strict';

  // ------------------------------------------------------------------
  // Ayarlar
  // ------------------------------------------------------------------
  var CONFIG = JSON.parse(document.getElementById('appConfig').textContent);
  // Tercihler kullanıcıya göre ayrılır (aynı tarayıcıda birden fazla hesap kullanılabilir)
  var PREFS_KEY = 'gelirGiderTakip.prefs.v1.' + CONFIG.userKey;
  var THEME_KEY = 'gelirGiderTakip.theme';

  var TYPE_LABELS = { income: 'Gelir', expense: 'Gider' };

  var currencyFmt = new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY', minimumFractionDigits: 2, maximumFractionDigits: 2 });
  var dateFmt = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'short', year: 'numeric' });
  var dateLongFmt = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' });
  var monthFmt = new Intl.DateTimeFormat('tr-TR', { month: 'long', year: 'numeric' });
  var percentFmt = new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 0 });
  var percent1Fmt = new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 1 });

  // ------------------------------------------------------------------
  // DOM
  // ------------------------------------------------------------------
  function $(id) { return document.getElementById(id); }

  var el = {
    monthLabel: $('monthLabel'),
    monthLabelText: $('monthLabelText'),
    monthInput: $('monthInput'),
    prevMonth: $('prevMonth'),
    nextMonth: $('nextMonth'),
    currentMonthBtn: $('currentMonthBtn'),
    themeToggle: $('themeToggle'),
    addRecordBtn: $('addRecordBtn'),

    pageAlert: $('pageAlert'),
    pageAlertText: $('pageAlertText'),
    retryBtn: $('retryBtn'),

    panelBudgetAlerts: $('panelBudgetAlerts'),
    budgetsBadge: $('budgetsBadge'),

    sumIncome: $('sumIncome'),
    sumIncomeMeta: $('sumIncomeMeta'),
    sumExpense: $('sumExpense'),
    sumExpenseMeta: $('sumExpenseMeta'),
    sumNet: $('sumNet'),
    sumNetMeta: $('sumNetMeta'),
    netCard: $('netCard'),
    netChip: $('netChip'),
    spendProgress: $('spendProgress'),
    spendProgressBar: $('spendProgressBar'),

    recordsSubtitle: $('recordsSubtitle'),
    searchInput: $('searchInput'),
    advancedToggle: $('advancedToggle'),
    advancedCount: $('advancedCount'),
    advancedFilters: $('advancedFilters'),
    advancedClear: $('advancedClear'),
    filterMin: $('filterMin'),
    filterMax: $('filterMax'),
    filterFrom: $('filterFrom'),
    filterTo: $('filterTo'),
    upcomingList: $('upcomingList'),
    upcomingEmpty: $('upcomingEmpty'),
    categoryFilter: $('categoryFilter'),
    clearFiltersBtn: $('clearFiltersBtn'),
    recordsContainer: $('recordsContainer'),
    recordsList: $('recordsList'),
    emptyState: $('emptyState'),
    emptyTitle: $('emptyTitle'),
    emptyText: $('emptyText'),
    emptyActionBtn: $('emptyActionBtn'),
    filteredTotals: $('filteredTotals'),

    breakdownList: $('breakdownList'),
    breakdownEmpty: $('breakdownEmpty'),

    recordDialog: $('recordDialog'),
    recordDialogTitle: $('recordDialogTitle'),
    recordForm: $('recordForm'),
    amountInput: $('amountInput'),
    dateInput: $('dateInput'),
    categoryInput: $('categoryInput'),
    descriptionInput: $('descriptionInput'),
    descriptionCounter: $('descriptionCounter'),
    saveBtn: $('saveBtn'),

    confirmDialog: $('confirmDialog'),
    confirmTitle: $('confirmTitle'),
    confirmText: $('confirmText'),
    confirmDeleteBtn: $('confirmDeleteBtn'),

    toasts: $('toasts')
  };

  // ------------------------------------------------------------------
  // Durum
  // ------------------------------------------------------------------
  var state = {
    month: currentMonth(),
    type: 'all',
    category: '',
    // Arama ve gelişmiş filtreler (tercih olarak saklanmaz; sayfa yenilenince temizlenir)
    search: { q: '', min: '', max: '', from: '', to: '' },
    data: null,           // son kayıt API yanıtı
    editingId: null,      // düzenlenen kaydın kimliği
    highlightId: null,    // yeni eklenen/düzenlenen kaydı vurgulamak için
    loadSeq: 0,
    saving: false,
    shownWarnings: {}     // aynı sunucu uyarısını tekrar tekrar göstermemek için
  };

  // ------------------------------------------------------------------
  // Yardımcılar
  // ------------------------------------------------------------------
  function pad2(n) { return (n < 10 ? '0' : '') + n; }

  function currentMonth() {
    return CONFIG.today.slice(0, 7);
  }

  function isValidMonth(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}$/.test(value)) return false;
    var y = parseInt(value.slice(0, 4), 10);
    var m = parseInt(value.slice(5, 7), 10);
    return m >= 1 && m <= 12 && y >= CONFIG.minYear && y <= CONFIG.maxYear;
  }

  function shiftMonth(month, delta) {
    var y = parseInt(month.slice(0, 4), 10);
    var m = parseInt(month.slice(5, 7), 10) - 1 + delta;
    y += Math.floor(m / 12);
    m = ((m % 12) + 12) % 12;
    return y + '-' + pad2(m + 1);
  }

  function parseISODate(iso) {
    var p = iso.split('-');
    return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
  }

  function formatMonth(month) {
    var label = monthFmt.format(parseISODate(month + '-01'));
    return label.charAt(0).toLocaleUpperCase('tr-TR') + label.slice(1);
  }

  function formatDate(iso) { return dateFmt.format(parseISODate(iso)); }
  function formatDateLong(iso) { return dateLongFmt.format(parseISODate(iso)); }

  /** Kuruş cinsinden tam sayıyı Türk lirası biçiminde gösterir. */
  function formatMoney(cents) {
    return currencyFmt.format(cents / 100);
  }

  function formatSigned(cents, type) {
    return (type === 'income' ? '+' : '−') + formatMoney(cents);
  }

  /** Yüzde gösterimi: "%80" ya da "%80,5" */
  function formatPercent(value, oneDecimal) {
    return '%' + (oneDecimal ? percent1Fmt : percentFmt).format(value);
  }

  /** "1250.50" -> "1250,50" (form alanında Türkçe gösterim) */
  function amountToInput(decimalString) {
    return String(decimalString).replace('.', ',').replace(/,00$/, '');
  }

  function categoryList(type) {
    if (type === 'income' || type === 'expense') return CONFIG.categories[type].slice();
    return CONFIG.categories.income.concat(CONFIG.categories.expense);
  }

  function createEl(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function svgIcon(pathD, size) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', size || 18);
    svg.setAttribute('height', size || 18);
    svg.setAttribute('aria-hidden', 'true');
    var path = document.createElementNS(ns, 'path');
    path.setAttribute('d', pathD);
    path.setAttribute('stroke', 'currentColor');
    path.setAttribute('stroke-width', '2');
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    svg.appendChild(path);
    return svg;
  }

  var ICONS = {
    edit: 'M4 20h4L18.5 9.5a2.1 2.1 0 00-3-3L5 17v3zM13.5 6.5l3 3',
    trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 002 2h6a2 2 0 002-2l1-12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2',
    check: 'M5 12.5l4.5 4.5L19 7.5',
    alert: 'M12 8v5M12 16.5v.5M10.3 3.9L2.5 17.5A2 2 0 004.2 20.5h15.6a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z',
    repeat: 'M17 2l3 3-3 3M3 11V9a4 4 0 014-4h13M7 22l-3-3 3-3M21 13v2a4 4 0 01-4 4H4',
    pause: 'M9 6v12M15 6v12',
    play: 'M8 5.5v13l10.5-6.5z',
    plus: 'M12 5v14M5 12h14',
    history: 'M3 12a9 9 0 109-9 9.5 9.5 0 00-6.6 2.7L3 8M3 3v5h5M12 7v5l3 2',
    copy: 'M9 9h10a1 1 0 011 1v10a1 1 0 01-1 1H9a1 1 0 01-1-1V10a1 1 0 011-1zM16 9V5a1 1 0 00-1-1H5a1 1 0 00-1 1v10a1 1 0 001 1h3',
    calendar: 'M4 6a2 2 0 012-2h12a2 2 0 012 2v13a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM4 10h16M8 2v4M16 2v4'
  };

  /** Simge + metinli küçük düğme */
  function iconButton(icon, label, action, extraClass) {
    var btn = createEl('button', 'icon-btn' + (extraClass ? ' ' + extraClass : ''));
    btn.type = 'button';
    btn.dataset.action = action;
    btn.setAttribute('aria-label', label);
    btn.title = label;
    btn.appendChild(svgIcon(icon));
    return btn;
  }

  /** Türkçe: ayın günü için iyelik eki ("1'i", "2'si", "30'u") */
  function daySuffix(n) {
    var ones = { 1: "'i", 2: "'si", 3: "'ü", 4: "'ü", 5: "'i", 6: "'sı", 7: "'si", 8: "'i", 9: "'u" };
    var tens = { 10: "'u", 20: "'si", 30: "'u" };
    return n + (n % 10 === 0 ? tens[n] : ones[n % 10]);
  }

  // ------------------------------------------------------------------
  // Olay yolu (modüller arası haberleşme)
  // ------------------------------------------------------------------
  var listeners = {};
  function on(name, fn) { (listeners[name] = listeners[name] || []).push(fn); }
  function emit(name, payload) {
    (listeners[name] || []).forEach(function (fn) {
      try { fn(payload); } catch (e) { if (window.console) console.error(e); }
    });
  }

  // ------------------------------------------------------------------
  // Tercihler (localStorage – yalnızca tarayıcı tercihleri)
  // ------------------------------------------------------------------
  function loadPrefs() {
    try {
      // Kullanıcı girişi öncesinden kalan ortak tercih anahtarını temizle
      window.localStorage.removeItem('gelirGiderTakip.prefs.v1');
      var raw = window.localStorage.getItem(PREFS_KEY);
      if (!raw) return;
      var prefs = JSON.parse(raw);
      if (prefs && typeof prefs === 'object') {
        if (isValidMonth(prefs.month)) state.month = prefs.month;
        if (prefs.type === 'all' || prefs.type === 'income' || prefs.type === 'expense') state.type = prefs.type;
        if (typeof prefs.category === 'string' && categoryList(state.type).indexOf(prefs.category) !== -1) {
          state.category = prefs.category;
        }
      }
    } catch (e) {
      // Bozuk tercih verisi yok sayılır
    }
  }

  function savePrefs() {
    try {
      window.localStorage.setItem(PREFS_KEY, JSON.stringify({
        month: state.month,
        type: state.type,
        category: state.category
      }));
    } catch (e) {
      // localStorage kapalı olabilir; uygulama yine çalışır
    }
  }

  // ------------------------------------------------------------------
  // Tema
  // ------------------------------------------------------------------
  function currentTheme() {
    return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  function updateThemeButton() {
    var dark = currentTheme() === 'dark';
    el.themeToggle.setAttribute('aria-label', dark ? 'Açık temaya geç' : 'Koyu temaya geç');
    el.themeToggle.title = dark ? 'Açık tema' : 'Koyu tema';
  }

  function toggleTheme() {
    var next = currentTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    try { window.localStorage.setItem(THEME_KEY, next); } catch (e) { /* yok say */ }
    updateThemeButton();
  }

  // ------------------------------------------------------------------
  // API
  // ------------------------------------------------------------------
  function ApiError(message, errors, status, data) {
    this.name = 'ApiError';
    this.message = message;
    this.errors = errors || {};
    this.status = status || 0;
    this.data = data || {};
  }
  ApiError.prototype = Object.create(Error.prototype);

  /**
   * PHP API'sine istek gönderir.
   * @param {string} url     CONFIG.apiUrls içindeki adreslerden biri
   * @param {string} method  'GET' | 'POST'
   * @param {{query?: Object, body?: Object}} options
   */
  function api(url, method, options) {
    options = options || {};
    var init = {
      method: method,
      headers: { 'Accept': 'application/json' },
      cache: 'no-store',
      credentials: 'same-origin'
    };

    if (options.query) {
      var qs = new URLSearchParams(options.query).toString();
      url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
    }
    if (options.body) {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-Requested-With'] = 'fetch';
      init.headers['X-CSRF-Token'] = CONFIG.csrfToken;
      init.body = JSON.stringify(options.body);
    }

    return fetch(url, init).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
        if (res.status === 401) {
          // Oturum sona erdi: giriş sayfasına yönlendir
          window.location.href = (data && data.login_url) || CONFIG.loginUrl;
          throw new ApiError((data && data.message) || 'Oturumunuz sona erdi. Giriş sayfasına yönlendiriliyorsunuz…', null, 401);
        }
        if (!data) {
          throw new ApiError('Sunucudan beklenmeyen bir yanıt alındı (HTTP ' + res.status + '). PHP hatası olabilir; Apache hata günlüğünü kontrol edin.', null, res.status);
        }
        if (!res.ok || data.ok !== true) {
          throw new ApiError(data.message || 'İşlem tamamlanamadı.', data.errors, res.status, data);
        }
        return data;
      });
    }, function () {
      throw new ApiError('Sunucuya ulaşılamadı. XAMPP Control Panel\'de Apache\'nin çalıştığından emin olun.');
    });
  }

  function apiRequest(method, options) {
    return api(CONFIG.apiUrls.records, method, options);
  }

  // ------------------------------------------------------------------
  // Bildirimler
  // ------------------------------------------------------------------
  /** kind: 'success' | 'error' | 'warning' */
  function toast(message, kind, action) {
    var t = createEl('div', 'toast' + (kind === 'error' ? ' toast--error' : kind === 'warning' ? ' toast--warning' : ''));
    t.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    var icon = createEl('span', 'toast__icon');
    icon.appendChild(svgIcon(kind === 'success' || !kind ? ICONS.check : ICONS.alert, 18));
    t.appendChild(icon);
    t.appendChild(createEl('span', 'toast__msg', message));

    if (action) {
      var btn = createEl('button', 'toast__action', action.label);
      btn.type = 'button';
      btn.addEventListener('click', function () { action.onClick(); dismiss(); });
      t.appendChild(btn);
    }

    el.toasts.appendChild(t);
    var timer = setTimeout(dismiss, action || kind === 'warning' ? 7000 : 4000);

    function dismiss() {
      clearTimeout(timer);
      if (!t.parentNode) return;
      t.classList.add('is-leaving');
      setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 220);
    }
  }

  // ------------------------------------------------------------------
  // Diyaloglar
  // ------------------------------------------------------------------
  function openDialog(dialog, focusTarget) {
    delete dialog.dataset.busy;
    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }
    if (focusTarget) setTimeout(function () { focusTarget.focus(); }, 30);
  }

  function closeDialog(dialog) {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  }

  function isDialogBusy(dialog) {
    return dialog.dataset.busy === '1';
  }

  /** Düğmede yükleniyor durumunu gösterir; açık diyalog bu sırada kapatılamaz. */
  function setButtonLoading(btn, loading) {
    btn.disabled = loading;
    var sp = btn.querySelector('.spinner');
    if (sp) sp.hidden = !loading;
    var dlg = btn.closest('dialog');
    if (dlg) {
      if (loading) dlg.dataset.busy = '1';
      else delete dlg.dataset.busy;
    }
  }

  // Ortak onay penceresi (silme vb.)
  var pendingConfirm = null;

  /**
   * @param {{title?: string, lines?: Array<string|{strong: string}>, confirmLabel?: string}} opts
   * @param {function(): Promise} onConfirm  Onaylanınca çalışır; hata verirse mesajı bildirim olarak gösterilir.
   */
  function confirmAction(opts, onConfirm) {
    pendingConfirm = { run: onConfirm, onError: opts.onError };
    el.confirmTitle.textContent = opts.title || 'Silinsin mi?';
    el.confirmText.textContent = '';
    (opts.lines || []).forEach(function (line, i) {
      if (i > 0) el.confirmText.appendChild(document.createElement('br'));
      if (line && typeof line === 'object') el.confirmText.appendChild(createEl('strong', null, line.strong));
      else el.confirmText.appendChild(document.createTextNode(line));
    });
    el.confirmDeleteBtn.querySelector('.btn__text').textContent = opts.confirmLabel || 'Evet, sil';
    // Yanlışlıkla silmeyi önlemek için odak "Vazgeç" düğmesinde başlar
    openDialog(el.confirmDialog, el.confirmDialog.querySelector('[data-close-dialog]'));
  }

  function runConfirm() {
    var pending = pendingConfirm;
    if (!pending || isDialogBusy(el.confirmDialog)) return;
    setButtonLoading(el.confirmDeleteBtn, true);
    Promise.resolve().then(pending.run).then(function () {
      setButtonLoading(el.confirmDeleteBtn, false);
      closeDialog(el.confirmDialog);
    }, function (err) {
      setButtonLoading(el.confirmDeleteBtn, false);
      closeDialog(el.confirmDialog);
      toast(err && err.message ? err.message : 'İşlem tamamlanamadı.', 'error');
      if (pending.onError) pending.onError(err);
    });
  }

  // ------------------------------------------------------------------
  // Form hataları (tüm formlar için ortak)
  // ------------------------------------------------------------------
  function clearFormErrors(form) {
    var alert = form.querySelector('[data-form-alert]');
    if (alert) { alert.hidden = true; alert.textContent = ''; }
    var errs = form.querySelectorAll('[data-error-for]');
    for (var i = 0; i < errs.length; i++) { errs[i].hidden = true; errs[i].textContent = ''; }
    var invalid = form.querySelectorAll('[aria-invalid="true"]');
    for (var j = 0; j < invalid.length; j++) invalid[j].removeAttribute('aria-invalid');
  }

  function fieldInput(form, name) {
    return form.querySelector('[name="' + name + '"]:checked') || form.querySelector('[name="' + name + '"]');
  }

  function showFormErrors(form, message, errors) {
    var first = null;
    Object.keys(errors || {}).forEach(function (field) {
      var box = form.querySelector('[data-error-for="' + field + '"]');
      var input = fieldInput(form, field);
      if (box) {
        box.textContent = errors[field];
        box.hidden = false;
      }
      if (input) {
        input.setAttribute('aria-invalid', 'true');
        if (box) {
          if (!box.id) box.id = 'err-' + (form.id || 'form') + '-' + field;
          var described = (input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
          if (described.indexOf(box.id) === -1) described.push(box.id);
          input.setAttribute('aria-describedby', described.join(' '));
        }
        if (!first) first = input;
      }
    });
    // Genel mesaj (alan hataları özeti ya da dosya yazma hatası gibi alan dışı hatalar)
    var alert = form.querySelector('[data-form-alert]');
    if (alert && message) {
      alert.textContent = message;
      alert.hidden = false;
    }
    if (first) first.focus();
  }

  /** Alan düzeltildiğinde o alanın hata işaretini kaldırır. */
  function bindErrorReset(form) {
    function reset(e) {
      var target = e.target;
      if (!target.name) return;
      var input = fieldInput(form, target.name);
      if (input) input.removeAttribute('aria-invalid');
      target.removeAttribute('aria-invalid');
      var box = form.querySelector('[data-error-for="' + target.name + '"]');
      if (box) box.hidden = true;
    }
    form.addEventListener('input', reset);
    form.addEventListener('change', reset);
  }

  /**
   * Tutar alanı için istemci tarafı ön kontrol (asıl doğrulama PHP'dedir).
   * PHP tarafındaki kuralların aynısı: "1.250,75" biçiminde nokta binlik ayırıcıdır,
   * tek ayırıcı varsa (nokta ya da virgül) ondalık ayırıcı kabul edilir.
   * @returns {string|null} Hata mesajı ya da null
   */
  function amountError(raw, opts) {
    opts = opts || {};
    var amount = String(raw || '').replace(/\s|₺/g, '');
    if (!amount) {
      if (opts.optional) return null;
      return opts.emptyMessage || 'Lütfen bir tutar girin.';
    }
    if (amount.charAt(0) === '-') {
      return 'Tutar negatif olamaz.';
    }
    var normalized = amount.replace(/^\+/, '');
    var formatOk = true;
    if (normalized.indexOf('.') !== -1 && normalized.indexOf(',') !== -1) {
      formatOk = /^\d{1,3}(\.\d{3})+,\d+$/.test(normalized);
      normalized = normalized.replace(/\./g, '').replace(',', '.');
    } else {
      normalized = normalized.replace(',', '.');
    }
    var match = formatOk ? normalized.match(/^\d+(?:\.(\d+))?$/) : null;
    if (!match) return 'Geçerli bir tutar girin. Örnek: 1250,75';
    if (match[1] && match[1].length > 2) return 'Tutar en fazla iki ondalık basamak içerebilir (ör. 125,50).';
    if (!opts.allowZero && parseFloat(normalized) <= 0) return 'Tutar sıfırdan büyük olmalıdır.';
    return null;
  }

  function isISODate(value) {
    return /^\d{4}-\d{2}-\d{2}$/.test(value);
  }

  /** Tarih alanı boş ya da tarayıcıda yarım doldurulmuşsa hata mesajı döndürür. */
  function dateError(input, emptyMessage) {
    if (!input.value) {
      if (input.validity && input.validity.badInput) return 'Geçerli bir tarih girin.';
      return emptyMessage || 'Lütfen bir tarih seçin.';
    }
    if (!isISODate(input.value)) return 'Geçerli bir tarih girin.';
    return null;
  }

  // ------------------------------------------------------------------
  // Sekmeler (Panel, Bütçeler, Hedefler, Tekrarlayan)
  // ------------------------------------------------------------------
  var TAB_HASH = { panel: 'panel', budgets: 'butceler', goals: 'hedefler', recurring: 'tekrarlayan', reports: 'raporlar' };
  var tabHandlers = {};
  var activeTab = null;
  var tabButtons = Array.prototype.slice.call(document.querySelectorAll('.tabs__tab[data-tab]'));

  function registerTab(name, handlers) {
    tabHandlers[name] = handlers || {};
  }

  function tabFromHash() {
    var h = (window.location.hash || '').replace(/^#/, '');
    for (var name in TAB_HASH) {
      if (TAB_HASH.hasOwnProperty(name) && TAB_HASH[name] === h) return name;
    }
    return null;
  }

  function showTab(name, opts) {
    opts = opts || {};
    if (!TAB_HASH.hasOwnProperty(name)) name = 'panel';
    tabButtons.forEach(function (btn) {
      var selected = btn.dataset.tab === name;
      btn.setAttribute('aria-selected', selected ? 'true' : 'false');
      btn.tabIndex = selected ? 0 : -1;
      if (selected && opts.focus) btn.focus();
    });
    Object.keys(TAB_HASH).forEach(function (key) {
      var panel = $('tab-' + key);
      if (panel) panel.hidden = key !== name;
    });

    var changed = activeTab !== name;
    activeTab = name;
    if (opts.updateHash && tabFromHash() !== name) {
      try { window.history.replaceState(null, '', '#' + TAB_HASH[name]); } catch (e) { /* yok say */ }
    }
    if (changed) {
      if (opts.scroll) window.scrollTo(0, 0);
      var h = tabHandlers[name];
      if (h && typeof h.onShow === 'function') h.onShow();
      emit('tab', name);
    }
  }

  function bindTabs() {
    tabButtons.forEach(function (btn, index) {
      btn.addEventListener('click', function () { showTab(btn.dataset.tab, { updateHash: true }); });
      btn.addEventListener('keydown', function (e) {
        var next = null;
        if (e.key === 'ArrowRight') next = (index + 1) % tabButtons.length;
        else if (e.key === 'ArrowLeft') next = (index - 1 + tabButtons.length) % tabButtons.length;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabButtons.length - 1;
        if (next === null) return;
        e.preventDefault();
        showTab(tabButtons[next].dataset.tab, { updateHash: true, focus: true });
      });
    });
    window.addEventListener('hashchange', function () {
      var name = tabFromHash();
      if (name) showTab(name);
    });
  }

  // ------------------------------------------------------------------
  // Bütçe uyarıları (Panel bandı ve sekme rozeti; budgets.js de kullanır)
  // ------------------------------------------------------------------
  function budgetAlertText(a) {
    if (a.is_total) {
      if (a.status === 'over') {
        return { strong: 'Toplam aylık limit', text: ' ' + formatMoney(a.spent_cents - a.limit_cents) + ' aşıldı. Limit ' + formatMoney(a.limit_cents) + ', bu ayki toplam gider ' + formatMoney(a.spent_cents) + '.' };
      }
      if (a.spent_cents === a.limit_cents) {
        return { strong: 'Toplam aylık limitin', text: ' tamamı kullanıldı (' + formatMoney(a.limit_cents) + ').' };
      }
      return { strong: 'Toplam aylık limitin', text: ' ' + formatPercent(budgetPercent(a), true) + ' kadarı kullanıldı. Kalan: ' + formatMoney(a.remaining_cents) + '.' };
    }
    if (a.status === 'over') {
      return {
        strong: a.category,
        text: ' bütçesi ' + formatMoney(a.spent_cents - a.limit_cents) + ' aşıldı. Limit ' + formatMoney(a.limit_cents) + ', harcanan ' + formatMoney(a.spent_cents) + '.'
      };
    }
    if (a.spent_cents === a.limit_cents) {
      return { strong: a.category, text: ' limitinin tamamı kullanıldı (' + formatMoney(a.limit_cents) + '). Bundan sonraki harcamalar limiti aşar.' };
    }
    return {
      strong: a.category,
      text: ' bütçesinin ' + formatPercent(budgetPercent(a), true) + ' kadarı kullanıldı. Kalan: ' + formatMoney(a.remaining_cents) + '.'
    };
  }

  /** Harcanan / limit yüzdesi; %80 eşiğini yanlış göstermemek için aşağı yuvarlanır. */
  function budgetPercent(b) {
    if (b.limit_cents <= 0) return 0;
    return Math.floor((b.spent_cents * 1000) / b.limit_cents) / 10;
  }

  /**
   * Uyarı kutularını verilen kapsayıcıya çizer.
   * @param {HTMLElement} container
   * @param {Array} alerts  status: 'warning' | 'over'
   * @param {boolean} withLink  "Bütçelere git" bağlantısı eklensin mi
   */
  function renderBudgetAlerts(container, alerts, withLink) {
    container.textContent = '';
    container.hidden = !alerts.length;
    alerts.forEach(function (a) {
      var box = createEl('div', 'budget-alert budget-alert--' + a.status);
      box.appendChild(svgIcon(ICONS.alert, 18));
      var t = budgetAlertText(a);
      var text = createEl('span', 'budget-alert__text');
      text.appendChild(createEl('strong', null, t.strong));
      text.appendChild(document.createTextNode(t.text));
      box.appendChild(text);
      if (withLink) {
        var link = createEl('button', 'budget-alert__link', 'Bütçelere git');
        link.type = 'button';
        link.addEventListener('click', function () { showTab('budgets', { updateHash: true, scroll: true }); });
        box.appendChild(link);
      }
      container.appendChild(box);
    });
  }

  /** Seçili ayın bütçe uyarılarını Panel bandına ve "Bütçeler" sekme rozetine yansıtır. */
  function setBudgetAlerts(month, alerts) {
    if (month !== state.month) return;
    renderBudgetAlerts(el.panelBudgetAlerts, alerts, true);
    var over = alerts.filter(function (a) { return a.status === 'over'; }).length;
    el.budgetsBadge.hidden = alerts.length === 0;
    el.budgetsBadge.textContent = String(alerts.length);
    el.budgetsBadge.classList.toggle('is-danger', over > 0);
    el.budgetsBadge.title = over > 0
      ? over + ' limit aşıldı'
      : alerts.length + ' limite yaklaşıldı';
    el.budgetsBadge.setAttribute('aria-label', el.budgetsBadge.title);
  }

  // ------------------------------------------------------------------
  // Veri yükleme (Panel)
  // ------------------------------------------------------------------
  function loadData() {
    var seq = ++state.loadSeq;
    setListState('loading');
    el.recordsContainer.setAttribute('aria-busy', 'true');

    var query = { month: state.month, type: state.type };
    if (state.category) query.category = state.category;
    Object.keys(state.search).forEach(function (key) {
      if (state.search[key]) query[key] = state.search[key];
    });

    return apiRequest('GET', { query: query }).then(function (data) {
      if (seq !== state.loadSeq) return; // daha yeni bir istek var
      state.data = data;
      hidePageError();
      render();
      renderUpcoming(data.upcoming || []);
      setBudgetAlerts(query.month, data.budget_alerts || []);
      (data.warnings || []).forEach(function (w) {
        if (state.shownWarnings[w]) return;
        state.shownWarnings[w] = true;
        toast(w, 'error');
      });
      if (data.recurring_generated > 0) {
        toast(data.recurring_generated + ' tekrarlayan kayıt, günü geldiği için kayıtlarına eklendi.', 'success', {
          label: 'Tekrarlayan',
          onClick: function () { showTab('recurring', { updateHash: true, scroll: true }); }
        });
        emit('records-changed', { source: 'panel' });
      }
    }).catch(function (err) {
      if (seq !== state.loadSeq) return;
      // Kayıtlı filtre artık geçerli değilse filtreleri sıfırlayıp tekrar dene
      if (err.status === 422 && err.errors && searchErrorKeys(err.errors).length) {
        // Arama filtresi hatası: formda göster, filtreleri uygulamadan önceki duruma dön
        el.advancedFilters.hidden = false;
        el.advancedToggle.setAttribute('aria-expanded', 'true');
        showFormErrors(el.advancedFilters, err.message, err.errors);
        state.search = { q: state.search.q, min: '', max: '', from: '', to: '' };
        if (err.errors.q) state.search.q = '';
        updateAdvancedCount();
        return loadData();
      }
      if (err.status === 422 && err.errors && (err.errors.category || err.errors.type)) {
        state.type = 'all';
        state.category = '';
        syncFilterControls();
        savePrefs();
        return loadData();
      }
      state.data = null;
      showPageError(err.message);
      renderSummaryPlaceholder();
      setListState('error');
      el.recordsList.textContent = '';
      el.emptyState.hidden = true;
      el.filteredTotals.hidden = true;
    }).then(function () {
      if (seq === state.loadSeq) el.recordsContainer.setAttribute('aria-busy', 'false');
    });
  }

  function showPageError(message) {
    el.pageAlertText.textContent = message;
    el.pageAlert.hidden = false;
  }

  function hidePageError() {
    el.pageAlert.hidden = true;
  }

  // ------------------------------------------------------------------
  // Çizim
  // ------------------------------------------------------------------
  function setListState(s) {
    el.recordsContainer.setAttribute('data-state', s);
  }

  function renderMonthLabel() {
    el.monthLabelText.textContent = formatMonth(state.month);
    el.monthInput.value = state.month;
    el.currentMonthBtn.disabled = state.month === currentMonth();
    el.prevMonth.disabled = state.month <= CONFIG.minYear + '-01';
    el.nextMonth.disabled = state.month >= CONFIG.maxYear + '-12';
  }

  function render() {
    var d = state.data;
    renderMonthLabel();
    renderSummary(d.summary);
    renderBreakdown(d.expense_breakdown, d.summary.expense_cents);
    renderRecords(d);
  }

  function renderSummaryPlaceholder() {
    el.sumIncome.textContent = '—';
    el.sumExpense.textContent = '—';
    el.sumNet.textContent = '—';
    el.sumIncomeMeta.textContent = ' ';
    el.sumExpenseMeta.textContent = ' ';
    el.sumNetMeta.textContent = ' ';
    el.netChip.hidden = true;
    el.netCard.classList.remove('is-negative');
    el.spendProgressBar.style.width = '0';
    el.breakdownList.textContent = '';
    el.breakdownEmpty.hidden = false;
  }

  function renderSummary(s) {
    el.sumIncome.textContent = formatMoney(s.income_cents);
    el.sumExpense.textContent = formatMoney(s.expense_cents);
    el.sumNet.textContent = (s.net_cents < 0 ? '−' : '') + formatMoney(Math.abs(s.net_cents));

    el.sumIncomeMeta.textContent = s.income_count ? s.income_count + ' gelir kaydı' : 'Bu ay gelir kaydı yok';
    el.sumExpenseMeta.textContent = s.expense_count ? s.expense_count + ' gider kaydı' : 'Bu ay gider kaydı yok';

    var negative = s.net_cents < 0;
    el.netCard.classList.toggle('is-negative', negative);

    // Gelirin ne kadarının harcandığı
    var bar = el.spendProgressBar;
    bar.classList.remove('is-warning', 'is-danger');
    var ratio = 0;
    if (s.income_cents > 0) {
      ratio = (s.expense_cents / s.income_cents) * 100;
      el.sumNetMeta.textContent = 'Gelirinizin %' + percentFmt.format(ratio) + ' kadarı harcandı';
    } else if (s.expense_cents > 0) {
      ratio = 100;
      el.sumNetMeta.textContent = 'Bu ay gelir kaydı olmadan harcama yapıldı';
    } else {
      el.sumNetMeta.textContent = 'Bu ay henüz hareket yok';
    }
    var width = Math.min(100, Math.max(0, ratio));
    bar.style.width = width + '%';
    if (ratio >= 100) bar.classList.add('is-danger');
    else if (ratio >= 80) bar.classList.add('is-warning');
    el.spendProgress.setAttribute('aria-valuenow', String(Math.round(width)));

    el.netChip.hidden = false;
    el.netChip.className = 'chip';
    if (s.record_count === 0) {
      el.netChip.textContent = 'Kayıt yok';
      el.netChip.classList.add('chip--neutral');
    } else if (negative) {
      el.netChip.textContent = 'Bütçe açığı';
      el.netChip.classList.add('chip--negative');
    } else if (s.net_cents === 0) {
      el.netChip.textContent = 'Dengede';
      el.netChip.classList.add('chip--neutral');
    } else {
      el.netChip.textContent = 'Artıda';
    }
  }

  function renderBreakdown(items, totalExpense) {
    el.breakdownList.textContent = '';
    el.breakdownEmpty.hidden = items.length > 0;
    items.forEach(function (item) {
      var share = totalExpense > 0 ? (item.total_cents / totalExpense) * 100 : 0;
      var li = createEl('li');
      var row = createEl('div', 'breakdown__row');
      row.appendChild(createEl('span', 'breakdown__name', item.category));
      row.appendChild(createEl('span', 'breakdown__value', formatMoney(item.total_cents) + ' · %' + percentFmt.format(share)));
      var bar = createEl('div', 'breakdown__bar');
      var fill = createEl('span');
      fill.style.width = Math.max(2, share) + '%';
      bar.appendChild(fill);
      li.appendChild(row);
      li.appendChild(bar);
      li.setAttribute('aria-label', item.category + ': ' + formatMoney(item.total_cents) + ', toplam giderdeki payı yüzde ' + percentFmt.format(share));
      el.breakdownList.appendChild(li);
    });
  }

  function hasSearch() {
    var s = state.search;
    return !!(s.q || s.min || s.max || s.from || s.to);
  }

  function hasActiveFilters() {
    return state.type !== 'all' || state.category !== '' || hasSearch();
  }

  function searchErrorKeys(errors) {
    return ['q', 'min', 'max', 'from', 'to'].filter(function (k) { return errors && errors[k]; });
  }

  function rangeLabel(from, to) {
    if (from && to) return formatDate(from) + ' – ' + formatDate(to);
    if (from) return formatDate(from) + ' ve sonrası';
    return formatDate(to) + ' ve öncesi';
  }

  function renderRecords(d) {
    var records = d.records;
    el.recordsList.textContent = '';
    el.clearFiltersBtn.hidden = !hasActiveFilters();

    var monthName = formatMonth(state.month);
    var isRange = d.scope === 'range';
    if (isRange) {
      el.recordsSubtitle.textContent = 'Tarih aralığı: ' + rangeLabel(state.search.from, state.search.to) + ' · ' + d.filtered.count + ' kayıt bulundu';
    } else if (hasActiveFilters()) {
      el.recordsSubtitle.textContent = monthName + ' · ' + d.summary.record_count + ' kayıttan ' + d.filtered.count + ' tanesi gösteriliyor';
    } else {
      el.recordsSubtitle.textContent = monthName + ' · ' + d.summary.record_count + ' kayıt';
    }
    if (d.truncated) {
      el.recordsSubtitle.textContent += ' (ilk ' + d.records.length + ' tanesi listeleniyor; aramayı daraltın)';
    }

    if (records.length === 0) {
      setListState('empty');
      el.emptyState.hidden = false;
      el.filteredTotals.hidden = true;

      if (d.total_record_count === 0) {
        el.emptyTitle.textContent = 'Henüz hiç kayıt yok';
        el.emptyText.textContent = 'Bütçeni takip etmeye başlamak için ilk gelir veya gider kaydını ekle. Örneğin bu ayki bursunu, harçlığını ya da market harcamanı girebilirsin.';
        el.emptyActionBtn.textContent = 'İlk kaydını ekle';
        el.emptyActionBtn.dataset.action = 'add';
      } else if (hasSearch()) {
        el.emptyTitle.textContent = 'Aramana uyan kayıt bulunamadı';
        el.emptyText.textContent = isRange
          ? 'Seçtiğin tarih aralığında bu arama ve filtrelere uyan kayıt yok. Filtreleri temizleyerek tüm kayıtları görebilirsin.'
          : monthName + ' içinde bu arama ve filtrelere uyan kayıt yok. Başka bir ayda arıyorsan gelişmiş filtreden tarih aralığı seçebilirsin.';
        el.emptyActionBtn.textContent = 'Aramayı ve filtreleri temizle';
        el.emptyActionBtn.dataset.action = 'clear';
      } else if (d.summary.record_count === 0) {
        el.emptyTitle.textContent = monthName + ' için kayıt yok';
        el.emptyText.textContent = 'Bu ay henüz bir gelir veya gider eklenmemiş. Yeni bir kayıt ekleyebilir ya da üstten başka bir ay seçebilirsin.';
        el.emptyActionBtn.textContent = 'Bu aya kayıt ekle';
        el.emptyActionBtn.dataset.action = 'add';
      } else {
        el.emptyTitle.textContent = 'Filtrelere uyan kayıt bulunamadı';
        el.emptyText.textContent = 'Seçili tür veya kategoride bu ay kayıt yok. Filtreleri temizleyerek tüm kayıtları görebilirsin.';
        el.emptyActionBtn.textContent = 'Filtreleri temizle';
        el.emptyActionBtn.dataset.action = 'clear';
      }
      return;
    }

    setListState('list');
    el.emptyState.hidden = true;

    var frag = document.createDocumentFragment();
    records.forEach(function (r) { frag.appendChild(buildRecordItem(r)); });
    el.recordsList.appendChild(frag);

    if (state.highlightId) {
      var item = el.recordsList.querySelector('[data-id="' + state.highlightId + '"]');
      if (item) item.classList.add('is-new');
      state.highlightId = null;
    }

    // Filtrelenmiş toplamlar
    el.filteredTotals.textContent = '';
    var f = d.filtered;
    if (hasActiveFilters()) {
      appendTotal('Gösterilen kayıt', String(f.count));
      if (state.type !== 'expense') appendTotal('Gelir', formatMoney(f.income_cents));
      if (state.type !== 'income') appendTotal('Gider', formatMoney(f.expense_cents));
      el.filteredTotals.hidden = false;
    } else {
      el.filteredTotals.hidden = true;
    }
  }

  function appendTotal(label, value) {
    var span = createEl('span', null, label + ': ');
    span.appendChild(createEl('strong', null, value));
    el.filteredTotals.appendChild(span);
  }

  function buildRecordItem(r) {
    var li = createEl('li', 'record record--' + r.type);
    li.dataset.id = r.id;

    var date = createEl('time', 'record__date', formatDate(r.date));
    date.dateTime = r.date;
    date.title = formatDateLong(r.date);

    var cat = createEl('div', 'record__category');
    cat.appendChild(createEl('span', 'badge badge--' + r.type, TYPE_LABELS[r.type]));
    var catName = createEl('span', 'record__category-name', r.category);
    catName.title = r.category;
    cat.appendChild(catName);
    if (r.recurring_id) {
      // Tekrarlayan tanımdan otomatik oluşturulan kayıt
      var auto = createEl('span', 'record__auto');
      auto.title = 'Tekrarlayan ' + (r.type === 'income' ? 'gelirden' : 'giderden') + ' otomatik oluşturuldu';
      auto.setAttribute('role', 'img');
      auto.setAttribute('aria-label', 'Tekrarlayan ' + (r.type === 'income' ? 'gelir' : 'gider'));
      auto.appendChild(svgIcon(ICONS.repeat, 15));
      cat.appendChild(auto);
    }

    var desc = createEl('div', 'record__desc' + (r.description ? '' : ' is-empty'), r.description || 'Açıklama yok');
    if (r.description) desc.title = r.description;

    var amount = createEl('div', 'record__amount', formatSigned(r.amount_cents, r.type));
    amount.setAttribute('aria-label', TYPE_LABELS[r.type] + ' ' + formatMoney(r.amount_cents));

    var actions = createEl('div', 'record__actions');
    actions.appendChild(iconButton(ICONS.copy, 'Kopyala: ' + r.category + ', ' + formatDate(r.date), 'copy'));
    actions.appendChild(iconButton(ICONS.edit, 'Düzenle: ' + r.category + ', ' + formatDate(r.date), 'edit'));
    actions.appendChild(iconButton(ICONS.trash, 'Sil: ' + r.category + ', ' + formatDate(r.date), 'delete', 'icon-btn--danger'));
    // Görünen ipucu kısa kalsın
    actions.children[0].title = 'Kopyala (bugünün tarihiyle yeni kayıt)';
    actions.children[1].title = 'Düzenle';
    actions.children[2].title = 'Sil';

    li.appendChild(date);
    li.appendChild(cat);
    li.appendChild(desc);
    li.appendChild(amount);
    li.appendChild(actions);
    return li;
  }

  /** Panel yan sütunu: önümüzdeki 7 gündeki tekrarlayan gelir ve giderler */
  function renderUpcoming(items) {
    el.upcomingList.textContent = '';
    el.upcomingEmpty.hidden = items.length > 0;
    items.forEach(function (it) {
      var li = createEl('li', 'upcoming__item upcoming__item--' + it.type);
      var btn = createEl('button', 'upcoming__btn');
      btn.type = 'button';
      var when = it.days_left === 0 ? 'Bugün' : it.days_left === 1 ? 'Yarın' : it.days_left + ' gün sonra';
      var day = createEl('span', 'upcoming__when' + (it.days_left <= 1 ? ' is-soon' : ''), when);
      var main = createEl('span', 'upcoming__main');
      main.appendChild(createEl('span', 'upcoming__name', it.name));
      main.appendChild(createEl('span', 'upcoming__meta', formatDate(it.next_due_date) + ' · ' + it.category));
      var amount = createEl('span', 'upcoming__amount', formatSigned(it.amount_cents, it.type));
      btn.appendChild(day);
      btn.appendChild(main);
      btn.appendChild(amount);
      btn.setAttribute('aria-label', it.name + ', ' + TYPE_LABELS[it.type].toLocaleLowerCase('tr-TR') + ' ' + formatMoney(it.amount_cents) + ', ' + formatDateLong(it.next_due_date) + ' (' + when.toLocaleLowerCase('tr-TR') + ')');
      btn.addEventListener('click', function () { showTab('recurring', { updateHash: true, scroll: true }); });
      li.appendChild(btn);
      el.upcomingList.appendChild(li);
    });
  }

  // ------------------------------------------------------------------
  // Arama ve gelişmiş filtreler
  // ------------------------------------------------------------------
  function updateAdvancedCount() {
    var s = state.search;
    var n = (s.min ? 1 : 0) + (s.max ? 1 : 0) + (s.from || s.to ? 1 : 0);
    el.advancedCount.hidden = n === 0;
    el.advancedCount.textContent = String(n);
  }

  function syncSearchControls() {
    el.searchInput.value = state.search.q;
    el.filterMin.value = state.search.min;
    el.filterMax.value = state.search.max;
    el.filterFrom.value = state.search.from;
    el.filterTo.value = state.search.to;
    updateAdvancedCount();
  }

  function applyAdvancedFilters(evt) {
    if (evt) evt.preventDefault();
    var form = el.advancedFilters;
    clearFormErrors(form);
    var values = {
      min: el.filterMin.value.trim(),
      max: el.filterMax.value.trim(),
      from: el.filterFrom.value,
      to: el.filterTo.value
    };
    var errors = {};
    var minErr = amountError(values.min, { optional: true, allowZero: true });
    var maxErr = amountError(values.max, { optional: true, allowZero: true });
    if (minErr) errors.min = minErr;
    if (maxErr) errors.max = maxErr;
    if (!values.from && el.filterFrom.validity && el.filterFrom.validity.badInput) errors.from = 'Geçerli bir tarih girin.';
    if (!values.to && el.filterTo.validity && el.filterTo.validity.badInput) errors.to = 'Geçerli bir tarih girin.';
    if (values.from && values.to && values.from > values.to) errors.to = 'Bitiş tarihi başlangıç tarihinden önce olamaz.';
    if (Object.keys(errors).length) {
      showFormErrors(form, 'Lütfen filtrelerdeki hataları düzeltin.', errors);
      return;
    }
    state.search.min = values.min;
    state.search.max = values.max;
    state.search.from = values.from;
    state.search.to = values.to;
    updateAdvancedCount();
    loadData();
  }

  function clearAdvancedFilters() {
    clearFormErrors(el.advancedFilters);
    state.search.min = state.search.max = state.search.from = state.search.to = '';
    syncSearchControls();
    loadData();
  }

  var searchTimer = null;
  function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function () {
      var q = el.searchInput.value.trim();
      if (q === state.search.q) return;
      state.search.q = q;
      loadData();
    }, 300);
  }

  function findRecord(id) {
    if (!state.data) return null;
    for (var i = 0; i < state.data.records.length; i++) {
      if (state.data.records[i].id === id) return state.data.records[i];
    }
    return null;
  }

  // ------------------------------------------------------------------
  // Filtreler ve ay seçimi
  // ------------------------------------------------------------------
  function fillCategoryFilter() {
    var select = el.categoryFilter;
    select.textContent = '';
    select.appendChild(new Option('Tüm kategoriler', ''));

    function addGroup(label, cats) {
      var group = document.createElement('optgroup');
      group.label = label;
      cats.forEach(function (c) { group.appendChild(new Option(c, c)); });
      select.appendChild(group);
    }

    if (state.type === 'all') {
      addGroup('Gelir', CONFIG.categories.income);
      addGroup('Gider', CONFIG.categories.expense);
    } else {
      addGroup(TYPE_LABELS[state.type], CONFIG.categories[state.type]);
    }
    select.value = state.category;
    if (select.value !== state.category) {
      state.category = '';
      select.value = '';
    }
  }

  function syncFilterControls() {
    var radios = document.querySelectorAll('input[name="typeFilter"]');
    for (var i = 0; i < radios.length; i++) radios[i].checked = radios[i].value === state.type;
    fillCategoryFilter();
  }

  function setMonth(month) {
    if (!isValidMonth(month) || month === state.month) return;
    state.month = month;
    savePrefs();
    renderMonthLabel();
    // Yeni ayın uyarıları gelene kadar eski ayınkiler gösterilmesin
    setBudgetAlerts(month, []);
    loadData();
    emit('month', month);
  }

  function clearFilters() {
    state.type = 'all';
    state.category = '';
    state.search = { q: '', min: '', max: '', from: '', to: '' };
    clearTimeout(searchTimer);
    clearFormErrors(el.advancedFilters);
    syncSearchControls();
    syncFilterControls();
    savePrefs();
    loadData();
  }

  // ------------------------------------------------------------------
  // Kayıt formu
  // ------------------------------------------------------------------
  function formType() {
    var checked = el.recordForm.querySelector('input[name="type"]:checked');
    return checked ? checked.value : 'expense';
  }

  function setFormType(type) {
    var radios = el.recordForm.querySelectorAll('input[name="type"]');
    for (var i = 0; i < radios.length; i++) radios[i].checked = radios[i].value === type;
  }

  function fillCategoryInput(type, selected) {
    var select = el.categoryInput;
    select.textContent = '';
    select.appendChild(new Option('Kategori seçin', ''));
    select.options[0].disabled = true;
    CONFIG.categories[type].forEach(function (c) { select.appendChild(new Option(c, c)); });
    select.value = selected && CONFIG.categories[type].indexOf(selected) !== -1 ? selected : '';
  }

  function defaultDateForMonth() {
    if (CONFIG.today.slice(0, 7) === state.month) return CONFIG.today;
    return state.month + '-01';
  }

  function updateDescriptionCounter() {
    var len = el.descriptionInput.value.length;
    el.descriptionCounter.textContent = len + ' / ' + CONFIG.descriptionMaxLength;
    el.descriptionCounter.classList.toggle('is-limit', len >= CONFIG.descriptionMaxLength);
  }

  /** Sunucuya göndermeden önce temel kontroller (asıl doğrulama PHP'dedir). */
  function clientValidate(values) {
    var errors = {};
    var amountErr = amountError(values.amount);
    if (amountErr) errors.amount = amountErr;
    if (!values.category) errors.category = 'Lütfen bir kategori seçin.';
    var dErr = dateError(el.dateInput);
    if (dErr) errors.date = dErr;
    if (values.description.length > CONFIG.descriptionMaxLength) {
      errors.description = 'Açıklama en fazla ' + CONFIG.descriptionMaxLength + ' karakter olabilir.';
    }
    return errors;
  }

  /**
   * @param {Object|null} record  Düzenlenecek (ya da kopyalanacak) kayıt
   * @param {boolean} asCopy      true ise kayıt kopyalanır: aynı bilgilerle bugünün tarihinde yeni kayıt
   */
  function openRecordForm(record, asCopy) {
    clearFormErrors(el.recordForm);
    state.editingId = record && !asCopy ? record.id : null;
    el.recordDialogTitle.textContent = asCopy ? 'Kaydı kopyala' : record ? 'Kaydı düzenle' : 'Yeni kayıt ekle';
    el.saveBtn.querySelector('.btn__text').textContent = record && !asCopy ? 'Değişiklikleri kaydet' : 'Kaydet';

    var type = record ? record.type : (state.type === 'income' ? 'income' : 'expense');
    setFormType(type);
    fillCategoryInput(type, record ? record.category : (state.category && CONFIG.categories[type].indexOf(state.category) !== -1 ? state.category : ''));
    el.amountInput.value = record ? amountToInput(record.amount) : '';
    el.dateInput.value = record && !asCopy ? record.date : asCopy ? CONFIG.today : defaultDateForMonth();
    el.descriptionInput.value = record ? record.description : '';
    updateDescriptionCounter();

    openDialog(el.recordDialog, el.amountInput);
  }

  var STATUS_RANK = { ok: 0, warning: 1, over: 2 };

  function alertStatusFor(alerts, category) {
    for (var i = 0; i < (alerts || []).length; i++) {
      if (category === null ? alerts[i].is_total : (!alerts[i].is_total && alerts[i].category === category)) return alerts[i];
    }
    return null;
  }

  function submitRecordForm(evt) {
    evt.preventDefault();
    if (state.saving) return;
    clearFormErrors(el.recordForm);

    var values = {
      type: formType(),
      amount: el.amountInput.value.trim(),
      category: el.categoryInput.value,
      date: el.dateInput.value,
      description: el.descriptionInput.value.trim()
    };

    var clientErrors = clientValidate(values);
    if (Object.keys(clientErrors).length) {
      showFormErrors(el.recordForm, 'Lütfen formdaki hataları düzeltin.', clientErrors);
      return;
    }

    var isEdit = !!state.editingId;
    var body = {
      action: isEdit ? 'update' : 'create',
      type: values.type,
      amount: values.amount,
      category: values.category,
      date: values.date,
      description: values.description
    };
    if (isEdit) body.id = state.editingId;

    // Kayıttan önceki bütçe durumu: kayıt limiti aşarsa ayrıca uyarmak için
    var prevMonth = state.month;
    var prevAlert = state.data ? alertStatusFor(state.data.budget_alerts, values.category) : null;
    var prevTotal = state.data ? alertStatusFor(state.data.budget_alerts, null) : null;

    state.saving = true;
    setButtonLoading(el.saveBtn, true);

    apiRequest('POST', { body: body }).then(function (res) {
      setButtonLoading(el.saveBtn, false);
      closeDialog(el.recordDialog);
      var rec = res.record;
      state.highlightId = rec.id;
      var recMonth = rec.date.slice(0, 7);
      if (recMonth !== state.month) {
        toast(res.message + ' Kayıt ' + formatMonth(recMonth) + ' ayında görünüyor.', 'success', {
          label: 'Göster',
          onClick: function () { state.highlightId = rec.id; setMonth(recMonth); }
        });
      } else {
        toast(res.message, 'success');
      }
      emit('records-changed', { source: 'panel' });
      return loadData().then(function () {
        if (rec.type !== 'expense' || recMonth !== prevMonth || state.month !== prevMonth || !state.data) return;
        var now = alertStatusFor(state.data.budget_alerts, rec.category);
        var before = prevAlert ? prevAlert.status : 'ok';
        var nowTotal = alertStatusFor(state.data.budget_alerts, null);
        if (!(now && STATUS_RANK[now.status] > STATUS_RANK[before]) && nowTotal && STATUS_RANK[nowTotal.status] > STATUS_RANK[prevTotal ? prevTotal.status : 'ok']) {
          now = nowTotal;
          before = 'ok';
        }
        if (now && STATUS_RANK[now.status] > STATUS_RANK[before]) {
          var t = budgetAlertText(now);
          toast((now.status === 'over' ? 'Bütçe aşıldı: ' : 'Bütçe uyarısı: ') + t.strong + t.text, 'warning', {
            label: 'Bütçeler',
            onClick: function () { showTab('budgets', { updateHash: true, scroll: true }); }
          });
        }
      });
    }).catch(function (err) {
      setButtonLoading(el.saveBtn, false);
      if (err.status === 404) {
        closeDialog(el.recordDialog);
        toast(err.message, 'error');
        loadData();
        return;
      }
      showFormErrors(el.recordForm, err.message, err.errors);
    }).then(function () {
      state.saving = false;
    });
  }

  // ------------------------------------------------------------------
  // Silme
  // ------------------------------------------------------------------
  function openDeleteConfirm(record) {
    var lines = [{ strong: formatDateLong(record.date) + ' · ' + record.category + ' · ' + formatSigned(record.amount_cents, record.type) }];
    if (record.description) lines.push('“' + record.description + '”');
    if (record.recurring_id) lines.push('Bu kayıt tekrarlayan bir tanımdan oluşturuldu; silinirse o ayınki yeniden eklenmez.');
    lines.push('Bu işlem geri alınamaz.');

    confirmAction({
      title: 'Kayıt silinsin mi?',
      lines: lines,
      onError: function (err) { if (err && err.status === 404) loadData(); }
    }, function () {
      return apiRequest('POST', { body: { action: 'delete', id: record.id } }).then(function (res) {
        toast(res.message, 'success');
        emit('records-changed', { source: 'panel' });
        loadData();
      });
    });
  }

  // ------------------------------------------------------------------
  // Olaylar
  // ------------------------------------------------------------------
  function bindEvents() {
    el.prevMonth.addEventListener('click', function () { setMonth(shiftMonth(state.month, -1)); });
    el.nextMonth.addEventListener('click', function () { setMonth(shiftMonth(state.month, 1)); });
    el.currentMonthBtn.addEventListener('click', function () { setMonth(currentMonth()); });

    el.monthLabel.addEventListener('click', function () {
      var input = el.monthInput;
      try {
        if (typeof input.showPicker === 'function') {
          input.showPicker();
          return;
        }
      } catch (e) { /* aşağıdaki yedek yönteme geç */ }
      // showPicker desteklenmiyorsa ay alanını görünür yap
      input.classList.add('is-visible');
      el.monthLabel.hidden = true;
      input.focus();
    });
    el.monthInput.addEventListener('change', function () {
      if (isValidMonth(el.monthInput.value)) setMonth(el.monthInput.value);
      else el.monthInput.value = state.month;
    });
    el.monthInput.addEventListener('blur', function () {
      if (el.monthInput.classList.contains('is-visible')) {
        el.monthInput.classList.remove('is-visible');
        el.monthLabel.hidden = false;
      }
    });

    el.themeToggle.addEventListener('click', toggleTheme);
    el.addRecordBtn.addEventListener('click', function () { openRecordForm(null); });
    el.retryBtn.addEventListener('click', function () { loadData(); });

    // Tür filtresi
    var typeRadios = document.querySelectorAll('input[name="typeFilter"]');
    for (var i = 0; i < typeRadios.length; i++) {
      typeRadios[i].addEventListener('change', function (e) {
        state.type = e.target.value;
        fillCategoryFilter();
        savePrefs();
        loadData();
      });
    }

    el.categoryFilter.addEventListener('change', function () {
      state.category = el.categoryFilter.value;
      savePrefs();
      loadData();
    });

    el.clearFiltersBtn.addEventListener('click', clearFilters);

    // Arama ve gelişmiş filtreler
    el.searchInput.addEventListener('input', onSearchInput);
    el.searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(searchTimer);
        state.search.q = el.searchInput.value.trim();
        loadData();
      }
      if (e.key === 'Escape' && el.searchInput.value) { e.preventDefault(); el.searchInput.value = ''; onSearchInput(); }
    });
    el.advancedToggle.addEventListener('click', function () {
      var open = el.advancedFilters.hidden;
      el.advancedFilters.hidden = !open;
      el.advancedToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) el.filterMin.focus();
    });
    el.advancedFilters.addEventListener('submit', applyAdvancedFilters);
    el.advancedClear.addEventListener('click', clearAdvancedFilters);
    bindErrorReset(el.advancedFilters);

    el.emptyActionBtn.addEventListener('click', function () {
      if (el.emptyActionBtn.dataset.action === 'clear') clearFilters();
      else openRecordForm(null);
    });

    // Kayıt listesindeki düzenle/sil düğmeleri (olay delegasyonu)
    el.recordsList.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-action]');
      if (!btn) return;
      var li = btn.closest('.record');
      var record = li ? findRecord(li.dataset.id) : null;
      if (!record) return;
      if (btn.dataset.action === 'copy') openRecordForm(record, true);
      else if (btn.dataset.action === 'edit') openRecordForm(record);
      else if (btn.dataset.action === 'delete') openDeleteConfirm(record);
    });

    // Kayıt formu
    el.recordForm.addEventListener('submit', submitRecordForm);
    var formTypeRadios = el.recordForm.querySelectorAll('input[name="type"]');
    for (var j = 0; j < formTypeRadios.length; j++) {
      formTypeRadios[j].addEventListener('change', function () {
        fillCategoryInput(formType(), el.categoryInput.value);
        // Tür değişince kategori listesi yenilenir; eski kategori hatası artık geçerli değil
        el.categoryInput.removeAttribute('aria-invalid');
        var box = el.recordForm.querySelector('[data-error-for="category"]');
        if (box) box.hidden = true;
      });
    }
    el.descriptionInput.addEventListener('input', updateDescriptionCounter);
    bindErrorReset(el.recordForm);

    // Tüm diyaloglar: kapatma düğmeleri, arka plana tıklama, işlem sürerken Esc ile kapanmama
    var closers = document.querySelectorAll('[data-close-dialog]');
    for (var k = 0; k < closers.length; k++) {
      closers[k].addEventListener('click', function (e) {
        var dlg = e.currentTarget.closest('dialog');
        if (dlg && !isDialogBusy(dlg)) closeDialog(dlg);
      });
    }
    Array.prototype.forEach.call(document.querySelectorAll('dialog'), function (dlg) {
      dlg.addEventListener('mousedown', function (e) {
        if (e.target === dlg && !isDialogBusy(dlg)) {
          var rect = dlg.getBoundingClientRect();
          var inside = e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom;
          if (!inside) closeDialog(dlg);
        }
      });
      dlg.addEventListener('cancel', function (e) {
        if (isDialogBusy(dlg)) e.preventDefault();
      });
    });
    el.confirmDialog.addEventListener('close', function () {
      if (!isDialogBusy(el.confirmDialog)) pendingConfirm = null;
    });
    el.confirmDeleteBtn.addEventListener('click', runConfirm);

    // Klavye kısayolu: "N" yeni kayıt (bir alanda yazı yazılmıyorken)
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'n' && e.key !== 'N') return;
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      var tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
      if (document.querySelector('dialog[open]')) return;
      e.preventDefault();
      openRecordForm(null);
    });

    // Diğer sekmelerdeki değişiklikler (tekrarlayan kayıt vb.) Paneli de etkiler
    on('records-changed', function (info) {
      if (info && info.source === 'panel') return;
      loadData();
    });

    bindTabs();
  }

  // ------------------------------------------------------------------
  // Modüllerin kullandığı ortak arayüz
  // ------------------------------------------------------------------
  window.GGT = {
    config: CONFIG,
    $: $,
    api: api,
    ApiError: ApiError,
    toast: toast,
    on: on,
    emit: emit,
    createEl: createEl,
    svgIcon: svgIcon,
    iconButton: iconButton,
    ICONS: ICONS,
    formatMoney: formatMoney,
    formatSigned: formatSigned,
    formatDate: formatDate,
    formatDateLong: formatDateLong,
    formatMonth: formatMonth,
    formatPercent: formatPercent,
    amountToInput: amountToInput,
    daySuffix: daySuffix,
    openDialog: openDialog,
    closeDialog: closeDialog,
    setButtonLoading: setButtonLoading,
    confirm: confirmAction,
    clearFormErrors: clearFormErrors,
    showFormErrors: showFormErrors,
    bindErrorReset: bindErrorReset,
    amountError: amountError,
    dateError: dateError,
    registerTab: registerTab,
    showTab: showTab,
    activeTab: function () { return activeTab; },
    getMonth: function () { return state.month; },
    today: function () { return CONFIG.today; },
    budgetPercent: budgetPercent,
    budgetAlertText: budgetAlertText,
    renderBudgetAlerts: renderBudgetAlerts,
    setBudgetAlerts: setBudgetAlerts
  };

  // ------------------------------------------------------------------
  // Başlat
  // ------------------------------------------------------------------
  function init() {
    loadPrefs();
    syncFilterControls();
    syncSearchControls();
    updateThemeButton();
    renderMonthLabel();
    bindEvents();
    loadData();
    (CONFIG.flashes || []).forEach(function (f) {
      toast(f.message, f.type === 'error' ? 'error' : 'success');
    });
    // Modül betikleri (defer) çalışıp sekmelerini kaydettikten sonra doğru sekmeyi aç
    document.addEventListener('DOMContentLoaded', function () {
      showTab(tabFromHash() || 'panel');
    });
  }

  init();
})();
