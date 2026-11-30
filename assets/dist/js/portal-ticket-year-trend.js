(function () {
  'use strict';
  var canvas = document.getElementById('portalTicketYearChart');
  var source = document.getElementById('portalTicketYearData');
  if (!canvas || !source) return;
  function showTable() {
    document.getElementById('portalYearChartFallback').hidden = false;
    document.getElementById('portalYearChartTable').classList.remove('sr-only');
    canvas.parentElement.hidden = true;
  }
  if (typeof Chart !== 'function') { showTable(); return; }
  try {
    var data = JSON.parse(source.textContent);
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    new Chart(canvas, {
      type: 'line',
      data: {
        labels: data.labels,
        datasets: [{
          label: 'Tiket masuk',
          data: data.counts,
          borderColor: '#4e79e9',
          backgroundColor: function (context) {
            var area = context.chart.chartArea;
            if (!area) return 'rgba(78,121,233,0.12)';
            var gradient = context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
            gradient.addColorStop(0, 'rgba(78,121,233,0.28)');
            gradient.addColorStop(1, 'rgba(78,121,233,0.015)');
            return gradient;
          },
          fill: true,
          cubicInterpolationMode: 'monotone',
          borderWidth: 2.5,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 14,
          pointBackgroundColor: '#ffffff',
          pointBorderColor: '#4e79e9',
          pointBorderWidth: 2
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : { duration: 650 },
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 8, right: 5 } },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: '#213454',
            titleColor: '#fff',
            bodyColor: '#e2eaff',
            cornerRadius: 9,
            padding: 11,
            displayColors: false,
            callbacks: {
              title: function (items) { return items[0].label + ' ' + data.year; },
              label: function (item) { return item.parsed.y.toLocaleString('id-ID') + ' tiket masuk'; }
            }
          }
        },
        scales: {
          x: { border: { display: false }, grid: { display: false }, ticks: { color: '#8b9ab0', maxRotation: 0, autoSkip: false, font: { size: 10 } } },
          y: { beginAtZero: true, suggestedMax: Math.max.apply(null, data.counts) === 0 ? 4 : undefined, border: { display: false }, grid: { color: '#edf1f7', drawTicks: false }, ticks: { precision: 0, maxTicksLimit: 5, color: '#8b9ab0', padding: 9, font: { size: 10 } } }
        }
      }
    });
  } catch (error) { showTable(); }
})();
