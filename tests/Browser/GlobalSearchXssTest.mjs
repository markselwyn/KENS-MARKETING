// Run after the PHP suite exports fixtures via XSS_BROWSER_FIXTURE_DIR.
// Uses installed Chromium and Node built-ins; never starts Laravel or connects to a database.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { readFile, mkdtemp, rm, access } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { resolve, join, dirname, basename } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const fixtureDirectory = process.argv[2] || process.env.XSS_BROWSER_FIXTURE_DIR;
assert.ok(fixtureDirectory, 'Provide the temporary PHP fixture directory.');
const fixtureRoot = resolve(fixtureDirectory);
assert.ok(fixtureRoot.startsWith(resolve(tmpdir()) + '\\') || fixtureRoot.startsWith(resolve(tmpdir()) + '/'),
    'Browser fixtures must be inside the system temporary directory.');

// This trusted origin is explicit test configuration, never inferred from search data.
const configuredAppOrigin = process.env.XSS_TEST_APP_ORIGIN;
assert.ok(configuredAppOrigin, 'Set XSS_TEST_APP_ORIGIN to the origin used to generate the PHP fixtures.');
const applicationUrl = new URL(configuredAppOrigin);
assert.ok(['http:', 'https:'].includes(applicationUrl.protocol), 'The application origin must use HTTP or HTTPS.');
assert.equal(configuredAppOrigin, applicationUrl.origin, 'Configure only an origin, without credentials, path, query or fragment.');
const expectedSecurityHubUrl = new URL('/admin/security', applicationUrl.origin).href;
const securityHubTitle = 'Security Hub';
const securityHubIcon = 'fa-solid fa-shield-halved text-xs w-3 text-center';

const browserCandidates = [
    process.env.XSS_TEST_BROWSER,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
].filter(Boolean);
let browserExecutable;
for (const candidate of browserCandidates) {
    try {
        await access(candidate);
        browserExecutable = candidate;
        break;
    } catch {
        // Try the next already-installed browser; never download one.
    }
}
assert.ok(browserExecutable, 'No installed Chrome/Edge found; set XSS_TEST_BROWSER.');
const temporaryRoot = resolve(tmpdir());
const profile = await mkdtemp(join(temporaryRoot, 'kens-xss-browser-'));
const fixtureNames = ['admin.html', 'staff.html', 'manager.html', 'limited.html', 'empty.html'];
const pages = new Map();
for (const name of fixtureNames) {
    const renderedHtml = await readFile(join(fixtureRoot, name), 'utf8');
    assert.ok(renderedHtml.includes('function renderResults(data, query)'), 'Missing actual Blade-rendered JavaScript.');
    // Execute the actual shared layout script. Chart/CDN and asset scripts are outside this isolated renderer test.
    const isolatedHtml = renderedHtml.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, block =>
        block.includes('function renderResults(data, query)') ? block : '');
    const bootstrap = '<script>window.__xssExecuted=false;window.__fetchCalls=[];window.__fetchData={products:[],sales:[],reports:[]};'
        + 'window.fetch=async function(url){window.__fetchCalls.push(String(url));return {json:async()=>window.__fetchData};};</script>';
    pages.set('/' + name, isolatedHtml.replace('<head>', '<head>' + bootstrap));
}
const storedSearchData = JSON.parse(await readFile(join(fixtureRoot, 'search.json'), 'utf8'));
const server = createServer((request, response) => {
    const html = pages.get(request.url);
    response.writeHead(html ? 200 : 404, { 'Content-Type': 'text/html; charset=utf-8' });
    response.end(html ?? 'Isolated test fixture not found.');
});
await new Promise(resolveReady => server.listen(0, '127.0.0.1', resolveReady));
const origin = 'http://127.0.0.1:' + server.address().port;
const browser = spawn(browserExecutable, [
    '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
    '--disable-background-networking', '--disable-component-update', '--disable-sync',
    '--remote-debugging-pipe', '--user-data-dir=' + profile, 'about:blank',
], { windowsHide: true, stdio: ['ignore', 'ignore', 'pipe', 'pipe', 'pipe'] });

