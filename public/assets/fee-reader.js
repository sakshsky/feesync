/* FeeSync structured extraction. Scans take place entirely on this device. */
(() => {
    const wrap = document.querySelector('[data-reader]');
    if (!wrap) return;
    const input = wrap.querySelector('input[type=file]');
    const status = wrap.querySelector('[data-status]');
    const display = wrap.querySelector('[data-fields]');
    const send = wrap.querySelector('[data-send]');
    const help = wrap.querySelector('[data-help]');
    const fee = wrap.dataset.fee || null;
    const fields = ['transaction_reference','amount_inr','printed_date','printed_time','payee_if_visible'];
    const names = ['Bank reference','Reported amount (INR)','Payment date','Payment time','Paid to'];
    let worker, generation = 0, draft, sending = false;
    const empty = () => Object.fromEntries(fields.map(key => [key,null]));
    const reset = () => ({...empty(),field_confidences:{}});
    const storageKey = 'feesync-attempt-' + wrap.dataset.parent + '-' + (wrap.dataset.case || fee || 'family');
    let reportId = crypto.randomUUID();
    try {
        reportId = sessionStorage.getItem(storageKey) || reportId;
        sessionStorage.setItem(storageKey,reportId);
    } catch { /* Private browsers can still retry inside the open page. */ }

    function extract(data) {
        const out=reset();
        const rows = (data.blocks || []).flatMap(b=>(b.paragraphs||[]).flatMap(p=>(p.lines||[]).map(l=>({
            text:l.text.trim(), score:Math.max(0,Math.min(1,Number(l.confidence||0)/100))
        }))));
        const seen = Object.fromEntries(fields.map(k=>[k,new Map()]));
        function put(key,value,score) {
            if (value && score >= Number(wrap.dataset.low)) seen[key].set(value,Math.max(score,seen[key].get(value)||0));
        }
        for (const [i,row] of rows.entries()) {
            const t=row.text, next=rows[i+1];
            const refLabel=/\b(?:UTR|UPI\s*(?:ref(?:erence)?|transaction)\s*(?:no|id|number)?|bank\s*(?:ref(?:erence)?|transaction)\s*(?:id|no)?)\b/i;
            if (refLabel.test(t)) {
                const line=/\b\d{12}\b/.test(t)?row:next;
                const refs=line?.text.match(/\b\d{12}\b/g)||[];
                if(refs.length===1)put('transaction_reference',refs[0],Math.min(row.score,line.score));
            }
            const amt=t.match(/(?:\bINR|\bRs\.?|₹|amount(?:\s+paid)?\s*[:=])\s*([0-9][\d,]*(?:\.\d{1,2})?)(?![\d.])/i);
            if(amt) {
                const value=amt[1].replaceAll(',','');
                if(/^\d{1,8}(?:\.\d{1,2})?$/.test(value)&&Number(value)>0)put('amount_inr',Number(value).toFixed(2),row.score);
            }
            const iso=t.match(/\b(20\d{2})-(\d{2})-(\d{2})\b/);
            const numeric=t.match(/\b(\d{1,2})[/-](\d{1,2})[/-](20\d{2})\b/);
            const named=t.match(/\b(\d{1,2})\s+([A-Za-z]{3,9})[,]?\s+(20\d{2})\b/);
            const months=['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec'];
            const parts=iso?[+iso[1],+iso[2],+iso[3]]:named?[+named[3],months.indexOf(named[2].slice(0,3).toLowerCase())+1,+named[1]]:
                numeric && (+numeric[1]>12 || numeric[1]===numeric[2])?[+numeric[3],+numeric[2],+numeric[1]]:null;
            if(parts) {
                const [y,m,d]=parts, date=new Date(Date.UTC(y,m-1,d));
                if(date.getUTCDate()===d && date.getUTCMonth()===m-1)put('printed_date',date.toISOString().slice(0,10),row.score);
            }
            const tm=t.match(/\b(\d{1,2}):([0-5]\d)(?::[0-5]\d)?\s*(AM|PM)?\b/i);
            if(tm) {
                let h=+tm[1]; const suffix=tm[3]?.toUpperCase();
                if((suffix && h>=1 && h<=12) || (!suffix && h<24)) {
                    if(suffix)h=(h%12)+(suffix==='PM'?12:0);
                    put('printed_time',String(h).padStart(2,'0')+':'+tm[2],row.score);
                }
            }
            const payee=t.match(/(?:\bpaid to|\bpayee(?: name)?)\s*[:\-]?\s+(.{2,100})$/i);
            if(payee)put('payee_if_visible',payee[1].trim(),row.score);
        }
        for(const key of fields) {
            if(seen[key].size===1) {
                const [[value,confidence]]=seen[key];
                out[key]=value;out.field_confidences[key]=Math.round(confidence*100)/100;
            }
        }
        return out;
    }

    function ready(result, message) {
        draft=result; display.replaceChildren();
        fields.forEach((key,i)=>{
            const li=document.createElement('li');
            li.textContent=names[i]+' · '+(draft[key]??'Could not read');display.append(li);
        });
        status.textContent=message;send.hidden=false;help.hidden=true;
    }
    async function clearWorker() {
        const active=worker;worker=null;
        if(active)try{await active.terminate();}catch{}
    }
    input.addEventListener('change',async()=>{
        const token=++generation, file=input.files[0];
        draft=null;display.replaceChildren();send.hidden=true;help.hidden=false;
        await clearWorker();
        if(!file || generation!==token)return;
        if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>10*1024*1024){
            input.value='';status.textContent='Choose a PNG, JPEG or WebP up to 10 MB, or ask the office for help.';return;
        }
        status.textContent='Reading on this device…';
        let timer;
        try {
            timer=setTimeout(()=>{if(token===generation){generation++;clearWorker();input.value='';
                ready(reset(),'This phone could not finish reading. Send the case to the office or choose a different screenshot.');}},60000);
            const engine=await Tesseract.createWorker('eng',1,{
                workerPath:'/assets/ocr/worker.min.js',corePath:'/assets/ocr/tesseract-core-lstm.js',
                langPath:'/assets/ocr',gzip:false,cacheMethod:'none',workerBlobURL:false
            });
            if(token!==generation){await engine.terminate();return;}
            worker=engine;
            const {data}=await engine.recognize(file,{}, {text:true,blocks:true});
            if(token===generation)ready(extract(data),'Check the details, then send your report to the school.');
        }catch{
            if(token===generation)ready(reset(),'We could not read this image. You can still send the case to the office.');
        }finally{
            clearTimeout(timer);
            if(token===generation){await clearWorker();input.value='';}
        }
    });
    help.addEventListener('click',()=>{generation++;clearWorker();input.value='';ready(reset(),'Send a request for the school to help identify this payment.');});
    send.addEventListener('click',async()=>{
        if(!draft || sending)return; sending=true;send.disabled=true;input.disabled=true;
        try {
            const response=await fetch(wrap.dataset.endpoint,{method:'POST',credentials:'same-origin',
                headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':wrap.dataset.token},
                body:JSON.stringify({...draft,field_confidences:Object.keys(draft.field_confidences).length?draft.field_confidences:null,report_id:reportId,
                    fee_id:fee?Number(fee):null,child_id:wrap.dataset.child||null})});
            if(!response.ok)throw new Error('send');
            const result=await response.json();
            try { sessionStorage.removeItem(storageKey); } catch {}
            location.assign(result.portal_url);
        }catch{status.textContent='Receipt of this report is unconfirmed. Retry here with the same report ID. If your session expired, sign in again.';}
        finally{sending=false;send.disabled=false;input.disabled=false;}
    });
    window.addEventListener('pagehide',()=>{generation++;clearWorker();input.value='';draft=null;});
})();
