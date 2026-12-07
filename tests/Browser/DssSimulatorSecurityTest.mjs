// Static Blade fixtures exported by DssDiscountSecurityTest using SQLite :memory:.
// No Laravel server, production database, external assets or downloaded dependencies.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { access, mkdtemp, readFile, realpath, rm, writeFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { basename, dirname, join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const fixtureRoot = await realpath(resolve(process.argv[2] || process.env.DSS_BROWSER_FIXTURE_DIR || ''));
const temporaryRoot = await realpath(tmpdir());
assert.ok(fixtureRoot.startsWith(temporaryRoot + '/') || fixtureRoot.startsWith(temporaryRoot + '\\'),
    'Supply the temporary SQLite-rendered fixture directory.');
let executable;
for (const candidate of [process.env.DSS_TEST_BROWSER,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe'].filter(Boolean)) {
    try { await access(candidate); executable = candidate; break; } catch { /* Try installed browsers only. */ }
}
assert.ok(executable, 'Set DSS_TEST_BROWSER to an installed Chromium browser.');
const pages = new Map();
const manifest = JSON.parse(await readFile(resolve('public/build/manifest.json'), 'utf8'));
const stylesheet = await readFile(resolve('public/build', manifest['resources/css/app.css'].file));
for (const role of ['admin', 'staff', 'unapproved', 'unavailable', 'special', 'scenario', 'sparse']) {
    const html = await readFile(join(fixtureRoot, role + '.html'), 'utf8');
    assert.ok(html.includes('function confirmAndApplyDiscount()'), 'Fixture must contain actual DSS code.');
    const isolated = html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,
        block => block.includes('function runSimulation()') || block.includes('function renderResults(data, query)') ? block : '');
    // Forecast rendering is outside these security checks. Keep its startup harmless
    // while exercising the actual simulator, form and confirmation code in Chromium.
    const bootstrap = `<link rel="stylesheet" href="/_fixture-assets/app.css"><style>.hidden{display:none!important}</style><script>
        window.Chart=class {constructor(ctx,config){this.data=config.data;} update(){}};
        document.addEventListener('DOMContentLoaded',()=>{
            document.getElementById('applyDiscountForm').action=location.origin+'/dss-insights/apply-discount';
        });
        </script>`;
    pages.set('/' + role + '.html', isolated.replace('<head>', '<head>' + bootstrap));
}
const posts = [];
let applicationResponse = {status: 200, body: {message: 'Isolated discount applied.', product_id: 1, new_price_centavos: 9000}};
const server = createServer(async (request, response) => {
    if (request.method === 'GET' && request.url === '/_fixture-assets/app.css') {
        response.writeHead(200, {'Content-Type': 'text/css'});
        response.end(stylesheet);
        return;
    }
    if (request.method === 'POST' && request.url === '/dss-insights/apply-discount') {
        let body = '';
        for await (const chunk of request) body += chunk;
        posts.push(Object.fromEntries(new URLSearchParams(body)));
        response.writeHead(applicationResponse.status, {'Content-Type': 'application/json'});
        response.end(JSON.stringify(applicationResponse.body));
        return;
    }
    const html = pages.get(new URL(request.url, 'http://localhost').pathname);
    response.writeHead(html ? 200 : 404, {'Content-Type': 'text/html; charset=utf-8'});
    response.end(html || 'No fixture.');
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(join(temporaryRoot, 'kens-dss-browser-'));
const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run',
    '--no-default-browser-check', '--disable-background-networking', '--disable-component-update',
    '--disable-sync', '--remote-debugging-pipe', '--user-data-dir=' + profile, 'about:blank'],
    {windowsHide: true, stdio: ['ignore', 'ignore', 'pipe', 'pipe', 'pipe']});
