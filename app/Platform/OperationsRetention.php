<?php

namespace App\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Billing, audit events and settlement facts survive retention. Only the
 * disposable demo can be removed wholesale. Legacy tables remain untouched.
 */
final class OperationsRetention
{
    public function apply(Org $ctx): void
    {
        DB::transaction(function () use ($ctx) {
            $org = DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
            if ($org->slug === 'legacy-school') {
                return;
            }
            if ($org->is_demo) {
                if ($org->created_at && $org->created_at < now()->subDay()->toDateTimeString()) {
                    $this->demo($ctx);
                }
                return;
            }
            $policy = json_decode($org->compliance_json ?? '{}',true);
            $exit = in_array($org->status,['churned','deleted'],true)
                && ($policy['deletion_policy'] ?? 'retain') === 'delete_on_exit';
            $cutoff = now()->subDays(max(1,(int)($policy['retention_days'] ?? 365)));
            $expired = fn($table) => $ctx->table($table)->when(!$exit,fn($q)=>$q->where('created_at','<',$cutoff));

            // Only a resolved deletion case with the exact privileged decision
            // requests erasure. A rejected or merely closed case does not.
            $approved = $ctx->table('service_cases')->where('kind','deletion')->where('status','resolved')
                ->whereNotNull('payer_id')->where('resolution','ERASE')->get()
                ->filter(fn($case)=>$case->resolution === 'ERASE')->pluck('payer_id');
            $payers = $ctx->table('payers')->when(!$exit,fn($q)=>$q->whereIn('id',$approved));
            foreach ($payers->lockForUpdate()->get() as $payer) {
                if ($payer->phone || $payer->email || $payer->user_id || $payer->name !== 'Removed #'.$payer->id) {
                    $this->erase($ctx,$payer);
                }
            }
            $counts = [];
            $counts['alerts'] = $expired('alerts')->delete();
            $counts['drafts'] = $expired('chat_drafts')->delete();
            // Keep aggregated activity metrics and delivery event keys for deduplication.
            $counts['messages'] = $expired('chat_events')
                ->where(fn($q)=>$q->whereNotNull('payload')->orWhereNotNull('provider_id'))
                ->update(['payload'=>null,'provider_id'=>null]);
            $expired('chat_events')->whereIn('status',['pending','processing'])
                ->update(['status'=>'skipped','error_code'=>'retention','updated_at'=>now()]);
            $counts['reports'] = $expired('payment_reports')
                ->when(!$exit,fn($q)=>$q->whereIn('status',['verified','rejected']))
                ->where(fn($q)=>$q->whereNotNull('ocr_json')->orWhereNotNull('rejection_reason'))
                ->update(['ocr_json'=>null,'rejection_reason'=>null]);
            $counts['cases'] = $expired('service_cases')->when(!$exit,fn($q)=>$q->where('status','resolved'))
                ->where('details','!=','[removed]')->update(['details'=>'[removed]','resolution'=>null]);
            $counts['statement_lines'] = $expired('bank_statement_lines')
                ->where(fn($q)=>$q->whereNotNull('raw_json')->orWhereNotNull('payer_name'))
                ->update(['raw_json'=>null,'payer_name'=>null]);
            if ($exit) {
                $counts['channels'] = $ctx->table('chat_channels')->delete();
                $ctx->table('chat_templates')->delete();
                $ctx->table('service_cases')->update(['owner_id'=>null]);
                $ctx->table('verifications')->update(['notes'=>null]);
                $staff = $ctx->table('memberships')->pluck('user_id');
                $ctx->table('memberships')->delete();
                foreach ($staff as $userId) {
                    $this->detach($userId);
                }
                $ctx->table('audit_logs')->where('action','setup.step.3')->update(['before_json'=>null,'after_json'=>null]);
                DB::table('organizations')->where('id',$ctx->id)->update(['payment_details_json'=>null]);
            }
            if (array_sum($counts)) {
                $ctx->audit('privacy.purged','organization',$ctx->id,null,['counts'=>$counts,'exit'=>$exit]);
            }
        },3);
    }

