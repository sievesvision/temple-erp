/*
 * admin-charts.js — the admin pages' charts, drawn one way everywhere (Dashboard,
 * Transactions, Tickets, Reports). Needs Chart.js loaded first.
 *
 *   AdminCharts.trend(canvasId, {labels, series:[{label, method, values}]}, currency)
 *       stacked bars per period, one colour per payment method
 *   AdminCharts.donut(canvasId, [{label, total}], currency)
 *   AdminCharts.bars(canvasId, [{label, total}], currency)   horizontal bars
 */
(function (w) {
    if (typeof Chart === 'undefined') { w.AdminCharts = { trend() {}, donut() {}, bars() {} }; return; }

    Chart.defaults.font.family = "'Plus Jakarta Sans', 'Inter', system-ui, sans-serif";
    Chart.defaults.color = '#64748b';

    const methodColour = { 'Cash': '#16a34a', 'EFT Terminal': '#2563eb', 'Bank Transfer': '#0ea5e9', 'Stripe': '#7c3aed', 'Cheque': '#0d9488', 'Other': '#94a3b8' };
    const palette = ['#2563eb', '#0ea5e9', '#0d9488', '#7c3aed', '#db2777', '#16a34a', '#94a3b8'];
    const grid = '#eef2f6';
    const fmtFor = cur => v => cur + Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 });
    const el = id => document.getElementById(id);

    w.AdminCharts = {
        palette,
        trend(id, trend, cur) {
            const c = el(id);
            if (!c || !trend) return null;
            const fmt = fmtFor(cur);
            return new Chart(c, {
                type: 'bar',
                data: {
                    labels: trend.labels,
                    datasets: trend.series.map(s => ({
                        label: s.label, data: s.values, backgroundColor: methodColour[s.method] || '#94a3b8',
                        borderRadius: 3, borderSkipped: false, maxBarThickness: 34, stack: 'r',
                    })),
                },
                options: {
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'rectRounded', padding: 14 } },
                        tooltip: {
                            callbacks: {
                                label: i => ' ' + i.dataset.label + ': ' + fmt(i.parsed.y),
                                footer: items => 'Total: ' + fmt(items.reduce((a, i) => a + i.parsed.y, 0)),
                            },
                            filter: i => i.parsed.y > 0,
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
                        y: { stacked: true, beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { callback: v => fmt(v), maxTicksLimit: 5 } },
                    },
                },
            });
        },
        donut(id, items, cur) {
            const c = el(id);
            if (!c || !items || !items.length) return null;
            const fmt = fmtFor(cur);
            const total = items.reduce((a, i) => a + i.total, 0) || 1;
            return new Chart(c, {
                type: 'doughnut',
                data: { labels: items.map(i => i.label), datasets: [{ data: items.map(i => i.total), backgroundColor: items.map((i, n) => palette[n % palette.length]), borderWidth: 2, borderColor: '#fff' }] },
                options: {
                    maintainAspectRatio: false, cutout: '68%',
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: i => ' ' + i.label + ': ' + fmt(i.parsed) + ' (' + Math.round(100 * i.parsed / total) + '%)' } } },
                },
            });
        },
        bars(id, items, cur) {
            const c = el(id);
            if (!c || !items || !items.length) return null;
            const fmt = fmtFor(cur);
            return new Chart(c, {
                type: 'bar',
                data: { labels: items.map(i => i.label), datasets: [{ data: items.map(i => i.total), backgroundColor: palette[0], borderRadius: 3, maxBarThickness: 22 }] },
                options: {
                    indexAxis: 'y', maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: i => ' ' + fmt(i.parsed.x) } } },
                    scales: { x: { beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { callback: v => fmt(v), maxTicksLimit: 5 } }, y: { grid: { display: false } } },
                },
            });
        },
    };
})(window);