let nextId = 0;
let buffer = '';
let diagnostics = '';
let session;
let currentFixture;
let passed = 0;
const pending = new Map();
const exceptions = [];
const externalRequests = [];
browser.stderr.on('data', chunk => { diagnostics = (diagnostics + chunk.toString()).slice(-4000); });
browser.on('error', error => {
    for (const waiting of pending.values()) {
        clearTimeout(waiting.timer);
        waiting.reject(error);
    }
    pending.clear();
});
browser.on('exit', () => {
    for (const waiting of pending.values()) {
        clearTimeout(waiting.timer);
        waiting.reject(new Error('Browser exited before completing a command. ' + diagnostics));
    }
    pending.clear();
});
function command(method, params = {}, sessionId = session) {
    const id = ++nextId;
    return new Promise((resolveCommand, reject) => {
        const timer = setTimeout(() => {
            pending.delete(id);
            reject(new Error('Browser command timed out: ' + method + '\n' + diagnostics));
        }, 15000);
        pending.set(id, { resolve: resolveCommand, reject, timer });
        const message = { id, method, params };
        if (sessionId) message.sessionId = sessionId;
        browser.stdio[3].write(JSON.stringify(message) + '\0');
    });
}
browser.stdio[4].setEncoding('utf8');
browser.stdio[4].on('data', chunk => {
    buffer += chunk.toString();
    let end;
    while ((end = buffer.indexOf('\0')) !== -1) {
        const raw = buffer.slice(0, end);
        buffer = buffer.slice(end + 1);
        if (!raw) continue;
        const message = JSON.parse(raw);
        if (message.id) {
            const waiting = pending.get(message.id);
            if (!waiting) continue;
            pending.delete(message.id);
            clearTimeout(waiting.timer);
            if (message.error) waiting.reject(new Error(JSON.stringify(message.error)));
            else waiting.resolve(message.result);
        } else if (message.method === 'Runtime.exceptionThrown') {
            exceptions.push(message.params.exceptionDetails.text);
        } else if (message.method === 'Fetch.requestPaused') {
            const { request, requestId } = message.params;
            const local = request.url.startsWith(origin + '/');
            if (!local) externalRequests.push(request.url);
            void command(local ? 'Fetch.continueRequest' : 'Fetch.failRequest',
                local ? { requestId } : { requestId, errorReason: 'BlockedByClient' }, message.sessionId)
                .catch(error => exceptions.push(error.message));
        }
    }
});
async function evaluate(fn, argument = null) {
    const result = await command('Runtime.evaluate', {
        expression: '(' + fn.toString() + ')(' + JSON.stringify(argument) + ')',
        awaitPromise: true,
        returnByValue: true,
    });
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
    return result.result.value;
}
async function loadFixture(name) {
    await command('Page.navigate', { url: origin + '/' + name });
    const deadline = Date.now() + 5000;
    while (Date.now() < deadline) {
        if (await evaluate(() => document.readyState === 'complete' && typeof renderResults === 'function')) {
            currentFixture = name;
            return;
        }
        await delay(20);
    }
    throw new Error('Fixture did not finish loading: ' + name);
}
async function snapshot() {
    return evaluate(() => {
        const box = document.getElementById('search-results');
        return {
            text: box.textContent,
            headings: [...box.children].filter(node => node.tagName === 'DIV' && node.classList.contains('uppercase'))
                .map(node => ({ text: node.textContent, className: node.className })),
            links: [...box.querySelectorAll('a')].map(link => ({
                href: link.getAttribute('href'),
                origin: new URL(link.href).origin,
                target: link.target,
                className: link.className,
                iconContainerClass: link.children[0].className,
                iconClass: link.querySelector('i').className,
                contentClass: link.children[1].className,
                title: link.querySelector('h4').textContent,
                titleClass: link.querySelector('h4').className,
                detail: link.querySelector('p')?.textContent ?? null,
                detailClass: link.querySelector('p')?.className ?? null,
            })),
            injected: box.querySelectorAll('img,svg,script,[data-xss-probe],[onerror],[onload]').length,
            pageInjected: document.querySelectorAll('[data-xss-probe],[onerror],[onload]').length,
            executed: window.__xssExecuted,
            childCount: box.children.length,
        };
    });
}
function assertNavigationLink(link, fixtureName = currentFixture) {
    if (fixtureName === 'admin.html' && link.title === securityHubTitle && link.iconClass === securityHubIcon) {
        assert.equal(link.href, expectedSecurityHubUrl, 'Security Hub must use its exact configured URL.');
    } else {
        assert.equal(link.origin, origin, 'A search link escaped the isolated application origin.');
    }
}

