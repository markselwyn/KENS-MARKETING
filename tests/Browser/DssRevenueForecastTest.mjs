// Run only against PHP-exported, SQLite-memory fixtures and a fresh external CSS build.
// No Laravel server, production database, installation, remote assets or price-application requests.
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {access, mkdtemp, readFile, realpath, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:http';
import {tmpdir} from 'node:os';
import {basename, dirname, join, resolve} from 'node:path';
import {setTimeout as delay} from 'node:timers/promises';

const fixtureRoot = await realpath(resolve(process.argv[2] || process.env.REVENUE_FORECAST_FIXTURES || ''));
const temporaryRoot = await realpath(tmpdir());
assert.ok(fixtureRoot.startsWith(temporaryRoot + '/') || fixtureRoot.startsWith(temporaryRoot + '\\'), 'Fixtures must be outside the project in the system temporary directory.');
const assetRoot = await realpath(resolve(process.env.DSS_FORECAST_ASSET_DIR || ''));
assert.ok(assetRoot.startsWith(temporaryRoot + '/') || assetRoot.startsWith(temporaryRoot + '\\'), 'Use existing local test assets.');
const manifest = JSON.parse(await readFile(join(fixtureRoot, 'ui-build/manifest.json'), 'utf8'));
const assets = new Map([
 ['/_fixture-assets/app.css', ['text/css', await readFile(join(fixtureRoot, 'ui-build', manifest['resources/css/app.css'].file))]],
 ['/_fixture-assets/chart.js', ['application/javascript', await readFile(join(assetRoot, 'chart.js'))]],
 ['/_fixture-assets/fontawesome.css', ['text/css', await readFile(join(assetRoot, 'fontawesome.css'))]],
 ['/webfonts/fa-solid-900.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-solid-900.woff2'))]],
 ['/webfonts/fa-regular-400.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-regular-400.woff2'))]],
 ['/_fixture-assets/logo.png', ['image/png', await readFile(resolve('public/images/logo.png'))]],
]);
const bootstrap = '<script>window.__forecastWrites=[];window.fetch=async function(url,options={}){'
 + 'if(options.method&&options.method.toUpperCase()!=="GET"){window.__forecastWrites.push(String(url));throw new Error("Writes are forbidden in forecast fixtures");}'
 + 'if(new URL(url,location.href).pathname==="/global-search")return{json:async()=>({products:[],sales:[],reports:[]})};'
 + 'throw new Error("Unexpected fixture fetch");};</script>';
const pages = new Map();
let lightHtml;
for (const name of ['light-admin', 'dark-admin', 'light-staff', 'limited-light', 'limited-dark', 'today-only', 'empty', 'large-sales', 'zero-outlier', 'calendar-oct23', 'calendar-year-end', 'calendar-leap-day', 'calendar-q92', 'stale-history']) {
 const original = await readFile(join(fixtureRoot, name + '.html'), 'utf8');
 assert.ok(original.includes('const revenueForecastResult =') && original.includes('function runSimulation()'), 'Use actual updated Blade fixtures.');
 const html = original
  .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
  .replace(/<link\b[^>]*\bhref=["']https?:[^"']+["'][^>]*>/gi, '')
  .replaceAll('http://localhost/images/logo.png', '/_fixture-assets/logo.png');
 const styles = '<link rel="stylesheet" href="/_fixture-assets/app.css"><link rel="stylesheet" href="/_fixture-assets/fontawesome.css">';
 pages.set('/' + name + '.html', html.replace('<head>', '<head>' + styles + '<script src="/_fixture-assets/chart.js"></script>' + bootstrap));
 if (name === 'light-admin') lightHtml = html.replace('<head>', '<head>' + styles + bootstrap);
}
pages.set('/chart-failure.html', lightHtml);
pages.set('/chart-constructor-failure.html', lightHtml.replace('<head>', '<head><script>window.Chart=class{constructor(){throw new Error("Intentional fixture chart failure")}};</script>'));
const requests = [], externalRequests = [];
const server = createServer((request, response) => {
 requests.push({url: request.url, method: request.method});
 if (request.method !== 'GET') {response.writeHead(405);response.end('Writes forbidden');return;}
 const url = new URL(request.url, 'http://fixture.invalid');
 if (assets.has(url.pathname)) {
  const [type, content] = assets.get(url.pathname);response.writeHead(200, {'Content-Type': type});response.end(content);return;
 }
 const html = pages.get(url.pathname);response.writeHead(html ? 200 : 404, {'Content-Type': 'text/html; charset=utf-8'});response.end(html || 'No fixture.');
});
let executable;
for (const candidate of [process.env.DSS_TEST_BROWSER, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe'].filter(Boolean)) {
 try {await access(candidate);executable=candidate;break;} catch {}
}
assert.ok(executable, 'Use an already installed Chrome or Edge.');
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(join(temporaryRoot, 'kens-revenue-browser-'));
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
    try { await run(); } catch (error) { error.check = name; error.passedChecks = passed; throw error; }
    passed++; console.log('PASS ' + name);
}