let nextId = 0;
let session;
let buffer = '';
let diagnostics = '';
const pending = new Map();
const exceptions = [];
let passed = 0;
browser.stderr.on('data', chunk => { diagnostics = (diagnostics + chunk).slice(-2000); });
function failPending(error) {
    for (const item of pending.values()) { clearTimeout(item.timer); item.reject(error); }
    pending.clear();
}
browser.on('error', failPending);
browser.on('exit', () => failPending(new Error('Browser exited: ' + diagnostics)));
function command(method, params = {}, sessionId = session) {
    const id = ++nextId;
    return new Promise((resolveCommand, reject) => {
        const timer = setTimeout(() => { pending.delete(id); reject(new Error('Timed out: ' + method)); }, 10000);
        pending.set(id, {resolve: resolveCommand, reject, timer});
        browser.stdio[3].write(JSON.stringify({id, method, params, ...(sessionId ? {sessionId} : {})}) + '\0');
    });
}
browser.stdio[4].setEncoding('utf8');
browser.stdio[4].on('data', chunk => {
    buffer += chunk;
    let end;
    while ((end = buffer.indexOf('\0')) !== -1) {
        const raw = buffer.slice(0, end);
        buffer = buffer.slice(end + 1);
        if (!raw) continue;
        const message = JSON.parse(raw);
        if (message.id) {
            const item = pending.get(message.id);
            if (!item) continue;
            pending.delete(message.id);
            clearTimeout(item.timer);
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
async function load(role, query = '') {
    await command('Page.navigate', {url: origin + '/' + role + '.html' + query});
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate(() => document.readyState === 'complete' && typeof runSimulation === 'function')) return;
        await delay(20);
    }
    throw new Error('Fixture failed to load.');
}
async function check(name, run) {
    await run(); passed++; console.log('PASS ' + name);
}
async function state() {
    return evaluate(() => ({
        confirmed: document.getElementById('applyConfirmed').value,
        formHidden: document.getElementById('applyDiscountForm').classList.contains('hidden'),
        buttonDisabled: document.getElementById('applyDiscountButton').disabled,
        availability: document.getElementById('discountAvailability').textContent,
        feedback: document.getElementById('discountFeedback').textContent,
        feedbackState: document.getElementById('discountFeedback').dataset.state,
        busy: applyingDiscount,
        snapshot: document.getElementById('applySnapshot').value,
        productId: document.getElementById('applyProductId').value,
        percent: document.getElementById('applyDiscountPercent').value,
        price: document.getElementById('applyNewPrice').value,
        confirmButton: Boolean(document.getElementById('confirmApplyDiscount')),
        namedPrice: Boolean(document.querySelector('[name="new_price"]')),
    }));
}

async function waitForFeedback(postCount) {
    for (let attempt = 0; attempt < 100; attempt++) {
        const current = await state();
        if (posts.length === postCount && !current.busy && current.feedback) return current;
        await delay(20);
    }
    throw new Error('Application feedback did not arrive.');
}

try {
    const target = await command('Target.createTarget', {url: 'about:blank'}, null);
    session = (await command('Target.attachToTarget', {targetId: target.targetId, flatten: true}, null)).sessionId;
    await command('Page.enable');
    await command('Runtime.enable');
    await command('Fetch.enable', {patterns: [{urlPattern: '*', requestStage: 'Request'}]});

    await check('admin selection, search and all slider values make no application request', async () => {
        await load('admin');
        assert.equal((await state()).buttonDisabled, true);
        assert.equal((await state()).formHidden, false);
        await evaluate(() => {
            document.querySelector('.sim-option').click();
            document.getElementById('simSearchInput').value = 'Review'; filterSimOptions();
            for (let value = 0; value <= 50; value += 5) {
                document.getElementById('simDiscountSlider').value = value; runSimulation();
            }
            document.getElementById('applyDiscountForm').requestSubmit();
        });
        const value = await state();
        assert.equal(value.confirmed, '0'); assert.equal(value.namedPrice, false);
        assert.equal(value.percent, '50'); assert.equal(value.price, '50.00');
        assert.equal(value.buttonDisabled, false);
        assert.equal(await evaluate(() => Boolean(document.querySelector('.dss-simulator-outcome')
            .compareDocumentPosition(document.getElementById('applyDiscountButton')) & Node.DOCUMENT_POSITION_FOLLOWING)), true);
        assert.ok(value.snapshot); assert.equal(posts.length, 0);
    });
    await check('quoted and multiline product data selects safely with its signed snapshot', async () => {
        await load('special');
        const value = await evaluate(() => {
            const option = document.querySelector('.sim-option');
            const search = document.getElementById('simSearchInput');
            search.value = 'Amp & <tag>';
            filterSimOptions();
            const visible = option.style.display !== 'none';
            option.click();
            const form = document.getElementById('applyDiscountForm');
            return {
                visible,
                label: document.getElementById('simDropdownText').textContent,
                dataLabel: option.dataset.label,
                productId: document.getElementById('selectedProductId').value,
                price: document.getElementById('selectedProductPrice').value,
                currentPrice: document.getElementById('simCurrentPriceLabel').textContent,
                snapshot: document.getElementById('applySnapshot').value,
                optionSnapshot: option.dataset.snapshot,
                stored: JSON.parse(sessionStorage.getItem(form.dataset.stateKey)),
            };
        });
        assert.equal(value.visible, true);
        assert.equal(value.label, value.dataLabel);
        assert.ok(value.label.includes("SKU'\"&<>\\A"));
        assert.ok(value.label.includes("O'Brien \"Amp & <tag>\" \\B"));
        assert.match(value.label, /\nSecond line$/);
        assert.equal(value.productId, '1');
        assert.equal(Number(value.price), 100);
        assert.match(value.currentPrice, /100\.00/);
        assert.ok(value.snapshot);
        assert.equal(value.snapshot, value.optionSnapshot);
        assert.equal(value.stored.productId, '1');
        assert.equal(posts.length, 0);
    });
    await check('recorded product units drive a stock-capped hypothetical revenue scenario', async () => {
        await load('scenario', '?simulate_id=1&suggested_discount=25');
        const value = await evaluate(() => ({
            discount: document.getElementById('simDiscountSlider').value,
            price: document.getElementById('applyNewPrice').value,
            revenue: document.getElementById('simRevenueLabel').textContent,
            volume: document.getElementById('simVolumeLabel').textContent,
            note: document.getElementById('simScenarioNote').textContent,
            warning: document.querySelector('#confirmDiscountModal [role="alert"]').textContent,
            snapshot: document.getElementById('applySnapshot').value,
        }));
        assert.equal(value.discount, '25');
        assert.equal(await evaluate(() => document.querySelector('.dss-simulator-outcome > p').textContent.trim()), 'Pricing Scenario (30 Days)');
        assert.equal(value.price, '975.00');
        assert.equal(value.revenue, '₱4,875.00');
        assert.equal(value.volume, '+62.5%');
        assert.match(value.note, /10 recorded units on 3 sale dates/);
        assert.match(value.note, /coverage unverified/);
        assert.match(value.note, /hypothetical/);
        assert.match(value.note, /capped by current stock/);
        assert.match(value.warning, /may put the selling price below cost/);
        assert.ok(value.snapshot);
        assert.equal(posts.length, 0);
    });
    await check('inventory handoff keeps the ten-percent suggestion and reloads current price', async () => {
        await load('scenario', '?simulate_id=1&suggested_discount=10');
        const value = await evaluate(() => ({
            productId: document.getElementById('selectedProductId').value,
            discount: document.getElementById('simDiscountSlider').value,
            currentPrice: document.getElementById('simCurrentPriceLabel').textContent,
            promoPrice: document.getElementById('applyNewPrice').value,
            revenue: document.getElementById('simRevenueLabel').textContent,
        }));
        assert.equal(value.productId, '1');
        assert.equal(value.discount, '10');
        assert.match(value.currentPrice, /1,300\.00/);
        assert.equal(value.promoPrice, '1170.00');
        assert.equal(value.revenue, '₱5,850.00');
        assert.equal(posts.length, 0);
    });
    await check('absent and sparse history never become invented twenty-unit predictions', async () => {
        await load('admin', '?simulate_id=1');
        const absent = await evaluate(() => ({
            revenue: document.getElementById('simRevenueLabel').textContent,
            note: document.getElementById('simScenarioNote').textContent,
            enabled: !document.getElementById('applyDiscountButton').disabled,
        }));
        assert.equal(absent.revenue, '—');
        assert.match(absent.note, /No sales recorded/);
        assert.equal(absent.enabled, true);
        await load('sparse', '?simulate_id=1');
        const sparse = await evaluate(() => ({
            revenue: document.getElementById('simRevenueLabel').textContent,
            note: document.getElementById('simScenarioNote').textContent,
        }));
        assert.equal(sparse.revenue, '₱270.00');
        assert.match(sparse.note, /Sparse history/);
        assert.match(sparse.note, /1 sale date/);
        const invalid = await evaluate(() => {
            document.querySelector('.sim-option[data-id="3"]').click();
            return {
                revenue: document.getElementById('simRevenueLabel').textContent,
                note: document.getElementById('simScenarioNote').textContent,
            };
        });
        assert.equal(invalid.revenue, '—');
        assert.match(invalid.note, /cannot support a safe 30-day revenue scenario/);
        assert.equal(posts.length, 0);
    });
    await check('URL preload and opening/cancelling confirmation do not apply', async () => {
        await load('admin', '?simulate_id=1');
        assert.equal((await state()).percent, '10');
        await evaluate(() => { showConfirmModal(); closeDssModal('confirmDiscountModal'); confirmAndApplyDiscount(); });
        assert.equal((await state()).confirmed, '0'); assert.equal(posts.length, 0);
    });
    await check('changing simulation after opening confirmation invalidates confirmation', async () => {
        await evaluate(() => {
            showConfirmModal(); document.getElementById('simDiscountSlider').value = 20;
            runSimulation(); confirmAndApplyDiscount();
        });
        assert.equal(posts.length, 0); assert.equal((await state()).confirmed, '0');
    });
    await check('staff can simulate and preload but cannot apply', async () => {
        await load('staff', '?simulate_id=1');
        const value = await state();
        assert.equal(value.productId, '1'); assert.equal(value.percent, '10'); assert.equal(value.price, '90.00');
        assert.equal(value.snapshot, ''); assert.equal(value.confirmButton, false); assert.equal(value.formHidden, false);
        assert.equal(value.buttonDisabled, true); assert.match(value.availability, /Only active, authorized admins/);
        await evaluate(() => { showConfirmModal(); confirmAndApplyDiscount(); });
        assert.equal(posts.length, 0);
    });
    await check('unapproved admins can simulate but cannot enable application', async () => {
        await load('unapproved', '?simulate_id=1');
        const value = await state();
        assert.equal(value.percent, '10'); assert.equal(value.price, '90.00');
        assert.equal(value.snapshot, ''); assert.equal(value.buttonDisabled, true); assert.equal(value.formHidden, false);
        await evaluate(() => { showConfirmModal(); confirmAndApplyDiscount(); });
        assert.equal(posts.length, 0);
    });
    await check('missing migration safeguards keep the visible action disabled while simulation works', async () => {
        await load('unavailable', '?simulate_id=1');
        const value = await state();
        assert.equal(value.percent, '10'); assert.equal(value.price, '90.00');
        assert.equal(value.snapshot, ''); assert.equal(value.buttonDisabled, true); assert.equal(value.formHidden, false);
        assert.match(value.availability, /Applying is unavailable/);
        await evaluate(() => { showConfirmModal(); confirmAndApplyDiscount(); });
        assert.equal(posts.length, 0);
    });
    await check('explicit admin confirmation sends one signed POST without new_price', async () => {
        await load('admin', '?simulate_id=1');
        await evaluate(() => {
            showConfirmModal();
            document.getElementById('confirmApplyDiscount').click();
            document.getElementById('confirmApplyDiscount').click();
        });
        const value = await waitForFeedback(1);
        assert.equal(posts.length, 1);
        assert.equal(posts[0].product_id, '1'); assert.equal(posts[0].discount_percent, '10');
        assert.equal(posts[0].confirmed, '1'); assert.ok(posts[0].snapshot); assert.ok(posts[0]._token);
        assert.equal(Object.hasOwn(posts[0], 'new_price'), false);
        assert.equal(value.feedback, 'Isolated discount applied.'); assert.equal(value.feedbackState, 'success');
        assert.equal(value.productId, '1'); assert.equal(value.percent, '10'); assert.equal(value.price, '90.00');
        assert.equal(value.buttonDisabled, true); assert.equal(value.snapshot, '');
        assert.match(value.availability, /This preview has been applied/);
    });
    await check('local selection and slider restore on reload without persisting a price or signed token', async () => {
        await evaluate(() => { document.getElementById('simDiscountSlider').value = 20; runSimulation(); });
        const stored = await evaluate(() => JSON.parse(sessionStorage.getItem(document.getElementById('applyDiscountForm').dataset.stateKey)));
        assert.deepEqual(stored, {productId: '1', discount: 20});
        await load('admin');
        const value = await state();
        assert.equal(value.productId, '1'); assert.equal(value.percent, '20'); assert.equal(value.price, '80.00');
        assert.equal(posts.length, 1);
    });
    await check('validation errors preserve the selected product and simulation and disable expired previews', async () => {
        applicationResponse = {status: 422, body: {errors: {snapshot: ['The price preview is invalid or expired. Reload DSS Insights and simulate again.']}}};
        await evaluate(() => { showConfirmModal(); document.getElementById('confirmApplyDiscount').click(); });
        const value = await waitForFeedback(2);
        assert.match(value.feedback, /invalid or expired/); assert.equal(value.feedbackState, 'error');
        assert.equal(value.productId, '1'); assert.equal(value.percent, '20'); assert.equal(value.price, '80.00');
        assert.equal(value.buttonDisabled, true);
    });
    await check('stale-price errors remain in the simulator without losing the chosen inputs', async () => {
        applicationResponse = {status: 409, body: {message: 'This product price has changed. Reload DSS Insights and simulate again.'}};
        await load('admin', '?simulate_id=1');
        await evaluate(() => { showConfirmModal(); document.getElementById('confirmApplyDiscount').click(); });
        const value = await waitForFeedback(3);
        assert.match(value.feedback, /price has changed/); assert.equal(value.feedbackState, 'error');
        assert.equal(value.productId, '1'); assert.equal(value.percent, '10'); assert.equal(value.price, '90.00');
        assert.equal(value.buttonDisabled, true);
    });
    assert.deepEqual(exceptions, []);
    console.log('OK (' + passed + ' isolated Chromium security checks; no live application or database)');

    if (process.argv.includes('--preview')) {
        // Optional visual review of the real Blade/CSS using local sample data only.
        for (const [name, width, dark] of [['light', 1440, false], ['dark', 1440, true], ['mobile', 390, false], ['dropdown', 1440, false]]) {
            await command('Emulation.setDeviceMetricsOverride', {width, height: 1100, deviceScaleFactor: 1, mobile: width < 600});
            await load('scenario', '?simulate_id=1&suggested_discount=25');
            await evaluate(darkMode => {
                document.documentElement.classList.toggle('dark', darkMode);
                document.querySelector('.dss-simulator').scrollIntoView({block: 'center', behavior: 'instant'});
            }, dark);
            await delay(750);
            if (name === 'dropdown') await evaluate(() => toggleSimDropdown());
            const bounds = await evaluate(() => {
                const box = document.querySelector('.dss-simulator').getBoundingClientRect();
                return {x: box.x, y: box.y, width: box.width, height: box.height, scale: 1};
            });
            const screenshot = await command('Page.captureScreenshot', {format: 'png', clip: bounds});
            const path = join(fixtureRoot, 'simulator-' + name + '.png');
            await writeFile(path, Buffer.from(screenshot.data, 'base64'));
            console.log('PREVIEW ' + path);
        }
        for (const [name, width, dark] of [['light', 1440, false], ['dark', 1440, true], ['mobile', 390, false]]) {
            await command('Emulation.setDeviceMetricsOverride', {width, height: 1100, deviceScaleFactor: 1, mobile: width < 600});
            await load('scenario', '?simulate_id=1&suggested_discount=25');
            await evaluate(darkMode => {
                document.documentElement.classList.toggle('dark', darkMode);
                showConfirmModal();
            }, dark);
            await delay(400);
            const bounds = await evaluate(() => {
                const box = document.getElementById('confirmDiscountModalContent').getBoundingClientRect();
                return {x: box.x, y: box.y, width: box.width, height: box.height, scale: 1};
            });
            const screenshot = await command('Page.captureScreenshot', {format: 'png', clip: bounds});
            const path = join(fixtureRoot, 'confirm-' + name + '.png');
            await writeFile(path, Buffer.from(screenshot.data, 'base64'));
            console.log('PREVIEW ' + path);
        }
    }
} finally {
    try { if (browser.exitCode === null) await command('Browser.close', {}, null); }
    catch { if (browser.exitCode === null) browser.kill(); }
    if (browser.exitCode === null) {
        await Promise.race([new Promise(done => browser.once('exit', done)), delay(2000)]);
        if (browser.exitCode === null) browser.kill();
    }
    await new Promise(done => server.close(done));
    assert.equal(dirname(resolve(profile)), temporaryRoot);
    assert.ok(basename(profile).startsWith('kens-dss-browser-'));
    await rm(profile, {recursive: true, force: true, maxRetries: 10, retryDelay: 100});
}
