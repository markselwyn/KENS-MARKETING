// Run after exporting real Blade fixtures with KENS_REPORT_BUILDER_FIXTURES.
// Uses installed Chrome/Edge and built CSS; no application database or external requests.
import assert from 'node:assert/strict';
import {readFile, writeFile, access, mkdtemp, realpath} from 'node:fs/promises';
import {spawn} from 'node:child_process';
import {createServer} from 'node:http';
import {join, resolve} from 'node:path';
import {tmpdir} from 'node:os';
import {setTimeout as delay} from 'node:timers/promises';

const root = await realpath(resolve(process.argv[2] || ''));
const fixtureRoot = await realpath('storage/framework/testing');
assert.ok(root.startsWith(fixtureRoot + '/') || root.startsWith(fixtureRoot + '\\'));
const manifest = JSON.parse(await readFile('public/build/manifest.json', 'utf8'));
const css = await readFile(join('public/build', manifest['resources/css/app.css'].file));
const pages = new Map();
for (const theme of ['light', 'dark']) {
    let html = await readFile(join(root, 'builder-' + theme + '.html'), 'utf8');
    assert.ok(html.includes('reportBuilderForm') && html.includes('report-builder-preview-script'), 'Use the updated Blade view.');
    html = html.replace(/<link\b[^>]*>/gi, '')
        .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
        .replace(/<img\b[^>]*>/gi, '')
        .replace('<head>', '<head><link rel="stylesheet" href="/app.css">');
    pages.set('/' + theme, html);
}
const requests = [];
const server = createServer((req, res) => {
    requests.push({url: req.url, method: req.method});
    if (req.url === '/app.css') {res.setHeader('Content-Type', 'text/css'); res.end(css); return;}
    const html = pages.get(req.url);
    res.writeHead(html ? 200 : 404, {'Content-Type': 'text/html; charset=utf-8'});
    res.end(html || '');
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
let executable;
for (const candidate of ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe']) {
    try {await access(candidate); executable = candidate; break;} catch {}
}
assert.ok(executable, 'An installed Chrome or Edge browser is required.');
const profile = await mkdtemp(join(tmpdir(), 'kens-report-builder-browser-'));
const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run', '--disable-background-networking',
    '--disable-component-update', '--disable-sync', '--remote-debugging-pipe', '--user-data-dir=' + profile, 'about:blank'],
    {windowsHide: true, stdio: ['ignore', 'ignore', 'pipe', 'pipe', 'pipe']});
