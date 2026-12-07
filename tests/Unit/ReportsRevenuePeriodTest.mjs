import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

const source = readFileSync('resources/views/reports.blade.php', 'utf8');
const marker = source.indexOf("const canvas = document.getElementById('macroAnalyticsChart');");
const start = source.lastIndexOf("document.addEventListener('DOMContentLoaded', function () {", marker);
const end = source.indexOf('// --- BULLETPROOF AJAX PAGINATION', marker);
assert.ok(marker > 0 && start > 0 && end > start, 'The actual Reports chart script must be present.');

const makeTrend = (period, firstLabel, revenue, profit) => ({
    period, as_of: 'Oct 26, 2026, 7:30 PM Asia/Manila', note: period + ' recorded totals',
    has_data: true,
    months: Array.from({length: 6}, (_, index) => ({
        label: index === 0 ? firstLabel : 'Other month',
        amount: index === 0 ? revenue.toFixed(2) : (index < 4 ? '0.00' : null),
        estimated_gross_profit: index === 0 ? profit.toFixed(2) : (index < 4 ? '0.00' : null),
        estimate_status: index < 4 ? 'assumption_based' : 'unavailable',
        records: index === 0 ? 1 : 0,
        description: index < 4 ? 'Recorded revenue; coverage unverified.' : 'Future month.',
    })),
    series: [
        {key: 'revenue', label: 'Recorded Revenue (₱)', values: [revenue, 0, 0, 0, null, null]},
        {key: 'estimated_gross_profit', label: 'Estimated Gross Profit (assumption)', values: [profit, 0, 0, 0, null, null], available: true},
    ],
});
const trends = {
    jan_jun_2026: makeTrend('jan_jun_2026', 'Jan 2026', 10, 2.31),
    jul_dec_2026: makeTrend('jul_dec_2026', 'Jul 2026', 5338500, 1231961.54),
};
const script = source.slice(start, end).replace('@json($revenueTrendPeriods)', JSON.stringify(trends));
assert.ok(!script.includes('@json('), 'The test must execute rendered chart data.');

function harness(savedPeriod = null) {
    const nodes = new Map();
    const element = id => {
        if (!nodes.has(id)) {
            nodes.set(id, {
                id, textContent: '', hidden: false, value: id === 'reportsRevenuePeriod' ? 'jan_jun_2026' : '',
                children: [], listeners: new Map(), parentElement: {hidden: false},
                classList: {contains: () => false, add() {}, remove() {}},
                addEventListener(event, callback) { this.listeners.set(event, callback); },
                append(...children) { this.children.push(...children); },
                replaceChildren() { this.children = []; },
                getContext() { return {}; },
            });
        }
        return nodes.get(id);
    };
    const storage = new Map(savedPeriod ? [['kens-reports-revenue-period', savedPeriod]] : []);
    let onReady;
    let reloads = 0;
    class ChartStub {
        constructor(context, config) {
            this.data = config.data;
            this.options = config.options;
            this.updates = 0;
            ChartStub.instance = this;
        }
        update() { this.updates++; }
        resize() {}
        destroy() {}
    }
    const document = {
        body: {classList: {contains: () => false}},
        documentElement: {classList: {contains: () => false}},
        getElementById: element,
        createElement: () => element(Symbol()),
        createTextNode: text => ({textContent: text}),
        addEventListener(event, callback) { if (event === 'DOMContentLoaded') onReady = callback; },
    };
    const window = {
        localStorage: {getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value)},
        matchMedia: () => ({matches: false}), addEventListener() {},
        location: {reload() { reloads++; }},
    };
    runInNewContext(script, {document, window, Chart: ChartStub,
        MutationObserver: class { observe() {} disconnect() {} }, Intl, console});
    onReady();
    return {element, chart: ChartStub.instance, storage, get reloads() { return reloads; }};
}

const page = harness();
assert.equal(page.element('reportsRevenuePeriod').value, 'jan_jun_2026');
assert.equal(page.chart.data.labels[0], 'Jan 2026');
assert.equal(page.chart.data.datasets[0].data[0], 10);
assert.equal(page.chart.data.datasets[1].data[0], 2.31);

page.element('reportsRevenuePeriod').value = 'jul_dec_2026';
page.element('reportsRevenuePeriod').listeners.get('change')();
assert.equal(page.chart.data.labels[0], 'Jul 2026');
assert.equal(page.chart.data.datasets[0].data[0], 5338500);
assert.equal(page.chart.data.datasets[1].data[0], 1231961.54);
assert.equal(page.chart.data.datasets[0].data[5], null);
assert.equal(page.chart.options.scales.y.title.text, 'Currency amount (PHP millions)');
assert.equal(page.chart.options.plugins.tooltip.callbacks.label({
    parsed: {y: 5338500}, dataset: {seriesKey: 'revenue'},
}), 'Recorded Revenue: ₱5,338,500.00');
assert.equal(page.chart.options.plugins.tooltip.callbacks.label({
    parsed: {y: 1231961.54}, dataset: {seriesKey: 'estimated_gross_profit'},
}), 'Estimated Gross Profit: ₱1,231,961.54');
assert.equal(page.chart.updates, 1);
assert.equal(page.storage.get('kens-reports-revenue-period'), 'jul_dec_2026');
assert.equal(page.element('reportsTrendCoverageSummary').textContent, 'jul_dec_2026 recorded totals');
assert.equal(page.reloads, 0);

const reopened = harness('jul_dec_2026');
assert.equal(reopened.element('reportsRevenuePeriod').value, 'jul_dec_2026');
assert.equal(reopened.chart.data.labels[0], 'Jul 2026');
console.log('Reports revenue period selector: 2 client-side scenarios passed.');
