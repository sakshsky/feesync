<?php

namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

final class ChatController
{
    public function index(Org $ctx, ChatService $chat)
    {
        $ctx->allow('admin','accountant','staff','viewer');
        $channel = $ctx->table('chat_channels')->first();
        $defaults = ChatService::defaults($ctx);
        $templates = $ctx->table('chat_templates')->orderBy('language')->orderBy('kind')->get();
        $drafts = $ctx->table('chat_drafts')->orderBy('id')->limit(100)->get();
        foreach ($drafts as $draft) {
            $draft->payer = $ctx->table('payers')->where('id',$draft->payer_id)->value('name');
            $draft->choices = $chat->choices($ctx,$draft->payer_id)->get();
        }
        $manual = $ctx->table('payers')->whereNotNull('opt_out_at')->whereNotNull('phone')->orderByDesc('opt_out_at')->paginate(25,['*'],'manual');
        $events = $ctx->table('chat_events')->orderByDesc('id')->paginate(25,['*'],'messages');
        $enabled = ChatService::enabled($ctx);
        $canConfigure = $ctx->role === 'admin' && !$ctx->org->is_demo && !$ctx->supportId;
        return view('platform.chat',compact('channel','defaults','templates','drafts','manual','events','enabled','canConfigure'));
    }

    private function admin(Org $ctx): void
    {
        $ctx->allow('admin');
        abort_if($ctx->org->is_demo || $ctx->supportId || config('platform.preview') || (!request()->isSecure() && !app()->environment('testing')),403);
    }

    public function channel(Org $ctx, Request $request)
    {
        $this->admin($ctx);
        $previous = $ctx->table('chat_channels')->first();
        $rule = $previous ? 'nullable' : 'required';
        // Never flash credentials into a session when validation fails.
        $v = Validator::make($request->all(),[
            'number_id'=>['required','regex:/^\d{1,32}$/D',Rule::unique('chat_channels')->ignore($previous?->id)],
            'waba_id'=>['required','regex:/^\d{1,32}$/D'],
            'version'=>['required','regex:/^v\d{1,3}\.\d{1,3}$/D'],
            'language'=>['required','regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/D'],
            'weekly_limit'=>'required|integer|min:1|max:100',
            'send_from'=>'required|date_format:H:i','send_until'=>'required|date_format:H:i|after:send_from',
            'secret'=>[$rule,'string','min:16','max:500'],
            'token'=>[$rule,'string','min:16','max:4096'],
            'verify'=>[$rule,'string','min:16','max:128'],
        ]);
        if ($v->fails()) {
            return back()->withErrors($v);
        }
        $data = $v->validated();
        $credentials = $previous ? decrypt($previous->credentials) : [];
        foreach (['secret','token','verify'] as $field) {
            if (!empty($data[$field])) {
                $credentials[$field] = $data[$field];
            }
            unset($data[$field]);
        }
        if ($previous && ($previous->number_id !== $data['number_id'] || $previous->waba_id !== $data['waba_id'])) {
            return back()->withErrors(['number_id'=>'Pause messaging and ask the platform owner to migrate this sender.']);
        }
        DB::transaction(function () use ($ctx,$data,$credentials,$previous) {
            DB::table('chat_channels')->updateOrInsert(['org_id'=>$ctx->id],$data+[
                'credentials'=>encrypt($credentials),'created_at'=>$previous?->created_at ?? now(),'updated_at'=>now(),
            ]);
            $ctx->audit('whatsapp.configured','chat_channel',$ctx->id,$previous ? array_intersect_key((array)$previous,$data) : null,$data);
        });
        return back()->with('status','WhatsApp settings saved.');
    }

