// Run only against PHP-exported, SQLite-memory fixtures and a fresh external CSS build.
// No Laravel server, production database, installation, remote assets or account-changing requests.
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {access, mkdtemp, readFile, realpath, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:http';
import {tmpdir} from 'node:os';
import {basename, dirname, join, resolve} from 'node:path';
import {setTimeout as delay} from 'node:timers/promises';

const fixtureRoot = await realpath(resolve(process.argv[2] || process.env.SECURITY_HUB_FIXTURES || ''));
const temporaryRoot = await realpath(tmpdir());
assert.ok(fixtureRoot.startsWith(temporaryRoot + '/') || fixtureRoot.startsWith(temporaryRoot + '\\'), 'Fixtures must be outside the project in the system temporary directory.');
const assetRoot = await realpath(resolve(process.env.SECURITY_HUB_ASSET_DIR || ''));
assert.ok(assetRoot.startsWith(temporaryRoot + '/') || assetRoot.startsWith(temporaryRoot + '\\'), 'Use existing local test assets.');
const manifest = JSON.parse(await readFile(join(fixtureRoot, 'ui-build/manifest.json'), 'utf8'));
const assets = new Map([
 ['/_fixture-assets/app.css', ['text/css', await readFile(join(fixtureRoot, 'ui-build', manifest['resources/css/app.css'].file))]],
 ['/_fixture-assets/fontawesome.css', ['text/css', await readFile(join(assetRoot, 'fontawesome.css'))]],
 ['/webfonts/fa-solid-900.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-solid-900.woff2'))]],
 ['/webfonts/fa-regular-400.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-regular-400.woff2'))]],
 ['/_fixture-assets/logo.png', ['image/png', await readFile(resolve('public/images/logo.png'))]],
]);
const bootstrap = '<script>window.__securityWrites=[];window.__auditRequests=[];const fixtureFetch=window.fetch.bind(window);window.fetch=async function(url,options={}){'
 + 'if(options.method&&options.method.toUpperCase()!=="GET"){window.__securityWrites.push(String(url));throw new Error("Writes are forbidden in Security Hub fixtures");}'
 + 'if(new URL(url,location.href).pathname==="/global-search")return{json:async()=>({products:[],sales:[],reports:[]})};'
 + 'if(new URL(url,location.href).pathname==="/admin/security"){window.__auditRequests.push(String(url));if(window.__failAudit)throw new Error("Fixture network failure");'
 + 'const response=await fixtureFetch(url,options);const ms=window.__auditDelay||0;if(ms)await new Promise(resolve=>setTimeout(resolve,ms));return response;}'
 + 'throw new Error("Unexpected fixture fetch");};</script>';
const pages = new Map();

