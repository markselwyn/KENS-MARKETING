// Run only against PHP-exported, SQLite-memory fixtures and a fresh external CSS build.
// No Laravel server, production database, installation, remote assets or account-changing requests.
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {access, mkdtemp, readFile, realpath, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:http';
import {tmpdir} from 'node:os';
import {basename, dirname, join, resolve} from 'node:path';
import {setTimeout as delay} from 'node:timers/promises';

const fixtureRoot = await realpath(resolve(process.argv[2] || process.env.PROFILE_UI_FIXTURES || ''));
const temporaryRoot = await realpath(tmpdir());
assert.ok(fixtureRoot.startsWith(temporaryRoot + '/') || fixtureRoot.startsWith(temporaryRoot + '\\'), 'Fixtures must be outside the project in the system temporary directory.');
const assetRoot = await realpath(resolve(process.env.PROFILE_UI_ASSET_DIR || ''));
assert.ok(assetRoot.startsWith(temporaryRoot + '/') || assetRoot.startsWith(temporaryRoot + '\\'), 'Use existing local test assets.');
const manifest = JSON.parse(await readFile(join(fixtureRoot, 'ui-build/manifest.json'), 'utf8'));
const assets = new Map([
 ['/_fixture-assets/app.css', ['text/css', await readFile(join(fixtureRoot, 'ui-build', manifest['resources/css/app.css'].file))]],
 ['/_fixture-assets/fontawesome.css', ['text/css', await readFile(join(assetRoot, 'fontawesome.css'))]],
 ['/webfonts/fa-solid-900.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-solid-900.woff2'))]],
 ['/webfonts/fa-regular-400.woff2', ['font/woff2', await readFile(join(assetRoot, 'fa-regular-400.woff2'))]],
 ['/_fixture-assets/logo.png', ['image/png', await readFile(resolve('public/images/logo.png'))]],
]);
const bootstrap = '<script>window.__profileWrites=[];window.fetch=async function(url,options={}){'
 + 'if(options.method&&options.method.toUpperCase()!=="GET"){window.__profileWrites.push(String(url));throw new Error("Writes forbidden in offline profile checks");}'
 + 'if(new URL(url,location.href).pathname==="/global-search")return{json:async()=>({products:[],sales:[],reports:[]})};throw new Error("Unexpected fixture fetch");};</script>';
