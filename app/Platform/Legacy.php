<?php

namespace App\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Read-only projection. All approvals still belong to the original office.
 * The source does not receive projected reports, payments or notifications.
 */
final class Legacy
{
    /**
     * Refuse stale access between a source revocation and the next scheduled projection.
     * Read the effective user, including during an audited support session.
     */
    public static function currentAccess(Org $ctx): bool
    {
        if (!$ctx->userId || $ctx->org->slug !== 'legacy-school') return false;
        $role = DB::table('users')->where('id',$ctx->userId)->value('feesync_role');
        if ($ctx->role === 'admin') return $role === 'admin';
        if ($ctx->role !== 'payer' || $role !== 'parent' || !$ctx->payerId) return false;
        if (!$ctx->table('payers')->where(['id'=>$ctx->payerId,'user_id'=>$ctx->userId])->exists()) return false;
        $authorized = DB::table('feesync_guardians as g')->join('students as s','s.student_id','=','g.student_id')
            ->where('g.user_id',$ctx->userId)->pluck('s.student_id');
        if ($authorized->isEmpty()) return false;
        $projected = $ctx->table('billable_units')->whereIn('id',
            $ctx->table('unit_payers')->where('payer_id',$ctx->payerId)->select('unit_id')
        )->pluck('external_ref');
        return $projected->isNotEmpty() && $projected->diff($authorized)->isEmpty();
    }

    public function sync(): void
    {
        if (!Schema::hasTable('students') || !Schema::hasTable('fee_invoices')) return;

        DB::transaction(function () {
            $org = DB::table('organizations')->where('slug', 'legacy-school')->lockForUpdate()->first();
            if ($org?->status === 'deleted') return;
            $settings = DB::table('school_settings')->orderBy('id')->first();
            $id = $org?->id ?? Org::create($settings?->school_name ?? 'Existing organization', 'school');
            $fields = $org ? [] : ['slug'=>'legacy-school', 'status'=>'pilot'];
            if ($settings) {
                $fields['name'] = $settings->school_name;
                $fields['payment_details_json'] = json_encode(['upi'=>$settings->upi_id,
                    'bank'=>$settings->bank_details, 'qr'=>$settings->qr_image_url], JSON_THROW_ON_ERROR);
            }
            if ($fields) DB::table('organizations')->where('id',$id)->update($fields + ['updated_at'=>now()]);
            $ctx = Org::system($id);
            $this->memberships($ctx);
            $units = $this->units($ctx);
            $this->charges($ctx, $units);
            $this->reports($ctx);
            $this->receipts($ctx);
            $ctx->audit('legacy.synced','organization',$id,null,['units'=>count($units)]);
        }, 3);
    }

    private function memberships(Org $ctx): void
    {
        $admins = DB::table('users')->where('feesync_role','admin')->select('id');
        $parents = DB::table('users')->where('feesync_role','parent')
            ->whereIn('id', DB::table('feesync_guardians')->select('user_id'))->select('id');
        $ctx->table('memberships')->where('role','admin')->whereNotIn('user_id', $admins)->delete();
        $ctx->table('memberships')->where('role','payer')->whereNotIn('user_id', $parents)->delete();
        foreach ($admins->pluck('id') as $id) {
            $ctx->table('memberships')->insertOrIgnore(['org_id'=>$ctx->id,'user_id'=>$id,'role'=>'admin','created_at'=>now()]);
        }
    }