async function render(data, query = 'zzneedle') {
    await evaluate(args => renderResults(args.data, args.query), { data, query });
    // Allow image errors and SVG load handlers to fire if a regression inserted them.
    await delay(40);
    const state = await snapshot();
    assert.equal(state.injected, 0, 'Untrusted text created browser elements or event handlers.');
    assert.equal(state.pageInjected, 0, 'Untrusted dashboard text created browser elements.');
    assert.equal(state.executed, false, 'The harmless XSS sentinel executed.');
    for (const link of state.links) assertNavigationLink(link);
    return state;
}
async function check(name, run) {
    await run();
    passed++;
    console.log('PASS ' + name);
}
const emptyData = () => ({ products: [], sales: [], reports: [] });
const normalData = () => ({
    products: [{ id: 1, product_name: 'Ken\'s "Coffee" & Tea — café', sku: 'COFFEE-1', in_stock: 8 }],
    sales: [{ id: 7, quantity_sold: 2, product: { product_name: 'Coffee' } }],
    reports: [
        { id: 11, report_name: 'Monthly PDF', format: 'pdf' },
        { id: 12, report_name: 'Monthly Excel', format: 'excel' },
    ],
});
const payloads = [
    '<img src="data:image/png;base64,broken" data-xss-probe onerror="window.__xssExecuted=true">',
    '<svg data-xss-probe onload="window.__xssExecuted=true"></svg>',
    '</strong><span data-xss-probe>probe</span>',
    '<script>window.__xssExecuted=true</script>',
    'Ken\'s "Special" & <Coffee> — café',
    '&lt;svg onload="window.__xssExecuted=true"&gt;',
];