for (const name of ['light', 'dark', 'light-last', 'search-result', 'accounts', 'paginated', 'paginated-middle', 'paginated-last', 'empty', 'long-light', 'long-dark']) {
 const original = await readFile(join(fixtureRoot, name + '.html'), 'utf8');
 assert.ok(original.includes('function switchAccountTab(') && original.includes('security-overview'), 'Use actual updated Blade fixtures.');
 const html = original
  .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
  .replace(/<link\b[^>]*\bhref=["']https?:[^"']+["'][^>]*>/gi, '')
  .replaceAll('http://localhost/images/logo.png', '/_fixture-assets/logo.png');
 const styles = '<link rel="stylesheet" href="/_fixture-assets/app.css"><link rel="stylesheet" href="/_fixture-assets/fontawesome.css">';
 pages.set('/' + name + '.html', html.replaceAll('http://localhost/admin/security', '/admin/security').replace('<head>', '<head>' + styles + bootstrap));
}
const requests = [], externalRequests = [];
const server = createServer((request, response) => {
 requests.push({url: request.url, method: request.method});
 if (request.method !== 'GET') {response.writeHead(405);response.end('Writes forbidden');return;}
 const url = new URL(request.url, 'http://fixture.invalid');
 if (assets.has(url.pathname)) {
  const [type, content] = assets.get(url.pathname);response.writeHead(200, {'Content-Type': type});response.end(content);return;
 }
 let path = url.pathname;
 if (path === '/admin/security') {
  const page = url.searchParams.get('page') || '1';
  const search = url.searchParams.get('search');
  const name = search === 'Recorded fixture' ? ({1: 'paginated', 2: 'paginated-middle', 3: 'paginated-last'}[page])
   : search === 'nonexistent-action' ? 'empty' : search === 'RC-0042' ? 'search-result' : page === '2' ? 'light-last' : 'light';
  path = '/' + name + '.html';
 }
 const html = pages.get(path);response.writeHead(html ? 200 : 404, {'Content-Type': 'text/html; charset=utf-8'});response.end(html || 'No fixture.');
});
let executable;
for (const candidate of [process.env.SECURITY_TEST_BROWSER, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe'].filter(Boolean)) {
 try {await access(candidate);executable=candidate;break;} catch {}
}
assert.ok(executable, 'Use an already installed Chrome or Edge.');
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(join(temporaryRoot, 'kens-security-browser-'));
const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
 '--disable-background-networking', '--disable-component-update', '--disable-sync', '--remote-debugging-pipe', '--user-data-dir='+profile, 'about:blank'],
 {windowsHide:true,stdio:['ignore','ignore','pipe','pipe','pipe']});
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
            if (!local) externalRequests.push(request.url);
            void command(local ? 'Fetch.continueRequest' : 'Fetch.failRequest',
                local ? {requestId} : {requestId, errorReason: 'BlockedByClient'}, message.sessionId)
                .catch(error => {
                    // AbortController can cancel a paused local request before CDP resumes it.
                    if (local && error.message === '{"code":-32602,"message":"Invalid InterceptionId."}') return;
                    exceptions.push(error.message);
                });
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
        if (await evaluate(() => document.readyState === 'complete' && typeof switchAccountTab === 'function')) {
            await evaluate(() => {
                const url = new URL(auditFilterForm.action);
                for (const [key, value] of new FormData(auditFilterForm)) if (value) url.searchParams.set(key, value);
                const page = document.querySelector('.security-pagination > p').textContent.match(/Page (\d+)/)[1];
                if (page !== '1') url.searchParams.set('page', page);
                history.replaceState(null, '', url);
            });
            return;
        }
        await delay(20);
    }
    throw new Error('Fixture failed to load.');
}
async function check(name, run) {
    try { await run(); } catch (error) { error.check = name; error.passedChecks = passed; throw error; }
    passed++; console.log('PASS ' + name);
}
async function waitForPage(text) {
 for (let i = 0; i < 150; i++) {
  if (await evaluate(expected => document.getElementById('auditResults').getAttribute('aria-busy') === 'false' && document.querySelector('.security-pagination > p').textContent === expected, text)) return;
  await delay(20);
 }
 throw new Error('Audit page did not settle: ' + text);
}

