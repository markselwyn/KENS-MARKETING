// Offline browser verification: actual guarded SQLite-memory Blade fixtures only.
// No application server, real database, remote assets, or write requests.
import assert from 'node:assert/strict';
import {readFile, writeFile, access, mkdtemp, realpath, rm} from 'node:fs/promises';
import {spawn} from 'node:child_process';
import {createServer} from 'node:http';
import {join, resolve, dirname, basename} from 'node:path';
import {tmpdir} from 'node:os';
import {setTimeout as delay} from 'node:timers/promises';

const root = await realpath(resolve(process.argv[2] || ''));
const temp = await realpath(tmpdir());
const assetRoot = await realpath(resolve(process.env.DAILY_SNAPSHOT_ASSETS || ''));
for (const dir of [root, assetRoot]) assert.ok(dir.startsWith(temp + '/') || dir.startsWith(temp + '\\'), 'Use isolated temporary fixtures and existing assets.');
const manifest = JSON.parse(await readFile(join(root, 'ui-build/manifest.json'), 'utf8'));
const assets = new Map([
 ['/assets/app.css', ['text/css', await readFile(join(root, 'ui-build', manifest['resources/css/app.css'].file))]],
 ['/assets/chart.js', ['application/javascript', await readFile(join(assetRoot, 'chart.js'))]],
 ['/assets/fontawesome.css', ['text/css', await readFile(join(assetRoot, 'fontawesome.css'))]],
 ['/webfonts/fa-solid-900.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-solid-900.woff2'))]],
 ['/webfonts/fa-regular-400.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-regular-400.woff2'))]],
 ['/assets/logo.png', ['image/png', await readFile('public/images/logo.png')]],
]);
const pages = new Map();
for (const name of ['light', 'dark', 'empty', 'sparse']) {
 let html = await readFile(join(root, name + '.html'), 'utf8');
 assert.ok(html.includes('Daily Revenue Overview'), 'Use actual updated Blade fixtures.');
 html = html.replace(/<link\b[^>]*href=["']https?:[^"']+["'][^>]*>/gi, '')
  .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
  .replaceAll('http://localhost/images/logo.png', '/assets/logo.png')
  .replaceAll('http://localhost/profile/photo', '/assets/logo.png').replaceAll('http://localhost/', '/')
  .replace('<head>', '<head><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/fontawesome.css"><script src="/assets/chart.js"></script>');
 pages.set('/' + name + '.html', html);
}
const requests = [], externalRequests = [];
const server = createServer((req, res) => {
 requests.push({url: req.url, method: req.method});
 if (req.method !== 'GET') {res.writeHead(405);res.end('Writes forbidden');return;}
 const path = new URL(req.url, 'http://fixture.invalid').pathname;
 if (assets.has(path)) {const [type, data] = assets.get(path);res.setHeader('Content-Type', type);res.end(data);return;}
 if (path === '/global-search') {res.setHeader('Content-Type','application/json');res.end('{"products":[],"sales":[],"reports":[]}');return;}
 const html = pages.get(path);res.writeHead(html ? 200 : 404, {'Content-Type':'text/html; charset=utf-8'});res.end(html || '');
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
let executable;
for (const candidate of ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe']) {
 try {await access(candidate);executable=candidate;break;} catch {}
}
assert.ok(executable, 'Use an already installed browser.');
const profile = await mkdtemp(join(temp, 'kens-snapshot-browser-'));
const browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-first-run', '--disable-default-apps', '--disable-background-networking', '--disable-component-update', '--disable-sync', '--remote-debugging-pipe', '--user-data-dir='+profile, 'about:blank'], {windowsHide:true,stdio:['ignore','ignore','pipe','pipe','pipe']});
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

async function load(name) {
 await command('Page.navigate', {url: origin + '/' + name + '.html'});
 for (let i=0; i<150; i++) {
  if (await evaluate(name => document.readyState === 'complete' && !!document.getElementById('daily-snapshot-heading') && (name === 'empty' || !!window.Chart?.getChart('macroAnalyticsChart')), name)) {await delay(150);return;}
  await delay(25);
 }
 throw new Error('Fixture did not load.');
}
async function check(name, run) {await run();passed++;console.log('PASS '+name);}
async function screenshot(name) {
 const shot=await command('Page.captureScreenshot',{format:'png'});
 await writeFile(join(root,name+'.png'),Buffer.from(shot.data,'base64'),{flag:'wx'});
 console.log('PREVIEW '+join(root,name+'.png'));
}

try {
 const target=await command('Target.createTarget',{url:'about:blank'},null);
 session=(await command('Target.attachToTarget',{targetId:target.targetId,flatten:true},null)).sessionId;
 await command('Page.enable');await command('Runtime.enable');
 await command('Fetch.enable',{patterns:[{urlPattern:'*',requestStage:'Request'}]});
 await command('Emulation.setDeviceMetricsOverride',{width:1672,height:1080,deviceScaleFactor:1,mobile:false});
 await load('light');
 await check('overview shows five latest recorded dates without dropdown or trophy',async()=>{
  const v=await evaluate(()=>({
   title:document.getElementById('daily-snapshot-heading').textContent,
   dates:[...document.querySelectorAll('#daily-snapshot-rows time')].map(t=>t.dateTime),
   first:document.querySelector('#daily-snapshot-rows td:last-child').textContent,
   best:document.getElementById('daily-snapshot-best').textContent,
   select:!!document.querySelector('#daily-sales-snapshot select'),
   trophy:!!document.querySelector('#daily-sales-snapshot .fa-trophy'),
   script:!!document.getElementById('daily-sales-snapshot-script'),
  }));
  assert.equal(v.title,'Daily Revenue Overview');assert.equal(v.dates.length,5);
  assert.deepEqual(v.dates,[...v.dates].sort().reverse());
  assert.equal(v.first,'\u20b1100.25');assert.equal(v.best,'Oct 24, 2026 \u00b7 \u20b1100.25');
  assert.equal(v.select,false);assert.equal(v.trophy,false);assert.equal(v.script,false);
 });
 await check('builder timeframe leaves overview, chart and archive unchanged',async()=>{
  const before=await evaluate(()=>({
   card:document.getElementById('daily-sales-snapshot').outerHTML,
   trend:JSON.stringify(Chart.getChart('macroAnalyticsChart').data),
   archive:document.getElementById('report-archive-container').outerHTML,
  }));
  const count=requests.length;
  await evaluate(()=>{const s=document.getElementById('report-timeframe');s.value='today';s.dispatchEvent(new Event('change',{bubbles:true}));});
  await delay(250);
  const after=await evaluate(()=>({
   card:document.getElementById('daily-sales-snapshot').outerHTML,
   trend:JSON.stringify(Chart.getChart('macroAnalyticsChart').data),
   archive:document.getElementById('report-archive-container').outerHTML,
  }));
  assert.deepEqual(before,after);assert.equal(requests.length,count);
 });
 await check('white light-mode card and dark-mode surface match Reports without overflow',async()=>{
  for(const theme of ['light','dark']){
   await load(theme);
   const v=await evaluate(()=>{
    const card=document.getElementById('daily-sales-snapshot'), builder=document.querySelector('.reports-builder');
    return {background:getComputedStyle(card).backgroundColor,builderBackground:getComputedStyle(builder).backgroundColor,
     gradient:getComputedStyle(card).backgroundImage,
     color:getComputedStyle(document.querySelector('.snapshot-table')).color,
     top:card.getBoundingClientRect().top,builderTop:builder.getBoundingClientRect().top,
     overflow:document.documentElement.scrollWidth>innerWidth};
   });
   assert.equal(v.background,v.builderBackground);assert.equal(v.gradient,'none');
   if(theme==='light')assert.equal(v.background,'rgb(255, 255, 255)');
   assert.equal(v.color,theme==='light'?'rgb(32, 62, 112)':'rgb(224, 232, 245)');
   assert.equal(v.top,v.builderTop);assert.equal(v.overflow,false);
   await screenshot('daily-revenue-overview-'+theme);
  }
 });
 await check('empty and sparse histories retain friendly state and recorded zero',async()=>{
  await load('empty');
  assert.equal(await evaluate(()=>document.querySelectorAll('#daily-snapshot-rows time').length),0);
  assert.match(await evaluate(()=>document.getElementById('daily-snapshot-rows').textContent),/No recorded sales available/);
  assert.equal(await evaluate(()=>document.getElementById('daily-snapshot-highest').hidden),true);
  await load('sparse');
  assert.equal(await evaluate(()=>document.querySelectorAll('#daily-snapshot-rows time').length),1);
  assert.equal(await evaluate(()=>document.getElementById('daily-snapshot-best').textContent),'Jul 4, 2026 \u00b7 \u20b10.00');
 });
 await check('mobile light and dark layouts keep all five records readable',async()=>{
  for(const theme of ['light','dark']){
   await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
   await load(theme);
   assert.equal(await evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   assert.equal(await evaluate(()=>document.querySelectorAll('#daily-snapshot-rows time').length),5);
   await evaluate(()=>document.getElementById('daily-sales-snapshot').scrollIntoView({block:'start'}));
   await screenshot('daily-revenue-overview-mobile-'+theme);
  }
 });
 assert.deepEqual(exceptions,[]);assert.ok(requests.every(r=>r.method==='GET'));
 assert.deepEqual(externalRequests,[]);
 console.log('OK ('+passed+' focused Daily Revenue Overview browser checks; offline fixtures only)');
} finally {
 await command('Browser.close',{},null).catch(()=>{});await new Promise(done=>server.close(done));
 if(browser.exitCode===null)await new Promise(done=>{browser.once('exit',done);setTimeout(done,3000);});
 const resolved=resolve(profile);assert.equal(dirname(resolved),resolve(temp));assert.ok(basename(resolved).startsWith('kens-snapshot-browser-'));
 await rm(resolved,{recursive:true,force:true,maxRetries:3});
}