const pages = new Map();
for (const name of ['light-admin','dark-admin','light-staff','dark-staff','with-photo','validation']) {
 const original = await readFile(join(fixtureRoot,name+'.html'),'utf8');
 assert.ok(original.includes('profile-overview')&&original.includes('function previewProfilePhoto('),'Use the actual profile view.');
 const html=original.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi,'')
  .replace(/<link\b[^>]*\bhref=["']https?:[^"']+["'][^>]*>/gi,'')
  .replaceAll('http://localhost/images/logo.png','/_fixture-assets/logo.png')
  .replaceAll('http://localhost/profile/photo','/_fixture-assets/logo.png');
 pages.set('/'+name+'.html',html.replace('<head>','<head><link rel="stylesheet" href="/_fixture-assets/app.css"><link rel="stylesheet" href="/_fixture-assets/fontawesome.css">'+bootstrap));
}
const requests=[],externalRequests=[];
const server=createServer((request,response)=>{
 requests.push({url:request.url,method:request.method});
 if(request.method!=='GET'){response.writeHead(405);response.end('Writes forbidden');return;}
 const path=new URL(request.url,'http://fixture.invalid').pathname;
 if(assets.has(path)){const[type,data]=assets.get(path);response.writeHead(200,{'Content-Type':type});response.end(data);return;}
 const html=pages.get(path);response.writeHead(html?200:404,{'Content-Type':'text/html; charset=utf-8'});response.end(html||'No fixture.');
});
let executable;
for (const candidate of [process.env.PROFILE_UI_BROWSER, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe'].filter(Boolean)) {
 try {await access(candidate);executable=candidate;break;} catch {}
}
assert.ok(executable, 'Use an already installed Chrome or Edge.');
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const profile = await mkdtemp(join(temporaryRoot, 'kens-profile-browser-'));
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
async function load(name){
 await command('Page.navigate',{url:origin+'/'+name+'.html'});
 for(let i=0;i<100;i++){
  if(await evaluate(expected=>location.pathname==='/'+expected+'.html'&&document.readyState==='complete'&&typeof previewProfilePhoto==='function',name))return;
  await delay(20);
 }
 throw new Error('Profile fixture failed to load.');
}
async function check(name, run) {
    try { await run(); } catch (error) { error.check = name; error.passedChecks = passed; throw error; }
    passed++; console.log('PASS ' + name);
}

try {
 const target = await command('Target.createTarget', {url:'about:blank'}, null);
 session = (await command('Target.attachToTarget', {targetId:target.targetId, flatten:true}, null)).sessionId;
 await command('Page.enable'); await command('Runtime.enable'); await command('DOM.enable');
 await command('Fetch.enable', {patterns:[{urlPattern:'*', requestStage:'Request'}]});
 await command('Emulation.setDeviceMetricsOverride', {width:1672,height:1080,deviceScaleFactor:1,mobile:false});
 await load('light-admin'); await delay(700);

 await check('profile matches the shared shell, branding and reference two-card layout', async () => {
  const v = await evaluate(() => ({shell:document.body.classList.contains('profile-shell'), heading:!!document.querySelector('.profile-heading'),
   wave:!!document.querySelector('.dashboard-sidebar-wave'), bannerWave:!!document.querySelector('.profile-banner-wave'),
   sidebarProfile:!!document.querySelector('#sidebar a[title="My Profile"]'), menuProfile:!!document.querySelector('#profile-dropdown-menu a[href$="/profile"]'),
   dashboard:getComputedStyle(document.querySelector('#sidebar a[title="Dashboard"]')).backgroundColor,
   cards:[...document.querySelectorAll('.profile-details-grid > *')].map(el=>el.getBoundingClientRect().toJSON()),
   actions:document.querySelectorAll('#profileForm [type="submit"]').length, member:document.querySelector('.profile-member').textContent}));
  assert.equal(v.shell,true); assert.equal(v.heading,false); assert.equal(v.wave,true); assert.equal(v.bannerWave,true);
  assert.equal(v.sidebarProfile,false); assert.equal(v.menuProfile,true); assert.equal(v.dashboard,'rgba(0, 0, 0, 0)');
  assert.equal(v.cards.length,2); assert.ok(v.cards[0].left<v.cards[1].left); assert.equal(v.cards[0].top,v.cards[1].top);
  assert.equal(v.actions,1); assert.match(v.member,/August 2026/);
 });
 await check('the existing multipart PATCH form keeps its fields, CSRF and browser validation', async () => {
  const v = await evaluate(() => {
   const form=document.getElementById('profileForm'); const fields=Object.fromEntries([...form.elements].filter(el=>el.name).map(el=>[el.name,{type:el.type,required:el.required,min:el.minLength,max:el.maxLength,value:el.value}]));
   return {action:new URL(form.action).pathname,method:form.method,encoding:form.enctype,fields,upload:form.querySelector('[type="file"]').accept};
  });
  assert.equal(v.action,'/profile'); assert.equal(v.method,'post'); assert.equal(v.encoding,'multipart/form-data');
  assert.equal(v.fields._method.value,'PATCH'); assert.ok(v.fields._token.value); assert.equal(v.fields.name.required,true); assert.equal(v.fields.email.type,'email');
  assert.equal(v.fields.name.max,255); assert.equal(v.fields.email.max,255);
  assert.equal(v.fields.password.min,8); assert.equal(v.fields.password_confirmation.min,8); assert.equal(v.fields.current_password.type,'password');
  assert.equal(v.upload,'image/jpeg,image/png,image/webp');
  for(const key of ['current_password','password','password_confirmation'])assert.equal(v.fields[key].value,'');
 });
 await check('password reveal controls are independent, accessible and never submit', async () => {
  const v = await evaluate(() => {
   const results=[];const form=document.getElementById('profileForm');window.__submits=0;form.addEventListener('submit',e=>{e.preventDefault();window.__submits++;});
   for(const button of form.querySelectorAll('[data-password-toggle]')) {
    const input=document.getElementById(button.dataset.passwordToggle); input.value='example-only-123'; button.click();
    results.push({shown:input.type,pressed:button.getAttribute('aria-pressed'),label:button.getAttribute('aria-label')});
    button.click(); results.push({hidden:input.type,pressed:button.getAttribute('aria-pressed')}); input.value='';
   }
   return {results,submits:window.__submits};
  });
  assert.equal(v.submits,0);
  for(let i=0;i<v.results.length;i+=2){assert.equal(v.results[i].shown,'text');assert.equal(v.results[i].pressed,'true');assert.match(v.results[i].label,/^Hide /);assert.equal(v.results[i+1].hidden,'password');assert.equal(v.results[i+1].pressed,'false');}
 });
 await check('photo controls select a local preview and preserve explicit save behavior', async () => {
  const picker = await evaluate(() => {
   const input=document.getElementById('profile_photo');const original=input.click;let clicks=0;input.click=()=>clicks++;
   document.getElementById('change-profile-photo').click();document.querySelector('.profile-camera').click();input.click=original;return clicks;
  });
  assert.equal(picker,2);
  const doc=await command('DOM.getDocument');const input=await command('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'#profile_photo'});
  await command('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[resolve('public/images/logo.png')]});await delay(250);
  const v=await evaluate(()=>({src:document.getElementById('profile-photo-preview').src,visible:!document.getElementById('profile-photo-preview').classList.contains('hidden'),
   initials:document.getElementById('profile-photo-initials').classList.contains('hidden'),name:document.getElementById('selected-photo-name').textContent,
   file:new FormData(document.getElementById('profileForm')).get('profile_photo').name,submits:window.__submits,writes:window.__profileWrites}));
  assert.match(v.src,/^blob:/);assert.equal(v.visible,true);assert.equal(v.initials,true);assert.match(v.name,/Selected: logo.png/);
  assert.equal(v.file,'logo.png');assert.equal(v.submits,0);assert.deepEqual(v.writes,[]);
 });
 await check('Save Changes submits one complete form with existing backend field names', async () => {
  const v=await evaluate(()=>{
   const form=document.getElementById('profileForm');document.getElementById('name').value='Updated Fixture Name';
   document.getElementById('current_password').value='password';document.getElementById('password').value='new-password-123';document.getElementById('password_confirmation').value='new-password-123';
   let values;form.addEventListener('submit',event=>{event.preventDefault();values=Object.fromEntries(new FormData(form));});form.querySelector('[type="submit"]').click();
   return {name:values?.name,email:values?.email,current:values?.current_password,password:values?.password,confirmation:values?.password_confirmation,method:values?._method,photo:values?.profile_photo?.name};
  });
  assert.deepEqual(v,{name:'Updated Fixture Name',email:'admin.light@example.test',current:'password',password:'new-password-123',confirmation:'new-password-123',method:'PATCH',photo:'logo.png'});
 });
 await check('staff retain their profile access without an admin Security Hub link', async () => {
  for(const theme of ['light','dark']){
   await load(theme+'-staff');assert.equal(await evaluate(()=>!!document.querySelector('#sidebar a[title="Security Hub"]')),false);
   assert.equal(await evaluate(()=>document.getElementById('name').value),'Mara Santos');assert.equal(await evaluate(()=>document.querySelector('.profile-role').textContent),'staff');
  }
 });
 await check('validation feedback keeps safe input, associates errors, and never fills passwords', async () => {
  await load('validation');
  const v=await evaluate(()=>({name:document.getElementById('name').value,summary:document.querySelector('.profile-error-summary').textContent,
   invalid:document.getElementById('current_password').getAttribute('aria-invalid'),error:document.getElementById('current_password-error').textContent,
   described:document.getElementById('current_password').getAttribute('aria-describedby'),passwords:[...document.querySelectorAll('#profileForm input[type="password"]')].map(el=>el.value)}));
  assert.equal(v.name,'Unsaved Name');assert.match(v.summary,/current password is incorrect/);assert.equal(v.invalid,'true');
  assert.match(v.error,/current password is incorrect/);assert.match(v.described,/current_password-error/);assert.deepEqual(v.passwords,['','','']);
 });
 await check('stored profile photos render without exposing storage paths', async () => {
  await load('with-photo');const v=await evaluate(()=>({visible:!document.getElementById('profile-photo-preview').classList.contains('hidden'),src:document.getElementById('profile-photo-preview').getAttribute('src'),html:document.querySelector('.profile-banner').innerHTML}));
  assert.equal(v.visible,true);assert.match(v.src,/_fixture-assets\/logo.png/);assert.doesNotMatch(v.html,/profile-photos\//);
 });
 await check('global search and profile menu remain interactive', async () => {
  await load('light-admin');await evaluate(()=>document.getElementById('profile-dropdown-button').click());
  assert.equal(await evaluate(()=>document.getElementById('profile-dropdown-menu').classList.contains('hidden')),false);
  await evaluate(()=>{document.getElementById('profile-dropdown-button').click();const input=document.getElementById('global-search-input');input.value='inventory';input.dispatchEvent(new Event('input',{bubbles:true}));});await delay(600);
  assert.match(await evaluate(()=>document.getElementById('search-results').textContent),/Inventory/);
 });
 await check('light and dark desktop previews preserve readable colors and match the reference composition', async () => {
  for(const theme of ['light','dark']){
   await command('Emulation.setDeviceMetricsOverride',{width:1672,height:1080,deviceScaleFactor:1,mobile:false});await load(theme+'-admin');await delay(800);
   const v=await evaluate(()=>({dark:document.documentElement.classList.contains('dark'),surface:getComputedStyle(document.querySelector('.profile-card')).backgroundColor,
    ink:getComputedStyle(document.querySelector('.profile-overview')).color,footer:document.getElementById('account-settings').getBoundingClientRect().bottom,
    overflow:document.documentElement.scrollWidth>innerWidth,height:innerHeight}));
   assert.equal(v.dark,theme==='dark');assert.equal(v.surface,theme==='dark'?'rgb(20, 21, 24)':'rgb(255, 255, 255)');
   assert.equal(v.ink,theme==='dark'?'rgb(236, 238, 243)':'rgb(8, 25, 77)');assert.equal(v.overflow,false);assert.ok(v.footer<v.height);
   const path=join(fixtureRoot,'profile-'+theme+'.png');await writeFile(path,Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'),{flag:'wx'});console.log('PREVIEW '+path);
  }
 });
 await check('responsive layouts stay usable and mobile navigation retains the shared drawer', async () => {
  for(const [width,height] of [[1536,870],[1366,768],[1024,900],[390,1000],[320,900]]){
   await command('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<=760});await load('dark-staff');await delay(600);
   const v=await evaluate(()=>({overflow:document.documentElement.scrollWidth>innerWidth,cards:[...document.querySelectorAll('.profile-details-grid > *')].map(el=>el.getBoundingClientRect().toJSON()),
    inputs:[...document.querySelectorAll('.profile-input')].map(el=>el.getBoundingClientRect().right),width:innerWidth}));
   assert.equal(v.overflow,false,'Page overflow at '+width);assert.ok(v.inputs.every(right=>right<=v.width));
   if(width<=1050){assert.equal(v.cards[0].left,v.cards[1].left);assert.ok(v.cards[1].top>=v.cards[0].bottom);}
  }
  await evaluate(()=>document.getElementById('sidebar-toggle').click());await delay(250);
  assert.equal(await evaluate(()=>document.body.classList.contains('dashboard-nav-open')),true);
  await evaluate(()=>document.querySelector('.dashboard-nav-backdrop').click());await delay(250);
  assert.equal(await evaluate(()=>document.body.classList.contains('dashboard-nav-open')),false);
  await command('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true});await load('dark-admin');await delay(700);
  await writeFile(join(fixtureRoot,'profile-mobile.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'),{flag:'wx'});
 });
 assert.deepEqual(exceptions,[],'Unexpected browser exceptions');assert.deepEqual(externalRequests,[],'Unexpected remote requests');
 assert.ok(requests.every(request=>request.method==='GET'),'No application writes from browser fixtures.');
 console.log('OK ('+passed+' focused profile browser checks; offline SQLite fixtures only)');
} catch(error){
 console.error(JSON.stringify({check:error.check,passedChecks:error.passedChecks,message:error.message,expected:error.expected,actual:error.actual},null,2));throw error;
} finally {
 try{if(browser.exitCode===null)await command('Browser.close',{},null);}catch{if(browser.exitCode===null)browser.kill();}
 if(browser.exitCode===null){await Promise.race([new Promise(done=>browser.once('exit',done)),delay(2000)]);if(browser.exitCode===null)browser.kill();}
 await new Promise(done=>server.close(done));
 assert.equal(dirname(resolve(profile)),temporaryRoot);assert.ok(basename(profile).startsWith('kens-profile-browser-'));
 await rm(profile,{recursive:true,force:true,maxRetries:10,retryDelay:100});
}
