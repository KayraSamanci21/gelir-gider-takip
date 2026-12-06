/*
 * Aylık tekrarlayan gelir ve giderler (Tekrarlayan sekmesi)
 *
 * - Tanımlar PHP API'si (api/recurring.php) ile JSON dosyasına yazılır.
 * - Günü gelen tekrarları sunucu, normal bir gelir/gider kaydı olarak ekler; her kayıt
 *   tanım kimliği + tarihle işaretlendiği için sayfa yenilense de ikinci kez oluşmaz.
 * - Tanım silinince daha önce oluşturulmuş kayıtlar korunur.
 */
(function () {
  'use strict';

  var G = window.GGT;
  if (!G) return;
  var $ = G.$;
  var URL = G.config.apiUrls.recurring;
  var CATEGORIES = G.config.categories;
  var TYPE_WORD = { income: 'gelir', expense: 'gider' };

  var el = {
    addBtn: $('addRecurringBtn'),
    totals: $('recurringTotals'),
    monthly: $('recurringMonthly'),
    monthlyIncome: $('recurringMonthlyIncome'),
    active: $('recurringActiveCount'),
    paused: $('recurringPausedCount'),
    view: $('recurringView'),
    list: $('recurringList'),
    empty: $('recurringEmpty'),
    emptyBtn: $('recurringEmptyBtn'),

    dialog: $('recurringDialog'),
    dialogTitle: $('recurringDialogTitle'),
    form: $('recurringForm'),
    name: $('recurringName'),
    amount: $('recurringAmount'),
    category: $('recurringCategory'),
    date: $('recurringDate'),
    dateLabel: $('recurringDateLabel'),
    activeInput: $('recurringActive')
  };
  el.submit = el.form.querySelector('[data-submit]');

  var state = {
    data: null,
    loadSeq: 0,
    editing: null,
    saving: false,
    busyIds: {}
  };

  // ------------------------------------------------------------------
  // Yükleme
  // ------------------------------------------------------------------
  function load() {
    var seq = ++state.loadSeq;
    if (!state.data) el.view.setAttribute('data-state', 'loading');
    el.view.setAttribute('aria-busy', 'true');

    return G.api(URL, 'GET').then(function (data) {
      if (seq !== state.loadSeq) return;
      state.data = data;
      render();
      announceGenerated(data.generated);
    }).catch(function (err) {
      if (seq !== state.loadSeq) return;
      if (!state.data) {
        el.view.setAttribute('data-state', 'error');
        el.list.textContent = '';
        el.empty.hidden = true;
        el.totals.hidden = true;
      }
      G.toast(err.message, 'error', { label: 'Tekrar dene', onClick: load });
    }).then(function () {
      if (seq === state.loadSeq) el.view.setAttribute('aria-busy', 'false');
    });
  }

  /** Sunucu vadesi gelen ödemeleri kaydettiyse bildir ve diğer sekmeleri yenile. */
  function announceGenerated(count) {
    if (!count) return;
    G.toast(count + ' tekrarlayan kayıt, günü geldiği için kayıtlarına eklendi.', 'success', {
      label: 'Panel',
      onClick: function () { G.showTab('panel', { updateHash: true, scroll: true }); }
    });
    G.emit('records-changed', { source: 'recurring' });
  }

  // ------------------------------------------------------------------
  // Çizim
  // ------------------------------------------------------------------
  function render() {
    var d = state.data;
    var items = d.items;

    el.totals.hidden = items.length === 0;
    el.monthly.textContent = G.formatMoney(d.summary.monthly_total_cents);
    el.monthlyIncome.textContent = G.formatMoney(d.summary.monthly_income_cents || 0);
    el.active.textContent = String(d.summary.active_count);
    el.paused.textContent = String(d.summary.paused_count);

    el.list.textContent = '';
    if (!items.length) {
      el.view.setAttribute('data-state', 'empty');
      el.empty.hidden = false;
      return;
    }
    el.view.setAttribute('data-state', 'list');
    el.empty.hidden = true;
    var frag = document.createDocumentFragment();
    items.forEach(function (it) { frag.appendChild(buildItem(it)); });
    el.list.appendChild(frag);
  }

  function scheduleText(it) {
    var day = it.day_of_month;
    var text = 'Her ayın ' + G.daySuffix(day);
    if (day >= 29) text += ' (kısa aylarda ayın son günü)';
    return text;
  }

  function buildItem(it) {
    var type = it.type === 'income' ? 'income' : 'expense';
    var word = TYPE_WORD[type];
    var li = G.createEl('li', 'recurring-item recurring-item--' + type + (it.active ? '' : ' is-paused'));
    li.dataset.id = it.id;

    var icon = G.createEl('span', 'recurring-item__icon');
    icon.appendChild(G.svgIcon(G.ICONS.repeat, 20));
    li.appendChild(icon);

    var main = G.createEl('div', 'recurring-item__main');
    var title = G.createEl('div', 'recurring-item__title');
    title.appendChild(G.createEl('span', 'recurring-item__name', it.name));
    title.appendChild(G.createEl('span', 'chip chip--inline ' + (it.active ? 'chip--done' : 'chip--paused'), it.active ? 'Aktif' : 'Duraklatıldı'));
    title.appendChild(G.createEl('span', 'badge badge--' + type, type === 'income' ? 'Gelir' : 'Gider'));
    title.appendChild(G.createEl('span', 'chip chip--inline chip--neutral', it.category));
    main.appendChild(title);

    var sub = G.createEl('p', 'recurring-item__sub');
    if (it.active) {
      sub.textContent = (type === 'income' ? 'Sonraki gelir: ' : 'Sonraki ödeme: ') + G.formatDateLong(it.next_due_date) + ' · ' + scheduleText(it);
    } else {
      sub.textContent = 'Duraklatıldı; bu sürede ' + word + ' kaydı oluşturulmaz. ' + scheduleText(it) + '.';
    }
    main.appendChild(sub);
    if (it.generated_count > 0) {
      main.appendChild(G.createEl('p', 'recurring-item__sub',
        'Şimdiye kadar ' + it.generated_count + ' ' + word + ' kaydı oluşturuldu'
        + (it.last_generated_date ? ' · son: ' + G.formatDate(it.last_generated_date) : '')));
    }
    li.appendChild(main);

    var amount = G.createEl('div', 'recurring-item__amount', G.formatSigned(it.amount_cents, type));
    amount.appendChild(G.createEl('small', null, 'her ay'));
    li.appendChild(amount);

    var actions = G.createEl('div', 'recurring-item__actions');
    var toggle = it.active
      ? G.iconButton(G.ICONS.pause, it.name + ' tekrarını duraklat', 'toggle')
      : G.iconButton(G.ICONS.play, it.name + ' tekrarını devam ettir', 'toggle');
    toggle.disabled = !!state.busyIds[it.id];
    actions.appendChild(toggle);
    actions.appendChild(G.iconButton(G.ICONS.edit, it.name + ' tanımını düzenle', 'edit'));
    actions.appendChild(G.iconButton(G.ICONS.trash, it.name + ' tanımını sil', 'delete', 'icon-btn--danger'));
    li.appendChild(actions);
    return li;
  }

  function findItem(id) {
    if (!state.data) return null;
    for (var i = 0; i < state.data.items.length; i++) {
      if (state.data.items[i].id === id) return state.data.items[i];
    }
    return null;
  }

  // ------------------------------------------------------------------
  // Form
  // ------------------------------------------------------------------
  function formType() {
    var checked = el.form.querySelector('input[name="type"]:checked');
    return checked && checked.value === 'income' ? 'income' : 'expense';
  }

  function setFormType(type) {
    var radios = el.form.querySelectorAll('input[name="type"]');
    for (var i = 0; i < radios.length; i++) radios[i].checked = radios[i].value === type;
  }

  function fillCategories(selected) {
    var list = CATEGORIES[formType()];
    var select = el.category;
    select.textContent = '';
    select.appendChild(new Option('Kategori seçin', ''));
    select.options[0].disabled = true;
    list.forEach(function (c) { select.appendChild(new Option(c, c)); });
    select.value = selected && list.indexOf(selected) !== -1 ? selected : '';
  }

  function updateFormTexts() {
    var income = formType() === 'income';
    var editing = !!state.editing;
    el.dialogTitle.textContent = editing
      ? 'Tekrarlayan ' + (income ? 'geliri' : 'gideri') + ' düzenle'
      : 'Tekrarlayan ' + (income ? 'gelir' : 'gider') + ' ekle';
    el.dateLabel.textContent = editing
      ? (income ? 'Sonraki gelir tarihi' : 'Sonraki ödeme tarihi')
      : (income ? 'İlk gelir tarihi' : 'İlk ödeme tarihi');
    el.name.placeholder = income ? 'Örn. Maaş, burs, harçlık' : 'Örn. Ev kirası, telefon faturası';
  }

  function openForm(it) {
    G.clearFormErrors(el.form);
    state.editing = it || null;
    el.submit.querySelector('.btn__text').textContent = it ? 'Değişiklikleri kaydet' : 'Kaydet';
    setFormType(it && it.type === 'income' ? 'income' : 'expense');
    updateFormTexts();
    el.name.value = it ? it.name : '';
    el.amount.value = it ? G.amountToInput(it.amount) : '';
    fillCategories(it ? it.category : '');
    el.date.value = it ? it.next_due_date : G.today();
    el.activeInput.checked = it ? it.active : true;
    G.openDialog(el.dialog, el.name);
  }

  function submitForm(evt) {
    evt.preventDefault();
    if (state.saving) return;
    G.clearFormErrors(el.form);

    var errors = {};
    var name = el.name.value.trim();
    if (!name) errors.name = formType() === 'income' ? 'Lütfen gelire bir ad verin (ör. Maaş).' : 'Lütfen gidere bir ad verin (ör. Ev kirası).';
    var amountErr = G.amountError(el.amount.value, { emptyMessage: 'Lütfen aylık tutarı girin.' });
    if (amountErr) errors.amount = amountErr;
    if (!el.category.value) errors.category = 'Lütfen bir kategori seçin.';
    var dateErr = G.dateError(el.date, 'Lütfen tarihi seçin.');
    if (dateErr) errors.next_due_date = dateErr;
    if (Object.keys(errors).length) {
      G.showFormErrors(el.form, 'Lütfen formdaki hataları düzeltin.', errors);
      return;
    }

    var body = {
      action: state.editing ? 'update' : 'create',
      type: formType(),
      name: name,
      amount: el.amount.value.trim(),
      category: el.category.value,
      next_due_date: el.date.value,
      active: el.activeInput.checked
    };
    if (state.editing) body.id = state.editing.id;

    state.saving = true;
    G.setButtonLoading(el.submit, true);
    G.api(URL, 'POST', { body: body }).then(function (res) {
      G.setButtonLoading(el.submit, false);
      G.closeDialog(el.dialog);
      G.toast(res.message, 'success');
      announceGenerated(res.generated);
      return load();
    }).catch(function (err) {
      G.setButtonLoading(el.submit, false);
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

  // ------------------------------------------------------------------
  // Duraklat / devam ettir, sil
  // ------------------------------------------------------------------
  function toggleActive(it) {
    if (state.busyIds[it.id]) return;
    state.busyIds[it.id] = true;
    render();
    G.api(URL, 'POST', { body: { action: 'set_active', id: it.id, active: !it.active } }).then(function (res) {
      G.toast(res.message + (it.active ? '' : ' Duraklatılan dönemler için geriye dönük kayıt oluşturulmaz.'), 'success');
      announceGenerated(res.generated);
    }).catch(function (err) {
      G.toast(err.message, 'error');
    }).then(function () {
      delete state.busyIds[it.id];
      return load();
    });
  }

  function confirmDelete(it) {
    var word = TYPE_WORD[it.type === 'income' ? 'income' : 'expense'];
    var lines = [{ strong: it.name + ' · ' + G.formatMoney(it.amount_cents) + ' / ay' }];
    lines.push(it.generated_count > 0
      ? 'Tanım silinir; daha önce oluşturulan ' + it.generated_count + ' ' + word + ' kaydı kayıtlarında kalır.'
      : 'Tanım silinir; gelecekte bu ' + word + ' için kayıt oluşturulmaz.');
    G.confirm({
      title: 'Tekrarlayan ' + word + ' silinsin mi?',
      lines: lines,
      onError: function () { load(); }
    }, function () {
      return G.api(URL, 'POST', { body: { action: 'delete', id: it.id } }).then(function (res) {
        G.toast(res.message, 'success');
        load();
      });
    });
  }

  // ------------------------------------------------------------------
  // Olaylar
  // ------------------------------------------------------------------
  el.addBtn.addEventListener('click', function () { openForm(null); });
  el.emptyBtn.addEventListener('click', function () { openForm(null); });
  el.form.addEventListener('submit', submitForm);
  Array.prototype.forEach.call(el.form.querySelectorAll('input[name="type"]'), function (radio) {
    radio.addEventListener('change', function () {
      fillCategories(el.category.value);
      updateFormTexts();
      el.category.removeAttribute('aria-invalid');
      var box = el.form.querySelector('[data-error-for="category"]');
      if (box) box.hidden = true;
    });
  });
  G.bindErrorReset(el.form);

  el.list.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-action]');
    if (!btn || btn.disabled) return;
    var li = btn.closest('.recurring-item');
    var it = li ? findItem(li.dataset.id) : null;
    if (!it) return;
    if (btn.dataset.action === 'toggle') toggleActive(it);
    else if (btn.dataset.action === 'edit') openForm(it);
    else if (btn.dataset.action === 'delete') confirmDelete(it);
  });

  G.registerTab('recurring', {
    onShow: function () { load(); }
  });
})();
