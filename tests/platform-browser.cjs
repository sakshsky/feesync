// Run against an isolated local installation with synthetic contacts only.
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const assert=require('node:assert/strict'),crypto=require('node:crypto'),path=require('node:path');
const base=process.env.APP_URL;
if(process.env.FEESYNC_TEST_ALLOW_CREATE!=='1'||!/^http:\/\/127\.0\.0\.1:\d+$/.test(base))throw new Error('Set APP_URL and FEESYNC_TEST_ALLOW_CREATE for disposable loopback testing.');
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{})});
 const page=await browser.newPage({viewport:{width:1360,height:900}});
 page.setDefaultTimeout(12000);
 const errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 page.on('response',r=>{if(r.status()>=400)errors.push(r.url()+' '+r.status())});
 const visit=async p=>{const r=await page.goto(base+p);assert.equal(r.status(),200,p+' '+r.status())};
 const shot=async s=>{if(process.env.QA_SCREENS)await page.screenshot({path:path.join(process.env.QA_SCREENS,s+'.png')})};
 const fill=async fields=>{for(const [k,v] of Object.entries(fields))await page.locator('[name='+k+']').first().fill(v)};
 const press=async name=>{await page.getByRole('button',{name,exact:true}).first().click();await page.waitForLoadState('domcontentloaded')};
 const fits=async()=>assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Overflow '+page.url());
 try{
 await visit('/');await shot('landing');await page.setViewportSize({width:390,height:844});await fits();await shot('mobile');
 await fill({name:'Sample Contact',organization:'Demo House',size:'34',phone:'+919000000001'});await press('Request a call ↗');
 await page.getByText('Thank you.',{exact:false}).waitFor();
 await visit('/access'); await press('Explore a demo');await page.getByText('Collection overview').waitFor();await fits();await shot('demo');
 for(const p of ['/app/cases','/app/finance','/app/bank']){await visit(p);await fits()}
 await visit('/app');await press('Sign out');
 const email='example-'+crypto.randomUUID()+'@example.invalid',password=crypto.randomUUID(),payer='payer-'+crypto.randomUUID()+'@example.invalid';
 await visit('/signup');await fill({organization:'Example society',name:'Demo Admin',email,password});await page.locator('select[name=type]').selectOption('society');await press('Create workspace');
 await page.getByText('Organization details').waitFor();await press('Save and continue');await page.locator('[name=unit]').waitFor();assert.equal(await page.locator('[name=unit]').inputValue(),'Flat');
 await press('Save and continue');await fill({bank:'TEST ACCOUNT ONLY'});await press('Save and continue');await page.locator('[name=verification_mode]').selectOption('BANK_MATCH');await press('Save and continue');
 const csv=require('node:fs').readFileSync(path.resolve(__dirname,'../public/assets/roster.csv'),'utf8').replaceAll('rao@example.invalid',payer);
 await page.locator('[type=file]').setInputFiles({name:'example.csv',mimeType:'text/csv',buffer:Buffer.from(csv)});await press('Check file');await press('Import 2 rows');
 await page.getByText('2 ledger entries saved.').waitFor();await press('Save and continue');await page.getByText('Prepare WhatsApp templates').waitFor();
 await press('Save and continue');await press('Activate workspace');await page.getByText('Collection overview').waitFor();await fits();
 await page.setViewportSize({width:1360,height:900});await shot('workspace');
 for(const p of ['/app/finance','/app/chat','/app/bank','/app/team','/app/cases','/app/office','/app/accounting','/app/quality'])await visit(p);
 await visit('/app/team');await page.getByText('Create a login').click();
 const id=(await page.locator('summary').filter({hasText:'Rao'}).first().textContent()).match(/#(\d+)/)[1];
 await page.locator('select[name=role]').first().selectOption('payer');
 await fill({name:'Rao',email:payer,password,payer_id:id});
 await press('Create account');await page.getByText('Access granted.',{exact:false}).waitFor();await press('Sign out');
 await visit('/access');await fill({email:payer,password});await press('Sign in');
 await page.getByText('My payments').waitFor();await page.getByText('Pay or report').first().click();
 await press('Ask for help');await press('Send payment report');await page.getByText('My payments').waitFor();
 await press('Sign out');await visit('/access');await fill({email,password});await press('Sign in');await page.locator('details summary').first().click();
 await fill({reference:'DEMO9001122',amount:'400.00'});await page.locator('[name=checked]').check();await press('Confirm credit');
 await page.getByText('Decision recorded.').waitFor();await page.getByText('partial',{exact:true}).waitFor();
 await press('Sign out');await visit('/access');await fill({email:payer,password});await press('Sign in');await page.locator('details summary').first().click();
 for(const href of [await page.locator('a[href*="/app/receipt/"]').first().getAttribute('href'),'/app/finance/statement']){
 const response=await page.request.get(base+href);assert.equal((await response.body()).subarray(0,5).toString(),'%PDF-')}
 assert.deepEqual(errors,[]);console.log('PASS Chrome pilot form, mobile layout, demo, self-service society setup, roster import, team, payer submission, accountant approval, partial receipt and statement PDFs.');
 }catch(e){console.log(errors,page.url(),(await page.locator('body').innerText()).slice(0,600));await shot('failure');throw e}
 finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
