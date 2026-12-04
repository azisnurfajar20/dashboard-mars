import ApexCharts from '../metis/scripts/utils/apex.js';
import { accent, categorical, axisInk } from '../metis/scripts/utils/chart-palette.js';

const number = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const grid = { borderColor: 'rgba(0,0,0,0.08)', strokeDashArray: 4 };
const charts = [];

for (const element of document.querySelectorAll('[data-monitoring-chart]')) {
    let data;
    try { data = JSON.parse(element.dataset.chart || '{}'); } catch { continue; }

    const type = data.type || 'bar';
    const labels = data.labels || [];
    const rawSeries = data.series || [];
    let values = data.values || rawSeries.flatMap(series => series.data || []);
    if (type === 'bar-horizontal') {
        const rows = labels.map((label, index) => ({ label, value: Number(values[index]) }))
            .filter(row => Number.isFinite(row.value));
        data.labels = rows.map(row => String(row.label ?? 'Tidak diketahui'));
        values = rows.map(row => row.value);
        data.values = values;
    }
    if (!values.some(value => Number(value) > 0)) continue;

    const chart = {
        type: type === 'bar-horizontal' ? 'bar' : type,
        height: type === 'donut' ? 270 : 300,
        width: '100%',
        foreColor: axisInk(),
        toolbar: { show: false },
        animations: { enabled: false },
    };
    const options = {
        chart,
        colors: type === 'donut' ? categorical(labels.length) : [accent()],
        dataLabels: { enabled: false },
        grid,
        noData: { text: 'Tidak ada data untuk filter ini' },
        tooltip: { y: { formatter: value => number.format(value) } },
    };

    if (type === 'donut') {
        options.series = data.values || [];
        options.labels = labels;
        options.legend = { position: 'bottom' };
        options.plotOptions = { pie: { donut: { size: '58%' } } };
    } else if (type === 'line' || type === 'area') {
        options.chart.type = type;
        options.chart.zoom = { enabled: false };
        options.series = rawSeries;
        options.xaxis = { categories: labels, axisBorder: { show: false } };
        options.yaxis = type === 'bar-horizontal'
            ? { labels: { maxWidth: 170 } }
            : { decimalsInFloat: 0, labels: { formatter: value => number.format(value) } };
        options.stroke = { curve: 'smooth', width: 2 };
        options.fill = type === 'area'
            ? { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.04 } }
            : { opacity: 1 };
        options.legend = { position: 'top' };
    } else {
        options.chart.type = 'bar';
        options.series = [{ name: type === 'bar-horizontal' ? 'Registrasi' : 'Jumlah', data: data.values || [] }];
        options.xaxis = { categories: labels, axisBorder: { show: false } };
        options.yaxis = { decimalsInFloat: 0, labels: { formatter: value => number.format(value) } };
        options.plotOptions = { bar: { horizontal: type === 'bar-horizontal', borderRadius: 4, columnWidth: '55%' } };
    }

    const instance = new ApexCharts(element, options);
    instance.render();
    charts.push(instance);
}

if (charts.length) {
    new MutationObserver(() => {
        charts.forEach(chart => chart.updateOptions({ chart: { foreColor: axisInk() } }, false, false));
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
}
