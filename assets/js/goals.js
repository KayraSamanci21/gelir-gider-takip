/*
 * Birikim hedefleri (Hedefler sekmesi)
 *
 * - Hedefler ve katkı geçmişi PHP API'si (api/goals.php) ile JSON dosyasına yazılır.
 * - Katkılar gelir-gider kayıtlarına EKLENMEZ; böylece aynı para hem gider hem birikim olarak iki kez sayılmaz.
 */
(function () {
  'use strict';

  var G = window.GGT;
  if (!G) return;
  var $ = G.$;
  var URL = G.config.apiUrls.goals;
  var MIN_DATE = G.config.minYear + '-01-01';

  var el = {
    addBtn: $('addGoalBtn'),
    totals: $('goalTotals'),
    totalSaved: $('goalTotalSaved'),
    totalTarget: $('goalTotalTarget'),
    totalCompleted: $('goalTotalCompleted'),
    capacity: $('goalCapacity'),
    cCapacity: $('contributionCapacity'),
    view: $('goalView'),
    list: $('goalList'),
    empty: $('goalEmpty'),
    emptyBtn: $('goalEmptyBtn'),

    dialog: $('goalDialog'),
    dialogTitle: $('goalDialogTitle'),
    form: $('goalForm'),
    name: $('goalName'),
    target: $('goalTarget'),
    date: $('goalDate'),
    initial: $('goalInitial'),

    cDialog: $('contributionDialog'),
    cForm: $('contributionForm'),
    cContext: $('contributionContext'),
    cAmount: $('contributionAmount'),
    cDate: $('contributionDate'),
    cNote: $('contributionNote')
  };
  el.submit = el.form.querySelector('[data-submit]');
  el.cSubmit = el.cForm.querySelector('[data-submit]');

  var state = {
    data: null,
    loaded: false,
    loadSeq: 0,
    editing: null,       // düzenlenen hedef
    contributing: null,  // katkı eklenen hedef
    expanded: {},        // geçmişi açık olan hedefler
    saving: false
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
      state.loaded = true;
      render();
    }).catch(function (err) {
      if (seq !== state.loadSeq) return;
      state.loaded = false;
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

  // ------------------------------------------------------------------
  // Çizim
  // ------------------------------------------------------------------
  function render() {
    var d = state.data;
    var goals = d.goals;

    el.totals.hidden = goals.length === 0;
    el.totalSaved.textContent = G.formatMoney(d.summary.saved_cents);
    el.totalTarget.textContent = G.formatMoney(d.summary.target_cents);
    el.totalCompleted.textContent = d.summary.completed_count + ' / ' + d.summary.count;
    renderCapacity(d.capacity, goals.length > 0);

    el.list.textContent = '';
    if (!goals.length) {
      el.view.setAttribute('data-state', 'empty');
      el.empty.hidden = false;
      return;
    }
    el.view.setAttribute('data-state', 'list');
    el.empty.hidden = true;
    var frag = document.createDocumentFragment();
    goals.forEach(function (g) { frag.appendChild(buildCard(g)); });
    el.list.appendChild(frag);
  }

  /**
   * "Bu ay ne kadar ayırabilirim?" önerisi.
   * Bu ayki gelir − gider + ay sonuna kadar gelecek tekrarlayan gelirler − tekrarlayan giderler − bu ay hedeflere ayrılanlar
   */
  function capacityLines(c) {
    var parts = [
      'Bu ayki gelir ' + G.formatMoney(c.income_cents),
      '− gider ' + G.formatMoney(c.expense_cents)
    ];
    if (c.upcoming_income_cents) parts.push('+ ay sonuna kadar gelecek tekrarlayan gelir ' + G.formatMoney(c.upcoming_income_cents));
    if (c.upcoming_expense_cents) parts.push('− ay sonuna kadar ödenecek tekrarlayan gider ' + G.formatMoney(c.upcoming_expense_cents));
    if (c.contributed_cents) parts.push('− bu ay hedeflere ayrılan ' + G.formatMoney(c.contributed_cents));
    return parts.join(' ');
  }

  function renderCapacity(c, show) {
    var box = el.capacity;
    box.textContent = '';
    box.hidden = !c || !show;
    if (!c || !show) return;
    var positive = c.available_cents > 0;
    box.className = 'capacity' + (positive ? '' : ' capacity--empty');
    var icon = G.createEl('span', 'capacity__icon');
    icon.appendChild(G.svgIcon(positive ? G.ICONS.plus : G.ICONS.alert, 20));
    box.appendChild(icon);
    var body = G.createEl('div', 'capacity__body');
    body.appendChild(G.createEl('span', 'capacity__label', 'Bu ay ne kadar ayırabilirim? · ' + G.formatMonth(c.month)));
    if (positive) {
      var title = G.createEl('strong', 'capacity__value', G.formatMoney(c.available_cents));
      body.appendChild(title);
      body.appendChild(G.createEl('span', 'capacity__text', 'Bu ay hedeflerine en fazla bu kadar ayırabilirsin. Beklenmedik harcamalar için bir kısmını bırakman iyi olur.'));
    } else {
      body.appendChild(G.createEl('strong', 'capacity__value', c.available_cents < 0 ? '−' + G.formatMoney(-c.available_cents) : G.formatMoney(0)));
      body.appendChild(G.createEl('span', 'capacity__text', 'Bu ayki gelir-gider dengene göre hedeflere ayrılabilecek para kalmadı. Ayırdığın her katkı açığı büyütür.'));
    }
    body.appendChild(G.createEl('span', 'capacity__calc', capacityLines(c) + '.'));
    box.appendChild(body);
  }

  function statusChip(g) {
    if (g.completed) return G.createEl('span', 'chip chip--done', 'Tamamlandı');
    if (g.overdue) return G.createEl('span', 'chip chip--warning', 'Süresi geçti');
    return G.createEl('span', 'chip chip--info', 'Devam ediyor');
  }

  function hintFor(g) {
    var hint = G.createEl('p', 'goal-card__hint');
    if (g.completed) {
      hint.classList.add('is-done');
      hint.appendChild(G.svgIcon(G.ICONS.check, 16));
      var extra = g.saved_cents - g.target_cents;
      hint.appendChild(document.createTextNode(
        'Hedefe ulaştın!' + (extra > 0 ? ' Hedefin ' + G.formatMoney(extra) + ' üzerindesin.' : '')
      ));
      return hint;
    }
    if (g.overdue) {
      hint.classList.add('is-warning');
      hint.appendChild(G.svgIcon(G.ICONS.alert, 16));
      var late = -g.days_left;
      hint.appendChild(document.createTextNode(
        'Hedef tarihi ' + G.formatDateLong(g.target_date) + ' idi (' + late + ' gün önce). Kalan: ' + G.formatMoney(g.remaining_cents)
        + '. Tarihi düzenleyerek yeni bir plan yapabilirsin.'
      ));
      return hint;
    }
    var text = 'Hedef tarihi: ' + G.formatDateLong(g.target_date);
    if (g.days_left === 0) text += ' (bugün)';
    else text += ' · ' + g.days_left + ' gün kaldı';
    if (g.monthly_needed_cents) text += ' · Ayda yaklaşık ' + G.formatMoney(g.monthly_needed_cents) + ' ayırmalısın';
    hint.textContent = text + '.';
    return hint;
  }

  function buildCard(g) {
    var li = G.createEl('li', 'goal-card' + (g.completed ? ' goal-card--done' : g.overdue ? ' goal-card--overdue' : ''));
    li.dataset.id = g.id;

    var head = G.createEl('div', 'goal-card__head');
    head.appendChild(G.createEl('h3', 'goal-card__name', g.name));
    head.appendChild(statusChip(g));
    li.appendChild(head);

    var saved = G.createEl('p', 'goal-card__saved', G.formatMoney(g.saved_cents) + ' ');
    saved.appendChild(G.createEl('small', null, '/ ' + G.formatMoney(g.target_cents)));
    li.appendChild(saved);

    var percent = Math.min(100, g.percent);
    var progress = G.createEl('div', 'progress progress--lg');
    progress.setAttribute('role', 'progressbar');
    progress.setAttribute('aria-label', g.name + ' hedefinin ilerlemesi');
    progress.setAttribute('aria-valuemin', '0');
    progress.setAttribute('aria-valuemax', '100');
    progress.setAttribute('aria-valuenow', String(Math.round(percent)));
    var bar = G.createEl('span', 'progress__bar' + (g.overdue ? ' is-warning' : ''));
    bar.style.width = percent + '%';
    progress.appendChild(bar);
    li.appendChild(progress);

    var meta = G.createEl('div', 'goal-card__meta');
    var rem = G.createEl('span', null, 'Kalan ');
    rem.appendChild(G.createEl('strong', null, G.formatMoney(g.remaining_cents)));
    meta.appendChild(rem);
    var pct = G.createEl('span', null, null);
    pct.appendChild(G.createEl('strong', null, G.formatPercent(Math.floor(g.percent * 10) / 10, true)));
    pct.appendChild(document.createTextNode(' tamamlandı'));
    meta.appendChild(pct);
    li.appendChild(meta);

    li.appendChild(hintFor(g));

    // Düğmeler
    var actions = G.createEl('div', 'goal-card__actions');
    var addBtn = G.createEl('button', 'btn btn--primary btn--sm');
    addBtn.type = 'button';
    addBtn.dataset.action = 'contribute';
    addBtn.appendChild(G.svgIcon(G.ICONS.plus, 16));
    addBtn.appendChild(G.createEl('span', null, 'Katkı ekle'));
    actions.appendChild(addBtn);

    var expanded = !!state.expanded[g.id];
    var histBtn = G.createEl('button', 'btn btn--ghost btn--sm', 'Geçmiş (' + g.contributions.length + ')');
    histBtn.type = 'button';
    histBtn.dataset.action = 'history';
    histBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    histBtn.setAttribute('aria-controls', 'goal-history-' + g.id);
    actions.appendChild(histBtn);

    actions.appendChild(G.createEl('span', 'spacer'));
    actions.appendChild(G.iconButton(G.ICONS.edit, g.name + ' hedefini düzenle', 'edit'));
    actions.appendChild(G.iconButton(G.ICONS.trash, g.name + ' hedefini sil', 'delete', 'icon-btn--danger'));
    li.appendChild(actions);

    // Katkı geçmişi
    var history = G.createEl('div', 'goal-history');
    history.id = 'goal-history-' + g.id;
    history.hidden = !expanded;
    history.appendChild(G.createEl('h4', 'goal-history__title', 'Katkı geçmişi'));
    if (!g.contributions.length && !g.initial_cents) {
      history.appendChild(G.createEl('p', 'goal-history__empty', 'Henüz katkı eklenmedi.'));
    } else {
      var ul = G.createEl('ul', 'goal-history__list');
      g.contributions.forEach(function (c) {
        var item = G.createEl('li', 'goal-history__item');
        item.dataset.contributionId = c.id;
        var time = G.createEl('time', 'goal-history__date', G.formatDate(c.date));
        time.dateTime = c.date;
        item.appendChild(time);
        var note = G.createEl('span', 'goal-history__note', c.note || '—');
        if (c.note) note.title = c.note;
        item.appendChild(note);
        item.appendChild(G.createEl('span', 'goal-history__amount', '+' + G.formatMoney(c.amount_cents)));
        var del = G.iconButton(G.ICONS.trash, G.formatDate(c.date) + ' tarihli ' + G.formatMoney(c.amount_cents) + ' katkıyı sil', 'delete-contribution', 'icon-btn--danger');
        item.appendChild(del);
        ul.appendChild(item);
      });
      if (g.initial_cents > 0) {
        var first = G.createEl('li', 'goal-history__item');
        first.appendChild(G.createEl('span', 'goal-history__date', 'Başlangıç'));
        first.appendChild(G.createEl('span', 'goal-history__note', 'Hedef oluşturulurken girilen birikim'));
        first.appendChild(G.createEl('span', 'goal-history__amount', '+' + G.formatMoney(g.initial_cents)));
        ul.appendChild(first);
      }
      history.appendChild(ul);
    }
    li.appendChild(history);
    return li;
  }

  function findGoal(id) {
    if (!state.data) return null;
    for (var i = 0; i < state.data.goals.length; i++) {
      if (state.data.goals[i].id === id) return state.data.goals[i];
    }
    return null;
  }

  // ------------------------------------------------------------------
  // Hedef formu
  // ------------------------------------------------------------------
  function openForm(goal) {
    G.clearFormErrors(el.form);
    state.editing = goal || null;
    el.dialogTitle.textContent = goal ? 'Hedefi düzenle' : 'Yeni birikim hedefi';
    el.submit.querySelector('.btn__text').textContent = goal ? 'Değişiklikleri kaydet' : 'Hedefi kaydet';
    el.name.value = goal ? goal.name : '';
    el.target.value = goal ? G.amountToInput(goal.target) : '';
    el.date.value = goal ? goal.target_date : '';
    // Yeni hedefin tarihi bugünden önce olamaz; mevcut hedefte süresi geçmiş tarih korunabilir
    el.date.min = goal ? MIN_DATE : G.today();
    el.initial.value = goal && goal.initial_cents ? G.amountToInput(goal.initial) : '';
    G.openDialog(el.dialog, el.name);
  }

  function submitForm(evt) {
    evt.preventDefault();
    if (state.saving) return;
    G.clearFormErrors(el.form);

    var errors = {};
    var name = el.name.value.trim();
    if (!name) errors.name = 'Lütfen hedefe bir ad verin.';
    var targetErr = G.amountError(el.target.value, { emptyMessage: 'Lütfen hedef tutarı girin.' });
    if (targetErr) errors.target = targetErr;
    var dateErr = G.dateError(el.date, 'Lütfen hedef tarihini seçin.');
    if (dateErr) errors.target_date = dateErr;
    else if (!state.editing && el.date.value < G.today()) errors.target_date = 'Hedef tarihi bugünden önce olamaz.';
    var initialErr = G.amountError(el.initial.value, { optional: true, allowZero: true });
    if (initialErr) errors.initial = initialErr;
    if (Object.keys(errors).length) {
      G.showFormErrors(el.form, 'Lütfen formdaki hataları düzeltin.', errors);
      return;
    }

    var body = {
      action: state.editing ? 'update' : 'create',
      name: name,
      target: el.target.value.trim(),
      target_date: el.date.value,
      initial: el.initial.value.trim()
    };
    if (state.editing) body.id = state.editing.id;

    state.saving = true;
    G.setButtonLoading(el.submit, true);
    G.api(URL, 'POST', { body: body }).then(function (res) {
      G.setButtonLoading(el.submit, false);
      G.closeDialog(el.dialog);
      G.toast(res.message, 'success');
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
  // Katkı formu
  // ------------------------------------------------------------------
  function openContribution(goal) {
    G.clearFormErrors(el.cForm);
    state.contributing = goal;
    el.cContext.textContent = '';
    el.cContext.appendChild(G.createEl('strong', null, goal.name));
    el.cContext.appendChild(G.createEl('span', null,
      'Biriken ' + G.formatMoney(goal.saved_cents) + ' / ' + G.formatMoney(goal.target_cents)
      + (goal.completed ? ' · Hedef tamamlandı' : ' · Kalan ' + G.formatMoney(goal.remaining_cents))));
    el.cAmount.value = '';
    el.cDate.value = G.today();
    el.cDate.max = G.today();
    el.cNote.value = '';
    var c = state.data && state.data.capacity;
    el.cCapacity.hidden = !c;
    if (c) {
      el.cCapacity.textContent = c.available_cents > 0
        ? 'Öneri: Bu ay ' + G.formatMoney(c.available_cents) + ' kadar ayırabilirsin' + (goal.completed || c.available_cents < goal.remaining_cents ? '.' : ' (hedefin kalanı ' + G.formatMoney(goal.remaining_cents) + ').')
        : 'Bu ayki gelir-gider dengene göre ayrılabilecek para kalmadı.';
    }
    G.openDialog(el.cDialog, el.cAmount);
  }

  function submitContribution(evt) {
    evt.preventDefault();
    if (state.saving || !state.contributing) return;
    G.clearFormErrors(el.cForm);

    var errors = {};
    var amountErr = G.amountError(el.cAmount.value, { emptyMessage: 'Lütfen katkı tutarını girin.' });
    if (amountErr) errors.amount = amountErr;
    var dateErr = G.dateError(el.cDate);
    if (dateErr) errors.date = dateErr;
    else if (el.cDate.value > G.today()) errors.date = 'Katkı tarihi bugünden sonra olamaz.';
    if (Object.keys(errors).length) {
      G.showFormErrors(el.cForm, 'Lütfen formdaki hataları düzeltin.', errors);
      return;
    }

    var goal = state.contributing;
    state.saving = true;
    G.setButtonLoading(el.cSubmit, true);
    G.api(URL, 'POST', {
      body: {
        action: 'contribute',
        id: goal.id,
        amount: el.cAmount.value.trim(),
        date: el.cDate.value,
        note: el.cNote.value.trim()
      }
    }).then(function (res) {
      G.setButtonLoading(el.cSubmit, false);
      G.closeDialog(el.cDialog);
      G.toast(res.message, 'success');
      return load();
    }).catch(function (err) {
      G.setButtonLoading(el.cSubmit, false);
      if (err.status === 404) {
        G.closeDialog(el.cDialog);
        G.toast(err.message, 'error');
        load();
        return;
      }
      G.showFormErrors(el.cForm, err.message, err.errors);
    }).then(function () {
      state.saving = false;
    });
  }

  // ------------------------------------------------------------------
  // Silme
  // ------------------------------------------------------------------
  function confirmDeleteGoal(g) {
    G.confirm({
      title: 'Hedef silinsin mi?',
      lines: [
        { strong: g.name + ' · ' + G.formatMoney(g.saved_cents) + ' / ' + G.formatMoney(g.target_cents) },
        'Hedef ve ' + g.contributions.length + ' katkılık geçmişi silinir. Gelir-gider kayıtların etkilenmez.',
        'Bu işlem geri alınamaz.'
      ],
      onError: function () { load(); }
    }, function () {
      return G.api(URL, 'POST', { body: { action: 'delete', id: g.id } }).then(function (res) {
        delete state.expanded[g.id];
        G.toast(res.message, 'success');
        load();
      });
    });
  }

  function confirmDeleteContribution(g, c) {
    G.confirm({
      title: 'Katkı silinsin mi?',
      lines: [
        { strong: g.name + ' · ' + G.formatDateLong(c.date) + ' · ' + G.formatMoney(c.amount_cents) },
        'Bu katkı hedefin birikiminden düşülür. Bu işlem geri alınamaz.'
      ],
      onError: function () { load(); }
    }, function () {
      return G.api(URL, 'POST', { body: { action: 'delete_contribution', id: g.id, contribution_id: c.id } }).then(function (res) {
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
  el.cForm.addEventListener('submit', submitContribution);
  G.bindErrorReset(el.form);
  G.bindErrorReset(el.cForm);

  el.list.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-action]');
    if (!btn) return;
    var card = btn.closest('.goal-card');
    var g = card ? findGoal(card.dataset.id) : null;
    if (!g) return;
    switch (btn.dataset.action) {
      case 'contribute': openContribution(g); break;
      case 'edit': openForm(g); break;
      case 'delete': confirmDeleteGoal(g); break;
      case 'history': {
        var open = !state.expanded[g.id];
        if (open) state.expanded[g.id] = true;
        else delete state.expanded[g.id];
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        var panel = card.querySelector('.goal-history');
        if (panel) panel.hidden = !open;
        break;
      }
      case 'delete-contribution': {
        var item = btn.closest('[data-contribution-id]');
        var cid = item ? item.dataset.contributionId : null;
        for (var i = 0; i < g.contributions.length; i++) {
          if (g.contributions[i].id === cid) { confirmDeleteContribution(g, g.contributions[i]); break; }
        }
        break;
      }
    }
  });

  G.registerTab('goals', {
    onShow: function () { load(); }
  });
})();
