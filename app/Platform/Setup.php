<?php
namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Setup
{
    public const HEADERS=['external_ref','unit','payer','phone','email','title','amount','due_date','cycle'];
    public const STEPS=['Details','Terminology','Payment','Channels','Import','Templates','Launch'];

    public function index(Request $r,Org $ctx)
    {
        $ctx->allow('admin');
        $step=min(7,max(1,$r->integer('step',$ctx->org->setup_step)));
        return view('platform.setup',compact('step'));
    }

    public function save(Request $r,Org $ctx,int $step)
    {
        $ctx->allow('admin');
        abort_if($step>7 || $step<1 || $step>$ctx->org->setup_step,403);
        $v=[];
        switch ($step) {
            case 1:
                $v=$r->validate(['name'=>'required|string|max:130','type'=>'required|in:'.implode(',',array_keys(Org::PRESETS))]);
                if ($v['type']!==$ctx->org->type) {
                    [$unit,$payer,$charge,$cycle]=Org::PRESETS[$v['type']];
                    $v['terminology_json']=json_encode(compact('unit','payer','charge'));
                    $v['settings_json']=json_encode(compact('cycle')+$ctx->options('settings'));
                }
                break;
            case 2:
                $v['terminology_json']=json_encode($r->validate(array_fill_keys(['unit','payer','charge'],'required|string|max:45')));
                $v['settings_json']=json_encode($r->validate(['cycle'=>'required|in:one_time,monthly,quarterly,custom'])+$ctx->options('settings'));
                break;
            case 3:
                $v['payment_details_json']=json_encode($r->validate(['upi'=>'nullable|string|max:120|required_without:bank','bank'=>'nullable|string|max:500|required_without:upi','qr'=>'nullable|url:https|max:350']));
                break;
            case 4:
                if ($ctx->options('settings')['lock_channels']??false) break;
                $channels=$ctx->options('channels');
                foreach(['portal','whatsapp','email'] as $key) $channels[$key]=$r->boolean($key);
                $v['channels_json']=json_encode($channels);
                $v+=$r->validate(['verification_mode'=>'required|in:ADMIN,BANK_MATCH']);
                break;
            case 5:
                if (!$ctx->table('charges')->exists()) throw ValidationException::withMessages(['file'=>'Import at least one record before continuing.']);
                break;
            case 6:
                foreach (ChatService::defaults($ctx) as $kind=>$body) {
                    $ctx->table('chat_templates')->insertOrIgnore(['org_id'=>$ctx->id,'name'=>'feesync_'.$kind,'language'=>'en',
                        'kind'=>$kind,'body'=>$body,'created_at'=>now()]);
                }
                break;
            case 7:
                if (!$ctx->table('charges')->exists() || !$ctx->options('payment_details')) throw ValidationException::withMessages(['setup'=>'Add payment details and records first.']);
                if (($ctx->options('channels')['whatsapp']??false) && (!$ctx->table('chat_channels')->exists() ||
                    $ctx->table('chat_templates')->where('language',$ctx->table('chat_channels')->value('language'))->where('status','APPROVED')->distinct()->count('kind')<5))
                    throw ValidationException::withMessages(['chat'=>'Configure WhatsApp and approve the five templates, or switch off WhatsApp for a portal pilot.']);
                $v=$r->validate(['status'=>'required|in:pilot,live']);
                if ($v['status']==='live') $v['live_at']=$ctx->org->live_at??now();
        }
        $v['setup_step']=max($ctx->org->setup_step,min(7,$step+1));
        DB::transaction(function() use($ctx,$v,$step) {
            DB::table('organizations')->where('id',$ctx->id)->update($v+['updated_at'=>now()]);
            $ctx->audit("setup.step.$step",'organization',$ctx->id,array_intersect_key((array)$ctx->org,$v),$v);
        });
        return redirect($step===7?'/app':'/app/setup?step='.($step+1))->with('status','Changes saved.');
    }

    public function preview(Request $r,Org $ctx)
    {
        $ctx->allow('admin','staff');
        $r->validate(['file'=>'required|file|max:2048']);
        $f=fopen($r->file('file')->getRealPath(),'rb');
        $header=fgetcsv($f,0,',','"','');
        if ($header) $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        if ($header!==self::HEADERS) throw ValidationException::withMessages(['file'=>'Use the exact headings from the sample.']);
        $lines=[]; $issues=[]; $seen=[]; $phones=[]; $refs=[]; $number=1;
        while (($row=fgetcsv($f,0,',','"',''))!==false) {
            $number++;
            if ($number>2001) { $issues[]='Split into files of 2,000 records or less.'; break; }
            if ($row===[null]) continue;
            if (count($row)!==count($header) || !mb_check_encoding($row,'UTF-8')) {
                $issues[]="Row $number needs nine UTF-8 fields."; continue;
            }
            $v=array_combine($header,array_map('trim',$row));
            $v['cycle']=$v['cycle']?:($ctx->options('settings')['cycle']??'one_time');
            $validator=validator($v,['external_ref'=>'required|max:100','unit'=>'required|max:150','payer'=>'required|max:150',
                'phone'=>['required','regex:/^\+[1-9]\d{7,14}$/D'],'email'=>'nullable|email|max:190','title'=>'required|max:140',
                'amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99','due_date'=>'required|date_format:Y-m-d',
                'cycle'=>'required|in:monthly,quarterly,custom,one_time']);
            if ($validator->fails()) { $issues[]="Row $number — ".implode(' ',$validator->errors()->all()); continue; }
            $phone=$v['phone']; $ref=$v['external_ref'];
            $identity=[$v['payer'],strtolower($v['email'])];
            $key=json_encode([$ref,$v['title'],$v['due_date']]);
            if (isset($seen[$key])) $issues[]="Row $number duplicates a title, unit and date.";
            if (($phones[$phone]??$identity)!==$identity || ($refs[$ref]??$v['unit'])!==$v['unit']) $issues[]="Row $number has conflicting contact or unit details.";
            $seen[$key]=true; $phones[$phone]=$identity; $refs[$ref]=$v['unit'];
            $lines[]=$v;
        }
        fclose($f);
        if (!$lines) $issues[]='No valid rows found.';
        $token=(string)\Illuminate\Support\Str::uuid();
        $r->session()->forget('import');
        if (!$issues) $r->session()->put('import',[$ctx->id,$ctx->userId,$token,$lines]);
        return view('platform.preview',compact('lines','issues','token'));
    }

    public function commit(Request $r,Org $ctx)
    {
        $ctx->allow('admin','staff');
        [$org,$user,$token,$rows]=$r->session()->get('import',[null,null,null,[]]);
        abort_unless($rows && $org===$ctx->id && $user===$ctx->userId && hash_equals($token,(string)$r->input('token')),409);
        $count=$this->import($ctx,$rows);
        $r->session()->forget('import');
        return redirect($ctx->role==='admin'?'/app/setup?step=5':'/app')->with('status',"$count new records imported. Existing matches were preserved.");
    }

    public function import(Org $ctx,array $rows): int
    {
        return DB::transaction(function() use($ctx,$rows) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
            $base=['org_id'=>$ctx->id,'created_at'=>now(),'updated_at'=>now()]; $count=0;
            foreach($rows as $i=>$v) {
                $p=$ctx->table('payers')->where('phone',$v['phone'])->first();
                $u=$ctx->table('billable_units')->where('external_ref',$v['external_ref'])->first();
                $existing=$u?$ctx->table('charges')->where(['unit_id'=>$u->id,'title'=>$v['title'],'due_date'=>$v['due_date'],'kind'=>'standard'])->first():null;
                if (($p && ($p->name!==$v['payer'] || strtolower($p->email??'')!==strtolower($v['email']))) ||
                    ($u && $u->name!==$v['unit']) || ($existing && ((float)$existing->amount!==(float)$v['amount'] || $existing->cycle!==$v['cycle']))) {
                    throw ValidationException::withMessages(['file'=>'Row '.($i+2).' conflicts with an existing contact, unit or amount. No rows were saved.']);
                }
                $pid=$p?->id??$ctx->table('payers')->insertGetId($base+['name'=>$v['payer'],'phone'=>$v['phone'],'email'=>$v['email']?:null]);
                $uid=$u?->id??$ctx->table('billable_units')->insertGetId($base+['payer_id'=>$pid,'name'=>$v['unit'],'type'=>strtolower($ctx->label('unit')),'external_ref'=>$v['external_ref']]);
                $ctx->table('unit_payers')->insertOrIgnore($base+['unit_id'=>$uid,'payer_id'=>$pid]);
                if (!$existing) {
                    $cid=$ctx->table('charges')->insertGetId($base+['unit_id'=>$uid,'title'=>$v['title'],'amount'=>$v['amount'],'cycle'=>$v['cycle'],'due_date'=>$v['due_date']]);
                    $ctx->audit('charge.created','charge',$cid,null,['unit_id'=>$uid,'amount'=>$v['amount']]); $count++;
                }
            }
            $ctx->audit('csv.import','organization',$ctx->id,null,['created'=>$count,'rows'=>count($rows)]);
            return $count;
        },3);
    }
}
