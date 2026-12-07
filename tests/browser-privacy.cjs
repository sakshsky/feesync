// Run from the application root with Playwright installed. No school account or API credential is used.
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'../public');
const shell='<meta charset="utf-8"><section data-reader data-fee="1" data-parent="1" data-child="DEMO" data-token="test" data-low=".60" data-endpoint="/family/cases"><input type="file"><p data-status></p><ul data-fields></ul><button data-send hidden>Send</button><button data-help>Help</button></section><script defer src="/assets/ocr/tesseract.min.js"></script><script defer src="/assets/fee-reader.js"></script>';
const posts=[], requests=[];let fail=false;
const server=http.createServer((req,res)=>{
 requests.push(req.url);
 if(req.method==='POST'){let chunks=[];req.on('data',c=>chunks.push(c));req.on('end',()=>{posts.push(Buffer.concat(chunks));res.writeHead(fail?503:200,{'Content-Type':'application/json'});res.end(JSON.stringify({portal_url:'/done'}));});return;}
 if(req.url==='/done'){res.end('Case saved');return;}
 if(req.url==='/'){res.setHeader('Content-Type','text/html; charset=utf-8');res.setHeader('Content-Security-Policy',"default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; worker-src 'self'; connect-src 'self'; img-src 'self' data: blob:");res.end(shell);return;}
 if(!/^\/assets\/(?:ocr\/)?[\w.-]+$/.test(req.url)){res.writeHead(404).end();return;}
 const file=path.join(root,req.url);if(!fs.existsSync(file)){res.writeHead(404).end();return;}
 res.setHeader('Content-Type',file.endsWith('.wasm')?'application/wasm':file.endsWith('.js')?'text/javascript':'application/octet-stream');fs.createReadStream(file).pipe(res);
});
async function run(){
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const url='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({headless:true,...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{})});
 try{
 const ctx=await browser.newContext({viewport:{width:390,height:844}});ctx.setDefaultTimeout(150000);
 const page=await ctx.newPage();const origins=new Set(),errors=[];page.on('request',r=>origins.add(new URL(r.url()).origin));page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error')console.log('Browser diagnostic:',m.text().slice(0,220));});
 await page.goto(url);
 const data=await page.evaluate(()=>{const canvas=document.createElement('canvas');canvas.width=980;canvas.height=700;const g=canvas.getContext('2d');g.fillStyle='white';g.fillRect(0,0,980,700);g.fillStyle='black';g.font='40px Arial';
 ['Payment successful','INR 1500.00','UTR 001234567890','15 January 2026','10:42 AM','Paid to Demo School','PRIVATEPIXELS7319'].forEach((s,i)=>g.fillText(s,40,75+i*77));return canvas.toDataURL('image/png').split(',')[1];});
 const png=Buffer.from(data,'base64');const input=page.locator('input');
 await input.setInputFiles({name:'private-receipt.png',mimeType:'image/png',buffer:png});
 await page.locator('[data-send]').waitFor({state:'visible'});const text=await page.locator('[data-fields]').innerText();console.log('Extracted:',text.replaceAll('\n',' | '));
 assert.match(text,/001234567890/);assert.match(text,/1500.00/);assert.match(text,/2026-01-15/);assert.match(text,/10:42/);assert.match(text,/Demo School/);
 assert.equal(posts.length,0);assert.deepEqual([...origins],[url]);
 fail=true;await page.locator('[data-send]').click();await page.getByText(/Receipt of this report is unconfirmed/).waitFor();
 fail=false;await page.locator('[data-send]').click();await page.waitForURL('**/done');assert.equal(posts.length,2);
 const first=JSON.parse(posts[0]),retry=JSON.parse(posts[1]);assert.deepEqual(first,retry);
 assert.deepEqual(Object.keys(first).sort(),['report_id','fee_id','child_id','amount_inr','transaction_reference','printed_date','printed_time','payee_if_visible','field_confidences'].sort());
 for(const body of posts){assert(!body.includes(png.subarray(0,32)));assert(!body.includes('PRIVATEPIXELS7319'));assert(!body.includes('data:image'));assert(!body.includes('private-receipt.png'));}
 await page.goto(url);await input.setInputFiles({name:'malformed.png',mimeType:'image/png',buffer:Buffer.from('invalid')});
 await page.locator('[data-help]').click();await page.locator('[data-send]').click();await page.waitForURL('**/done');
 assert.equal(JSON.parse(posts.at(-1)).transaction_reference,null);assert.equal(JSON.parse(posts.at(-1)).amount_inr,null);

 await page.goto(url);
 await page.evaluate(()=>{
   const nativeTimer=window.setTimeout.bind(window);
   window.setTimeout=(fn,ms,...args)=>nativeTimer(fn,ms===60000?80:ms,...args);
   window.Tesseract={createWorker:()=>new Promise(()=>{})};
 });
 await input.setInputFiles({name:'slow.png',mimeType:'image/png',buffer:png});
 await page.getByText(/could not finish reading/).waitFor({timeout:8000});
 assert.equal(await input.inputValue(),'');assert.equal(posts.length,3);
 await page.goto(url);
 await page.evaluate(()=>{window.Tesseract={createWorker:async()=>{throw new Error('synthetic local worker failure');}};});
 await input.setInputFiles({name:'failed.png',mimeType:'image/png',buffer:png});
 await page.getByText(/could not read this image/).waitFor({timeout:8000});
 assert.equal(await input.inputValue(),'');assert.equal(posts.length,3);
 assert(!requests.some(x=>x.includes('private-receipt')));console.log('PASS local OCR, same-origin model assets, structured-only posts, cancellation/help, worker failure, timeout and retry.');
 }finally{await browser.close();await new Promise(r=>server.close(r));}
}
run().catch(e=>{console.error(e);server.close();process.exitCode=1;});