    private function erase(Org $ctx, object $payer): void
    {
        $id = $payer->id;
        $mine = fn($table) => $ctx->table($table)->where('payer_id',$id);
        $units = $mine('unit_payers')->pluck('unit_id');
        $mine('unit_payers')->delete();
        foreach ($units as $unitId) {
            $remaining = $ctx->table('unit_payers')->where('unit_id',$unitId)->value('payer_id');
            $unit = $ctx->table('billable_units')->where('id',$unitId);
            if ($remaining) {
                $unit->where('payer_id',$id)->update(['payer_id'=>$remaining]);
            } else {
                $unit->update(['payer_id'=>null,'active'=>false,'name'=>'Removed #'.$unitId,
                    'external_ref'=>'removed-'.Str::uuid(),'metadata_json'=>null,'updated_at'=>now()]);
            }
        }
        $mine('chat_drafts')->delete();
        $mine('chat_events')->update(['payload'=>null,'provider_id'=>null]);
        $mine('chat_events')->whereIn('status',['pending','processing'])->update(['status'=>'skipped','error_code'=>'erased']);
        $mine('alerts')->delete();
        $mine('service_cases')->update(['details'=>'[removed]','resolution'=>null,'updated_at'=>now()]);
        $reports = $mine('payment_reports')->pluck('id');
        $mine('payment_reports')->update(['ocr_json'=>null,'rejection_reason'=>null]);
        $ctx->table('verifications')->whereIn('payment_report_id',$reports)->update(['notes'=>null]);
        $ctx->table('match_reviews')->whereIn('verification_id',$ctx->table('verifications')->whereIn('payment_report_id',$reports)->select('id'))
            ->update(['reason'=>'[removed]']);
        $ctx->table('bank_statement_lines')->whereIn('matched_report_id',$reports)->update(['payer_name'=>null,'raw_json'=>null]);
        foreach ($ctx->table('receipts')->whereIn('payment_report_id',$reports)->get() as $receipt) {
            $snapshot = json_decode($receipt->snapshot_json ?? '{}',true);
            if (isset($snapshot['unit'])) {
                $snapshot['unit'] = '[removed]';
                $ctx->table('receipts')->where('id',$receipt->id)->update(['snapshot_json'=>json_encode($snapshot)]);
            }
        }
        $ctx->table('payers')->where('id',$id)->update([
            'whatsapp_opt_in'=>false,'user_id'=>null,'email'=>null,'phone'=>null,
            'name'=>'Removed #'.$id,'opt_out_at'=>now(),'updated_at'=>now(),
        ]);
        if ($payer->user_id) {
            $ctx->table('memberships')->where('user_id',$payer->user_id)->where('role','payer')->delete();
            $this->detach($payer->user_id);
        }
        $ctx->audit('privacy.minimized','payer',$id,null,['settlement_records_retained'=>true]);
    }

    private function detach(int $userId): void
    {
        $account = DB::table('users')->where('id',$userId)->where('feesync_role','platform');
        if (!(clone $account)->lockForUpdate()->exists()
            || DB::table('memberships')->where('user_id',$userId)->exists()
            || DB::table('payers')->where('user_id',$userId)->exists()) {
            return;
        }
        $account->update(['name'=>'Removed','email'=>Str::uuid().'@example.invalid',
            'password'=>Hash::make(Str::random(48)),'remember_token'=>null,'updated_at'=>now()]);
    }

    private function demo(Org $ctx): void
    {
        $users = $ctx->table('memberships')->pluck('user_id');
        // A demo is never expected to have a live referral or messaging account.
        // Fail safely if a record was mislabeled as disposable.
        if ($ctx->table('referrals')->exists() || $ctx->table('chat_channels')->exists()
            || DB::table('users')->whereIn('id',$users)
                ->where(fn($q)=>$q->where('feesync_role','!=','platform')->orWhere('email','not like','%@example.invalid'))->exists()) {
            throw new \RuntimeException('Demo requires manual review.');
        }
        $ctx->table('charges')->update(['parent_charge_id'=>null]);
        foreach (['bank_candidates','bank_statement_lines','bank_uploads','bank_settings','billing_events',
            'chat_drafts','chat_events','chat_templates','service_cases','match_reviews','consent_records','alerts','receipts',
            'verifications','payment_reports','charges','unit_payers','billable_units','payers','memberships','audit_logs'] as $table) {
            $ctx->table($table)->delete();
        }
        DB::table('organizations')->where('id',$ctx->id)->where('is_demo',true)->delete();
        DB::table('users')->whereIn('id',$users)->where('feesync_role','platform')->where('email','like','%@example.invalid')
            ->whereNotIn('id',DB::table('memberships')->select('user_id'))
            ->whereNotIn('id',DB::table('payers')->whereNotNull('user_id')->select('user_id'))->delete();
        Org::record(null,'system',null,'demo.expired','organization',$ctx->id);
    }
}
