<?php

namespace App\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class Operations
{
    public function export(Org $ctx, int $payerId)
    {
        $ctx->allow('payer','admin','super_admin');
        abort_if($ctx->supportId || ($ctx->role === 'payer' && $ctx->payerId !== $payerId),403);
        $payer = $ctx->table('payers')->where('id',$payerId)->firstOrFail([
            'id','name','email','phone','whatsapp_opt_in','consent_given_at','opt_out_at','created_at',
        ]);
        $unitIds = $ctx->table('unit_payers')->where('payer_id',$payerId)->select('unit_id');
        $mine = fn($table) => $ctx->table($table)->where('payer_id',$payerId);
        // A shared unit grants balance access, never access to another person's
        // evidence, bank details, contact info, or support conversation.
        $data = [
            'generated_at'=>now()->toIso8601String(), 'organization'=>$ctx->org->name,
            'profile'=>$payer,
            'units'=>$ctx->table('billable_units')->whereIn('id',$unitIds)
                ->get(['id','name','type','external_ref','active']),
            'charges'=>$ctx->table('charges')->whereIn('unit_id',$unitIds)
                ->get(['id','unit_id','title','amount','paid_amount','currency','due_date','cycle','kind','status']),
            'reports'=>$mine('payment_reports')->get(['id','charge_id','unit_id','reported_ref','reported_amount','reported_date',
                'ocr_json','status','submitted_via','reviewed_at','rejection_reason','created_at']),
            'receipts'=>$ctx->table('receipts')->whereIn('payment_report_id',$mine('payment_reports')->select('id'))
                ->get(['charge_id','payment_report_id','receipt_number','reference','amount','issued_at']),
            'consent'=>$mine('consent_records')->get(['opt_in','source','version','consent_text','created_at']),
            'cases'=>$mine('service_cases')->get(['id','kind','details','status','resolution','created_at']),
            'alerts'=>$mine('alerts')->get(['event','message','created_at']),
            'whatsapp'=>$mine('chat_events')->get(['direction','kind','status','sent_at','delivered_at','read_at','created_at']),
        ];
        $ctx->audit('privacy.export','payer',$payerId);
        return response()->json($data,200,[
            'Content-Disposition'=>'attachment; filename="feesync-data-'.$payerId.'.json"',
            'Cache-Control'=>'private, no-store',
        ],JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function check(string $task): bool
    {
        try {
            $ok = match ($task) {
                'uptime' => $this->probe(),
                'operations' => $this->eachOrganization(fn(Org $ctx) => $this->run($ctx)),
                'purge' => $this->purge(),
            };
        } catch (Throwable $error) {
            Log::error('Scheduled task interrupted.', ['task'=>$task,'type'=>$error::class]);
            $ok = false;
        }
        $this->record($task,$ok);
        return $ok;
    }

    public function record(string $task, bool $ok): void
    {
        try {
            DB::table('platform_runs')->insert(['task'=>$task,'result'=>$ok ? 'ok' : 'failed','created_at'=>now(),'updated_at'=>now()]);
        } catch (Throwable) {
            $ok = false;
        }
        if (!$ok) {
            $this->warn($task);
        }
    }

    private function eachOrganization(callable $work): bool
    {
        $ok = true;
        DB::table('organizations')->where('slug','!=','legacy-school')->select('id')
            ->chunkById(100,function ($orgs) use (&$ok,$work) {
                foreach ($orgs as $org) {
                    try {
                        $work(Org::system($org->id));
                    } catch (Throwable $error) {
                        Log::error('Organization task failed.', ['org'=>$org->id,'type'=>$error::class]);
                        $ok = false;
                    }
                }
            });
        return $ok;
    }

    private function probe(): bool
    {
        $url = rtrim((string)config('app.url'),'/');
        if (!str_starts_with($url,'https://') && app()->environment('production')) {
            return false;
        }
        return Http::withoutRedirecting()->connectTimeout(3)->timeout(6)->get($url.'/up')->successful();
    }

    private function configured(): bool
    {
        return in_array(config('mail.default'), ['smtp','ses','postmark','resend','mailgun'],true)
            || (app()->environment('testing') && config('mail.default') === 'array');
    }

    private function warn(string $task): void
    {
        Log::error('FeeSync attention required.', ['task'=>$task]);
        $email = config('platform.owner_email');
        if (!$this->configured() || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
            return;
        }
        try {
            if (!Cache::add('operations-alert-'.$task,true,now()->addMinutes(30))) {
                return;
            }
            Mail::raw("FeeSync reported a failure in $task. Check the owner dashboard and server logs.",
                fn($m) => $m->to($email)->subject('FeeSync service alert'));
        } catch (Throwable) {
            Log::error('Could not deliver service alert.', ['task'=>$task]);
        }
    }

    private function run(Org $ctx): void
    {
        if (!in_array($ctx->org->status,['pilot','live','setup'],true)) {
            return;
        }
        $overdue = $ctx->table('service_cases')->whereNull('alerted_at')->where('status','!=','resolved')
            ->where('due_at','<=',now())->orderBy('due_at')->limit(200)->get();
        foreach ($overdue as $case) {
            DB::transaction(function () use ($ctx,$case) {
                if ($ctx->table('service_cases')->where('id',$case->id)->whereNull('alerted_at')
                    ->where('status','!=','resolved')->where('due_at','<=',now())
                    ->update(['alerted_at'=>now(),'updated_at'=>now()])) {
                    $ctx->notify('sla',"Case #{$case->id} is overdue. Check the assigned owner.");
                    $ctx->audit('case.overdue','case',$case->id,null,['due'=>$case->due_at,'owner'=>$case->owner_id]);
                }
            });
        }
        if ($ctx->org->is_demo || !($ctx->options('channels')['email'] ?? false)) {
            $ctx->table('alerts')->where('mail_state','pending')->update(['mail_state'=>'off','updated_at'=>now()]);
            return;
        }

        // Interrupted sends are not replayed automatically. A transport could
        // have accepted an email before the process stopped.
        $hung = $ctx->table('alerts')->where('mail_state','sending')->where('updated_at','<',now()->subMinutes(20))
            ->update(['mail_state'=>'review','updated_at'=>now()]);
        if ($hung) {
            $ctx->audit('mail.interrupted','organization',$ctx->id,null,['count'=>$hung]);
            $this->warn('mail');
        }
        $pending = $ctx->table('alerts')->where('mail_state','pending')
            ->where(fn($q) => $q->whereNull('retry_at')->orWhere('retry_at','<=',now()))
            ->orderBy('id')->limit(25)->get();
        foreach ($pending as $alert) {
            $this->deliver($ctx,$alert);
        }
    }

    private function deliver(Org $ctx, object $alert): void
    {
        $row = $ctx->table('alerts')->where('id',$alert->id);
        if (!(clone $row)->where('mail_state','pending')->update(['mail_state'=>'sending','updated_at'=>now()])) {
            return;
        }
        $addresses = $alert->payer_id
            ? $ctx->table('payers')->where('id',$alert->payer_id)->pluck('email')
            : $ctx->table('memberships')->whereIn('role',['accountant','admin'])
                ->join('users','users.id','=','memberships.user_id')->pluck('users.email');
        $addresses = $addresses->filter(fn($email)=>filter_var($email,FILTER_VALIDATE_EMAIL))->unique()->values();
        $attempts = $alert->attempts + 1;
        $retry = null;
        if ($addresses->isEmpty()) {
            $state = 'no_address';
        } else {
            try {
                if (!$this->configured()) {
                    throw new \RuntimeException('No delivery mailer configured.');
                }
                $link = rtrim(config('app.url'),'/').'/access';
                // Keep payment details, case text and other recipients out of email.
                $subject = match ($alert->event) {
                    'sla','escalation' => 'Case needs attention',
                    'conflict' => 'Conflicting payment reports',
                    'whatsapp' => 'Messaging update',
                    'verified' => 'Receipt available',
                    'invoice','billing' => 'Billing update',
                    default => 'New account update',
                };
                Mail::raw("Sign in to review update #{$alert->id} at $link", function ($m) use ($addresses,$subject) {
                    $m->subject('FeeSync · '.$subject);
                    if ($addresses->count() === 1) {
                        $m->to($addresses->first());
                    } else {
                        $m->bcc($addresses->all());
                    }
                });
                $state = 'sent';
            } catch (Throwable) {
                $state = $attempts >= 4 ? 'failed' : 'pending';
                if ($state === 'pending') {
                    $retry = now()->addMinutes(2 ** ($attempts-1));
                }
            }
        }
        $row->where('mail_state','sending')->update([
            'mail_state'=>$state, 'retry_at'=>$retry, 'attempts'=>$attempts,'updated_at'=>now(),
        ]);
        $ctx->audit('mail.'.$state,'alert',$alert->id,'pending',['attempt'=>$attempts,'next'=>$retry]);
        if ($state === 'failed') {
            $ctx->table('alerts')->insert(['org_id'=>$ctx->id,'event'=>'mail_failed','mail_state'=>'off',
                'message'=>"Email for update #{$alert->id} failed after four attempts. Contact the recipient manually.",'created_at'=>now()]);
            $this->warn('mail');
        }
    }

    private function purge(): bool
    {
        $ok = $this->eachOrganization(fn(Org $ctx) => app(OperationsRetention::class)->apply($ctx));
        DB::table('platform_runs')->where('created_at','<',now()->subDays(90))->delete();
        return $ok;
    }
}
