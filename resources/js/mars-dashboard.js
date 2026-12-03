// Dashboard chart options adapted from the Metis dashboard's Revenue,
// User Growth and Order Status widgets. Series come from the rendered Blade view.
import ApexCharts from '../metis/scripts/utils/apex.js';
import { accent, categorical, axisInk } from '../metis/scripts/utils/chart-palette.js';

const charts = [];
const number = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const grid = { borderColor: 'rgba(0,0,0,0.08)', strokeDashArray: 4 };

function mount(id, createOptions, chartColors) {
    const element = document.getElementById(id);
    if (!element) return;

    const items = JSON.parse(element.dataset.chart);
    if (!items.some(item => item.value > 0)) return;

    const options = createOptions(items);
    options.chart.foreColor = axisInk();
    options.colors = chartColors(items.length);

    const chart = new ApexCharts(element, options);
    chart.render();
    charts.push({ chart, colors: () => chartColors(items.length) });
}

const dateAxis = items => ({
    categories: items.map(item => item.label),
    axisBorder: { show: false },
});

mount('revenueChart', items => {
    const values = items.map(item => item.value);
    let total = 0;

    return {
        chart: {
            type: 'area',
            height: 320,
            width: '100%',
            toolbar: { show: false },
            zoom: { enabled: false },
        },
        series: [
            { name: 'Lead per hari', data: values },
            { name: 'Akumulasi 7 hari', data: values.map(value => (total += value)) },
        ],
        xaxis: dateAxis(items),
        yaxis: { labels: { formatter: value => number.format(value) }, decimalsInFloat: 0 },
        stroke: { curve: 'smooth', width: 2 },
        fill: {
            type: 'gradient',
            gradient: { shadeIntensity: 1, opacityFrom: 0.3, opacityTo: 0.05 },
        },
        dataLabels: { enabled: false },
        legend: { position: 'top' },
        tooltip: { y: { formatter: value => number.format(value) } },
        grid,
    };
}, () => categorical(2));

mount('userGrowthChart', items => ({
    chart: { type: 'bar', height: 280, width: '100%', toolbar: { show: false } },
    series: [{ name: 'Lead', data: items.map(item => item.value) }],
    xaxis: dateAxis(items),
    yaxis: { decimalsInFloat: 0 },
    plotOptions: { bar: { borderRadius: 6, columnWidth: '55%' } },
    dataLabels: { enabled: false },
    grid,
}), () => [accent()]);

mount('orderStatusChart', items => ({
    chart: { type: 'donut', height: 280, width: '100%' },
    series: items.map(item => item.value),
    labels: items.map(item => item.label),
    legend: { position: 'bottom' },
    dataLabels: { enabled: false },
    plotOptions: { pie: { donut: { size: '60%' } } },
}), categorical);

new MutationObserver(() => {
    for (const { chart, colors } of charts) {
        chart.updateOptions({ chart: { foreColor: axisInk() }, colors: colors() }, false, false);
    }
}).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
