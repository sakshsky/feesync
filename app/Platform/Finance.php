<?php

namespace App\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Finance
{
    public const ZONE = 'Asia/Kolkata';

    public static function month(string $cycle): CarbonImmutable
    {
        if (!preg_match('/\A[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $cycle)) {
            throw ValidationException::withMessages(['cycle' => 'Choose a calendar month.']);
        }
        return CarbonImmutable::createFromFormat('!Y-m', $cycle, self::ZONE);
    }

    public static function terms(Org $ctx): array
    {
        return json_decode($ctx->org->billing_json ?? '{}', true, flags: JSON_THROW_ON_ERROR) + [
            'per_unit' => 0, 'retainer' => 0, 'retainer_count' => 1, 'success_pct' => 0, 'setup_fee' => 0,
            'minutes_saved' => 3, 'api_cost' => 0, 'hosting_cost' => 0, 'acquisition_cost' => 0, 'baseline_pct' => null,
        ];
    }

    /**
     * The original due day anchors every occurrence (Jan 31 → Feb 28 → Mar 31).
     * A carry-forward records a balance for display. Its source remains the only collectible row.
     */
    public function generate(Org $ctx, ?string $cycle = null): array
    {
        $ctx->allow('system', 'admin');
        $month = self::month($cycle ?? now(self::ZONE)->format('Y-m'));
        return DB::transaction(function () use ($ctx, $month) {
            $org = DB::table('organizations')->where('id', $ctx->id)->lockForUpdate()->firstOrFail();
            $counts = ['standard' => 0, 'arrears' => 0];
            if (!in_array($org->status, ['pilot', 'live'], true)) {
                return $counts;
            }
            $start = $month->toDateString();
            $already = $ctx->table('charges')->where('due_date', '>=', $start)
                ->where('due_date', '<', $month->addMonth()->toDateString())
                ->whereNotNull('series_key')->pluck('series_key')->flip();
            $sources = $ctx->table('charges')->where('kind', 'standard')->where('due_date', '<', $start)
                ->whereIn('unit_id', $ctx->table('billable_units')->where('active', true)->select('id'))
                ->where(fn ($q) => $q->whereIn('status', ['pending', 'partial', 'escalated'])
                    ->orWhere(fn ($s) => $s->whereNull('parent_charge_id')->whereIn('cycle', ['monthly', 'quarterly'])));
            foreach ($sources->lazyById(500) as $row) {
                $date = CarbonImmutable::parse($row->due_date, self::ZONE);
                $fields = ['org_id' => $ctx->id, 'unit_id' => $row->unit_id, 'title' => $row->title,
                    'currency' => $row->currency, 'parent_charge_id' => $row->id,
                    'created_at' => now(), 'updated_at' => now()];
                $key = 'cycle-'.$row->id;
                $delta = ($month->year - $date->year) * 12 + $month->month - $date->month;
                if (!$row->parent_charge_id && !$already->has($key)
                    && ($row->cycle === 'monthly' || ($row->cycle === 'quarterly' && $delta % 3 === 0))) {
                    $this->newLine($ctx, $fields + ['series_key' => $key, 'kind' => 'standard',
                        'due_date' => $month->day(min($date->day, $month->daysInMonth))->toDateString(),
                        'cycle' => $row->cycle, 'status' => 'pending', 'amount' => $row->amount]);
                    $counts['standard']++;
                }
                $balance = FinanceTerms::paise($row->amount) - FinanceTerms::paise($row->paid_amount);
                $key = 'arrears-'.$row->id;
                if ($balance > 0 && !in_array($row->status, ['paid', 'waived'], true) && !$already->has($key)) {
                    $this->newLine($ctx, $fields + ['series_key' => $key, 'kind' => 'arrears', 'due_date' => $start,
                        'cycle' => 'one_time', 'status' => 'pending', 'amount' => FinanceTerms::decimal($balance)]);
                    $counts['arrears']++;
                }
            }
            return $counts;
        }, 3);
    }

    private function newLine(Org $ctx, array $fields): void
    {
        $id = $ctx->table('charges')->insertGetId($fields);
        $ctx->audit('cycle.'.$fields['kind'], 'charge', $id, null, $fields);
    }

    /** The recovery cohort follows due dates. Billable cash follows receipt timestamps, including late payments. */
    public function metrics(Org $ctx, string $cycle): array
    {
        $month = self::month($cycle);
        $next = $month->addMonth();
        $from = $month->setTimezone(config('app.timezone'))->toDateTimeString();
        $until = $next->setTimezone(config('app.timezone'))->toDateTimeString();
        $terms = self::terms($ctx);
        $cohort = $ctx->table('charges')->where('kind', 'standard')->where('currency', 'INR')
            ->where('due_date', '>=', $month->toDateString())->where('due_date', '<', $next->toDateString())
            ->where('status', '!=', 'waived');
        $final = $ctx->table('receipts')->select('charge_id')->selectRaw('MAX(issued_at) AS last_receipt')
            ->whereIn('charge_id', (clone $cohort)->select('id'))->groupBy('charge_id');
        $rows = $cohort->leftJoinSub($final, 'r', 'r.charge_id', '=', 'charges.id')
            ->select('charges.amount','charges.paid_amount','charges.status','r.last_receipt')->cursor();
        $total = $cleared = $paid = $partial = $pending = $escalated = $days = $dated = 0;
        foreach ($rows as $row) {
            $total += FinanceTerms::paise($row->amount);
            $cleared += FinanceTerms::paise($row->paid_amount);
            match ($row->status) {
                'paid' => $paid++, 'escalated' => $escalated++, 'partial' => $partial++, default => $pending++,
            };
            if ($row->status === 'paid' && $row->last_receipt) {
                $verified = CarbonImmutable::parse($row->last_receipt, config('app.timezone'))->setTimezone(self::ZONE);
                $days += max(0, $month->diffInDays($verified));
                $dated++;
            }
        }
        $receipts = $ctx->table('receipts')->where('issued_at', '>=', $from)->where('issued_at', '<', $until)
            ->whereIn('charge_id', $ctx->table('charges')->where('kind', 'standard')->where('currency', 'INR')->select('id'));
        $recovered = 0;
        foreach ($receipts->select('amount')->cursor() as $receipt) {
            $recovered += FinanceTerms::paise($receipt->amount);
        }
        $contact = $ctx->table('chat_events')->where('direction', 'out')->where('sent_at', '>=', $from)
            ->where('sent_at', '<', $until)->whereIn('status', ['sent', 'delivered', 'read'])
            ->selectRaw("COUNT(*) AS messages, COUNT(DISTINCT payer_id) AS contacted,
                SUM(CASE WHEN kind IN ('reminder','follow_up') THEN 1 ELSE 0 END) AS reminders")->first();
        $units = $ctx->table('billable_units')->where('active', true)->count();
        $event = $ctx->table('billing_events')->where('cycle', $cycle)->first();
        $calc = FinanceTerms::calculate($ctx->org->billing_model, $terms, $units, $recovered,
            !$ctx->table('billing_events')->exists());
        $cost = FinanceTerms::paise($terms['hosting_cost']) + $contact->messages * FinanceTerms::paise($terms['api_cost']);
        if ($event) {
            $frozen = json_decode($event->snapshot_json, true, flags: JSON_THROW_ON_ERROR);
            $calc = ['lines' => $frozen['lines'], 'fee_amount' => $frozen['fee_amount']];
            $cost = FinanceTerms::paise($frozen['cost']);
        }
        $margin = FinanceTerms::paise($calc['fee_amount']) - $cost;
        $recurringMargin = $margin - FinanceTerms::paise($calc['lines']['setup'] ?? 0);
        $cac = FinanceTerms::paise($frozen['acquisition_cost'] ?? $terms['acquisition_cost']);
        return $calc + [
            'cycle' => $cycle, 'active_units' => $units, 'paid' => $paid, 'pending' => $pending, 'partial' => $partial,
            'escalated' => $escalated, 'recovered_amount' => FinanceTerms::decimal($recovered),
            'assessed' => FinanceTerms::decimal($total), 'cleared' => FinanceTerms::decimal($cleared),
            'recovery_pct' => $total ? round($cleared * 100 / $total, 2) : null,
            'baseline_pct' => $terms['baseline_pct'], 'days_to_payment' => $dated ? round($days / $dated, 1) : null,
            'contacted' => $contact->contacted, 'messages' => $contact->messages, 'reminders' => $contact->reminders ?? 0,
            'minutes_saved' => $terms['minutes_saved'], 'hours_saved' => round($contact->reminders * $terms['minutes_saved'] / 60, 2),
            'cost' => FinanceTerms::decimal($cost), 'margin' => FinanceTerms::decimal($margin),
            'acquisition_cost' => FinanceTerms::decimal($cac),
            'margin_pct' => $calc['fee_amount'] > 0 ? round($margin / (float) $calc['fee_amount'], 2) : null,
            'payback_months' => $recurringMargin > 0 ? round($cac / $recurringMargin, 1) : null,
        ];
    }

    public function snapshot(Org $ctx, string $cycle): array
    {
        $terms = self::terms($ctx);
        return $this->metrics($ctx, $cycle) + [
            'org_name' => $ctx->org->name, 'unit' => $ctx->label('unit'), 'model' => $ctx->org->billing_model,
            'terms' => array_intersect_key($terms, array_flip(['per_unit','retainer','retainer_count','success_pct','setup_fee'])),
        ];
    }

    public function invoice(Org $ctx, string $cycle): object
    {
        $ctx->allow('super_admin');
        self::month($cycle);
        return DB::transaction(function () use ($ctx, $cycle) {
            $org = DB::table('organizations')->where('id', $ctx->id)->lockForUpdate()->firstOrFail();
            $existing = $ctx->table('billing_events')->where('cycle', $cycle)->first();
            if ($existing) {
                return $existing;
            }
            if ($cycle >= now(self::ZONE)->format('Y-m')) {
                throw ValidationException::withMessages(['cycle' => 'The month must be closed to issue an invoice.']);
            }
            if (!$org->billing_json || $org->billing_json !== $ctx->org->billing_json || $org->billing_model !== $ctx->org->billing_model) {
                throw ValidationException::withMessages(['model' => 'Save and review billing terms before issuing.']);
            }
            $data = $this->snapshot($ctx, $cycle);
            $fields = [
                'org_id' => $ctx->id, 'cycle' => $cycle, 'model' => $data['model'],
                'invoice_id' => 'FS-'.$ctx->id.'-'.str_replace('-', '', $cycle),
                'recovered_amount' => $data['recovered_amount'], 'fee_amount' => $data['fee_amount'],
                'status' => 'issued', 'created_at' => now(), 'updated_at' => now(),
            ];
            $id = $ctx->table('billing_events')->insertGetId($fields + ['snapshot_json' => json_encode($data, JSON_THROW_ON_ERROR)]);
            $ctx->audit('billing.issued', 'billing_event', $id, null, $fields);
            $ctx->notify('billing.issued', 'Invoice '.$fields['invoice_id'].' issued for INR '.$fields['fee_amount'].'.');
            return $ctx->table('billing_events')->find($id);
        }, 3);
    }

    public function markPaid(Org $ctx, int $eventId): object
    {
        $ctx->allow('super_admin');
        return DB::transaction(function () use ($ctx, $eventId) {
            DB::table('organizations')->where('id', $ctx->id)->lockForUpdate()->firstOrFail();
            $event = $ctx->table('billing_events')->where('id', $eventId)->lockForUpdate()->firstOrFail();
            if ($event->status === 'issued') {
                $ctx->table('billing_events')->where('id', $eventId)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
                $ctx->audit('billing.paid', 'billing_event', $eventId, ['status' => 'issued'], ['status' => 'paid']);
                $ctx->notify('billing.paid', 'Invoice '.$event->invoice_id.' marked paid.');
            }
            return $ctx->table('billing_events')->find($eventId);
        }, 3);
    }
}