let nextId = 0, buffer = '', session;
const pending = new Map(), exceptions = [];
function command(method, params = {}, sessionId = session) {
    const id = ++nextId;
    return new Promise((resolveCommand, reject) => {
        const timer = setTimeout(() => {pending.delete(id); reject(new Error('Timed out: ' + method));}, 10000);
        pending.set(id, {resolve: resolveCommand, reject, timer});
        browser.stdio[3].write(JSON.stringify({id, method, params, ...(sessionId ? {sessionId} : {})}) + '\0');
    });
}
browser.on('error', error => {for (const item of pending.values()) item.reject(error);});
browser.stdio[4].setEncoding('utf8');
browser.stdio[4].on('data', chunk => {
    buffer += chunk;
    let end;
    while ((end = buffer.indexOf('\0')) !== -1) {
        const raw = buffer.slice(0, end); buffer = buffer.slice(end + 1);
        if (!raw) continue;
        const message = JSON.parse(raw);
        if (message.id) {
            const item = pending.get(message.id);
            if (!item) continue;
            pending.delete(message.id); clearTimeout(item.timer);
            if (message.error) item.reject(new Error(JSON.stringify(message.error)));
            else item.resolve(message.result);
        } else if (message.method === 'Runtime.exceptionThrown') {
            exceptions.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
        } else if (message.method === 'Fetch.requestPaused') {
            const {requestId, request} = message.params;
            const local = request.url.startsWith(origin + '/');
            void command(local ? 'Fetch.continueRequest' : 'Fetch.failRequest',
                local ? {requestId} : {requestId, errorReason: 'BlockedByClient'}, message.sessionId)
                .catch(error => exceptions.push(error.message));
        }
    }
});
async function evaluate(fn, argument = null) {
    const result = await command('Runtime.evaluate', {
        expression: '(' + fn.toString() + ')(' + JSON.stringify(argument) + ')', awaitPromise: true, returnByValue: true,
    });
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
    return result.result.value;
}
async function load(theme, width = 1440) {
    await command('Emulation.setDeviceMetricsOverride', {width, height: 1000, deviceScaleFactor: 1, mobile: width < 760});
    await command('Page.navigate', {url: origin + '/' + theme});
    for (let i = 0; i < 100; i++) {
        if (await evaluate(() => document.readyState === 'complete' && !!document.getElementById('reportBuilderForm'))) {
            await delay(150); return;
        }
        await delay(25);
    }
    throw new Error('Fixture did not load');
}
async function select(type, timeframe) {
    return evaluate(({type, timeframe}) => {
        for (const [id, value] of [['report-report-type', type], ['report-timeframe', timeframe]]) {
            if (value === undefined) continue;
            const input = document.getElementById(id); input.value = value;
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }
        return {
            title: document.getElementById('report-report-type').selectedOptions[0].textContent,
            timeframe: document.getElementById('report-timeframe').selectedOptions[0].textContent,
            preview: document.getElementById('report-preview-description').textContent,
        };
    }, {type, timeframe});
}
let passed = 0;
async function check(name, run) {await run(); passed++; console.log('PASS ' + name);}
try {
    const target = await command('Target.createTarget', {url: 'about:blank'}, null);
    session = (await command('Target.attachToTarget', {targetId: target.targetId, flatten: true}, null)).sessionId;
    await command('Page.enable'); await command('Runtime.enable');
    await command('Fetch.enable', {patterns: [{urlPattern: '*', requestStage: 'Request'}]});
    await load('light');
    await check('reference layout includes preview and preserves form contract', async () => {
        const v = await evaluate(() => {
            const form = document.getElementById('reportBuilderForm');
            return {preview: !!document.querySelector('.reports-builder-preview, #report-builder-preview-script'),
                valid: form.checkValidity(), method: form.method, action: new URL(form.action).pathname,
                csrf: !!form.querySelector('input[name="_token"]'),
                description: document.getElementById('report-preview-description').textContent,
                live: document.getElementById('report-preview-description').getAttribute('aria-live'),
                custom: !!form.querySelector('option[value="custom"]')};
        });
        assert.equal(v.preview, true); assert.equal(v.valid, true);
        assert.match(v.description, /sale dates.*This Month/); assert.equal(v.live, 'polite');
        assert.equal(v.method, 'post'); assert.equal(v.action, '/reports/generate');
        assert.equal(v.csrf, true); assert.equal(v.custom, false);
    });
    await check('preview follows all selections without requests or changes to other sections', async () => {
        const baseline = await evaluate(() => ['#sidebar', 'header', '#daily-sales-snapshot', '.reports-trend', '#report-archive-container']
            .map(selector => document.querySelector(selector)?.outerHTML));
        const options = await evaluate(() => ({
            types: [...document.querySelectorAll('#report-report-type option')].filter(o => o.value).map(o => ({value: o.value, title: o.textContent})),
            periods: [...document.querySelectorAll('#report-timeframe option')].map(o => ({value: o.value, title: o.textContent})),
        }));
        const count = requests.length;
        for (const type of options.types) for (const period of options.periods) {
            const v = await select(type.value, period.value);
            assert.equal(v.title, type.title); assert.equal(v.timeframe, period.title);
            assert.ok(v.preview.includes(period.title));
            const expected = {sales_summary: /sale dates.*quantities/, inventory_audit: /product SKUs.*current inventory/,
                fast_slow: /product rankings.*movement status/, profit_margin: /recorded revenue.*estimated cogs.*estimated gross profit.*discounts may make estimates too high/};
            assert.match(v.preview, expected[type.value]);
        }
        assert.match((await select('', 'this_month')).preview, /Select a report type/);
        await delay(200);
        assert.equal(requests.length, count);
        assert.deepEqual(await evaluate(() => ['#sidebar', 'header', '#daily-sales-snapshot', '.reports-trend', '#report-archive-container']
            .map(selector => document.querySelector(selector)?.outerHTML)), baseline);
    });
    await check('Generate Report submits selected values only on explicit action; reset restores defaults', async () => {
        await evaluate(() => {
            const form = document.getElementById('reportBuilderForm'); window.builderSubmissions = [];
            form.addEventListener('submit', event => {event.preventDefault(); window.builderSubmissions.push(Object.fromEntries(new FormData(form)));});
        });
        for (const format of ['pdf', 'excel']) {
            await select('inventory_audit', 'q2');
            await evaluate(format => {
                document.querySelector('input[name="format"][value="' + format + '"]').click();
                document.querySelector('.reports-generate').click();
            }, format);
        }
        const submissions = await evaluate(() => window.builderSubmissions);
        assert.equal(submissions.length, 2);
        for (const [index, format] of ['pdf', 'excel'].entries()) {
            assert.equal(submissions[index].report_type, 'inventory_audit');
            assert.equal(submissions[index].timeframe, 'q2'); assert.equal(submissions[index].format, format);
            assert.ok(submissions[index]._token);
        }
        await evaluate(() => document.getElementById('reportBuilderForm').reset()); await delay(50);
        assert.equal(await evaluate(() => document.getElementById('report-report-type').value), 'sales_summary');
        assert.match(await evaluate(() => document.getElementById('report-preview-description').textContent), /sale dates.*This Month/);
    });
    await check('desktop and small screens keep controls contained in light and dark themes', async () => {
        for (const theme of ['light', 'dark']) for (const width of [1440, 1024, 760, 390, 320]) {
            await load(theme, width); await select('fast_slow', 'q4');
            const v = await evaluate(() => {
                const card = document.querySelector('.reports-builder'), rect = card.getBoundingClientRect();
                const snapshot = document.getElementById('daily-sales-snapshot').getBoundingClientRect();
                const elements = [...card.querySelectorAll('select, .reports-builder-preview, .reports-generate, .reports-formats label')];
                return {overflow: document.documentElement.scrollWidth > innerWidth,
                    contained: elements.every(el => {const r = el.getBoundingClientRect(); return r.left >= rect.left && r.right <= rect.right;}),
                    cardTop: rect.top, snapshotTop: snapshot.top, cardHeight: rect.height, snapshotHeight: snapshot.height,
                    buttonBelow: card.querySelector('.reports-generate').getBoundingClientRect().top >= card.querySelector('.reports-builder-preview').getBoundingClientRect().bottom};
            });
            assert.equal(v.overflow, false, `${theme} ${width}: page overflow`);
            assert.equal(v.contained, true, `${theme} ${width}: builder control overflow`);
            assert.equal(v.buttonBelow, true);
            if (width === 1440) {assert.equal(v.cardTop, v.snapshotTop); assert.ok(v.cardHeight < v.snapshotHeight * 1.5);}
            if (width === 1440 || width === 390) {
                await evaluate(() => document.querySelector('.reports-builder').scrollIntoView({block: 'start'}));
                const shot = await command('Page.captureScreenshot', {format: 'png'});
                await writeFile(join(root, `builder-${theme}-${width}.png`), Buffer.from(shot.data, 'base64'));
            }
        }
    });
    assert.deepEqual(exceptions, []); assert.ok(requests.every(request => request.method === 'GET'));
    console.log(`OK (${passed} browser checks; all report/timeframe combinations and 10 responsive/theme layouts)`);
    console.log('Screenshots: ' + root);
} finally {
    await command('Browser.close', {}, null).catch(() => {});
    await new Promise(done => server.close(done));
    // Retain the isolated profile under the OS temp directory for diagnostics.
}