    public function save(Org $ctx, Request $request)
    {
        $this->admin($ctx);
        $data = $request->validate([
            'kind'=>['required',Rule::in(array_keys(ChatService::defaults($ctx)))],
            'language'=>['required','regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/D'],
            'name'=>['required','regex:/^[a-z0-9_]{1,100}$/D'],'body'=>'required|string|max:1024',
        ]);
        $expected = in_array($data['kind'],['reminder','follow_up'],true) ? ['{{1}}','{{2}}','{{3}}'] : [];
        preg_match_all('/\{\{\d+\}\}/',$data['body'],$found);
        if ($found[0] !== $expected || strpbrk(str_replace($expected,'',$data['body']),'{}') !== false) {
            return back()->withErrors(['body'=>$expected ? 'Use {{1}}, {{2}}, {{3}} exactly once, in order.' : 'Use plain text for this message.']);
        }
        $key = ['org_id'=>$ctx->id,'kind'=>$data['kind'],'language'=>$data['language']];
        $previous = $ctx->table('chat_templates')->where($key)->first();
        if ($ctx->table('chat_templates')->where('name',$data['name'])->where('language',$data['language'])
            ->where('kind','!=',$data['kind'])->exists()) {
            return back()->withErrors(['name'=>'This name is in use for another message.']);
        }
        if ($previous && $previous->body === $data['body'] && $previous->name === $data['name']) {
            return back()->with('status','No changes to save.');
        }
        DB::transaction(function () use ($ctx,$key,$data,$previous) {
            DB::table('chat_templates')->updateOrInsert($key,$data+[
                'status'=>'DRAFT','meta_id'=>null,'created_at'=>$previous?->created_at ?? now(),'updated_at'=>now(),
            ]);
            $ctx->audit('whatsapp.template_saved','chat_template',$data['name'],$previous,$data);
        });
        return back()->with('status','Draft saved. Refresh an existing Meta template or submit a new name for approval.');
    }

    public function sync(Org $ctx, Request $request, int $template)
    {
        $this->admin($ctx);
        $channel = $ctx->table('chat_channels')->firstOrFail();
        $row = $ctx->table('chat_templates')->where('id',$template)->firstOrFail();
        $submit = $request->input('operation') === 'submit';
        if ($submit && $row->status !== 'DRAFT') {
            return back()->withErrors(['template'=>'Refresh the status of a submitted template.']);
        }
        try {
            $cloud = new ChatCloud($channel);
            $result = $submit ? $cloud->submit($row,$request->input('sample')) : $cloud->status($row);
            $status = $result['status'] ?? 'PENDING';
            if (!preg_match('/^[A-Z_]{1,32}$/D',$status)) {
                throw new ChatError('invalid_template_status');
            }
            $changed = $ctx->table('chat_templates')->where('id',$row->id)->where('name',$row->name)
                ->where('body',$row->body)->update(['meta_id'=>$result['id'],'status'=>$status,'updated_at'=>now()]);
            $ctx->audit($submit ? 'whatsapp.template_submitted' : 'whatsapp.template_refreshed','chat_template',$row->id,
                $row->status,$changed ? $status : 'unchanged');
            return back()->with('status','Meta template status: '.$status);
        } catch (Throwable $error) {
            $code = $error instanceof ChatError ? $error->getMessage() : 'provider_unavailable';
            $ctx->audit('whatsapp.template_error','chat_template',$row->id,null,$code);
            return back()->withErrors(['template'=>'Could not confirm the template. Check Meta and refresh before retrying ('.$code.').']);
        }
    }

    public function assign(Org $ctx, Request $request, ChatService $chat, int $draft)
    {
        $ctx->allow('admin','accountant','staff');
        $input = $request->validate(['charge'=>'required|integer|min:1']);
        DB::transaction(function () use ($ctx,$chat,$draft,$input) {
            DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->first();
            $row = $ctx->table('chat_drafts')->where('id',$draft)->lockForUpdate()->firstOrFail();
            $payer = $ctx->table('payers')->where('id',$row->payer_id)->firstOrFail();
            $chat->assign($ctx,$row,$payer,(int)$input['charge']);
        });
        return back()->with('status','Payment sent for review.');
    }
}
