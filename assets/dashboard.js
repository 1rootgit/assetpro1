/* AssetPro — dashboard charts (theme-aware, animated, clickable) */
(function () {
  var holder = document.getElementById('chart-data');
  if (!holder) return;
  var D = JSON.parse(holder.textContent);
  var boxes = document.querySelectorAll('.chart-box');

  if (!window.Chart) {
    boxes.forEach(function (b) { b.innerHTML = '<div class="empty">Graphiques indisponibles hors ligne.</div>'; });
    return;
  }

  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var FONT = 'Inter, "Segoe UI", system-ui, sans-serif';
  var charts = [];

  function css(n) { return getComputedStyle(document.documentElement).getPropertyValue(n).trim(); }
  function alpha(hex, a) {
    var m = /^#([0-9a-f]{6})$/i.exec(hex);
    if (!m) return hex;
    var n = parseInt(m[1], 16);
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function hasData(arr) { return arr.some(function (n) { return n > 0; }); }
  function emptyBox(id) {
    var el = document.getElementById(id);
    if (el && el.parentElement) el.parentElement.innerHTML = '<div class="empty">Aucune donnée à afficher.</div>';
  }
  function go(url) { window.location.href = url; }
  function hover(chart, e, els) { if (e.native) e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }

  // Total in the middle of the status doughnut.
  var centerText = {
    id: 'centerText',
    afterDraw: function (chart, args, o) {
      if (!o || o.text === undefined) return;
      var a = chart.chartArea, ctx = chart.ctx, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2;
      ctx.save();
      ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillStyle = o.color; ctx.font = '700 30px ' + FONT; ctx.fillText(String(o.text), x, y - 8);
      ctx.fillStyle = o.sub;   ctx.font = '500 12px ' + FONT; ctx.fillText(o.label, x, y + 16);
      ctx.restore();
    }
  };

  function build(quick) {
    charts.forEach(function (c) { c.destroy(); });
    charts = [];

    var C = {
      brand: css('--brand'), ok: css('--ok'), warn: css('--warn'), danger: css('--danger'), info: css('--info'),
      purple: css('--purple'), muted: css('--muted'), line: css('--line'), surface: css('--surface'), ink: css('--ink')
    };
    Chart.defaults.font.family = FONT;
    Chart.defaults.color = C.muted;

    var anim = reduce ? false : { duration: quick ? 250 : 950, easing: 'easeOutQuart' };
    var tooltip = { backgroundColor: C.ink, titleColor: C.surface, bodyColor: C.surface, padding: 10, cornerRadius: 8, boxPadding: 4 };
    var legend = { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, padding: 14 } };
    var base = { responsive: true, maintainAspectRatio: false, animation: anim };

    function add(id, cfg) {
      var el = document.getElementById(id);
      if (el) charts.push(new Chart(el, cfg));
    }

    // Status — click a slice to open the filtered register.
    if (hasData(D.status.data)) {
      var total = D.status.data.reduce(function (s, n) { return s + n; }, 0);
      add('chartStatus', {
        type: 'doughnut', plugins: [centerText],
        data: { labels: D.status.labels, datasets: [{ data: D.status.data, backgroundColor: [C.ok, C.warn, C.danger, C.purple], borderColor: C.surface, borderWidth: 3, borderRadius: 4, hoverOffset: 8 }] },
        options: Object.assign({}, base, {
          cutout: '68%',
          plugins: { legend: legend, tooltip: tooltip, centerText: { text: total, label: 'équipements', color: C.ink, sub: C.muted } },
          onHover: hover,
          onClick: function (e, els, chart) { if (els.length) go('equipment.php?status=' + encodeURIComponent(chart.data.labels[els[0].index])); }
        })
      });
    } else emptyBox('chartStatus');

    // By service (admin) or by category (service manager).
    if (hasData(D.service.data)) {
      add('chartService', {
        type: 'bar',
        data: { labels: D.service.labels, datasets: [{ data: D.service.data, backgroundColor: C.brand, borderRadius: 6, maxBarThickness: 24 }] },
        options: Object.assign({}, base, {
          indexAxis: 'y',
          animation: reduce ? false : { duration: quick ? 250 : 800, easing: 'easeOutQuart', delay: function (c) { return quick || c.type !== 'data' ? 0 : c.dataIndex * 70; } },
          plugins: { legend: { display: false }, tooltip: tooltip },
          scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: C.line } }, y: { grid: { display: false } } }
        })
      });
    } else emptyBox('chartService');

    // Cost trend.
    if (hasData(D.trend.data)) {
      var fmt = function (n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(n) + ' DA'; };
      add('chartTrend', {
        type: 'line',
        data: { labels: D.trend.labels, datasets: [{
          data: D.trend.data, borderColor: C.brand, fill: true, tension: 0.35, borderWidth: 2.5,
          backgroundColor: function (ctx) {
            var a = ctx.chart.chartArea;
            if (!a) return alpha(C.brand, .15);
            var g = ctx.chart.ctx.createLinearGradient(0, a.top, 0, a.bottom);
            g.addColorStop(0, alpha(C.brand, .32)); g.addColorStop(1, alpha(C.brand, 0));
            return g;
          },
          pointBackgroundColor: C.surface, pointBorderColor: C.brand, pointBorderWidth: 2, pointRadius: 4, pointHoverRadius: 7
        }] },
        options: Object.assign({}, base, {
          interaction: { mode: 'index', intersect: false },
          plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: { label: function (c) { return fmt(c.parsed.y); } } }) },
          scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: C.line }, ticks: { callback: function (n) { return new Intl.NumberFormat('fr-FR').format(n); } } } }
        })
      });
    } else emptyBox('chartTrend');

    // Interventions by type — click a slice to open the filtered list.
    if (hasData(D.type.data)) {
      add('chartType', {
        type: 'doughnut',
        data: { labels: D.type.labels, datasets: [{ data: D.type.data, backgroundColor: [C.info, C.brand, C.warn, C.ok, C.muted], borderColor: C.surface, borderWidth: 3, borderRadius: 4, hoverOffset: 8 }] },
        options: Object.assign({}, base, {
          cutout: '64%',
          plugins: { legend: legend, tooltip: tooltip },
          onHover: hover,
          onClick: function (e, els, chart) { if (els.length) go('maintenance.php?type=' + encodeURIComponent(chart.data.labels[els[0].index])); }
        })
      });
    } else emptyBox('chartType');
  }

  build(false);
  document.addEventListener('ap:theme', function () { build(true); });
})();