    private function units(Org $ctx): array
    {
        $units = [];
        $prior = $ctx->table('billable_units')->where('active',true)->pluck('id')->flip();
        foreach (DB::table('students')->lazyById(500,'student_id') as $row) {
            $key = ['org_id'=>$ctx->id, 'external_ref'=>$row->student_id];
            $ctx->table('billable_units')->updateOrInsert($key, [
                'name'=>$row->full_name,'type'=>'student','active'=>true,'updated_at'=>now(),
                'metadata_json'=>json_encode(['section'=>$row->class_section], JSON_THROW_ON_ERROR),
            ]);
            $unit = $units[$row->student_id] = $ctx->table('billable_units')->where($key)->value('id');
            $prior->forget($unit);
            $guardians = DB::table('feesync_guardians as g')->join('users as u','u.id','=','g.user_id')
                ->where('g.student_id',$row->student_id)->where('u.feesync_role','parent')
                ->orderBy('u.id')->get(['u.id','u.name','u.email']);

            $digits = preg_replace('/\D/','',$row->parent_phone ?? '');
            if (strlen($digits) === 10) $digits = '91'.$digits;
            $phone = preg_match('/^[1-9][0-9]{6,14}$/D', $digits) ? '+'.$digits : null;
            if ($guardians->isEmpty() && $phone) {
                $guardians->push((object)['id'=>null,'name'=>$row->parent_name,'email'=>null]);
            }
            $payerIds = [];
            foreach ($guardians as $guardian) {
                $payerId = $this->payer($ctx, $guardian, $phone);
                if (!$payerId) continue;
                $payerIds[] = $payerId;
                $ctx->table('unit_payers')->insertOrIgnore(['org_id'=>$ctx->id,'unit_id'=>$unit,
                    'payer_id'=>$payerId,'created_at'=>now()]);
            }
            $ctx->table('unit_payers')->where('unit_id',$unit)->whereNotIn('payer_id',$payerIds)->delete();
            $ctx->table('billable_units')->where('id',$unit)->update(['payer_id'=>$payerIds[0] ?? null]);
        }

        // Revoke access when the source roster no longer contains a unit. Preserve its historical ledger.
        foreach ($prior->keys()->chunk(500) as $ids) {
            $ctx->table('unit_payers')->whereIn('unit_id',$ids)->delete();
            $ctx->table('billable_units')->whereIn('id',$ids)->update(['active'=>false,'payer_id'=>null,'updated_at'=>now()]);
        }
        return $units;
    }

    private function payer(Org $ctx, object $guardian, ?string $phone): ?int
    {
        $base = ['org_id'=>$ctx->id,'created_at'=>now()];
        $contact = $phone ? $ctx->table('payers')->where('phone',$phone)->first() : null;
        if (!$guardian->id) {
            // A matching contact number never grants an account access to an unlinked unit.
            if (!$phone || $contact?->user_id) return null;
            return $contact?->id ?? $ctx->table('payers')->insertGetId($base + [
                'name'=>$guardian->name ?: $ctx->label('payer'), 'phone'=>$phone,
            ]);
        }
        $ctx->table('memberships')->insertOrIgnore($base + ['user_id'=>$guardian->id,'role'=>'payer']);
        $person = $ctx->table('payers')->where('user_id',$guardian->id)->first();
        $fields = ['name'=>$guardian->name ?: $ctx->label('payer'), 'email'=>$guardian->email];
        if (!$person) {
            return $ctx->table('payers')->insertGetId($base + $fields + [
                'user_id'=>$guardian->id, 'phone'=>$contact ? null : $phone,
            ]);
        }
        if ($person->name !== $fields['name'] || $person->email !== $guardian->email) {
            $ctx->table('payers')->where('id',$person->id)->update($fields + ['updated_at'=>now()]);
        }
        return $person->id;
    }

    private function charges(Org $ctx, array $units): void
    {
        // Join on the source collation, so mixed-case foreign keys resolve to the canonical identifier.
        $invoices = DB::table('fee_invoices as i')->join('students as s','s.student_id','=','i.student_id')
            ->select('i.*','s.student_id as canonical_ref');
        foreach ($invoices->lazyById(500,'i.invoice_id','invoice_id') as $row) {
            $ctx->table('charges')->updateOrInsert(['org_id'=>$ctx->id,'legacy_invoice_id'=>$row->invoice_id], [
                'unit_id'=>$units[$row->canonical_ref], 'title'=>$row->fee_period, 'due_date'=>$row->due_date,
                'amount'=>$row->amount_due, 'paid_amount'=>$row->status === 'Paid' ? $row->amount_due : 0,
                'created_at'=>$row->created_at, 'updated_at'=>$row->updated_at,
                'status'=>match ($row->status) {'Paid'=>'paid','Disputed'=>'escalated',default=>'pending'},
            ]);
        }
    }

