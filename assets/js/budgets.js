/*
 * Kategori bütçe limitleri (Bütçeler sekmesi)
 *
 * - Limitler ay + gider kategorisi başına tutulur ve PHP API'si (api/budgets.php) ile JSON dosyasına yazılır.
 * - Harcanan tutar yalnızca aynı ay ve kategorideki GİDER kayıtlarından hesaplanır (sunucuda).
 * - %80 ve üzerinde uyarı, %100'ü aşınca ayrı bir aşım uyarısı gösterilir (tarayıcı bildirimi kullanılmaz).
 * - Ayrıca tüm giderler için toplam aylık limit ve limitlerin yeni aylara otomatik taşınması ayarlanabilir.
 */
(function () {
  'use strict';

  var G = window.GGT;
  if (!G) return;
  var $ = G.$;
  var URL = G.config.apiUrls.budgets;
  var EXPENSE_CATEGORIES = G.config.categories.expense;

  var el = {
    subtitle: $('budgetsSubtitle'),
    copyBtn: $('copyBudgetsBtn'),
    addBtn: $('addBudgetBtn'),
    totals: $('budgetTotals'),
    totalLimit: $('budgetTotalLimit'),
    totalSpent: $('budgetTotalSpent'),
    totalRemainingLabel: $('budgetTotalRemainingLabel'),
    totalRemaining: $('budgetTotalRemaining'),
    alerts: $('budgetAlerts'),
    view: $('budgetView'),
    list: $('budgetList'),
    empty: $('budgetEmpty'),
    emptyTitle: $('budgetEmptyTitle'),
    emptyBtn: $('budgetEmptyBtn'),
    unbudgeted: $('unbudgeted'),
    unbudgetedList: $('unbudgetedList'),

    dialog: $('budgetDialog'),
    dialogTitle: $('budgetDialogTitle'),
    form: $('budgetForm'),
    monthLabel: $('budgetMonthLabel'),
    category: $('budgetCategory'),
    existingNote: $('budgetExistingNote'),
    limit: $('budgetLimit'),
    submit: null,

    totalBox: $('totalLimitBox'),
    autoCarry: $('autoCarryInput'),
    totalDialog: $('totalDialog'),
    totalForm: $('totalForm'),
    totalMonthLabel: $('totalMonthLabel'),
    totalInput: $('totalLimit'),
    totalRemoveBtn: $('totalRemoveBtn'),
    totalSubmit: null
  };
  el.submit = el.form.querySelector('[data-submit]');
  el.totalSubmit = el.totalForm.querySelector('[data-submit]');

  var state = {
    data: null,
    month: null,       // yüklü verinin ayı
    stale: true,
    loadSeq: 0,
    formMonth: null,   // formun açıldığı ay
    original: null,    // formun açıldığı limit (düzenleme) ya da null (ekleme)
    editing: null,     // şu an düzenlenen limit (kategori seçimine göre değişebilir)
    saving: false
  };

  // ------------------------------------------------------------------
  // Yükleme
  // ------------------------------------------------------------------
  function load() {
    var seq = ++state.loadSeq;
    var month = G.getMonth();
    state.stale = false;
    el.view.setAttribute('data-state', 'loading');
    el.view.setAttribute('aria-busy', 'true');
    el.subtitle.textContent = G.formatMonth(month);

    return G.api(URL, 'GET', { query: { month: month } }).then(function (data) {
      if (seq !== state.loadSeq) return;
      state.data = data;
      state.month = month;
      render();
      G.setBudgetAlerts(month, alertsOf(data));
    }).catch(function (err) {
      if (seq !== state.loadSeq) return;
      state.data = null;
      state.stale = true;
      el.view.setAttribute('data-state', 'error');
      el.totalBox.textContent = '';
      el.list.textContent = '';
      el.empty.hidden = true;
      el.totals.hidden = true;
      el.alerts.hidden = true;
      el.unbudgeted.hidden = true;
      el.copyBtn.hidden = true;
      el.subtitle.textContent = G.formatMonth(month) + ' · yüklenemedi';
      G.toast(err.message, 'error', { label: 'Tekrar dene', onClick: load });
    }).then(function () {
      if (seq === state.loadSeq) el.view.setAttribute('aria-busy', 'false');
    });
  }

  /** Uyarı durumundaki limitler; toplam aylık limit varsa ve uyarıdaysa en başta */
  function alertsOf(data) {
    var list = data.budgets.filter(function (b) { return b.status !== 'ok'; });
    if (data.total_limit && data.total_limit.status !== 'ok') list.unshift(data.total_limit);
    return list;
  }

  function refreshIfVisible() {
    state.stale = true;
    if (G.activeTab() === 'budgets') load();
  }

  // ------------------------------------------------------------------
  // Çizim
  // ------------------------------------------------------------------
  function render() {
    var d = state.data;
    var monthName = G.formatMonth(state.month);
    var count = d.budgets.length;

    el.subtitle.textContent = monthName + ' · ' + (count ? count + ' kategori limiti' : 'limit yok');
    el.copyBtn.hidden = !d.has_previous;
    G.renderBudgetAlerts(el.alerts, alertsOf(d), false);
    renderTotal(d.total_limit);
    el.autoCarry.checked = !!d.auto_carry;

    // Toplamlar
    el.totals.hidden = count === 0;
    if (count) {
      var t = d.totals;
      el.totalLimit.textContent = G.formatMoney(t.limit_cents);
      el.totalSpent.textContent = G.formatMoney(t.spent_cents);
      var over = t.remaining_cents < 0;
      el.totalRemainingLabel.textContent = over ? 'Toplam aşım' : 'Kalan';
      el.totalRemaining.textContent = G.formatMoney(Math.abs(t.remaining_cents));
      el.totalRemaining.classList.toggle('is-negative', over);
    }

    // Liste
    el.list.textContent = '';
    if (!count) {
      el.view.setAttribute('data-state', 'empty');
      el.empty.hidden = false;
      el.emptyTitle.textContent = monthName + ' için bütçe limiti yok';
    } else {
      el.view.setAttribute('data-state', 'list');
      el.empty.hidden = true;
      var frag = document.createDocumentFragment();
      d.budgets.forEach(function (b) { frag.appendChild(buildItem(b)); });
      el.list.appendChild(frag);
    }

    // Limiti olmayan harcamalar
    el.unbudgetedList.textContent = '';
    el.unbudgeted.hidden = d.unbudgeted.length === 0;
    d.unbudgeted.forEach(function (u) {
      var li = G.createEl('li', 'unbudgeted__item');
      li.appendChild(G.createEl('span', null, u.category));
      li.appendChild(G.createEl('span', 'amount', G.formatMoney(u.spent_cents)));
      var btn = G.createEl('button', 'btn btn--ghost btn--sm', 'Limit ekle');
      btn.type = 'button';
      btn.dataset.category = u.category;
      btn.setAttribute('aria-label', u.category + ' için limit ekle');
      li.appendChild(btn);
      el.unbudgetedList.appendChild(li);
    });
  }

  /** Toplam aylık limit kutusu */
  function renderTotal(total) {
    var box = el.totalBox;
    box.textContent = '';
    box.className = 'total-limit' + (total ? ' total-limit--' + total.status : ' total-limit--empty');
    var head = G.createEl('div', 'total-limit__head');
    var title = G.createEl('div', 'total-limit__title');
    title.appendChild(G.createEl('strong', null, 'Toplam aylık limit'));
    title.appendChild(G.createEl('span', 'total-limit__hint', total
      ? 'Bu ayki tüm gider kayıtları sayılır'
      : 'Kategori ayırmadan tüm giderlere tek bir üst sınır koyabilirsin'));
    head.appendChild(title);
    var btn = G.createEl('button', 'btn btn--ghost btn--sm', total ? 'Düzenle' : 'Toplam limit belirle');
    btn.type = 'button';
    btn.dataset.action = 'total';
    head.appendChild(btn);
    box.appendChild(head);
    if (!total) return;

    var percent = G.budgetPercent(total);
    var progress = G.createEl('div', 'progress');
    progress.setAttribute('role', 'progressbar');
    progress.setAttribute('aria-label', 'Toplam aylık limitin kullanılan oranı');
    progress.setAttribute('aria-valuemin', '0');
    progress.setAttribute('aria-valuemax', '100');
    progress.setAttribute('aria-valuenow', String(Math.min(100, Math.round(percent))));
    progress.setAttribute('aria-valuetext', G.formatPercent(percent, true));
    var bar = G.createEl('span', 'progress__bar' + (total.status === 'over' ? ' is-danger' : total.status === 'warning' ? ' is-warning' : ''));
    bar.style.width = Math.min(100, Math.max(0, percent)) + '%';
    progress.appendChild(bar);
    box.appendChild(progress);

    var amounts = G.createEl('div', 'budget-item__amounts');
    var used = G.createEl('span', null, 'Harcanan ');
    used.appendChild(G.createEl('strong', null, G.formatMoney(total.spent_cents)));
    used.appendChild(document.createTextNode(' / ' + G.formatMoney(total.limit_cents)));
    amounts.appendChild(used);
    if (total.remaining_cents < 0) {
      amounts.appendChild(G.createEl('span', 'is-over', G.formatMoney(-total.remaining_cents) + ' aşıldı'));
    } else {
      var rest = G.createEl('span', null, 'Kalan ');
      rest.appendChild(G.createEl('strong', null, G.formatMoney(total.remaining_cents)));
      amounts.appendChild(rest);
    }
    amounts.appendChild(G.createEl('span', total.status === 'over' ? 'is-over' : null, G.formatPercent(percent, true) + ' kullanıldı'));
    box.appendChild(amounts);
  }

  function openTotalForm() {
    if (!state.data) return;
    var total = state.data.total_limit;
    G.clearFormErrors(el.totalForm);
    state.totalMonth = state.month;
    el.totalMonthLabel.textContent = G.formatMonth(state.month) + ' bütçesi';
    el.totalInput.value = total ? G.amountToInput(total.limit) : '';
    el.totalRemoveBtn.hidden = !total;
    G.openDialog(el.totalDialog, el.totalInput);
  }

  function saveTotal(limit) {
    if (state.saving) return;
    state.saving = true;
    var btn = limit === '' ? el.totalRemoveBtn : el.totalSubmit;
    G.setButtonLoading(btn, true);
    G.api(URL, 'POST', { body: { action: 'set_total', month: state.totalMonth, limit: limit } }).then(function (res) {
      G.setButtonLoading(btn, false);
      G.closeDialog(el.totalDialog);
      G.toast(res.message, 'success');
      if (res.total_limit && res.total_limit.status !== 'ok') {
        var t = G.budgetAlertText(res.total_limit);
        G.toast((res.total_limit.status === 'over' ? 'Bütçe aşıldı: ' : 'Bütçe uyarısı: ') + t.strong + t.text, 'warning');
      }
      return load();
    }).catch(function (err) {
      G.setButtonLoading(btn, false);
      G.showFormErrors(el.totalForm, err.message, err.errors);
    }).then(function () {
      state.saving = false;
    });
  }

  function submitTotal(evt) {
    evt.preventDefault();
    G.clearFormErrors(el.totalForm);
    var err = G.amountError(el.totalInput.value, { emptyMessage: 'Lütfen toplam limiti girin. Kaldırmak için "Limiti kaldır" düğmesini kullan.' });
    if (err) {
      G.showFormErrors(el.totalForm, null, { limit: err });
      return;
    }
    saveTotal(el.totalInput.value.trim());
  }

  function toggleAutoCarry() {
    var enabled = el.autoCarry.checked;
    el.autoCarry.disabled = true;
    G.api(URL, 'POST', { body: { action: 'set_auto_carry', enabled: enabled } }).then(function (res) {
      G.toast(res.message, 'success');
      // Açılınca limiti olmayan bu ay hemen doldurulabilir
      if (enabled) return load();
    }).catch(function (err) {
      el.autoCarry.checked = !enabled;
      G.toast(err.message, 'error');
    }).then(function () {
      el.autoCarry.disabled = false;
    });
  }

  var STATUS_CHIP = {
    ok: { cls: 'chip--done', text: 'Limit içinde' },
    warning: { cls: 'chip--warning', text: "%80'i geçti" },
    over: { cls: 'chip--over', text: 'Limit aşıldı' }
  };

  function buildItem(b) {
    var percent = G.budgetPercent(b);
    var li = G.createEl('li', 'budget-item' + (b.status !== 'ok' ? ' budget-item--' + b.status : ''));
    li.dataset.id = b.id;

    var head = G.createEl('div', 'budget-item__head');
    head.appendChild(G.createEl('span', 'budget-item__name', b.category));
    var chipInfo = STATUS_CHIP[b.status];
    if (b.status === 'warning' && b.spent_cents === b.limit_cents) chipInfo = { cls: 'chip--warning', text: 'Limit doldu' };
    head.appendChild(G.createEl('span', 'chip ' + chipInfo.cls, chipInfo.text));
    var actions = G.createEl('div', 'budget-item__actions');
    var editBtn = G.iconButton(G.ICONS.edit, b.category + ' limitini düzenle', 'edit');
    var delBtn = G.iconButton(G.ICONS.trash, b.category + ' limitini sil', 'delete', 'icon-btn--danger');
    actions.appendChild(editBtn);
    actions.appendChild(delBtn);
    head.appendChild(actions);
    li.appendChild(head);

    var progress = G.createEl('div', 'progress progress--lg');
    progress.setAttribute('role', 'progressbar');
    progress.setAttribute('aria-label', b.category + ' bütçesinin kullanılan oranı');
    progress.setAttribute('aria-valuemin', '0');
    progress.setAttribute('aria-valuemax', '100');
    progress.setAttribute('aria-valuenow', String(Math.min(100, Math.round(percent))));
    progress.setAttribute('aria-valuetext', G.formatPercent(percent, true));
    var bar = G.createEl('span', 'progress__bar' + (b.status === 'over' ? ' is-danger' : b.status === 'warning' ? ' is-warning' : ''));
    bar.style.width = Math.min(100, Math.max(0, percent)) + '%';
    progress.appendChild(bar);
    li.appendChild(progress);

    var amounts = G.createEl('div', 'budget-item__amounts');
    var used = G.createEl('span', null, 'Harcanan ');
    used.appendChild(G.createEl('strong', null, G.formatMoney(b.spent_cents)));
    used.appendChild(document.createTextNode(' / ' + G.formatMoney(b.limit_cents)));
    amounts.appendChild(used);

    var rest;
    if (b.remaining_cents < 0) {
      rest = G.createEl('span', 'is-over', G.formatMoney(-b.remaining_cents) + ' aşıldı');
    } else {
      rest = G.createEl('span', null, 'Kalan ');
      rest.appendChild(G.createEl('strong', null, G.formatMoney(b.remaining_cents)));
    }
    amounts.appendChild(rest);
    amounts.appendChild(G.createEl('span', b.status === 'over' ? 'is-over' : null, G.formatPercent(percent, true) + ' kullanıldı'));
    li.appendChild(amounts);
    return li;
  }

  function findBudget(id) {
    if (!state.data) return null;
    for (var i = 0; i < state.data.budgets.length; i++) {
      if (state.data.budgets[i].id === id) return state.data.budgets[i];
    }
    return null;
  }

  function findByCategory(category) {
    if (!state.data || state.month !== state.formMonth) return null;
    for (var i = 0; i < state.data.budgets.length; i++) {
      if (state.data.budgets[i].category === category) return state.data.budgets[i];
    }
    return null;
  }

  // ------------------------------------------------------------------
  // Form
  // ------------------------------------------------------------------
  function fillCategories(selected) {
    var select = el.category;
    select.textContent = '';
    select.appendChild(new Option('Kategori seçin', ''));
    select.options[0].disabled = true;
    EXPENSE_CATEGORIES.forEach(function (c) {
      var existing = findByCategory(c);
      var isSelf = existing && state.original && existing.id === state.original.id;
      var label = existing && !isSelf ? c + ' — limit var (' + G.formatMoney(existing.limit_cents) + ')' : c;
      select.appendChild(new Option(label, c));
    });
    select.value = selected || '';
  }

  /** Formu ekleme ya da düzenleme moduna geçirir. */
  function setEditing(budget, switchedToExisting) {
    state.editing = budget;
    el.dialogTitle.textContent = budget ? 'Bütçe limitini düzenle' : 'Bütçe limiti ekle';
    el.submit.querySelector('.btn__text').textContent = budget ? 'Limiti güncelle' : 'Limiti kaydet';
    if (switchedToExisting && budget) {
      el.existingNote.textContent = 'Bu ay "' + budget.category + '" için zaten ' + G.formatMoney(budget.limit_cents)
        + ' limit var. Aynı kategoriye ikinci limit eklenemez; aşağıdan mevcut limiti güncelleyebilirsin.';
      el.existingNote.hidden = false;
      el.limit.value = G.amountToInput(budget.limit);
    } else {
      el.existingNote.hidden = true;
      el.existingNote.textContent = '';
    }
  }

  function openForm(budget, presetCategory) {
    G.clearFormErrors(el.form);
    state.formMonth = budget ? budget.month : G.getMonth();
    state.original = budget || null;
    el.monthLabel.textContent = G.formatMonth(state.formMonth) + ' bütçesi';
    fillCategories(budget ? budget.category : presetCategory);
    el.limit.value = budget ? G.amountToInput(budget.limit) : '';
    setEditing(budget || null, false);
    // Önceden seçilmiş kategori için zaten limit varsa doğrudan düzenlemeye geç
    if (!budget && presetCategory) onCategoryChange();
    G.openDialog(el.dialog, budget || presetCategory ? el.limit : el.category);
  }

  function onCategoryChange() {
    var existing = findByCategory(el.category.value);
    if (existing && (!state.original || existing.id !== state.original.id)) {
      setEditing(existing, true);
    } else {
      setEditing(state.original, false);
    }
  }

  function submitForm(evt) {
    evt.preventDefault();
    if (state.saving) return;
    G.clearFormErrors(el.form);

    var errors = {};
    if (!el.category.value) errors.category = 'Lütfen bir gider kategorisi seçin.';
    var amountErr = G.amountError(el.limit.value, { emptyMessage: 'Lütfen aylık limiti girin.' });
    if (amountErr) errors.limit = amountErr;
    if (Object.keys(errors).length) {
      G.showFormErrors(el.form, 'Lütfen formdaki hataları düzeltin.', errors);
      return;
    }

    var body = {
      action: state.editing ? 'update' : 'create',
      month: state.formMonth,
      category: el.category.value,
      limit: el.limit.value.trim()
    };
    if (state.editing) body.id = state.editing.id;

    state.saving = true;
    G.setButtonLoading(el.submit, true);
    G.api(URL, 'POST', { body: body }).then(function (res) {
      G.setButtonLoading(el.submit, false);
      G.closeDialog(el.dialog);
      G.toast(res.message, 'success');
      if (res.budget && res.budget.status !== 'ok') {
        var t = G.budgetAlertText(res.budget);
        G.toast((res.budget.status === 'over' ? 'Bütçe aşıldı: ' : 'Bütçe uyarısı: ') + t.strong + t.text, 'warning');
      }
      return load();
    }).catch(function (err) {
      G.setButtonLoading(el.submit, false);
      if (err.status === 409 && err.data && err.data.existing) {
        // Aynı ay + kategori için limit zaten var: formu o limiti düzenlemeye çevir
        var existing = err.data.existing;
        if (state.data && state.month === existing.month && !findBudget(existing.id)) state.data.budgets.push(existing);
        setEditing(existing, true);
        G.showFormErrors(el.form, err.message, {});
        el.limit.focus();
        refreshIfVisible();
        return;
      }
      if (err.status === 404) {
        G.closeDialog(el.dialog);
        G.toast(err.message, 'error');
        load();
        return;
      }
      G.showFormErrors(el.form, err.message, err.errors);
    }).then(function () {
      state.saving = false;
    });
  }

  function confirmDelete(b) {
    G.confirm({
      title: 'Limit silinsin mi?',
      lines: [
        { strong: G.formatMonth(b.month) + ' · ' + b.category + ' · ' + G.formatMoney(b.limit_cents) },
        'Yalnızca limit silinir; bu kategorideki gider kayıtların olduğu gibi kalır.'
      ],
      onError: function () { load(); }
    }, function () {
      return G.api(URL, 'POST', { body: { action: 'delete', id: b.id } }).then(function (res) {
        G.toast(res.message, 'success');
        load();
      });
    });
  }

  function copyPrevious() {
    if (el.copyBtn.disabled) return;
    var month = G.getMonth();
    G.setButtonLoading(el.copyBtn, true);
    G.api(URL, 'POST', { body: { action: 'copy_previous', month: month } }).then(function (res) {
      G.toast(res.message, 'success');
      return load();
    }).catch(function (err) {
      G.toast(err.message, 'error');
    }).then(function () {
      G.setButtonLoading(el.copyBtn, false);
    });
  }

  // ------------------------------------------------------------------
  // Olaylar
  // ------------------------------------------------------------------
  el.addBtn.addEventListener('click', function () { openForm(null); });
  el.emptyBtn.addEventListener('click', function () { openForm(null); });
  el.copyBtn.addEventListener('click', copyPrevious);
  el.totalBox.addEventListener('click', function (e) {
    if (e.target.closest('button[data-action="total"]')) openTotalForm();
  });
  el.totalForm.addEventListener('submit', submitTotal);
  el.totalRemoveBtn.addEventListener('click', function () { saveTotal(''); });
  el.autoCarry.addEventListener('change', toggleAutoCarry);
  G.bindErrorReset(el.totalForm);
  el.form.addEventListener('submit', submitForm);
  el.category.addEventListener('change', onCategoryChange);
  G.bindErrorReset(el.form);

  el.list.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-action]');
    if (!btn) return;
    var li = btn.closest('.budget-item');
    var b = li ? findBudget(li.dataset.id) : null;
    if (!b) return;
    if (btn.dataset.action === 'edit') openForm(b);
    else if (btn.dataset.action === 'delete') confirmDelete(b);
  });

  el.unbudgetedList.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-category]');
    if (btn) openForm(null, btn.dataset.category);
  });

  G.registerTab('budgets', {
    onShow: function () {
      if (state.stale || state.month !== G.getMonth()) load();
    }
  });
  G.on('month', refreshIfVisible);
  G.on('records-changed', refreshIfVisible);
})();