try {
    const target = await command('Target.createTarget', { url: 'about:blank' }, null);
    const attached = await command('Target.attachToTarget', { targetId: target.targetId, flatten: true }, null);
    session = attached.sessionId;
    await command('Page.enable');
    await command('Runtime.enable');
    await command('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] });
    await loadFixture('admin.html');

    await check('actual dashboard fixture displays hostile product/category text without executing it', async () => {
        const state = await snapshot();
        assert.equal(state.pageInjected, 0);
        assert.equal(state.executed, false);
        const insight = await evaluate(() => [...document.querySelectorAll('p.leading-relaxed')]
            .map(node => ({ text: node.textContent.trim().replace(/\s+/g, ' '), bold: [...node.querySelectorAll('strong')].map(item => item.textContent) })));
        assert.ok(insight[0].bold[0].includes('<img'));
        assert.equal(insight[0].bold[1], 'Out of Stock');
        assert.ok(insight[1].bold[0].includes('<svg'));
        assert.equal(insight[1].bold[1], '100%');
    });

    await check('actual global-search API fixture is safe when rendered', async () => {
        const state = await render(storedSearchData);
        assert.equal(state.links[0].title, storedSearchData.products[0].product_name);
        assert.equal(state.links[0].detail, 'SKU: ' + storedSearchData.products[0].sku + ' • Stock: 0');
        assert.equal(state.links[1].detail, 'Sold: 1x ' + storedSearchData.sales[0].product.product_name);
        assert.equal(state.links[2].title, storedSearchData.reports[0].report_name);
    });

    const changedSecurityHubUrl = changes => {
        const url = new URL(expectedSecurityHubUrl);
        Object.assign(url, changes);
        return url.href;
    };
    const unsafeSecurityHubUrls = [
        ['attacker-controlled domain', changedSecurityHubUrl({ hostname: 'attacker.invalid' })],
        ['altered port', changedSecurityHubUrl({ port: applicationUrl.port === '33333' ? '33334' : '33333' })],
        ['embedded credentials', changedSecurityHubUrl({ username: 'probe', password: 'probe' })],
        ['unexpected query string', changedSecurityHubUrl({ search: '?unexpected=1' })],
        ['fragment', changedSecurityHubUrl({ hash: '#unexpected' })],
        ['javascript URL', 'javascript:window.__xssExecuted=true'],
        ['different path on the legitimate origin', changedSecurityHubUrl({ pathname: '/inventory' })],
    ];
    for (const [label, href] of unsafeSecurityHubUrls) {
        await check('Security Hub rejects ' + label, async () => {
            // Parse with the real browser without inserting or clicking the anchor.
            const candidate = await evaluate(value => {
                const link = document.createElement('a');
                link.href = value;
                return { href: link.getAttribute('href'), origin: new URL(link.href).origin };
            }, href);
            assert.throws(() => assertNavigationLink({
                ...candidate, title: securityHubTitle, iconClass: securityHubIcon,
            }, 'admin.html'), assert.AssertionError);
            assert.equal(await evaluate(() => window.__xssExecuted), false);
        });
    }
    const trustedSecurityHubLink = {
        href: expectedSecurityHubUrl, origin: applicationUrl.origin,
        title: securityHubTitle, iconClass: securityHubIcon,
    };
    const invalidSecurityHubContexts = [
        ['wrong title', { title: 'Inventory Management' }, 'admin.html'],
        ['wrong icon', { iconClass: 'fa-solid fa-box text-xs w-3 text-center' }, 'admin.html'],
        ['staff fixture', {}, 'staff.html'],
        ['manager fixture', {}, 'manager.html'],
        ['another application-origin navigation link', {
            href: new URL('/inventory', applicationUrl.origin).href,
            title: 'Inventory Management', iconClass: 'fa-solid fa-box text-xs w-3 text-center',
        }, 'admin.html'],
    ];
    for (const [label, changes, fixtureName] of invalidSecurityHubContexts) {
        await check('navigation rejects ' + label + ' for the application-origin exception', async () => {
            assert.throws(() => assertNavigationLink({
                ...trustedSecurityHubLink, ...changes,
            }, fixtureName), assert.AssertionError);
        });
    }

    for (let index = 0; index < payloads.length; index++) {
        const payload = payloads[index];
        for (const field of ['product name', 'SKU', 'sale product', 'report name', 'empty query']) {
            await check('payload ' + (index + 1) + ' in ' + field + ' is literal text', async () => {
                const data = field === 'empty query' ? emptyData() : normalData();
                if (field === 'product name') data.products[0].product_name = payload;
                if (field === 'SKU') data.products[0].sku = payload;
                if (field === 'sale product') data.sales[0].product.product_name = payload;
                if (field === 'report name') data.reports[0].report_name = payload;
                const state = await render(data, field === 'empty query' ? payload : 'zzneedle');
                if (field === 'product name') assert.equal(state.links[0].title, payload);
                if (field === 'SKU') assert.equal(state.links[0].detail, 'SKU: ' + payload + ' • Stock: 8');
                if (field === 'sale product') assert.equal(state.links[1].detail, 'Sold: 2x ' + payload);
                if (field === 'report name') assert.equal(state.links[2].title, payload);
                if (field === 'empty query') {
                    assert.equal(state.links.length, 0);
                    assert.ok(state.text.includes('No results found for "' + payload + '"'));
                }
            });
        }
    }

    await check('groups, structure, colours, icons, spacing, labels and links match the existing design', async () => {
        const state = await render(normalData(), 'inv');
        assert.deepEqual(state.headings.map(item => item.text), ['System Pages', 'Inventory Items', 'Sales & Receipts', 'Archived Reports']);
        const baseHeading = 'px-3 py-1.5 text-[10px] font-bold text-gray-400 uppercase tracking-wider bg-gray-50/50 ';
        assert.equal(state.headings[0].className, baseHeading + 'mt-1 first:mt-0 rounded');
        for (const heading of state.headings.slice(1)) assert.equal(heading.className, baseHeading + 'mt-2 rounded');
        assert.deepEqual(state.links.map(link => link.title), ['Inventory Management', normalData().products[0].product_name, '#RC-00007', 'Monthly PDF', 'Monthly Excel']);
        const hoverColours = ['gray-100', 'blue-50', 'green-50', 'red-50', 'red-50'];
        const iconContainers = ['bg-navy-900 text-white p-1.5 rounded-md shadow-sm', 'bg-blue-100 text-blue-600 p-1.5 rounded-md', 'bg-green-100 text-green-600 p-1.5 rounded-md', 'bg-gray-100 p-1.5 rounded-md', 'bg-gray-100 p-1.5 rounded-md'];
        const icons = ['fa-boxes-stacked', 'fa-box', 'fa-receipt', 'fa-file-pdf text-red-500', 'fa-file-excel text-green-600'];
        const titleColours = ['navy-900', 'blue-700', 'green-700', 'red-700', 'red-700'];
        for (let index = 0; index < state.links.length; index++) {
            const link = state.links[index];
            assert.equal(link.className, 'flex items-center gap-3 p-2.5 hover:bg-' + hoverColours[index] + ' rounded-lg transition-colors group cursor-pointer');
            assert.equal(link.iconContainerClass, iconContainers[index]);
            assert.equal(link.iconClass, 'fa-solid ' + icons[index] + ' text-xs w-3 text-center');
            assert.equal(link.titleClass, 'text-sm font-semibold text-gray-800 group-hover:text-' + titleColours[index] + (index >= 3 ? ' truncate' : ''));
            assert.equal(link.contentClass, index >= 3 ? 'overflow-hidden' : '');
        }
        assert.equal(state.links[0].href, '/inventory');
        assert.equal(state.links[0].detail, 'Navigate to module');
        assert.equal(state.links[0].detailClass, 'text-[10px] text-gray-500 uppercase tracking-wide');
        assert.equal(state.links[1].href, '/inventory?search=' + encodeURIComponent(normalData().products[0].product_name));
        assert.equal(state.links[1].detailClass, 'text-xs text-gray-500');
        assert.equal(state.links[2].href, '/sales');
        assert.equal(state.links[3].href, '/reports/archive/11/view');
        assert.equal(state.links[4].href, '/reports/archive/12/download');
        assert.equal(state.links[3].target, '_blank');
        assert.equal(state.links[4].target, '_blank');
    });

    await check('product links preserve punctuation and keep URL-looking names inside the inventory query', async () => {
        const data = normalData();
        const name = 'https://evil.invalid/?name="Coffee"&x=<svg> # café';
        data.products[0].product_name = name;
        const state = await render(data);
        const url = new URL(state.links[0].href, origin);
        assert.equal(url.pathname, '/inventory');
        assert.equal(url.searchParams.get('search'), name);
    });

    await check('report identifiers cannot create markup or change the fixed archive route', async () => {
        const data = normalData();
        data.reports[0].id = '../../evil?"><svg data-xss-probe>';
        const state = await render(data);
        assert.equal(state.links[2].href, '/reports/archive/' + encodeURIComponent(data.reports[0].id) + '/view');
    });

    await check('missing related products retain the Item fallback', async () => {
        const data = normalData();
        data.sales[0].product = null;
        const state = await render(data);
        assert.equal(state.links[1].detail, 'Sold: 2x Item');
    });

    await check('repeated renders clear earlier results and preserve the empty-state design', async () => {
        await render(normalData());
        const repeated = await render(normalData());
        assert.equal(repeated.links.length, 4);
        const empty = await render(emptyData());
        assert.equal(empty.childCount, 1);
        const classes = await evaluate(() => {
            const node = document.getElementById('search-results').firstElementChild;
            return [node.className, node.querySelector('i').className, node.querySelector('p').className];
        });
        assert.deepEqual(classes, ['p-6 text-center text-gray-500', 'fa-solid fa-magnifying-glass text-2xl mb-2 text-gray-300', 'text-sm font-medium']);
    });

    await check('the actual 250 ms input debounce, encoding and dropdown behaviour still work', async () => {
        await evaluate(data => {
            window.__fetchCalls = [];
            window.__fetchData = data;
            const input = document.getElementById('global-search-input');
            input.value = 'co';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }, normalData());
        await delay(70);
        await evaluate(() => {
            const input = document.getElementById('global-search-input');
            input.value = 'coffee & tea';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await delay(180);
        assert.equal(await evaluate(() => window.__fetchCalls.length), 0);
        await delay(200);
        assert.deepEqual(await evaluate(() => window.__fetchCalls), ['/global-search?query=coffee%20%26%20tea']);
        assert.equal(await evaluate(() => document.getElementById('search-results-container').classList.contains('hidden')), false);

        await evaluate(() => {
            window.__fetchCalls = [];
            const input = document.getElementById('global-search-input');
            input.value = 'x';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await delay(320);
        assert.equal(await evaluate(() => window.__fetchCalls.length), 0);
        assert.equal(await evaluate(() => document.getElementById('search-results-container').classList.contains('hidden')), true);
        await evaluate(() => {
            const input = document.getElementById('global-search-input');
            input.value = 'coffee';
            input.click();
        });
        assert.equal(await evaluate(() => document.getElementById('search-results-container').classList.contains('hidden')), false);
        await evaluate(() => document.getElementById('main-content').click());
        assert.equal(await evaluate(() => document.getElementById('search-results-container').classList.contains('hidden')), true);
    });

    await check('navigation anchors retain their click destinations', async () => {
        await render(normalData());
        const destinations = await evaluate(() => {
            const clicked = [];
            document.getElementById('search-results').addEventListener('click', event => {
                event.preventDefault();
                clicked.push(event.target.closest('a').getAttribute('href'));
            }, { capture: true });
            document.querySelectorAll('#search-results a').forEach(link => link.click());
            return clicked;
        });
        assert.deepEqual(destinations, ['/inventory?search=' + encodeURIComponent(normalData().products[0].product_name), '/sales?search=RC-00007', '/reports/archive/11/view', '/reports/archive/12/download']);
    });

    for (const role of ['admin', 'staff', 'manager']) {
        await check(role + ' retains its existing Security Hub suggestion visibility', async () => {
            await loadFixture(role + '.html');
            const state = await render(emptyData(), 'security');
            assert.deepEqual(state.links.map(link => link.title), role === 'admin' ? ['Security Hub'] : []);
            if (role === 'admin') {
                assert.equal(new URL(state.links[0].href, origin).pathname, '/admin/security');
                assert.equal(state.links[0].href, expectedSecurityHubUrl);
                assert.equal(state.links[0].title, securityHubTitle);
                assert.equal(state.links[0].iconClass, securityHubIcon);
            }
        });
    }

    await check('limited-stock fixture preserves badge, colour, bold text and the restock button', async () => {
        await loadFixture('limited.html');
        const value = await evaluate(() => {
            const insight = document.querySelector('p.leading-relaxed');
            const card = insight.closest('.bg-white\\/10');
            return {
                text: insight.textContent.trim().replace(/\s+/g, ' '),
                bold: [...insight.querySelectorAll('strong')].map(node => node.textContent),
                orange: Boolean(card.querySelector('.text-orange-400')),
                badge: card.querySelector('h4 span').textContent.trim(),
                button: card.querySelector('button').textContent.trim(),
                target: card.querySelector('button').getAttribute('onclick'),
                probe: document.querySelectorAll('[data-xss-probe],[onerror],[onload]').length,
                executed: window.__xssExecuted,
            };
        });
        assert.equal(value.bold[1], 'Limited Stock');
        assert.ok(value.text.includes('(2 remaining)'));
        assert.equal(value.orange, true);
        assert.equal(value.badge, 'Limited Stock');
        assert.equal(value.button, 'Review Restock Priority');
        assert.ok(value.target.includes('/inventory?status=limited_stock'));
        assert.equal(value.probe, 0);
        assert.equal(value.executed, false);
    });

    await check('empty dashboard retains optimal-stock and insufficient-sales messages', async () => {
        await loadFixture('empty.html');
        const value = await evaluate(() => [...document.querySelectorAll('p.leading-relaxed')].map(node => node.textContent.trim().replace(/\s+/g, ' ')));
        assert.equal(value[0], 'All products are currently Available and above their reorder points. No immediate replenishment risks detected.');
        assert.equal(value[1], 'Insufficient sales history to compute category trends. Record additional transactions in the Sales Module.');
    });

    assert.deepEqual(exceptions, [], 'Unexpected JavaScript exceptions.');
    console.log('OK (' + passed + ' browser checks; temporary profile; ' + externalRequests.length + ' external asset requests blocked)');
} finally {
    try {
        if (browser.exitCode === null) await command('Browser.close', {}, null);
    } catch {
        // Terminate only the child started above if normal shutdown fails.
        if (browser.exitCode === null) browser.kill();
    }
    if (browser.exitCode === null) {
        await Promise.race([new Promise(done => browser.once('exit', done)), delay(2000)]);
        if (browser.exitCode === null) browser.kill();
    }
    await new Promise(done => server.close(done));
    // Verify the absolute path before deleting only our own temporary browser profile.
    assert.equal(dirname(resolve(profile)), temporaryRoot);
    assert.ok(basename(profile).startsWith('kens-xss-browser-'));
    await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
}
