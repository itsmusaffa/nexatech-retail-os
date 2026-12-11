(() => {
  'use strict';
  const payloadEl = document.getElementById('dashboard-chart-data');
  if (!payloadEl || !window.Chart) return;
  let data;
  try { data = JSON.parse(payloadEl.textContent || '{}'); } catch (_) { return; }
  const currency = data.currency || '৳';
  const accent = /^#[0-9a-f]{6}$/i.test(data.accent || '') ? data.accent : '#B58A52';
  const format = (value) => `${currency}${Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
  const lineCanvas = document.getElementById('salesExpenseChart');
  if (lineCanvas) {
    const ctx = lineCanvas.getContext('2d');
    const fill = ctx.createLinearGradient(0, 0, 0, 270);
    fill.addColorStop(0, `${accent}3d`);
    fill.addColorStop(1, `${accent}00`);
    new Chart(lineCanvas, {
      type: 'line',
      data: {
        labels: data.labels || [],
        datasets: [
          { label: 'Sales', data: data.sales || [], borderColor: accent, backgroundColor: fill, fill: true, tension: .38, borderWidth: 2, pointRadius: 2.5, pointHoverRadius: 5, pointBackgroundColor: accent },
          { label: 'Expenses', data: data.expenses || [], borderColor: '#547465', backgroundColor: 'transparent', fill: false, tension: .38, borderWidth: 2, pointRadius: 2.5, pointHoverRadius: 5, pointBackgroundColor: '#547465' }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { backgroundColor: '#202720', padding: 12, titleFont: { family: 'Plus Jakarta Sans', size: 10 }, bodyFont: { family: 'Plus Jakarta Sans', size: 10 }, callbacks: { label: (context) => `${context.dataset.label}: ${format(context.parsed.y)}` } } },
        scales: {
          x: { grid: { display: false }, border: { display: false }, ticks: { color: '#929890', maxRotation: 0, autoSkip: true, maxTicksLimit: 8, font: { family: 'Plus Jakarta Sans', size: 9 } } },
          y: { beginAtZero: true, border: { display: false, dash: [3, 4] }, grid: { color: 'rgba(70,80,70,.08)' }, ticks: { color: '#929890', maxTicksLimit: 5, font: { family: 'Plus Jakarta Sans', size: 9 }, callback: (value) => format(value) } }
        }
      }
    });
  }
  const donutCanvas = document.getElementById('paymentChart');
  const paymentValues = (data.payments || []).map(Number);
  if (donutCanvas && paymentValues.length) {
    const palette = [accent, '#526e64', '#8f9e90', '#bdc6b8', '#6d7c87', '#cfb88f', '#a7a18d'];
    new Chart(donutCanvas, {
      type: 'doughnut',
      data: { labels: data.paymentLabels || [], datasets: [{ data: paymentValues, backgroundColor: paymentValues.map((_, index) => palette[index % palette.length]), borderColor: '#fff', borderWidth: 3, hoverOffset: 5 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false }, tooltip: { backgroundColor: '#202720', padding: 11, callbacks: { label: (context) => `${context.label}: ${format(context.parsed)}` } } } }
    });
  }
})();