try {
 const target = await command('Target.createTarget', {url: 'about:blank'}, null);
 session = (await command('Target.attachToTarget', {targetId: target.targetId, flatten: true}, null)).sessionId;
 await command('Page.enable'); await command('Runtime.enable');
 await command('Fetch.enable', {patterns: [{urlPattern: '*', requestStage: 'Request'}]});
 await command('Emulation.setDeviceMetricsOverride', {width: 1672, height: 1080, deviceScaleFactor: 1, mobile: false});
 await load('light'); await delay(700);

 await check('shared shell, active navigation, branding and two-panel desktop layout', async () => {
  const v = await evaluate(() => {
   const accounts = document.querySelector('.security-accounts').getBoundingClientRect();
   const audit = document.querySelector('.security-activity').getBoundingClientRect();
   return {shell: document.body.classList.contains('security-shell'), title: document.querySelector('.security-heading h1').textContent,
    wave: !!document.querySelector('.dashboard-sidebar-wave'), location: document.querySelector('.dashboard-brand-location').textContent,
    active: getComputedStyle(document.querySelector('#sidebar a[title="Security Hub"]')).backgroundColor,
    dashboard: getComputedStyle(document.querySelector('#sidebar a[title="Dashboard"]')).backgroundColor,
    left: accounts.left, right: audit.left, top: accounts.top, auditTop: audit.top, overflow: document.documentElement.scrollWidth > innerWidth};
  });
  assert.equal(v.shell, true); assert.equal(v.title, 'System Security & Audit Hub'); assert.equal(v.wave, true);
  assert.equal(v.location.trim(), 'Polangui, Albay'); assert.equal(v.active, 'rgb(8, 102, 255)');
  assert.equal(v.dashboard, 'rgba(0, 0, 0, 0)'); assert.ok(v.left < v.right); assert.equal(v.top, v.auditTop); assert.equal(v.overflow, false);
 });
 await check('all account tabs show their original controls and dynamic counts', async () => {
  await load('accounts'); await delay(150);
  const v = await evaluate(() => {
   const result = {};
   for (const tab of ['pending', 'active', 'revoked']) {
    document.querySelector('[data-tab="' + tab + '"]').click();
    const panel = document.querySelector('[data-panel="' + tab + '"]');
    result[tab] = {selected: document.querySelector('[data-tab="' + tab + '"]').getAttribute('aria-selected'),
     visible: !panel.classList.contains('hidden'), controls: panel.textContent,
     count: document.querySelector('[data-tab="' + tab + '"] strong').textContent,
     forms: [...panel.querySelectorAll('form')].map(f => ({method: f.method, csrf: !!f.querySelector('[name="_token"]')}))};
   }
   return result;
  });
  for (const tab of ['pending', 'active', 'revoked']) {assert.equal(v[tab].selected, 'true'); assert.equal(v[tab].visible, true); assert.equal(v[tab].count, '1');}
  assert.match(v.pending.controls, /Approve/); assert.match(v.pending.controls, /Decline/);
  assert.match(v.active.controls, /Revoke Access/); assert.match(v.revoked.controls, /Restore Access/); assert.match(v.revoked.controls, /Delete Account/);
  for (const form of [...v.pending.forms, ...v.revoked.forms]) {assert.equal(form.method, 'post'); assert.equal(form.csrf, true);}
  assert.equal(await evaluate(() => window.unsafe ?? false), false, 'Account names and audit descriptions stay escaped.');
 });
 await check('revoke confirmation selects correct account and cancels without submission', async () => {
  await evaluate(() => {switchAccountTab('active'); document.querySelector('[data-panel="active"] summary').click(); document.querySelector('[data-revoke-action]').click();});
  await delay(250);
  const v = await evaluate(() => ({hidden: revokeModal.classList.contains('hidden'), name: revokeStaffName.textContent,
   action: new URL(revokeAccessForm.action).pathname, csrf: !!revokeAccessForm.querySelector('[name="_token"]')}));
  assert.equal(v.hidden, false); assert.equal(v.name, 'Mara Santos'); assert.match(v.action, /^\/admin\/revoke-staff\/\d+$/); assert.equal(v.csrf, true);
  await evaluate(() => document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}))); await delay(250);
  assert.equal(await evaluate(() => revokeModal.classList.contains('hidden')), true);
  await evaluate(() => {document.querySelector('[data-revoke-action]').click();}); await delay(200);
  await evaluate(() => [...document.querySelectorAll('#revokeModalCard button')].find(b => b.textContent.trim() === 'Cancel').click()); await delay(250);
  assert.equal(await evaluate(() => revokeModal.classList.contains('hidden')), true);
 });
 await check('decline, restore and permanent-delete confirmations remain required', async () => {
  const messages = await evaluate(() => {
   window.__confirmationMessages = []; window.confirm = message => {window.__confirmationMessages.push(message); return false;};
   for (const form of document.querySelectorAll('.account-panel form[onsubmit]')) {
    const submit = new Event('submit', {bubbles: true, cancelable: true});
    if (form.dispatchEvent(submit)) throw new Error('Confirmation cancellation failed');
   }
   return window.__confirmationMessages;
  });
  assert.equal(messages.length, 3); assert.ok(messages.some(m => m.includes('decline')));
  assert.ok(messages.some(m => m.includes('Restore system access'))); assert.ok(messages.some(m => m.includes('cannot be undone')));
 });
 await check('actor, module, time and debounced search retain GET filter submission', async () => {
  await load('paginated-middle');
  await evaluate(() => {
   window.__filterSubmissions = [];
   auditFilterForm.addEventListener('submit', event => {event.preventDefault(); window.__filterSubmissions.push(Object.fromEntries(new FormData(auditFilterForm)));});
   for (const [id, value] of [['audit-role', 'staff'], ['audit-module', 'Sales'], ['audit-period', '7_days']]) {
    const select = document.getElementById(id); select.value = value; select.dispatchEvent(new Event('change', {bubbles: true}));
   }
   const search = document.getElementById('audit-search'); search.value = 'RC-0042'; search.dispatchEvent(new Event('input', {bubbles: true}));
  });
  await delay(550);
  const v = await evaluate(() => ({submissions: window.__filterSubmissions, method: auditFilterForm.method, action: new URL(auditFilterForm.action).pathname,
   actionQuery: new URL(auditFilterForm.action).search, page: document.querySelector('.security-pagination > p').textContent,
   requests: window.__auditRequests}));
  assert.equal(v.method, 'get'); assert.equal(v.action, '/admin/security'); assert.equal(v.submissions.length, 4);
  assert.equal(v.actionQuery, ''); assert.equal(v.page, 'Page 1 of 1');
  assert.ok(v.requests.every(url => !new URL(url).searchParams.has('page')));
  assert.deepEqual(v.submissions.at(-1), {search: 'RC-0042', role: 'staff', module: 'Sales', period: '7_days'});
 });
 await check('pagination links preserve the complete active filter query', async () => {
  await load('paginated');
  const v = await evaluate(() => ({count: document.querySelector('.security-action-count').textContent,
   url: [...document.querySelectorAll('.security-pagination a')].find(a => new URL(a.href).searchParams.get('page') === '2')?.href,
   rows: document.querySelectorAll('.security-table tbody tr').length,
   verticalScroll: document.querySelector('.security-table-wrap').scrollHeight > document.querySelector('.security-table-wrap').clientHeight}));
  assert.match(v.count, /12 Matching Actions/); assert.equal(v.rows, 5); assert.equal(v.verticalScroll, false);
  const url = new URL(v.url); assert.equal(url.searchParams.get('search'), 'Recorded fixture');
  assert.equal(url.searchParams.get('role'), 'staff'); assert.equal(url.searchParams.get('module'), 'Sales'); assert.equal(url.searchParams.get('period'), '7_days');
 });
 await check('compact footer shows correct pages and disables boundary links', async () => {
  for (const [fixture, page, previous, next, rows] of [
   ['paginated', 'Page 1 of 3', false, true, 5],
   ['paginated-middle', 'Page 2 of 3', true, true, 5],
   ['paginated-last', 'Page 3 of 3', true, false, 2],
   ['empty', 'Page 1 of 1', false, false, 1],
  ]) {
   await load(fixture);
   const v = await evaluate(() => ({page: document.querySelector('.security-pagination > p').textContent,
    previous: !!document.querySelector('.security-pagination a[rel="prev"]'), next: !!document.querySelector('.security-pagination a[rel="next"]'),
    disabled: document.querySelectorAll('.security-pagination [aria-disabled="true"]').length,
    labels: [...document.querySelectorAll('.security-page-controls > *')].map(el => el.textContent.trim()),
    rows: document.querySelectorAll('.security-table tbody tr').length}));
   assert.equal(v.page, page); assert.equal(v.previous, previous); assert.equal(v.next, next);
   assert.equal(v.disabled, Number(!previous) + Number(!next)); assert.equal(v.rows, rows);
   assert.deepEqual(v.labels, ['\u00ab Previous', 'Next \u00bb']);
  }
 });
 await check('empty results preserve filters and the reset link', async () => {
  await load('empty');
  const v = await evaluate(() => ({copy: document.querySelector('.security-table').textContent,
   search: document.getElementById('audit-search').value, reset: !!document.querySelector('#auditFilterForm a')}));
  assert.match(v.copy, /No actions match the selected filters/); assert.equal(v.search, 'nonexistent-action'); assert.equal(v.reset, true);
 });
 await check('shared profile menu and global search remain interactive', async () => {
  await load('light');
  await evaluate(() => document.getElementById('profile-dropdown-button').click());
  assert.equal(await evaluate(() => document.getElementById('profile-dropdown-menu').classList.contains('hidden')), false);
  await evaluate(() => document.getElementById('profile-dropdown-button').click());
  await evaluate(() => {const input = document.getElementById('global-search-input'); input.value = 'security'; input.dispatchEvent(new Event('input', {bubbles: true}));});
  await delay(600);
  assert.match(await evaluate(() => document.getElementById('search-results').textContent), /Security Hub/);
 });
 await check('Next and Previous update only the records with loading feedback and no document navigation', async () => {
  await load('light'); await delay(250);
  await evaluate(() => {
   switchAccountTab('active'); window.__accountNode = document.querySelector('.security-accounts');
   window.__headerNode = document.querySelector('header'); window.__scroll = document.getElementById('main-content').scrollTop;
   window.__auditDelay = 180; document.querySelector('.security-pagination a[rel="next"]').click();
  });
  assert.equal(await evaluate(() => document.getElementById('auditResults').getAttribute('aria-busy')), 'true');
  assert.match(await evaluate(() => document.getElementById('auditStatus').textContent), /Loading/);
  await waitForPage('Page 2 of 2');
  const v = await evaluate(() => ({rows: document.querySelectorAll('.security-table tbody tr').length,
   sameAccounts: window.__accountNode === document.querySelector('.security-accounts'), sameHeader: window.__headerNode === document.querySelector('header'),
   tab: document.querySelector('[data-tab="active"]').getAttribute('aria-selected'), page: new URL(location.href).searchParams.get('page'),
   scroll: document.getElementById('main-content').scrollTop === window.__scroll, navigations: performance.getEntriesByType('navigation').length}));
  assert.equal(v.rows, 3); assert.equal(v.sameAccounts, true); assert.equal(v.sameHeader, true); assert.equal(v.tab, 'true');
  assert.equal(v.page, '2'); assert.equal(v.scroll, true); assert.equal(v.navigations, 1);
  await evaluate(() => {window.__auditDelay = 0; document.querySelector('.security-pagination a[rel="prev"]').click();});
  await waitForPage('Page 1 of 2'); assert.equal(await evaluate(() => document.querySelectorAll('.security-table tbody tr').length), 5);
 });
 await check('browser Back and Forward restore audit pages without a full reload', async () => {
  await load('paginated');
  await evaluate(() => {window.__accountNode = document.querySelector('.security-accounts'); document.querySelector('.security-pagination a[rel="next"]').click();});
  await waitForPage('Page 2 of 3');
  await evaluate(() => history.back()); await waitForPage('Page 1 of 3');
  await evaluate(() => history.forward()); await waitForPage('Page 2 of 3');
  assert.equal(await evaluate(() => window.__accountNode === document.querySelector('.security-accounts')), true);
 });
 await check('late responses cannot overwrite newer filters, and Reset stays local to the audit panel', async () => {
  await load('paginated');
  await evaluate(() => {window.__auditDelay = 300; document.querySelector('.security-pagination a[rel="next"]').click();});
  await delay(80);
  await evaluate(() => {window.__auditDelay = 0; document.getElementById('audit-search').value = 'nonexistent-action'; auditFilterForm.requestSubmit();});
  await waitForPage('Page 1 of 1'); await delay(400);
  assert.match(await evaluate(() => document.querySelector('.security-table').textContent), /No actions match/);
  assert.equal(await evaluate(() => new URL(location.href).searchParams.has('page')), false);
  await evaluate(() => document.getElementById('auditReset').click()); await waitForPage('Page 1 of 2');
  assert.deepEqual(await evaluate(() => [...new FormData(auditFilterForm).values()]), ['', '', '', '']);
  assert.equal(await evaluate(() => document.getElementById('auditReset').hidden), true);
  await evaluate(() => history.back()); await waitForPage('Page 1 of 1');
  assert.equal(await evaluate(() => document.getElementById('audit-search').value), 'nonexistent-action');
 });
 await check('failed requests preserve displayed records and support a local retry', async () => {
  await load('light');
  const before = await evaluate(() => document.getElementById('auditResults').textContent);
  await evaluate(() => {window.__failAudit = true; document.querySelector('.security-pagination a[rel="next"]').click();});
  await delay(120);
  assert.equal(await evaluate(() => document.getElementById('auditError').hidden), false);
  assert.equal(await evaluate(() => document.getElementById('auditResults').textContent), before);
  assert.equal(await evaluate(() => new URL(location.href).searchParams.has('page')), false);
  await evaluate(() => {window.__failAudit = false; document.getElementById('auditRetry').click();}); await waitForPage('Page 2 of 2');
  assert.equal(await evaluate(() => document.getElementById('auditError').hidden), true);
 });
 await check('reduced-motion preferences suppress pagination animation', async () => {
  await command('Emulation.setEmulatedMedia', {features: [{name: 'prefers-reduced-motion', value: 'reduce'}]});
  await load('light');
  await evaluate(() => document.querySelector('.security-pagination a[rel="next"]').click()); await waitForPage('Page 2 of 2');
  const v = await evaluate(() => ({animations: document.getElementById('auditResults').getAnimations().length,
   transition: getComputedStyle(document.getElementById('auditResults')).transitionDuration}));
  assert.equal(v.animations, 0); assert.equal(v.transition, '0s');
  await command('Emulation.setEmulatedMedia', {features: []});
 });
 await check('desktop light and dark screenshots preserve readable surfaces and original data', async () => {
  for (const theme of ['light', 'dark']) {
   await command('Emulation.setDeviceMetricsOverride', {width: 1672, height: 1080, deviceScaleFactor: 1, mobile: false});
   await load(theme); await delay(800);
   const v = await evaluate(() => ({dark: document.documentElement.classList.contains('dark'),
    surface: getComputedStyle(document.querySelector('.security-card')).backgroundColor,
    text: getComputedStyle(document.querySelector('.security-heading')).color,
    table: document.querySelectorAll('.security-table tbody tr').length, empty: document.querySelector('.security-empty h4').textContent,
    page: document.querySelector('.security-pagination > p').textContent,
    footerBottom: document.querySelector('.security-pagination').getBoundingClientRect().bottom, height: innerHeight}));
   assert.equal(v.dark, theme === 'dark'); assert.equal(v.surface, theme === 'dark' ? 'rgb(20, 21, 24)' : 'rgb(255, 255, 255)');
   assert.equal(v.text, theme === 'dark' ? 'rgb(236, 238, 243)' : 'rgb(8, 25, 77)'); assert.equal(v.table, 5); assert.equal(v.empty, 'No pending requests');
   assert.equal(v.page, 'Page 1 of 2'); assert.ok(v.footerBottom <= v.height, 'All 5 rows and the footer fit on desktop.');
   const screenshot = await command('Page.captureScreenshot', {format: 'png'});
   const path = join(fixtureRoot, 'security-hub-' + theme + '.png');
   await writeFile(path, Buffer.from(screenshot.data, 'base64'), {flag: 'wx'}); console.log('PREVIEW ' + path);
  }
 });
 await check('shorter desktop viewports fit five routine records without page scrolling', async () => {
  for (const theme of ['light', 'dark']) {
   for (const [width, height] of [[1536, 870], [1366, 768]]) {
    await command('Emulation.setDeviceMetricsOverride', {width, height, deviceScaleFactor: 1, mobile: false});
    await load(theme); await delay(500);
    const v = await evaluate(() => ({height: document.getElementById('main-content').clientHeight,
     scrollHeight: document.getElementById('main-content').scrollHeight,
     footerBottom: document.querySelector('.security-pagination').getBoundingClientRect().bottom,
     viewport: innerHeight, rows: document.querySelectorAll('.security-action-detail').length}));
    assert.equal(v.rows, 5); assert.ok(v.scrollHeight <= v.height + 1, JSON.stringify({width, height, ...v}));
    assert.ok(v.footerBottom < v.viewport, 'The footer must stay fully visible.');
    if (width === 1536) {
     const path = join(fixtureRoot, 'security-hub-compact-' + theme + '.png');
     await writeFile(path, Buffer.from((await command('Page.captureScreenshot', {format: 'png'})).data, 'base64'), {flag: 'wx'});
     console.log('PREVIEW ' + path);
    }
   }
  }
 });
 await check('lengthy action details remain readable, complete and wrapped without their own scrollbars', async () => {
  for (const theme of ['light', 'dark']) {
   for (const width of [1672, 1280, 390]) {
    await command('Emulation.setDeviceMetricsOverride', {width, height: 1080, deviceScaleFactor: 1, mobile: width <= 760});
    await load('long-' + theme); await delay(650);
    const v = await evaluate(() => ({rows: [...document.querySelectorAll('.security-action-detail')].map(cell => ({
     text: cell.textContent.trim(), size: parseFloat(getComputedStyle(cell).fontSize),
     overflow: cell.scrollWidth > cell.clientWidth || cell.scrollHeight > cell.clientHeight,
     whiteSpace: getComputedStyle(cell).whiteSpace, overflowY: getComputedStyle(cell).overflowY,
    })), pageOverflow: document.documentElement.scrollWidth > innerWidth,
     vertical: document.querySelector('.security-table-wrap').scrollHeight > document.querySelector('.security-table-wrap').clientHeight}));
    assert.equal(v.rows.length, 5); assert.equal(v.pageOverflow, false); assert.equal(v.vertical, false);
    for (const row of v.rows) {assert.equal(row.overflow, false); assert.equal(row.whiteSpace, 'normal'); assert.equal(row.overflowY, 'visible'); assert.ok(row.size >= 11);}
    const short = v.rows.find(row => row.text === 'Signed in to the system.');
    const verbose = v.rows.find(row => row.text.startsWith('Inventory adjustment'));
    assert.ok(verbose.size < short.size);
    assert.equal(verbose.text, 'Inventory adjustment recorded with the original product, quantity, and reference details. '.repeat(5).trim(), 'The entire long message stays accessible.');
    if (width === 1672) {
     const path = join(fixtureRoot, 'security-hub-long-' + theme + '.png');
     await writeFile(path, Buffer.from((await command('Page.captureScreenshot', {format: 'png'})).data, 'base64'), {flag: 'wx'});
     console.log('PREVIEW ' + path);
    }
   }
  }
 });
 await check('tablet and mobile stack cards without page overflow or a nested vertical table scrollbar', async () => {
  for (const width of [1280, 1024, 820, 390]) {
   await command('Emulation.setDeviceMetricsOverride', {width, height: 1100, deviceScaleFactor: 1, mobile: width <= 760});
   await load('dark'); await delay(450);
   const v = await evaluate(() => ({overflow: document.documentElement.scrollWidth > innerWidth,
    account: document.querySelector('.security-accounts').getBoundingClientRect().toJSON(),
    audit: document.querySelector('.security-activity').getBoundingClientRect().toJSON(),
    table: document.querySelector('.security-table-wrap').getBoundingClientRect().toJSON(),
    vertical: document.querySelector('.security-table-wrap').scrollHeight > document.querySelector('.security-table-wrap').clientHeight}));
   assert.equal(v.overflow, false, 'Page overflow at ' + width); assert.equal(v.vertical, false);
   if (width <= 1050) {assert.equal(v.account.left, v.audit.left); assert.ok(v.audit.top >= v.account.bottom);}
  }
  await evaluate(() => document.getElementById('sidebar-toggle').click()); await delay(250);
  assert.equal(await evaluate(() => document.body.classList.contains('dashboard-nav-open')), true);
  await evaluate(() => document.querySelector('.dashboard-nav-backdrop').click()); await delay(250);
  assert.equal(await evaluate(() => document.body.classList.contains('dashboard-nav-open')), false);
  await writeFile(join(fixtureRoot, 'security-hub-mobile.png'), Buffer.from((await command('Page.captureScreenshot', {format: 'png'})).data, 'base64'), {flag: 'wx'});
 });
 assert.deepEqual(exceptions, [], 'Unexpected page exceptions'); assert.deepEqual(externalRequests, [], 'Unexpected external requests');
 assert.ok(requests.every(r => r.method === 'GET'), 'Browser checks must never send account-changing requests.');
 console.log('OK (' + passed + ' focused Security Hub browser checks; offline SQLite fixtures only)');
} catch (error) {
 console.error(JSON.stringify({check: error.check, passedChecks: error.passedChecks, message: error.message, expected: error.expected, actual: error.actual}, null, 2));
 throw error;
} finally {
 try {if (browser.exitCode === null) await command('Browser.close', {}, null);} catch {if (browser.exitCode === null) browser.kill();}
 if (browser.exitCode === null) {await Promise.race([new Promise(done => browser.once('exit', done)), delay(2000)]); if (browser.exitCode === null) browser.kill();}
 await new Promise(done => server.close(done));
 // Verify the exact temporary profile before recursive cleanup.
 assert.equal(dirname(resolve(profile)), temporaryRoot); assert.ok(basename(profile).startsWith('kens-security-browser-'));
 await rm(profile, {recursive: true, force: true, maxRetries: 10, retryDelay: 100});
}
