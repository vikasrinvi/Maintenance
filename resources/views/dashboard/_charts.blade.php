{{-- Chart look shared by the dashboard pages --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
var dash = (function () {
    // Words inside charts are drawn, not HTML, so they are translated here
    var words = {!! json_encode(app()->getLocale() === 'hi' ? array_intersect_key(require lang_path('hi_screens.php'), array_flip(['Breakdowns', 'Services done', 'Service and repair', 'Other', 'This period', 'Period before', 'Target', 'This week'])) : (object) []) !!};
    var t = function (w) { return words[w] || w; };
    if (!window.Chart) return { t: t, line: function () {}, bars: function () {}, stack: function () {} };
    var green = '#407843', grey = '#94a3b8', orange = '#d9730d', blue = '#206bc4', grid = '#eef0f4', ink = '#626976';
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.font.size = 13;
    Chart.defaults.color = ink;
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.plugins.legend.display = false;
    var legend = { display: true, position: 'top', align: 'end', labels: { boxWidth: 12, boxHeight: 3, padding: 14 } };
    function targetLine(target) {
        return { id: 'target', afterDatasetsDraw: function (chart) {
            var a = chart.chartArea, c = chart.ctx, y = chart.scales.y.getPixelForValue(target);
            if (y < a.top || y > a.bottom) return;
            c.save(); c.strokeStyle = ink; c.setLineDash([2, 3]); c.beginPath(); c.moveTo(a.left, y); c.lineTo(a.right, y); c.stroke();
            c.fillStyle = ink; c.font = '13px system-ui, sans-serif'; c.textAlign = 'left'; c.fillText(t('Target') + ' ' + target + '%', a.left + 4, y - 5); c.restore();
        } };
    }
    return {
        t: t, colors: { green: green, orange: orange, blue: blue },
        line: function (id, labels, now, before, target) {
            var el = document.getElementById(id); if (!el) return;
            var point = now.filter(function (v) { return v !== null; }).length > 20 ? 0 : 3;
            new Chart(el, { type: 'line', data: { labels: labels, datasets: [
                { label: t('This period'), data: now, borderColor: green, backgroundColor: green, borderWidth: 2, pointRadius: point, tension: .25, spanGaps: true },
                { label: t('Period before'), data: before, borderColor: grey, backgroundColor: grey, borderWidth: 2, borderDash: [5, 4], pointRadius: 0, tension: .25, spanGaps: true }
            ] }, options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: legend, tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + c.formattedValue + '%'; } } } },
                scales: { y: { grace: '10%', grid: { color: grid }, ticks: { callback: function (v) { return v + '%'; } } }, x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } } } },
                plugins: target ? [targetLine(target)] : [] });
        },
        stack: function (id, labels, sets) {
            var el = document.getElementById(id); if (!el) return;
            new Chart(el, { type: 'bar', data: { labels: labels, datasets: sets.map(function (s) { return { label: s.label, data: s.data, backgroundColor: s.color || green, borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 3, maxBarThickness: 40 }; }) },
                options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: legend }, scales: { y: { stacked: true, beginAtZero: true, grid: { color: grid }, ticks: { precision: 0, maxTicksLimit: 6 } }, x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, maxTicksLimit: 8 } } } } });
        },
        // sets: [{label, data, color}]
        bars: function (id, labels, sets, unit, sideways) {
            var el = document.getElementById(id); if (!el) return;
            new Chart(el, { type: 'bar', data: { labels: labels, datasets: sets.map(function (s) { return { label: s.label, data: s.data, backgroundColor: s.color || green, borderRadius: 3, maxBarThickness: 22 }; }) },
                options: { indexAxis: sideways ? 'y' : 'x', interaction: { mode: 'index', intersect: false, axis: sideways ? 'y' : 'x' },
                    plugins: { legend: sets.length > 1 ? legend : { display: false }, tooltip: { callbacks: { label: function (c) { return (sets.length > 1 ? c.dataset.label + ': ' : '') + c.formattedValue + unit; } } } },
                    scales: (function () { var s = {}; s[sideways ? 'x' : 'y'] = { beginAtZero: true, grid: { color: grid }, ticks: { precision: 0, maxTicksLimit: 6 } }; s[sideways ? 'y' : 'x'] = { grid: { display: false }, ticks: sideways ? {} : { maxRotation: 0, maxTicksLimit: 8 } }; return s; })() } });
        }
    };
})();
</script>