    private function reports(Org $ctx): void
    {
        foreach (DB::table('fee_cases')->lazyById(500) as $case) {
            $charge = $case->invoice_id ? $ctx->table('charges')->where('legacy_invoice_id',$case->invoice_id)->first() : null;
            $payer = null;
            if ($case->parent_id) {
                $payer = $ctx->table('payers')->where('user_id',$case->parent_id)
                    ->when($charge, fn($q) => $q->whereIn('id', $ctx->table('unit_payers')
                        ->where('unit_id',$charge->unit_id)->select('payer_id')))->value('id');
            }
            $ctx->table('payment_reports')->updateOrInsert(['org_id'=>$ctx->id,'request_key'=>'legacy:'.$case->id], [
                'charge_id'=>$charge?->id,'unit_id'=>$charge?->unit_id,'payer_id'=>$payer,
                'reported_amount'=>$case->amount_inr,'reported_ref'=>$case->transaction_reference,
                'reported_date'=>$case->printed_date,'submitted_via'=>'legacy','created_at'=>$case->created_at,
                'ocr_json'=>json_encode(['time'=>$case->printed_time,'payee'=>$case->payee,
                    'confidence'=>json_decode($case->confidence ?? '{}',true)], JSON_THROW_ON_ERROR),
                'status'=>match ($case->state) {
                    'Paid'=>'verified','Conflict'=>'conflict','Duplicate'=>'rejected',
                    default=>$case->escalated_at ? 'escalated' : 'under_review',
                },
            ]);
        }
    }

    private function receipts(Org $ctx): void
    {
        foreach (DB::table('fee_receipts')->lazyById(500,'invoice_id') as $row) {
            $charge = $ctx->table('charges')->where('legacy_invoice_id',$row->invoice_id)->firstOrFail();
            $key = 'legacy:'.($row->case_id ?? 'invoice-'.$row->invoice_id);
            $report = $ctx->table('payment_reports')->where('request_key',$key)->first();
            if ($report && $report->charge_id !== $charge->id) {
                throw new RuntimeException('A legacy receipt is linked to a different invoice. Review the source records.');
            }
            $decision = ['status'=>'verified','reviewed_by'=>$row->confirmed_by,'reviewed_at'=>$row->created_at];
            if ($report) {
                $reportId = $report->id;
                $ctx->table('payment_reports')->where('id',$reportId)->update($decision);
            } else {
                $reportId = $ctx->table('payment_reports')->insertGetId($decision + [
                    'org_id'=>$ctx->id,'charge_id'=>$charge->id,'unit_id'=>$charge->unit_id,
                    'submitted_via'=>'legacy','request_key'=>$key,'reported_amount'=>$row->amount,
                    'reported_ref'=>$row->utr,'reported_date'=>$row->paid_on,'created_at'=>$row->created_at,
                ]);
            }
            $ctx->table('verifications')->updateOrInsert(['org_id'=>$ctx->id,'payment_report_id'=>$reportId], [
                'mode'=>$row->bank_txn_id && !$row->confirmed_by ? 'BANK_MATCH' : 'ADMIN',
                'decision'=>'confirmed','decided_by'=>$row->confirmed_by,'decided_at'=>$row->created_at,
                'notes'=>'Imported from the original receipt register.', 'created_at'=>$row->created_at,
            ]);

            $existing = $ctx->table('receipts')->where('receipt_number',$row->invoice_id)->first();
            if ($existing) {
                if ($existing->charge_id !== $charge->id || $existing->payment_report_id !== $reportId) {
                    throw new RuntimeException('Legacy receipt number already belongs to another entry.');
                }
                continue;
            }
            $ctx->table('receipts')->insert([
                'org_id'=>$ctx->id,'charge_id'=>$charge->id,'payment_report_id'=>$reportId,
                'reference'=>$row->account_code.'-'.$row->utr,'amount'=>$row->amount,
                'issued_at'=>$row->created_at,'created_at'=>$row->created_at,'receipt_number'=>$row->invoice_id,
                'snapshot_json'=>json_encode(['org'=>$row->school_name,'title'=>$row->fee_period,'unit'=>$row->student_name,
                    'balance'=>0,'unit_label'=>$ctx->label('unit'),'charge_label'=>$ctx->label('charge')], JSON_THROW_ON_ERROR),
            ]);
        }
    }
}
