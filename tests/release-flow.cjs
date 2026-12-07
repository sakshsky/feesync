const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process'),crypto=require('node:crypto'),net=require('node:net');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE || 'playwright');
if(process.env.FEESYNC_TEST_ALLOW_CREATE!=='1') throw new Error('Use an isolated local MySQL test instance and set FEESYNC_TEST_ALLOW_CREATE=1.');
const php=process.env.PHP_BIN || 'php', mysql=process.env.MYSQL_BIN || 'mysql';
const cwd=path.resolve(__dirname,'..'), db='fs_office_test_'+crypto.randomBytes(6).toString('hex');
const portDB=process.env.QA_MYSQL_PORT || '3306', user=process.env.QA_MYSQL_USER || 'root';
const pwd=crypto.randomUUID(), env={...process.env,DB_HOST:'127.0.0.1',DB_PORT:portDB,DB_USERNAME:user,DB_DATABASE:db,DB_PASSWORD:process.env.QA_MYSQL_PASSWORD || '',QA_PASSWORD:pwd,CACHE_PREFIX:db,MAIL_MAILER:'array',WHATSAPP_ENABLED:'false',FEESYNC_EMAIL_ENABLED:'false',APP_ENV:'testing',APP_DEBUG:'false',APP_KEY:'base64:'+crypto.randomBytes(32).toString('base64')};
const flags=['--no-defaults','--host=127.0.0.1','--port='+portDB,'--user='+user,'--default-character-set=utf8mb4'];
const dbEnv={...process.env,MYSQL_PWD:env.DB_PASSWORD};
const phpArgs=process.env.QA_LOAD_SODIUM==='1'?['-d','extension=sodium']:[];
console.log('Disposable test schema '+db);
const sql=q=>cp.execFileSync(mysql,[...flags,db,'-NBe',q],{encoding:'utf8',env:dbEnv}).trim();
function phpRun(args,opts={}) {return cp.execFileSync(php,['-d','opcache.enable_cli=1',...phpArgs,...args],{cwd,env,encoding:'utf8',...opts});}
cp.execFileSync(mysql,[...flags,'-e','CREATE DATABASE '+db+' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'],{env:dbEnv});
cp.execFileSync(mysql,[...flags,db],{env:dbEnv,input:fs.readFileSync(path.join(cwd,'tests/fixtures/previous-office.sql'))});
if(fs.existsSync(path.join(cwd,'bootstrap/cache/config.php'))) throw new Error('Use an isolated copy without a configuration cache.');
phpRun(['artisan','migrate','--force']);
const seed=String.raw`require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$pw=Illuminate\Support\Facades\Hash::make(getenv('QA_PASSWORD'));App\Models\User::where('email','family.rao@example.invalid')->update(['password'=>$pw]);
foreach(['office'=>'admin','other'=>'parent'] as $name=>$role){(new App\Models\User)->forceFill(['name'=>$name,'email'=>$name.'@qa.invalid','feesync_role'=>$role,'password'=>$pw])->save();}`;
phpRun(['-r',seed]);
const secretMarker='QAPRIVACYX713';
function pass(s){console.log('PASS '+s);}
async function main(){
 const sock=net.createServer();await new Promise(r=>sock.listen(0,'127.0.0.1',r));const port=sock.address().port;await new Promise(r=>sock.close(r));
 const base='http://127.0.0.1:'+port;const log=fs.openSync(path.join(require('node:os').tmpdir(),db+'.log'),'w');
 const proc=cp.spawn(php,['-d','opcache.enable_cli=1',...phpArgs,'-S','127.0.0.1:'+port,path.join(cwd,'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],{cwd:path.join(cwd,'public'),env:{...env,APP_URL:base},stdio:['ignore',log,log],windowsHide:true});
 let browser;
 try{
 for(let i=0;i<50;i++){try{await fetch(base+'/up');break;}catch{await new Promise(r=>setTimeout(r,200));}}
 browser=await chromium.launch({...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{}),headless:true,args:['--disable-background-networking']});
 async function client(p,email){const ctx=await browser.newContext({viewport:{width:390,height:844}});ctx.setDefaultTimeout(150000);ctx.setDefaultNavigationTimeout(150000);const page=await ctx.newPage();await page.goto(base+p);
 await page.locator('[name=email]').fill(email);await page.locator('[name=password]').fill(pwd);await page.getByRole('button',{name:'Sign in'}).click();await page.waitForLoadState('networkidle');return page;}
 const admin=await client('/school/login','office@qa.invalid'), parent=await client('/login','family.rao@example.invalid'),other=await client('/login','other@qa.invalid');
 async function token(page){return page.locator('input[name=_token]').first().inputValue();}
 async function post(page,p,data={},json=false){let csrf=await token(page);return page.request.post(base+p,{...(json?{data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}:{form:{...data,_token:csrf}}),timeout:150000,maxRedirects:0});}
 const due='2031-01-15';let parsed=await post(admin,'/school/collections/parse',{instruction:'Collect INR 1500 from Class 4 for the science trip by 15 January 2031'});assert.equal(parsed.status(),200);assert.match(await parsed.text(),/science trip/);
 let preview=await post(admin,'/school/collections/preview',{cohort:'4',amount:'1500',purpose:'Science trip',due});
 assert.equal(preview.status(),302);const collection=preview.headers().location.match(/collections\/(\d+)/)[1];const start='/school/collections/'+collection+'/start';
 await post(admin,start);await post(admin,start);assert.equal(sql('SELECT COUNT(*) FROM fee_invoices WHERE collection_id='+collection),'1');
 pass('Class preview, double activation, same roster issued once');
 const all=await admin.request.get(base+'/school/ledger.csv');assert.equal(all.status(),200);assert.match(await all.text(),/Anya Rao/);
 await parent.goto(base+'/family/report');const network=[];parent.on('request',r=>network.push({url:r.url(),method:r.method(),body:r.postDataBuffer()}));
 const wallpaper=await parent.evaluate((marker)=>{const c=document.createElement('canvas');c.width=920;c.height=600;const x=c.getContext('2d');x.fillStyle='white';x.fillRect(0,0,920,600);x.fillStyle='black';x.font='36px Arial';['Payment successful','INR 1500.00','UTR 001234567890','15 January 2026','10:42 AM','Paid to Demo School',marker].forEach((l,i)=>x.fillText(l,40,70+68*i));return c.toDataURL('image/png').split(',')[1];},secretMarker);
 const image=Buffer.from(wallpaper,'base64');
 await parent.locator('input[type=file]').setInputFiles({name:'private-screenshot.png',mimeType:'image/png',buffer:image});
 await parent.locator('[data-send]').waitFor({state:'visible',timeout:80000});
 const read=await parent.locator('[data-fields]').innerText();console.log('OCR values:',read.replaceAll('\n',' | '));assert.match(read,/001234567890/);assert.match(read,/1500.00/);assert.match(read,/2026-01-15/);assert.match(read,/10:42/);
 const prePosts=network.filter(r=>r.method==='POST');assert.equal(prePosts.length,0);
 await parent.locator('[data-send]').click();await parent.waitForURL(/\/family\/cases\/\d+$/);
 const sent=network.find(r=>r.method==='POST');assert(sent);const structured=JSON.parse(sent.body.toString());assert.equal(structured.transaction_reference,'001234567890');
 for(const req of network){assert.equal(new URL(req.url).origin,base);if(req.body){assert(!req.body.includes(image.subarray(0,24)));assert(!req.body.includes(secretMarker));assert(!req.body.includes('base64'));}}
 const caseId=Number(parent.url().split('/').pop());assert.equal(sql('SELECT state FROM fee_cases WHERE id='+caseId),'Unattributed');
 const retry=await post(parent,'/family/cases',structured,true);assert.equal(retry.status(),200);assert.equal(sql('SELECT COUNT(*) FROM fee_cases'),'1');
 const extra=await post(parent,'/family/cases',{...structured,proof:'forbidden'},true);assert.equal(extra.status(),422);
 pass('Real in-browser OCR on a generated screenshot, structured-only transport, lost-ack retry and strict allowlist');
 assert.match(await parent.locator('body').innerText(),/Which child and fee/);
 assert.equal((await other.request.get(parent.url())).status(),404);assert.equal((await other.request.post(base+'/school/cases/'+caseId+'/approve',{form:{_token:await token(other)}})).status(),403);
 sql('UPDATE fee_cases SET follow_up_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR) WHERE id='+caseId);
 phpRun(['artisan','feesync:escalate']);phpRun(['artisan','feesync:escalate']);assert.equal(sql("SELECT COUNT(*) FROM fee_case_events WHERE action='Office follow-up due'"),'1');
 await post(parent,'/family/cases/'+caseId+'/choose',{fee_id:'2'});assert.equal(sql('SELECT invoice_id FROM fee_cases WHERE id='+caseId),'2');
 const send=(fee,id=crypto.randomUUID(),fields={})=>post(parent,'/family/cases',{...structured,report_id:id,fee_id:fee,child_id:null,...fields},true);
 let duplicate=await send(2);assert.equal(duplicate.status(),200);
 assert.equal(sql("SELECT COUNT(*) FROM fee_cases WHERE state='Duplicate'"),'1');
 const cross=await send(1);const conflicting=Number((await cross.json()).portal_url.split('/').pop()); assert.equal(sql('SELECT state FROM fee_cases WHERE id='+conflicting),'Conflict');
 const check={reference:'001234567890',amount:'1500.00',bank_date:'2026-01-15',checked:'1',reason:'School confirmed this transfer belongs to Arun'};
 await post(admin,'/school/cases/'+caseId+'/approve',check);await post(admin,'/school/cases/'+caseId+'/approve',check);
 await post(admin,'/school/cases/'+conflicting+'/duplicate',{target:String(caseId),reason:'Same bank entry; the transfer is for Arun.'});
 assert.equal(sql('SELECT COUNT(*) FROM fee_receipts'),'1');assert.equal(sql('SELECT status FROM fee_invoices WHERE invoice_id=1'),'Pending');assert.equal(sql('SELECT status FROM fee_invoices WHERE invoice_id=2'),'Paid');
 const receipt=await parent.request.get(base+'/receipts/2');assert.equal((await receipt.body()).subarray(0,4).toString(),'%PDF');assert.equal((await other.request.get(base+'/receipts/2')).status(),404);
 const blank=await send(3,crypto.randomUUID(),{transaction_reference:null,field_confidences:null});const missing=Number((await blank.json()).portal_url.split('/').pop());
 assert.equal(sql('SELECT state FROM fee_cases WHERE id='+missing),'Missing reference');await post(admin,'/school/cases/'+missing+'/ask',{question:'Which bank date appears in your app?'});await post(parent,'/family/cases/'+missing+'/reply',{answer:'15 January'});
 assert.equal(sql("SELECT COUNT(*) FROM fee_case_events WHERE action='Family reply'"),'1');assert.equal(sql('SELECT state FROM fee_cases WHERE id='+missing),'Missing reference');
 const stmt=await parent.request.get(base+'/family/statement.pdf?child=DEMO-202');assert.equal((await stmt.body()).subarray(0,4).toString(),'%PDF');assert.equal((await other.request.get(base+'/family/statement.pdf?child=DEMO-202')).status(),404);
 const paid=await (await admin.request.get(base+'/school/ledger.csv?status=Paid')).text();assert.match(paid,/Arun Rao/);assert(!paid.includes('Anya Rao'));
 const reg=await (await admin.request.get(base+'/school/deposits.csv')).text();assert.match(reg,/001234567890/);assert.match(reg,/Duplicate/);
 await post(admin,'/school/collections/'+collection+'/close');assert.equal(sql('SELECT state FROM fee_collections WHERE id='+collection),'Closed');assert.equal((await admin.request.get(base+'/school/ledger.csv')).status(),200);
 pass('Sibling attribution, single escalation, conflict resolution, one receipt, parent ownership, follow-up, CSV and PDF statements');
 for(const p of ['/fees/1/proof','/fees/1/read-proof','/school/proofs/1']){const r=await parent.request.get(base+p);assert.equal(r.status(),404);}
 } finally {if(browser)await browser.close();proc.kill();fs.closeSync(log);}
}
main().catch(e=>{console.error(e);process.exitCode=1;});
