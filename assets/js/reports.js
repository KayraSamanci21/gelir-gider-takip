/*
 * Raporlar sekmesi
 *
 * - Son 6/12 ayın gelir-gider grafiği (gruplu sütunlar + net çizgisi, tek eksen)
 * - Geçen aya göre kategori bazında gider karşılaştırması ve öne çıkan değişimler
 * - Seçili ayın yılı için yıllık özet (biriktirilen, en çok harcanan kategoriler)
 *
 * Veriler api/reports.php'den gelir; grafik bağımlılıksız SVG ile çizilir.
 * Renkler CSS değişkenlerinden gelir (açık/koyu tema). Gider sütunları ayrıca taralıdır,
 * böylece gelir/gider ayrımı yalnızca renge bağlı kalmaz; ekran okuyucular için gizli tablo vardır.
 */
(function () {
  'use strict';

  var G = window.GGT;
  if (!G) return;
  var $ = G.$;
  var URL = G.config.apiUrls.reports;
  var RANGE_KEY = 'gelirGiderTakip.reportRange';
  var SVG_NS = 'http://www.w3.org/2000/svg';

  var el = {
    subtitle: $('reportsSubtitle'),
    view: $('reportView'),
    chart: $('trendChart'),
    legend: $('trendLegend'),
    table: $('trendTable'),
    compSubtitle: $('comparisonSubtitle'),
    compHighlights: $('comparisonHighlights'),
    compTable: $('comparisonTable'),
    compEmpty: $('comparisonEmpty'),
    yearTitle: $('yearTitle'),
    yearSubtitle: $('yearSubtitle'),
    yearIncome: $('yearIncome'),
    yearExpense: $('yearExpense'),
    yearNet: $('yearNet'),
    yearNetLabel: $('yearNetLabel'),
    yearAverage: $('yearAverage'),
    yearFacts: $('yearFacts'),
    yearTop: $('yearTop'),
    yearEmpty: $('yearEmpty')
  };

  var state = {
    data: null,
    months: 6,
    loadedKey: null,
    stale: true,
    loadSeq: 0
  };

  try {
    var saved = parseInt(window.localStorage.getItem(RANGE_KEY), 10);
    if (saved === 6 || saved === 12) state.months = saved;
  } catch (e) { /* yok say */ }
  Array.prototype.forEach.call(document.querySelectorAll('input[name="reportRange"]'), function (r) {
    r.checked = parseInt(r.value, 10) === state.months;
  });

  var compactFmt = new Intl.NumberFormat('tr-TR', { notation: 'compact', maximumFractionDigits: 1 });
  var shortMonthFmt = new Intl.DateTimeFormat('tr-TR', { month: 'short' });
  var percentFmt = new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 1 });

  function monthDate(m) { return new Date(parseInt(m.slice(0, 4), 10), parseInt(m.slice(5, 7), 10) - 1, 1); }
  function shortMonth(m) {
    var s = shortMonthFmt.format(monthDate(m)).replace('.', '');
    return s.charAt(0).toLocaleUpperCase('tr-TR') + s.slice(1);
  }
  function compactMoney(cents) {
    var v = cents / 100;
    return (v < 0 ? '−' : '') + '₺' + compactFmt.format(Math.abs(v));
  }
  function signedMoney(cents) {
    return (cents > 0 ? '+' : cents < 0 ? '−' : '') + G.formatMoney(Math.abs(cents));
  }
  function signedPercent(p) {
    return (p > 0 ? '+' : p < 0 ? '−' : '') + '%' + percentFmt.format(Math.abs(p));
  }

  // ------------------------------------------------------------------
  // Yükleme
  // ------------------------------------------------------------------
  function load() {
    var seq = ++state.loadSeq;
    var month = G.getMonth();
    var key = month + '|' + state.months;
    state.stale = false;
    el.view.setAttribute('data-state', 'loading');
    el.view.setAttribute('aria-busy', 'true');

    return G.api(URL, 'GET', { query: { month: month, months: state.months } }).then(function (data) {
      if (seq !== state.loadSeq) return;
      state.data = data;
      state.loadedKey = key;
      el.view.setAttribute('data-state', 'ready');
      render();
    }).catch(function (err) {
      if (seq !== state.loadSeq) return;
      state.stale = true;
      el.view.setAttribute('data-state', 'error');
      el.chart.textContent = '';
      el.subtitle.textContent = 'Rapor yüklenemedi';
      G.toast(err.message, 'error', { label: 'Tekrar dene', onClick: load });
    }).then(function () {
      if (seq === state.loadSeq) el.view.setAttribute('aria-busy', 'false');
    });
  }

  function refreshIfVisible() {
    state.stale = true;
    if (G.activeTab() === 'reports') load();
  }

  function render() {
    var d = state.data;
    var s = d.series;
    el.subtitle.textContent = G.formatMonth(s[0].month) + ' – ' + G.formatMonth(s[s.length - 1].month);
    renderChart(s);
    renderTable(s);
    renderComparison(d.comparison);
    renderYear(d.year);
  }

  // ------------------------------------------------------------------
  // Grafik
  // ------------------------------------------------------------------
  function svg(tag, attrs, cls) {
    var node = document.createElementNS(SVG_NS, tag);
    Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
    if (cls) node.setAttribute('class', cls);
    return node;
  }

  /** "Güzel" eksen adımı: 1, 2, 2.5, 5 × 10^n */
  function niceStep(range, count) {
    var raw = range / Math.max(1, count);
    var pow = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
    var steps = [1, 2, 2.5, 5, 10];
    for (var i = 0; i < steps.length; i++) {
      if (raw <= steps[i] * pow) return steps[i] * pow;
    }
    return 10 * pow;
  }

  /** Üst köşeleri 4px yuvarlatılmış, tabanı düz sütun */
  function barPath(x, y, w, h) {
    var r = Math.min(4, w / 2, h);
    return 'M' + x + ',' + (y + h)
      + 'V' + (y + r)
      + 'Q' + x + ',' + y + ' ' + (x + r) + ',' + y
      + 'H' + (x + w - r)
      + 'Q' + (x + w) + ',' + y + ' ' + (x + w) + ',' + (y + r)
      + 'V' + (y + h) + 'Z';
  }

  var chartUid = 0;

  function renderChart(series) {
    var box = el.chart;
    box.textContent = '';
    var width = Math.max(300, Math.floor(box.clientWidth || 600));
    var height = width < 520 ? 220 : 260;
    var m = { top: 12, right: 12, bottom: 30, left: 58 };
    var plotW = width - m.left - m.right;
    var plotH = height - m.top - m.bottom;

    var maxV = 0;
    var minV = 0;
    series.forEach(function (p) {
      maxV = Math.max(maxV, p.income_cents, p.expense_cents, p.net_cents);
      minV = Math.min(minV, p.net_cents);
    });
    var empty = maxV === 0 && minV === 0;
    if (empty) maxV = 100000;
    var step = niceStep(maxV - minV, 4);
    var top = Math.ceil(maxV / step) * step;
    var bottom = Math.floor(minV / step) * step;
    function y(v) { return m.top + plotH - ((v - bottom) / (top - bottom)) * plotH; }

    var root = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, width: width, height: height, role: 'img', 'aria-labelledby': 'trendChartTitle' }, 'chart__svg');
    var title = svg('title', { id: 'trendChartTitle' });
    title.textContent = 'Aylık gelir, gider ve net tutar grafiği. Ayrıntılar için gizli tabloya bakın.';
    root.appendChild(title);

    // Gider sütunları için tarama deseni (renk körlüğünde ve baskıda ayırt edilsin)
    var pid = 'hatch' + (++chartUid);
    var defs = svg('defs');
    var pattern = svg('pattern', { id: pid, width: 6, height: 6, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' });
    pattern.appendChild(svg('rect', { width: 6, height: 6 }, 'chart__hatch-bg'));
    pattern.appendChild(svg('line', { x1: 0, y1: 0, x2: 0, y2: 6, 'stroke-width': 2 }, 'chart__hatch-line'));
    defs.appendChild(pattern);
    root.appendChild(defs);

    // Izgara ve y ekseni
    var grid = svg('g', {}, 'chart__grid');
    for (var v = bottom; v <= top + 1; v += step) {
      var gy = Math.round(y(v)) + 0.5;
      grid.appendChild(svg('line', { x1: m.left, x2: width - m.right, y1: gy, y2: gy }, v === 0 ? 'chart__zero' : null));
      var label = svg('text', { x: m.left - 8, y: gy + 4, 'text-anchor': 'end' }, 'chart__axis');
      label.textContent = compactMoney(v);
      grid.appendChild(label);
    }
    root.appendChild(grid);

    var n = series.length;
    var band = plotW / n;
    var barW = Math.max(4, Math.min(26, (band * 0.72 - 2) / 2));
    var zeroY = y(0);
    var every = band < 38 ? 2 : 1;

    var hl = svg('rect', { y: m.top, height: plotH, width: band, rx: 6 }, 'chart__hover-band');
    hl.style.display = 'none';
    root.appendChild(hl);

    var bars = svg('g');
    var axis = svg('g');
    series.forEach(function (p, i) {
      var cx = m.left + band * i + band / 2;
      [['income', p.income_cents, cx - barW - 1], ['expense', p.expense_cents, cx + 1]].forEach(function (b) {
        if (b[1] <= 0) return;
        var by = y(b[1]);
        var h = Math.max(1, zeroY - by);
        var path = svg('path', { d: barPath(b[2], zeroY - h, barW, h) }, 'chart__bar chart__bar--' + b[0]);
        if (b[0] === 'expense') path.setAttribute('fill', 'url(#' + pid + ')');
        bars.appendChild(path);
      });
      if (i % every === (n - 1) % every) {
        var t = svg('text', { x: cx, y: height - 10, 'text-anchor': 'middle' }, 'chart__axis');
        var mm = p.month.slice(5, 7);
        t.textContent = shortMonth(p.month) + (mm === '01' || i === 0 ? ' ' + p.month.slice(2, 4) : '');
        axis.appendChild(t);
      }
    });
    root.appendChild(bars);
    root.appendChild(axis);

    // Net çizgisi
    var pts = series.map(function (p, i) { return [m.left + band * i + band / 2, y(p.net_cents)]; });
    root.appendChild(svg('polyline', { points: pts.map(function (q) { return q[0] + ',' + q[1]; }).join(' ') }, 'chart__net-line'));
    var dots = svg('g');
    pts.forEach(function (q) { dots.appendChild(svg('circle', { cx: q[0], cy: q[1], r: 4 }, 'chart__net-dot')); });
    root.appendChild(dots);

    // Üzerine gelince ipucu (sütun grubundan büyük, görünmez hedefler)
    var tip = G.createEl('div', 'chart__tooltip');
    tip.hidden = true;
    var hits = svg('g');
    series.forEach(function (p, i) {
      var hit = svg('rect', { x: m.left + band * i, y: m.top, width: band, height: plotH }, 'chart__hit');
      hit.addEventListener('mouseenter', function () { showTip(p, i); });
      hit.addEventListener('mousemove', function () { showTip(p, i); });
      hits.appendChild(hit);
    });
    root.appendChild(hits);
    root.addEventListener('mouseleave', function () { tip.hidden = true; hl.style.display = 'none'; });

    function showTip(p, i) {
      hl.setAttribute('x', m.left + band * i);
      hl.style.display = '';
      tip.textContent = '';
      tip.appendChild(G.createEl('strong', 'chart__tooltip-title', G.formatMonth(p.month)));
      [['income', 'Gelir', G.formatMoney(p.income_cents)],
       ['expense', 'Gider', G.formatMoney(p.expense_cents)],
       ['net', 'Net', signedMoney(p.net_cents)]].forEach(function (row) {
        var line = G.createEl('span', 'chart__tooltip-row');
        line.appendChild(G.createEl('span', 'chart__key chart__key--' + row[0]));
        line.appendChild(G.createEl('span', 'chart__tooltip-label', row[1]));
        line.appendChild(G.createEl('span', 'chart__tooltip-value', row[2]));
        tip.appendChild(line);
      });
      tip.hidden = false;
      var cx = m.left + band * i + band / 2;
      var tw = tip.offsetWidth || 180;
      var left = cx + band / 2 + 8;
      if (left + tw > width) left = cx - band / 2 - 8 - tw;
      tip.style.left = Math.max(0, left) + 'px';
      tip.style.top = m.top + 'px';
    }

    box.appendChild(root);
    box.appendChild(tip);
    if (empty) {
      box.appendChild(G.createEl('p', 'chart__empty', 'Bu dönemde gelir veya gider kaydı yok.'));
    }
  }

  function renderTable(series) {
    var t = el.table;
    t.textContent = '';
    var cap = document.createElement('caption');
    cap.textContent = 'Aylık gelir, gider ve net tutarlar';
    t.appendChild(cap);
    var head = document.createElement('tr');
    ['Ay', 'Gelir', 'Gider', 'Net'].forEach(function (h) {
      var th = document.createElement('th');
      th.scope = 'col';
      th.textContent = h;
      head.appendChild(th);
    });
    t.appendChild(head);
    series.forEach(function (p) {
      var tr = document.createElement('tr');
      [G.formatMonth(p.month), G.formatMoney(p.income_cents), G.formatMoney(p.expense_cents), signedMoney(p.net_cents)].forEach(function (v, i) {
        var cell = document.createElement(i === 0 ? 'th' : 'td');
        if (i === 0) cell.scope = 'row';
        cell.textContent = v;
        tr.appendChild(cell);
      });
      t.appendChild(tr);
    });
  }

  // ------------------------------------------------------------------
  // Geçen ayla karşılaştırma
  // ------------------------------------------------------------------
  function insight(kind, strong, text) {
    var box = G.createEl('p', 'insight insight--' + kind);
    box.appendChild(G.svgIcon(kind === 'up' ? 'M7 17L17 7M9 7h8v8' : kind === 'down' ? 'M7 7l10 10M17 9v8H9' : 'M5 12h14', 18));
    var span = G.createEl('span');
    span.appendChild(G.createEl('strong', null, strong));
    span.appendChild(document.createTextNode(text));
    box.appendChild(span);
    return box;
  }

  function renderComparison(c) {
    el.compSubtitle.textContent = G.formatMonth(c.month) + ' ile ' + G.formatMonth(c.previous_month);
    el.compHighlights.textContent = '';
    el.compTable.textContent = '';
    var hasRows = c.rows.length > 0;
    el.compEmpty.hidden = hasRows;
    el.compTable.hidden = !hasRows;
    if (!hasRows) return;

    if (c.total_change_percent !== null && c.total_change_percent !== 0) {
      var upT = c.total_change_percent > 0;
      el.compHighlights.appendChild(insight(upT ? 'up' : 'down', 'Toplam giderin',
        ' geçen aya göre ' + G.formatPercent(Math.abs(c.total_change_percent), true) + (upT ? ' arttı' : ' azaldı')
        + ' (' + G.formatMoney(c.previous_total_cents) + ' → ' + G.formatMoney(c.current_total_cents) + ').'));
    } else if (c.previous_total_cents === 0) {
      el.compHighlights.appendChild(insight('flat', 'Geçen ay', ' gider kaydı yok; karşılaştırma için yüzde hesaplanamadı.'));
    }
    c.highlights.forEach(function (h) {
      var up = h.change_percent > 0;
      el.compHighlights.appendChild(insight(up ? 'up' : 'down', h.category + ' harcaman',
        ' geçen aya göre ' + G.formatPercent(Math.abs(h.change_percent), true) + (up ? ' arttı' : ' azaldı')
        + ' (' + signedMoney(h.change_cents) + ').'));
    });

    var thead = document.createElement('thead');
    var hr = document.createElement('tr');
    ['Kategori', shortMonth(c.previous_month), shortMonth(c.month), 'Değişim'].forEach(function (h, i) {
      var th = document.createElement('th');
      th.scope = 'col';
      th.textContent = h;
      if (i > 0) th.className = 'num';
      hr.appendChild(th);
    });
    thead.appendChild(hr);
    el.compTable.appendChild(thead);
    var tbody = document.createElement('tbody');
    c.rows.forEach(function (r) {
      var tr = document.createElement('tr');
      var name = document.createElement('th');
      name.scope = 'row';
      name.textContent = r.category;
      tr.appendChild(name);
      [r.previous_cents, r.current_cents].forEach(function (v) {
        tr.appendChild(G.createEl('td', 'num', G.formatMoney(v)));
      });
      var change;
      if (r.change_cents === 0) change = G.createEl('td', 'num change', 'Değişmedi');
      else if (r.change_percent === null) change = G.createEl('td', 'num change change--up', 'Yeni · ' + signedMoney(r.change_cents));
      else change = G.createEl('td', 'num change ' + (r.change_cents > 0 ? 'change--up' : 'change--down'), signedPercent(r.change_percent));
      change.title = signedMoney(r.change_cents);
      tr.appendChild(change);
      tbody.appendChild(tr);
    });
    el.compTable.appendChild(tbody);
  }

  // ------------------------------------------------------------------
  // Yıllık özet
  // ------------------------------------------------------------------
  function renderYear(y) {
    el.yearTitle.textContent = y.year + ' yıllık özet';
    var startMonth = y.year + '-01';
    el.yearSubtitle.textContent = startMonth === y.until_month
      ? G.formatMonth(startMonth)
      : G.formatMonth(startMonth) + ' – ' + G.formatMonth(y.until_month);
    el.yearIncome.textContent = G.formatMoney(y.income_cents);
    el.yearExpense.textContent = G.formatMoney(y.expense_cents);
    var negative = y.net_cents < 0;
    el.yearNetLabel.textContent = negative ? 'Açık (gider fazlası)' : 'Biriktirilen';
    el.yearNet.textContent = G.formatMoney(Math.abs(y.net_cents));
    el.yearNet.classList.toggle('is-negative', negative);
    el.yearAverage.textContent = G.formatMoney(y.average_expense_cents);

    el.yearFacts.textContent = '';
    el.yearTop.textContent = '';
    el.yearEmpty.hidden = y.months_with_data > 0;
    if (!y.months_with_data) return;

    function fact(label, value) {
      var li = G.createEl('li');
      li.appendChild(G.createEl('span', null, label));
      li.appendChild(G.createEl('strong', null, value));
      el.yearFacts.appendChild(li);
    }
    if (y.savings_rate_percent !== null) fact('Tasarruf oranı', signedPercent(y.savings_rate_percent).replace(/^\+/, ''));
    if (y.top_categories.length) fact('En çok harcanan kategori', y.top_categories[0].category);
    if (y.best_month) fact('En çok biriktirilen ay', G.formatMonth(y.best_month.month) + ' (' + signedMoney(y.best_month.net_cents) + ')');
    if (y.worst_month) fact('En az biriktirilen ay', G.formatMonth(y.worst_month.month) + ' (' + signedMoney(y.worst_month.net_cents) + ')');
    fact('Kayıt olan ay sayısı', String(y.months_with_data));

    y.top_categories.forEach(function (t) {
      var li = G.createEl('li');
      var row = G.createEl('div', 'breakdown__row');
      row.appendChild(G.createEl('span', 'breakdown__name', t.category));
      row.appendChild(G.createEl('span', 'breakdown__value', G.formatMoney(t.total_cents) + ' · %' + percentFmt.format(t.share_percent)));
      var bar = G.createEl('div', 'breakdown__bar');
      var fill = G.createEl('span');
      fill.style.width = Math.max(2, t.share_percent) + '%';
      bar.appendChild(fill);
      li.appendChild(row);
      li.appendChild(bar);
      el.yearTop.appendChild(li);
    });
  }

  // ------------------------------------------------------------------
  // Olaylar
  // ------------------------------------------------------------------
  Array.prototype.forEach.call(document.querySelectorAll('input[name="reportRange"]'), function (r) {
    r.addEventListener('change', function () {
      state.months = parseInt(r.value, 10) === 12 ? 12 : 6;
      try { window.localStorage.setItem(RANGE_KEY, String(state.months)); } catch (e) { /* yok say */ }
      load();
    });
  });

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      if (state.data && G.activeTab() === 'reports') renderChart(state.data.series);
    }, 150);
  });

  G.registerTab('reports', {
    onShow: function () {
      if (state.stale || state.loadedKey !== G.getMonth() + '|' + state.months) load();
      else if (state.data) renderChart(state.data.series); // gizliyken genişlik ölçülemiyor olabilir
    }
  });
  G.on('month', refreshIfVisible);
  G.on('records-changed', refreshIfVisible);
})();