try {
 const target=await command('Target.createTarget',{url:'about:blank'},null);
 session=(await command('Target.attachToTarget',{targetId:target.targetId,flatten:true},null)).sessionId;
 await command('Page.enable');await command('Runtime.enable');
 await command('Fetch.enable',{patterns:[{urlPattern:'*',requestStage:'Request'}]});
 await command('Emulation.setDeviceMetricsOverride',{width:1672,height:1160,deviceScaleFactor:1,mobile:false});
 await load('light-admin');await delay(1100);

 await check('real sales drive the recorded-day average and forecast without training or backtesting',async()=>{
  const v=await evaluate(()=>({result:revenueForecastResult,data:myForecastChart.data,copy:document.getElementById('forecastInsightText').textContent,status:document.getElementById('forecastStatus').hidden}));
  const p=v.result.periods['30days'];
  assert.equal(v.result.status,'ready');assert.equal(p.historical.recordedDays,30);
  assert.equal(p.historical.actualTotal,3007.5);assert.equal(p.historical.averageDailyRevenue,100.25);assert.equal(p.total,3007.5);
  assert.deepEqual(v.data.datasets[0].data,p.actual);assert.deepEqual(v.data.datasets[1].data,p.predicted);
  assert.equal(v.copy,'Average = revenue \u00f7 '+p.historical.recordedDays+' recorded sales days. Forecast = average \u00d7 '+p.days+' days.');assert.equal(v.status,true);assert.equal(p.actual.filter(x=>x!==null).length,30);
  assert.equal(p.predicted.filter(x=>x!==null).length,30);
 });
 await check('one primary chart and server-calculated summaries remain visible with collapsed details',async()=>{
  const v=await evaluate(()=>({history:document.getElementById('recordedHistory').open,details:document.getElementById('forecastDetails').open,
   historyChart:recordedHistoryChart,methodInDetails:document.getElementById('forecastDetails').contains(document.getElementById('forecastMethod')),
   coverage:!!document.getElementById('forecastRecordingStart'),period:document.getElementById('forecastActualPeriod').textContent,
   actual:document.getElementById('forecastActualTotal').textContent,average:document.getElementById('forecastDailyAverage').textContent,
   estimate:document.getElementById('forecastEstimatedTotal').textContent,basis:document.getElementById('forecastActualCoverage').textContent,
   noteHidden:document.getElementById('forecastOutlierNote').hidden,limitedHidden:document.getElementById('forecastLimitedHistory').hidden,
   range:document.getElementById('forecastSelectedRange').textContent,copy:document.querySelector('.dss-forecast').innerText}));
  assert.equal(v.history,false);assert.equal(v.details,false);assert.equal(v.historyChart,null);assert.equal(v.methodInDetails,true);assert.equal(v.coverage,false);
  assert.match(v.period,/Sep 22, 2026/);assert.match(v.period,/Oct 21, 2026/);assert.match(v.actual,/3,007\.50/);
  assert.match(v.average,/100\.25/);assert.match(v.estimate,/3,007\.50/);assert.match(v.basis,/30 recorded days/);
  assert.match(v.range,/Oct 23, 2026/);assert.match(v.range,/Nov 21, 2026/);assert.equal(v.noteHidden,true);assert.equal(v.limitedHidden,true);
  assert.doesNotMatch(v.copy,/training|backtesting|No estimate available/);
 });
 await check('compact heading keeps dates above the graph and technical context in Forecast Details',async()=>{
  const original=await evaluate(()=>JSON.stringify(revenueForecastResult));
  for(const id of ['7days','30days','quarter']){
   await evaluate(id=>{const selector=document.getElementById('forecastTimeframe');selector.value=id;selector.dispatchEvent(new Event('change',{bubbles:true}));},id);
   await delay(350);
   const v=await evaluate(()=>{
    const period=selectedForecastPeriod(),details=document.getElementById('forecastDetails'),heading=document.querySelector('.dss-panel-heading'),brief=document.getElementById('forecastBrief');
    const chart=document.getElementById('forecastChartPanel').getBoundingClientRect(),head=heading.getBoundingClientRect();
    return{
     period,range:brief.textContent,inHeading:heading.contains(brief),border:getComputedStyle(brief).borderTopWidth,bg:getComputedStyle(brief).backgroundColor,
     moved:['forecastDateContext','forecastLimitedHistory','forecastHistoryNote','forecastScaleControls','forecastChartHelp','forecastOutlierNote','forecastMethod','forecastActualPeriod','forecastActualCoverage','forecastAverageBasis'].every(id=>details.contains(document.getElementById(id))),
     hiddenContext:['forecastDateContext','forecastScaleControls','forecastLimitedHistory','forecastOutlierNote'].every(id=>!document.getElementById(id).checkVisibility()),
     gap:chart.top-head.bottom,labels:myForecastChart.data.datasets.map(d=>d.label),data:myForecastChart.data.datasets.map(d=>d.data),
     linear:myForecastChart.options.scales.y.type,cards:document.querySelectorAll('#forecastRevenueSummary > div').length,
     result:JSON.stringify(revenueForecastResult),summary:[document.getElementById('forecastActualTotal').textContent,document.getElementById('forecastDailyAverage').textContent,document.getElementById('forecastEstimatedTotal').textContent]
    };
   });
   assert.equal(v.range,v.period.rangeLabel);assert.equal(v.inHeading,true);assert.equal(v.border,'0px');assert.equal(v.bg,'rgba(0, 0, 0, 0)');
   assert.equal(v.moved,true);assert.equal(v.hiddenContext,true);assert.ok(v.gap>=0&&v.gap<=12,'Graph begins directly below heading: '+v.gap);
   assert.deepEqual(v.labels,['Recorded Revenue','Estimated Revenue']);assert.deepEqual(v.data,[v.period.actual,v.period.predicted]);
   assert.equal(v.linear,'linear');assert.equal(v.cards,3);assert.equal(v.result,original);
   const money=new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP',maximumFractionDigits:2});
   assert.deepEqual(v.summary,[money.format(v.period.historical.actualTotal),money.format(v.period.historical.averageDailyRevenue),money.format(v.period.total)]);
  }
  await evaluate(()=>{document.getElementById('forecastTimeframe').value='30days';updateForecastChart();});await delay(350);
 });
 await check('removed details and scale controls stay out of the visible interface',async()=>{
  const v=await evaluate(()=>({
   hidden:document.getElementById('forecastDetails').hidden,
   visible:document.getElementById('forecastDetails').checkVisibility(),
   scaleVisible:document.getElementById('forecastChartScale').checkVisibility(),
   scaleDisabled:document.getElementById('forecastChartScale').disabled,
   scale:myForecastChart.options.scales.y.type,
   chart:document.getElementById('forecastChartPanel').checkVisibility(),
   summary:document.getElementById('forecastRevenueSummary').checkVisibility(),
   history:document.getElementById('recordedHistory').checkVisibility()
  }));
  assert.equal(v.hidden,true);assert.equal(v.visible,false);assert.equal(v.scaleVisible,false);
  assert.equal(v.scaleDisabled,true);assert.equal(v.scale,'linear');assert.equal(v.chart,true);
  assert.equal(v.summary,true);assert.equal(v.history,false);
 });
 await check('outlier scale compresses positions while retaining full prices, tooltips, totals and history',async()=>{
  await load('large-sales');await delay(600);
  assert.equal(await evaluate(()=>myForecastChart.options.scales.y.type),'linear','Linear is the default; compression is an explicit choice.');
  assert.equal(await evaluate(()=>document.getElementById('forecastDetails').contains(document.getElementById('forecastChartScale'))),true);
  assert.equal(await evaluate(()=>document.getElementById('forecastChartScale').checkVisibility()),false);
  assert.equal(await evaluate(()=>document.getElementById('forecastChartScale').disabled),true);
  await evaluate(()=>{document.getElementById('forecastChartScale').value='auto';updateForecastChart();});await delay(350);
  const before=await evaluate(()=>({result:revenueForecastResult,data:myForecastChart.data.datasets[0].data,
   type:myForecastChart.options.scales.y.type,title:myForecastChart.options.scales.y.title.text,
   max:myForecastChart.scales.y.max,yMax:myForecastChart.options.scales.y.max ?? null,
   note:document.getElementById('forecastOutlierNote').textContent,noteVisible:!document.getElementById('forecastOutlierNote').hidden,
   average:document.getElementById('forecastDailyAverage').textContent,estimate:document.getElementById('forecastEstimatedTotal').textContent,
   gap:Math.abs(myForecastChart.scales.y.getPixelForValue(95000)-myForecastChart.scales.y.getPixelForValue(0)),
   tooltip:myForecastChart.options.plugins.tooltip.callbacks.label({dataset:myForecastChart.data.datasets[0],raw:5000000}),
   roundTrips:[0,100,95000,5000000].map(n=>myForecastChart.scales.y.getValueForPixel(myForecastChart.scales.y.getPixelForValue(n))),
   rows:document.querySelector('.dss-history-table').textContent,writes:window.__forecastWrites}));
  assert.deepEqual(before.data,before.result.periods['30days'].actual);assert.ok(before.data.includes(5000000));assert.ok(before.data.includes(95000));
  assert.equal(before.type,'revenueRoot');assert.match(before.title,/square-root/);assert.ok(before.max>=5000000);assert.equal(before.yMax,null);
  assert.equal(before.noteVisible,true);assert.match(before.note,/5,000,000\.00/);assert.match(before.note,/Oct 21, 2026/);
  assert.match(before.average,/169,926\.90/);assert.match(before.estimate,/5,097,807\.00/);assert.match(before.tooltip,/5,000,000\.00/);
  for(const [i,n] of [0,100,95000,5000000].entries())assert.ok(Math.abs(before.roundTrips[i]-n)<0.001);
  assert.match(before.rows,/5,000,000\.00/);assert.match(before.rows,/95,000\.00/);assert.deepEqual(before.writes,[]);
  await evaluate(()=>{document.getElementById('forecastChartScale').value='linear';updateForecastChart();});await delay(350);
  const linear=await evaluate(()=>({type:myForecastChart.options.scales.y.type,data:myForecastChart.data.datasets[0].data,
   gap:Math.abs(myForecastChart.scales.y.getPixelForValue(95000)-myForecastChart.scales.y.getPixelForValue(0)),total:document.getElementById('forecastEstimatedTotal').textContent}));
  assert.equal(linear.type,'linear');assert.deepEqual(linear.data,before.data);assert.ok(before.gap>linear.gap*3);assert.equal(linear.total,before.estimate);
  await evaluate(()=>{document.getElementById('recordedHistory').open=true;});await delay(350);
  assert.deepEqual(await evaluate(()=>recordedHistoryChart.data.datasets[0].data),before.result.history.amounts);
  assert.equal(await evaluate(()=>recordedHistoryChart.options.scales.y.type),'linear');
  await evaluate(()=>{document.getElementById('forecastChartScale').value='compressed';updateForecastChart();});await delay(350);
  assert.equal(await evaluate(()=>recordedHistoryChart.options.scales.y.type),'revenueRoot');
 });
 await check('compressed scale preserves zero-revenue observations and their zero baseline',async()=>{
  await load('zero-outlier');await delay(600);
  await evaluate(()=>{document.getElementById('forecastChartScale').value='auto';updateForecastChart();});await delay(350);
  const v=await evaluate(()=>({p:revenueForecastResult.periods['30days'],data:myForecastChart.data.datasets[0].data,type:myForecastChart.options.scales.y.type,
   zero:myForecastChart.scales.y.getPixelForValue(0),roundTrip:myForecastChart.scales.y.getValueForPixel(myForecastChart.scales.y.getPixelForValue(0))}));
  assert.equal(v.type,'revenueRoot');assert.equal(v.p.historical.recordedDays,30);assert.equal(v.p.total,5095000);
  assert.ok(v.data.includes(0));assert.ok(Number.isFinite(v.zero));assert.equal(v.roundTrip,0);assert.deepEqual(v.data,v.p.actual);
  await load('light-admin');await delay(600);
 });
 await check('7-day and 30-day selections use matching historical windows and exact future ranges',async()=>{
  for(const [id,days,start,end,total] of [['7days',7,'2026-10-23','2026-10-29',701.75],['30days',30,'2026-10-23','2026-11-21',3007.5]]){
   await evaluate(id=>{document.getElementById('forecastTimeframe').value=id;updateForecastChart();},id);await delay(350);
   const v=await evaluate(()=>{const p=revenueForecastResult.periods[document.getElementById('forecastTimeframe').value];return{p,values:myForecastChart.data.datasets[1].data,
    copy:document.getElementById('forecastInsightText').textContent,summary:document.getElementById('forecastSummary').textContent};});
   assert.equal(v.p.days,days);assert.equal(v.p.historical.recordedDays,days);assert.equal(v.p.start,start);assert.equal(v.p.end,end);assert.equal(v.p.total,total);
   assert.equal(v.values.filter(x=>x!==null).length,days);assert.equal(v.copy,'Average = revenue \u00f7 '+v.p.historical.recordedDays+' recorded sales days. Forecast = average \u00d7 '+v.p.days+' days.');assert.ok(v.summary.includes(days+' future calendar days'));
  }
 });
 await check('all seven future dates and both longer-period boundaries remain labeled',async()=>{
  for(const id of ['7days','30days','quarter']){
   await evaluate(id=>{document.getElementById('forecastTimeframe').value=id;updateForecastChart();},id);await delay(350);
   const v=await evaluate(()=>{const p=selectedForecastPeriod();return{p,ticks:myForecastChart.scales.x.ticks.map(t=>({date:p.dates[t.value],label:t.label})),
    brief:document.getElementById('forecastBrief').textContent,asOf:document.getElementById('forecastAsOf').textContent,
    fill:myForecastChart.data.datasets[0].fill,plugins:myForecastChart.config.plugins.map(p=>p.id)};});
   assert.ok(v.ticks.some(t=>t.date===v.p.start),'First forecast day must be labeled');
   assert.ok(v.ticks.some(t=>t.date===v.p.end),'Final forecast day must be labeled');
   if(id==='7days')assert.equal(v.ticks.filter(t=>t.date>=v.p.start&&t.date<=v.p.end).length,7);
   assert.ok(v.brief.includes(v.p.rangeLabel));assert.match(v.asOf,/Oct 22, 2026/);assert.match(v.asOf,/Asia\/Manila/);
   assert.equal(v.fill,'origin');assert.ok(v.plugins.includes('forecastWindow'));
  }
 });
 await check('weekly chart is fourteen consecutive dates with continuous blue history and exactly seven green estimates',async()=>{
  await load('calendar-oct23');await evaluate(()=>{document.getElementById('forecastTimeframe').value='7days';updateForecastChart();});await delay(600);
  const v=await evaluate(()=>({p:selectedForecastPeriod(),datasets:myForecastChart.data.datasets,
   segments:[0,1].map(i=>myForecastChart.getDatasetMeta(i).dataset.segments.map(s=>({start:s.start,end:s.end}))),
   ticks:myForecastChart.scales.x.ticks.length,
   bridge:typeof myForecastChart.config.plugins.find(p=>p.id==='forecastWindow').beforeDatasetsDraw,
   footer:myForecastChart.options.plugins.tooltip.callbacks.footer([{datasetIndex:0,dataIndex:0}]),
   displayed:document.getElementById('forecastRecordedDates').textContent,
   cards:[document.getElementById('forecastActualTotal').textContent,document.getElementById('forecastDailyAverage').textContent,document.getElementById('forecastEstimatedTotal').textContent],
   originalDates:revenueForecastResult.history.dates,writes:window.__forecastWrites}));
  assert.equal(v.p.dates.length,14);assert.equal(v.ticks,14);assert.equal(v.p.dates[0],'2026-10-17');assert.equal(v.p.dates[6],'2026-10-23');
  assert.equal(v.p.dates[7],'2026-10-24');assert.equal(v.p.dates[13],'2026-10-30');
  assert.deepEqual(v.datasets[0].data.slice(0,7),[0,0,93806,6026,0,1844,0]);
  assert.ok(v.datasets[0].data.slice(7).every(n=>n===null));assert.ok(v.datasets[1].data.slice(0,7).every(n=>n===null));
  assert.deepEqual(v.datasets[1].data.slice(7),Array(7).fill(33892));
  assert.equal(v.datasets[0].borderColor,'#2563eb');assert.equal(v.datasets[1].borderColor,'#10b981');assert.deepEqual(v.datasets[1].borderDash,[5,5]);
  for(const dataset of v.datasets){assert.equal(dataset.showLine,true);assert.equal(dataset.borderWidth,3);assert.equal(dataset.pointRadius,1);}
  assert.deepEqual(v.segments,[[{start:0,end:6}],[{start:7,end:13}]]);assert.equal(v.bridge,'function');
  assert.match(v.footer,/No sales record/);assert.match(v.displayed,/Oct 17, 2026/);assert.match(v.displayed,/Oct 23, 2026/);
  assert.match(v.cards[0],/101,676\.00/);assert.match(v.cards[1],/33,892\.00/);assert.match(v.cards[2],/237,244\.00/);
  assert.equal(v.originalDates.length,3);assert.deepEqual(v.writes,[]);
 });
 await check('old or single-day sales keep a fixed weekly range without inventing records or changing estimates',async()=>{
  for(const [fixture,average,total] of [['stale-history',150,1050],['today-only',73.29,513.03]]){
   await load(fixture);await evaluate(()=>{document.getElementById('forecastTimeframe').value='7days';updateForecastChart();});await delay(350);
   const v=await evaluate(()=>({p:selectedForecastPeriod(),history:revenueForecastResult.history,
    large:!document.getElementById('forecastOutlierNote').hidden,segments:myForecastChart.getDatasetMeta(0).dataset.segments.length}));
   assert.equal(v.p.dates.length,14);assert.equal(v.p.actual.filter(n=>n!==null).length,7);assert.equal(v.p.predicted.filter(n=>n!==null).length,7);
   assert.ok(v.p.predicted.slice(7).every(n=>n===average));assert.equal(v.p.total,total);assert.equal(v.history.dates.length,1);
   assert.equal(v.large,false,'Display-only zeros must not manufacture outliers');assert.equal(v.segments,1);
   if(fixture==='stale-history')assert.ok(v.p.actual.slice(0,7).every(n=>n===0));
  }
  await load('light-admin');await delay(350);
 });
 await check('30-day and all quarter lengths have continuous history and complete daily forecast lines',async()=>{
  for(const [fixture,id,days,start,end] of [
   ['calendar-oct23','30days',30,'2026-10-24','2026-11-22'],
   ['calendar-oct23','quarter',90,'2027-01-01','2027-03-31'],
   ['calendar-year-end','quarter',90,'2027-01-01','2027-03-31'],
   ['calendar-leap-day','quarter',91,'2028-04-01','2028-06-30'],
   ['calendar-q92','quarter',92,'2027-07-01','2027-09-30']]){
   await load(fixture);await evaluate(id=>{document.getElementById('forecastTimeframe').value=id;updateForecastChart();},id);await delay(500);
   const v=await evaluate(()=>{const p=selectedForecastPeriod(),index=p.dates.indexOf(p.start);let joins=0;
    const ctx={save(){},restore(){},setLineDash(){},beginPath(){},moveTo(){},lineTo(){},stroke(){joins++;}};
    myForecastChart.config.plugins.find(p=>p.id==='forecastWindow').beforeDatasetsDraw({ctx,getDatasetMeta:i=>myForecastChart.getDatasetMeta(i)});
    return{p,index,joins,datasets:myForecastChart.data.datasets,
     segments:[0,1].map(i=>myForecastChart.getDatasetMeta(i).dataset.segments.map(s=>({start:s.start,end:s.end}))),
     ticks:myForecastChart.scales.x.ticks.map(t=>p.dates[t.value]),help:document.getElementById('forecastChartHelp').textContent,
     summary:document.getElementById('forecastEstimatedTotal').textContent,originalCount:revenueForecastResult.history.dates.length,writes:window.__forecastWrites};});
   assert.equal(v.p.days,days);assert.equal(v.p.start,start);assert.equal(v.p.end,end);
   assert.equal(v.p.actual.filter(n=>n!==null).length,days);assert.equal(v.p.predicted.filter(n=>n!==null).length,days);
   assert.equal(v.p.dates[days-1],v.p.chartHistory.end);assert.ok(v.p.actual.slice(0,days).every(n=>Number.isFinite(n)&&n>=0));
   assert.ok(v.p.predicted.slice(v.index).every(n=>n===33892));assert.equal(v.p.historical.recordedDays,3);assert.equal(v.p.historical.actualTotal,101676);
   assert.equal(v.p.total,33892*days);assert.equal(v.originalCount,3);assert.deepEqual(v.writes,[]);
   assert.deepEqual(v.segments,[[{start:0,end:days-1}],[{start:v.index,end:v.p.dates.length-1}]]);
   for(const dataset of v.datasets){assert.equal(dataset.showLine,true);assert.equal(dataset.borderWidth,3);assert.ok(dataset.pointRadius<=1);}
   assert.equal(v.datasets[0].borderColor,'#2563eb');assert.equal(v.datasets[1].borderColor,'#10b981');assert.deepEqual(v.datasets[1].borderDash,[5,5]);
   assert.ok(v.ticks.includes(start));assert.ok(v.ticks.includes(end));
   if(v.index===days){assert.equal(v.joins,1);assert.equal(v.p.dates.length,days*2);}
   else{assert.equal(v.joins,0);assert.match(v.help,/gap before the next quarter/);}
   for(let index=days;index<v.index;index++){assert.equal(v.p.actual[index],null);assert.equal(v.p.predicted[index],null);}
  }
  await load('light-admin');await delay(350);
 });
 await check('October 23, year-end and leap-day dates remain correct in different browser timezones',async()=>{
  for(const zone of ['America/Los_Angeles','Asia/Manila','Pacific/Kiritimati']){
   await command('Emulation.setTimezoneOverride',{timezoneId:zone});
   for(const [fixture,start,end,firstLabel,lastLabel] of [
    ['calendar-oct23','2026-10-24','2026-10-30','Oct 24','Oct 30'],
    ['calendar-year-end','2027-01-01','2027-01-07','Jan 1','Jan 7'],
    ['calendar-leap-day','2028-02-29','2028-03-06','Feb 29','Mar 6']]){
    await load(fixture);await evaluate(()=>{document.getElementById('forecastTimeframe').value='7days';updateForecastChart();});await delay(350);
    const v=await evaluate(()=>{const p=selectedForecastPeriod();const indices=Array.from({length:p.dates.length},(_,i)=>i).filter(i=>p.predicted[i]!==null);
     return{p,futureTicks:myForecastChart.scales.x.ticks.filter(t=>p.dates[t.value]>=p.start).map(t=>({date:p.dates[t.value],label:t.label.join(' ')})),
      title:myForecastChart.options.plugins.tooltip.callbacks.title([{dataIndex:indices[0]}]),range:document.getElementById('forecastSelectedRange').textContent};});
    assert.equal(v.p.start,start);assert.equal(v.p.end,end);assert.equal(v.futureTicks.length,7);
    assert.equal(v.futureTicks[0].date,start);assert.equal(v.futureTicks.at(-1).date,end);
    assert.equal(v.futureTicks[0].label,firstLabel);assert.equal(v.futureTicks.at(-1).label,lastLabel);
    assert.ok(v.title.includes(firstLabel+', '+start.slice(0,4)));assert.ok(v.range.includes(end.slice(0,4)));
    assert.equal(v.p.total,237244);
   }
  }
  await command('Emulation.setTimezoneOverride',{timezoneId:'Asia/Manila'});
  await load('light-admin');await delay(350);
 });
 await check('mobile seven-day labels stay ordered, readable and attached to their actual dates',async()=>{
  await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
  await load('calendar-oct23');await evaluate(()=>{document.getElementById('forecastTimeframe').value='7days';updateForecastChart();});await delay(600);
  const v=await evaluate(()=>{const p=selectedForecastPeriod(),scale=myForecastChart.scales.x;
   myForecastChart.ctx.font='11px Inter, system-ui, sans-serif';
   return{ticks:scale.ticks.filter(t=>p.dates[t.value]>=p.start).map(t=>({date:p.dates[t.value],x:scale.getPixelForValue(t.value),
    width:Math.max(...t.label.map(line=>myForecastChart.ctx.measureText(line).width))})),overflow:document.documentElement.scrollWidth>innerWidth};});
  assert.equal(v.ticks.length,7);assert.equal(v.ticks[0].date,'2026-10-24');assert.equal(v.ticks.at(-1).date,'2026-10-30');assert.equal(v.overflow,false);
  for(let i=1;i<v.ticks.length;i++)assert.ok(v.ticks[i].x-v.ticks[i-1].x>(v.ticks[i].width+v.ticks[i-1].width)/2,'Forecast labels must not overlap');
  await command('Emulation.setDeviceMetricsOverride',{width:1672,height:1160,deviceScaleFactor:1,mobile:false});await load('light-admin');await delay(350);
 });
 await check('next quarter keeps the complete future calendar quarter and uses all available recorded days',async()=>{
  await evaluate(()=>{document.getElementById('forecastTimeframe').value='quarter';updateForecastChart();});await delay(350);
  const v=await evaluate(()=>({p:revenueForecastResult.periods.quarter,data:myForecastChart.data.datasets[1].data,summary:document.getElementById('forecastSummary').textContent,limited:!document.getElementById('forecastLimitedHistory').hidden}));
  assert.equal(v.p.start,'2027-01-01');assert.equal(v.p.end,'2027-03-31');assert.equal(v.p.days,90);assert.equal(v.data.filter(x=>x!==null).length,90);
  assert.equal(v.p.historical.recordedDays,57);assert.equal(v.p.total,9022.5);assert.equal(v.limited,true);assert.ok(v.summary.includes('2027'));
 });
 await check('actual and future dates stay separate with honest limitations and nonnegative amounts',async()=>{
  const v=await evaluate(()=>({p:revenueForecastResult.periods.quarter,data:myForecastChart.data.datasets,limitations:document.getElementById('forecastLimitations').textContent}));
  assert.equal(v.data[0].label,'Recorded Revenue');assert.equal(v.data[1].label,'Estimated Revenue');assert.deepEqual(v.data[1].borderDash,[5,5]);assert.equal(v.data[0].spanGaps,false);
  for(let i=0;i<v.p.dates.length;i++){
   const a=v.data[0].data[i],f=v.data[1].data[i];assert.ok(a===null||f===null);
   for(const n of [a,f])if(n!==null){assert.ok(Number.isFinite(n));assert.ok(n>=0);}
   if(v.p.dates[i]>'2026-10-22')assert.equal(a,null);
  }
  assert.match(v.limitations,/void\/refund status/);assert.match(v.limitations,/Flat daily estimate/);assert.match(v.limitations,/not a validated prediction/);assert.match(v.limitations,/zeros do not confirm zero sales/);
 });
 await check('theme changes repaint charts without changing financial data',async()=>{
  const before=await evaluate(()=>JSON.stringify(myForecastChart.data.datasets.map(d=>d.data)));
  await evaluate(()=>document.documentElement.classList.add('dark'));await delay(350);
  let v=await evaluate(()=>({actual:myForecastChart.data.datasets[0].borderColor,text:myForecastChart.options.scales.x.ticks.color,card:getComputedStyle(document.querySelector('.dss-forecast')).backgroundColor,fills:myForecastChart.data.datasets.map(d=>d.fill),gradients:[0,1].map(i=>myForecastChart.getDatasetMeta(i).dataset.options.backgroundColor instanceof CanvasGradient)}));
  assert.equal(v.actual,'#78a7ef');assert.deepEqual(v.fills,['origin','origin']);assert.deepEqual(v.gradients,[true,true]);assert.equal(v.text,'#bbc5d6');assert.equal(v.card,'rgb(20, 21, 24)');
  await evaluate(()=>document.documentElement.classList.remove('dark'));await delay(350);
  assert.equal(await evaluate(()=>myForecastChart.data.datasets[0].borderColor),'#2563eb');assert.equal(await evaluate(()=>JSON.stringify(myForecastChart.data.datasets.map(d=>d.data))),before);
 });
 await check('recommendation cards, local simulator calculations, confirmation and CSRF remain intact',async()=>{
  const v=await evaluate(()=>({cards:[...document.querySelectorAll('.dss-insight h3')].map(n=>n.textContent),max:document.getElementById('simDiscountSlider').max,
   step:document.getElementById('simDiscountSlider').step,action:new URL(document.getElementById('applyDiscountForm').action).pathname,
   token:new FormData(document.getElementById('applyDiscountForm')).get('_token')}));
  assert.deepEqual(v.cards,['Fast-Selling Product','Slow-Moving Product','Non-Moving Product','Restock Action Required']);assert.equal(v.max,'50');assert.equal(v.step,'5');assert.equal(v.action,'/dss-insights/apply-discount');assert.ok(v.token.length>20);
  await evaluate(()=>{document.querySelector('.sim-option').click();document.getElementById('simDiscountSlider').value=10;runSimulation();});
  const state=await evaluate(()=>({price:document.getElementById('applyNewPrice').value,volume:document.getElementById('simVolumeLabel').textContent,
   confirmed:document.getElementById('applyConfirmed').value,disabled:document.getElementById('applyDiscountButton').disabled,writes:window.__forecastWrites}));
  assert.equal(state.price,'405.00');assert.equal(state.volume,'+25.0%');assert.equal(state.confirmed,'0');assert.equal(state.disabled,true);assert.deepEqual(state.writes,[]);
 });
 await check('Staff can forecast while discount application remains restricted',async()=>{
  await load('light-staff');await delay(500);
  const v=await evaluate(()=>({ready:revenueForecastResult.status,security:[...document.querySelectorAll('#sidebar nav a')].some(a=>new URL(a.href).pathname==='/admin/security'),
   disabled:document.getElementById('applyDiscountButton').disabled,confirmation:!!document.getElementById('confirmApplyDiscount')}));
  assert.equal(v.ready,'ready');assert.equal(v.security,false);assert.equal(v.disabled,true);assert.equal(v.confirmation,false);
 });
 await check('sparse history keeps real estimates while history notices stay out of the visible card',async()=>{
  await load('limited-light');await delay(500);
  const v=await evaluate(()=>({p:revenueForecastResult.periods['30days'],chart:!!myForecastChart,stateHidden:document.getElementById('forecastStatus').hidden,
   limitedHidden:document.getElementById('forecastLimitedHistory').hidden,note:document.getElementById('forecastLimitedHistory').textContent,
   actual:document.getElementById('forecastActualTotal').textContent,average:document.getElementById('forecastDailyAverage').textContent,
   estimate:document.getElementById('forecastEstimatedTotal').textContent,copy:document.querySelector('.dss-forecast').innerText}));
  assert.equal(v.chart,true);assert.equal(v.stateHidden,true);assert.equal(v.p.historical.recordedDays,1);assert.equal(v.p.total,3007.5);
  assert.equal(v.limitedHidden,false);assert.equal(v.note,'Forecast is based on limited sales history.');
  assert.equal(await evaluate(()=>!document.getElementById('forecastDetailsWarning').hidden),true);
  assert.equal(await evaluate(()=>document.getElementById('forecastDetails').contains(document.getElementById('forecastLimitedHistory'))),true);
  assert.equal(await evaluate(()=>document.getElementById('forecastDetailsWarning').checkVisibility()),false);
  assert.match(await evaluate(()=>document.getElementById('forecastDetailsWarning').textContent),/estimates may vary/);assert.match(v.actual,/100\.25/);assert.match(v.average,/100\.25/);assert.match(v.estimate,/3,007\.50/);
  assert.doesNotMatch(v.copy,/No estimate available|training|backtesting/);
 });
 await check('recorded history remains collapsed initially and preserves sparse dates and original amounts',async()=>{
  assert.equal(await evaluate(()=>recordedHistoryChart),null);
  await evaluate(()=>document.getElementById('recordedHistory').open=true);await delay(350);
  const before=await evaluate(()=>({type:recordedHistoryChart.config.type,labels:recordedHistoryChart.data.labels,data:recordedHistoryChart.data.datasets[0].data,result:revenueForecastResult.history}));
  assert.equal(before.type,'bar');assert.deepEqual(before.labels,before.result.dates);assert.deepEqual(before.data,before.result.amounts);assert.equal(before.data.length,3);
  await evaluate(()=>document.documentElement.classList.add('dark'));await delay(200);
  assert.equal(await evaluate(()=>recordedHistoryChart.data.datasets[0].backgroundColor),'#78a7ef');assert.deepEqual(await evaluate(()=>recordedHistoryChart.data.datasets[0].data),before.data);
 });
 await check('today-only sales yield an immediate forecast and identify the partial day',async()=>{
  await load('today-only');await delay(500);
  const v=await evaluate(()=>({p:revenueForecastResult.periods['30days'],note:document.getElementById('forecastHistoryNote').textContent,
   noteHidden:document.getElementById('forecastHistoryNote').hidden,total:document.getElementById('forecastEstimatedTotal').textContent}));
  assert.equal(v.p.historical.recordedDays,1);assert.equal(v.p.historical.actualTotal,73.29);assert.equal(v.p.total,2198.7);
  assert.equal(v.p.historical.recordedEnd,'2026-10-22');assert.equal(v.noteHidden,false);assert.match(v.note,/partial day/);assert.match(v.total,/2,198\.70/);
 });
 await check('no sales has the requested empty state without fake zero forecasts',async()=>{
  await load('empty');await delay(500);
  const v=await evaluate(()=>({status:revenueForecastResult.status,chart:myForecastChart,title:document.getElementById('forecastEmptyTitle').textContent,
   hidden:document.getElementById('forecastChartPanel').hidden,summaryHidden:document.getElementById('forecastRevenueSummary').hidden,
   limitedHidden:document.getElementById('forecastLimitedHistory').hidden,count:document.getElementById('forecastStatus').innerText.split('No sales records available yet.').length-1}));
  assert.equal(v.status,'empty');assert.equal(v.chart,null);assert.equal(v.title,'No sales records available yet.');assert.equal(v.count,1);
  assert.equal(v.hidden,true);assert.equal(v.summaryHidden,true);assert.equal(v.limitedHidden,true);
 });
 await check('missing Chart.js preserves server-calculated summaries, period selection and simulator',async()=>{
  await load('chart-failure');await delay(500);
  assert.match(await evaluate(()=>document.getElementById('forecastStatus').textContent),/Chart unavailable/);
  assert.match(await evaluate(()=>document.getElementById('forecastEstimatedTotal').textContent),/3,007\.50/);
  await evaluate(()=>{document.getElementById('forecastTimeframe').value='quarter';updateForecastChart();document.querySelector('.sim-option').click();document.getElementById('simDiscountSlider').value=10;runSimulation();});
  assert.match(await evaluate(()=>document.getElementById('forecastSummary').textContent),/90 future calendar days/);assert.equal(await evaluate(()=>document.getElementById('applyNewPrice').value),'405.00');
 });
 await check('chart construction errors remain contained',async()=>{
  await load('chart-constructor-failure');await delay(500);
  assert.match(await evaluate(()=>document.getElementById('forecastStatus').textContent),/Chart unavailable/);
  assert.equal(await evaluate(()=>document.getElementById('forecastChartPanel').hidden),true);assert.equal(await evaluate(()=>revenueForecastResult.status),'ready');
 });
 await check('desktop, tablet and mobile preserve layout, chart controls and drawer behavior',async()=>{
  for(const width of [1672,1280,820,390]){
   await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<=760});await load('dark-admin');await delay(600);
   const v=await evaluate(()=>({overflow:document.documentElement.scrollWidth>innerWidth,selector:document.getElementById('forecastTimeframe').getBoundingClientRect().right,
    width:innerWidth,chart:!!myForecastChart,cards:document.querySelectorAll('.dss-insight').length,
    forecast:document.querySelector('.dss-forecast').getBoundingClientRect().left,simulator:document.querySelector('.dss-simulator').getBoundingClientRect().left}));
   assert.equal(v.overflow,false,'Page overflow at '+width);assert.ok(v.selector<=v.width);assert.equal(v.chart,true);assert.equal(v.cards,4);
   if(width>1180)assert.ok(v.forecast<v.simulator);
  }
  await evaluate(()=>document.getElementById('sidebar-toggle').click());await delay(300);assert.equal(await evaluate(()=>document.body.classList.contains('dashboard-nav-open')),true);
  await evaluate(()=>document.querySelector('.dashboard-nav-backdrop').click());await delay(300);assert.equal(await evaluate(()=>document.body.classList.contains('dashboard-nav-open')),false);
 });
 await check('ready, limited, outlier, empty and mobile previews use isolated fixture data',async()=>{
  for(const [role,name,width,height,period='30days'] of [['light-admin','ready-light',1672,1250],['dark-admin','ready-dark',1672,1250],['limited-light','limited',1672,1250],['large-sales','outliers',1672,1250],['empty','empty',1672,1250],['limited-dark','mobile',390,844],['calendar-oct23','seven-days',1672,1250,'7days'],['calendar-oct23','seven-days-mobile',390,1000,'7days'],['calendar-year-end','year-end-week',1672,1250,'7days'],['calendar-oct23','thirty-days',1672,1250,'30days'],['calendar-oct23','quarter',1672,1250,'quarter'],['calendar-oct23','quarter-mobile',390,1000,'quarter']]){
   await command('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<=760});await load(role);
   await evaluate(period=>{document.getElementById('forecastTimeframe').value=period;updateForecastChart();},period);await delay(900);
   if(width<=760){await evaluate(()=>document.querySelector('.dss-forecast').scrollIntoView({block:'start'}));await delay(150);}
   const screenshot=await command('Page.captureScreenshot',{format:'png'});const path=join(fixtureRoot,'revenue-forecast-'+name+'.png');
   await writeFile(path,Buffer.from(screenshot.data,'base64'),{flag:'wx'});console.log('PREVIEW '+path);
  }
 });
 assert.deepEqual(exceptions,[],'Unexpected page exceptions');assert.deepEqual(externalRequests,[],'Unexpected external requests');
 assert.ok(requests.every(r=>r.method==='GET'),'No database-changing browser requests allowed');
 console.log('OK ('+passed+' focused revenue-forecast browser checks; no live application access)');
} catch(error) {
 console.error(JSON.stringify({check:error.check,passedChecks:error.passedChecks,message:error.message,expected:error.expected,actual:error.actual},null,2));
 throw error;
} finally {
 try {if(browser.exitCode===null)await command('Browser.close',{},null);}catch{if(browser.exitCode===null)browser.kill();}
 if(browser.exitCode===null){await Promise.race([new Promise(done=>browser.once('exit',done)),delay(2000)]);if(browser.exitCode===null)browser.kill();}
 await new Promise(done=>server.close(done));
 assert.equal(dirname(resolve(profile)),temporaryRoot);assert.ok(basename(profile).startsWith('kens-revenue-browser-'));
 await rm(profile,{recursive:true,force:true,maxRetries:10,retryDelay:100});
}
