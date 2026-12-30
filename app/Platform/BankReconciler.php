<?php

namespace App\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BankReconciler
{
    public const OPEN = ['submitted', 'under_review', 'conflict', 'escalated'];
    public const ACTIVE = ['suggested', 'ambiguous'];

    public function __construct(private BankMatcher $matcher) {}

    public function settings(Org $ctx): object
    {
        return $ctx->table('bank_settings')->first()
            ?? (object) ['threshold' => 0.95, 'day_window' => 2, 'tolerance' => 0, 'enabled_auto' => true];
    }

    public function lock(Org $ctx): void
    {
        $org = DB::table('organizations')->where('id', $ctx->id)->lockForUpdate()->firstOrFail();
        abort_unless($org->verification_mode === 'BANK_MATCH' && in_array($org->status, ['setup','pilot','live'], true), 403);
    }

    public function import(Org $ctx, array $statement): object
    {
        $ctx->allow('admin','accountant');
        return DB::transaction(function () use ($ctx, $statement) {
            $this->lock($ctx);
            $digest = hash('sha256', json_encode($statement, JSON_THROW_ON_ERROR));
            $known = $ctx->table('bank_uploads')->where('digest', $digest)->first();
            if ($known) {
                return $known;
            }
            $upload = $ctx->table('bank_uploads')->insertGetId([
                'org_id' => $ctx->id, 'digest' => $digest, 'uploaded_by' => $ctx->userId,
                'uploaded_on' => now('Asia/Kolkata')->toDateString(),
                'credits' => count($statement['credits']), 'debits' => $statement['debits'], 'created_at' => now(),
            ]);
            $skipped = 0;
            // Overlapping exports often repeat entries. Never make the same credit available twice.
            $seen = [];
            foreach ($statement['credits'] as $line) {
                if (BankFeed::merge($ctx, $line)) {
                    ++$skipped;
                    continue;
                }
                if (isset($line['provider_payment_id'])) {
                    $ctx->table('bank_statement_lines')->insert([
                        'org_id'=>$ctx->id, 'upload_id'=>$upload, 'date'=>$line['date'], 'amount'=>$line['amount'],
                        'reference'=>$line['reference'], 'payer_name'=>'', 'provider_payment_id'=>$line['provider_payment_id'],
                        'provider_state'=>$line['provider_state'], 'raw_json'=>json_encode(['provider'=>'razorpay']), 'created_at'=>now(),
                    ]);
                    continue;
                }
                $key = json_encode([$line['reference'], $line['date'], $line['amount'], $line['payer_name']], JSON_THROW_ON_ERROR);
                if (isset($seen[$key])) {
                    $ctx->table('bank_statement_lines')->where('id', $seen[$key])->update(['duplicate' => true]);
                    ++$skipped;
                    continue;
                }
                $existing = $ctx->table('bank_statement_lines')
                    ->where('reference', $line['reference'])->where('date', $line['date'])
                    ->where('amount', $line['amount'])->where('payer_name', $line['payer_name'])->first();
                if ($existing) {
                    $seen[$key] = $existing->id;
                    ++$skipped;
                    continue;
                }
                $seen[$key] = $ctx->table('bank_statement_lines')->insertGetId([
                    'org_id' => $ctx->id, 'upload_id' => $upload, 'date' => $line['date'], 'amount' => $line['amount'],
                    'reference' => $line['reference'], 'payer_name' => $line['payer_name'],
                    'raw_json' => json_encode(['row' => $line['row'], 'direction' => 'credit']), 'created_at' => now(),
                ]);
            }
            $ctx->table('bank_uploads')->where('id', $upload)->update(['skipped' => $skipped]);
            $ctx->audit('bank.imported', 'bank_upload', $upload, null, [
                'credits' => count($statement['credits']), 'debits' => $statement['debits'], 'skipped' => $skipped,
            ]);
            return $ctx->table('bank_uploads')->where('id', $upload)->firstOrFail();
        }, 3);
    }

    /** Run on import and on schedule so a credit can predate a report. */
    public function reconcile(Org $ctx): array
    {
        $ctx->allow('admin', 'accountant', 'system');
        $totals = ['reviewed' => 0, 'confirmed' => 0, 'suggested' => 0];
        if ($ctx->org->verification_mode !== 'BANK_MATCH') {
            return $totals;
        }
        $system = Org::system($ctx->id);
        $ctx->table('payment_reports')->whereIn('status', self::OPEN)->select('id')
            ->whereIn('charge_id', $ctx->table('charges')->select('id')
                ->whereNull('legacy_invoice_id')->where('kind', 'standard')->where('currency', 'INR'))
            ->chunkById(100, function ($batch) use ($system, &$totals) {
                foreach ($batch as $entry) {
                    $result = DB::transaction(function () use ($system, $entry) {
                        $this->lock($system);
                        $report = $system->table('payment_reports')->where('id', $entry->id)
                            ->whereIn('status', self::OPEN)->lockForUpdate()->first();
                        if (!$report) {
                            return null;
                        }
                        $report->payer_name = $system->table('payers')->where('id', $report->payer_id)->value('name');
                        return $this->review($system, $report);
                    }, 3);
                    if ($result) {
                        ++$totals['reviewed'];
                        if ($result !== 'unmatched') {
                            ++$totals[$result];
                        }
                    }
                }
            });
        return $totals;
    }

    private function review(Org $ctx, object $report): string
    {
        $config = $this->settings($ctx);
        $ref = BankMatcher::reference($report->reported_ref);
        $lines = $ctx->table('bank_statement_lines')->whereNull('matched_report_id')
            ->where(fn ($q) => $q->whereNull('provider_state')->orWhere('provider_state','captured'));
        $hasWindow = $report->reported_amount && $report->reported_date;
        if (!$ref && !$hasWindow) {
            return 'unmatched';
        }
        $lines->where(function ($q) use ($ref, $report, $config, $hasWindow) {
            if ($ref) {
                $q->where('reference', $ref);
            }
            if ($hasWindow) {
                $date = new \DateTimeImmutable($report->reported_date);
                $q->orWhere(function ($window) use ($report, $config, $date) {
                    $window->whereBetween('amount', [
                        round($report->reported_amount - $config->tolerance, 2),
                        round($report->reported_amount + $config->tolerance, 2),
                    ])->whereBetween('date', [
                        $date->modify("-{$config->day_window} days")->format('Y-m-d'),
                        $date->modify("+{$config->day_window} days")->format('Y-m-d'),
                    ]);
                });
            }
        });
        $candidates = $ctx->table('bank_candidates')->where('report_id', $report->id)->get()->keyBy('line_id');
        $matches = [];
        // Exact references are always considered first even in a large same-amount batch.
        $pool = $lines->orderByRaw('CASE WHEN reference = ? THEN 0 ELSE 1 END', [$ref])
            ->orderBy('id')->limit(101)->get();
        foreach ($pool as $line) {
            if (($candidates->get($line->id)?->status ?? '') === 'rejected') {
                continue;
            }
            $match = $this->matcher->compare($report, $line, $config);
            if ($match) {
                $matches[$line->id] = $match + ['line' => $line];
            }
        }
        uasort($matches, fn ($a, $b) => $b['score'] <=> $a['score']);
        $matches = array_slice($matches, 0, 5, true);
        foreach ($candidates as $old) {
            if (!isset($matches[$old->line_id]) && in_array($old->status, self::ACTIVE, true)) {
                $ctx->table('bank_candidates')->where('id', $old->id)->update(['status' => 'expired', 'updated_at' => now()]);
                $ctx->audit('bank.expired', 'bank_candidate', $old->id, ['status' => $old->status], ['status' => 'expired']);
            }
        }
        if (!$matches) {
            return 'unmatched';
        }
        $duplicateRef = $ref && (
            $ctx->table('bank_statement_lines')->where('reference', $ref)->count() > 1 ||
            $ctx->table('payment_reports')->where('reported_ref', $ref)->where('id', '<>', $report->id)
                ->where('status', '<>', 'rejected')->exists() ||
            $ctx->table('receipts')->where('reference', $ref)->exists()
        );
        $best = reset($matches)['score'];
        $nearTies = count(array_filter($matches, fn ($m) => $best - $m['score'] < 0.05)) > 1;
        $active = $ctx->table('billable_units')->where('id', $report->unit_id)->where('active', true)
            ->whereIn('id', $ctx->table('unit_payers')->select('unit_id')->where('payer_id', $report->payer_id))->exists();
        foreach ($matches as $lineId => $match) {
            $line = $match['line'];
            $holds = $match['holds'];
            if (!$active || !$report->payer_name) {
                $holds[] = 'Check the active account and payer link';
            }
            if ($line->raw_json === null) {
                $holds[] = 'Statement details no longer retained';
            }
            if ($duplicateRef) {
                $holds[] = 'Reference in multiple entries or claims';
            }
            if ($nearTies || ($pool->count() > 100 && !$ref)) {
                $holds[] = 'Several possible credits';
            }
            if ($match['score'] < $config->threshold) {
                $holds[] = 'Below threshold';
            }
            $ambiguous = $nearTies || $duplicateRef || $line->duplicate || $report->status === 'conflict';
            if (!$holds && $config->enabled_auto && $match['score'] === $best) {
                try {
                    DB::transaction(function () use ($ctx, $report, $line, $match, $candidates) {
                        $id = $this->candidate($ctx, $report, $line, $match['score'], 'confirmed', 'Automatic bank match', $candidates);
                        $this->settle($ctx, $report, $line, $match['score'], 'Automatic bank match', $id);
                    });
                    return 'confirmed';
                } catch (ValidationException) {
                    $holds[] = 'Check outstanding balance or existing receipt';
                }
            }
            if (!$config->enabled_auto) {
                $holds[] = 'Automatic verification disabled';
            }
            $this->candidate($ctx, $report, $line, $match['score'], $ambiguous ? 'ambiguous' : 'suggested',
                implode('. ', $holds), $candidates);
        }
        return 'suggested';
    }

    private function candidate(Org $ctx, object $report, object $line, float $score, string $status, string $notes, $candidates): int
    {
        $prior = $candidates->get($line->id);
        $values = ['status' => $status, 'score' => $score, 'notes' => $notes];
        if ($prior && $prior->status === $status && (float) $prior->score === $score && $prior->notes === $notes) {
            return $prior->id;
        }
        $keys = ['line_id' => $line->id, 'report_id' => $report->id];
        if ($prior) {
            $id = $prior->id;
            $ctx->table('bank_candidates')->where('id', $id)->update($values + ['updated_at' => now()]);
        } else {
            $id = $ctx->table('bank_candidates')->insertGetId($keys + $values + ['org_id' => $ctx->id, 'created_at' => now()]);
        }
        $ctx->audit('bank.'.$status, 'bank_candidate', $id, $prior, $keys + $values);
        return $id;
    }

    public function decide(Org $ctx, int $id, string $action, string $notes): void
    {
        $ctx->allow('admin','accountant');
        if (!in_array($action, ['confirm', 'reject'], true) || trim($notes) === '' || mb_strlen($notes) > 400) {
            throw ValidationException::withMessages(['notes' => 'Choose a decision and give a reason of up to 400 characters.']);
        }
        DB::transaction(function () use ($ctx, $id, $action, $notes) {
            $this->lock($ctx);
            $pair = $ctx->table('bank_candidates')->where('id', $id)->lockForUpdate()->firstOrFail();
            $status = $action === 'confirm' ? 'confirmed' : 'rejected';
            if ($pair->status === $status) {
                return;
            }
            $report = $ctx->table('payment_reports')->where('id', $pair->report_id)->lockForUpdate()->firstOrFail();
            $line = $ctx->table('bank_statement_lines')->where('id', $pair->line_id)->lockForUpdate()->firstOrFail();
            if ($line->provider_state && $line->provider_state !== 'captured') {
                throw ValidationException::withMessages(['decision' => 'This provider payment is on hold. Verify the refund and original reference separately.']);
            }
            if (!in_array($pair->status, self::ACTIVE, true) || $line->matched_report_id || !in_array($report->status, self::OPEN, true)) {
                throw ValidationException::withMessages(['decision' => 'This suggestion is no longer open. Refresh the queue.']);
            }
            $reason = 'Accountant override: '.trim($notes);
            if ($action === 'confirm') {
                if ($report->status === 'conflict' && $pair->status !== 'ambiguous') {
                    throw ValidationException::withMessages(['decision' => 'A competing claim arrived. Run matching again and review both reports.']);
                }
                $this->settle($ctx, $report, $line, (float) $pair->score, $reason, $id);
            } else {
                // Reject only this pairing. The report may match another credit later.
                $ctx->table('verifications')->insert([
                    'org_id' => $ctx->id, 'payment_report_id' => $report->id, 'mode' => 'BANK_MATCH',
                    'matched_statement_line_id' => $line->id, 'confidence_score' => $pair->score,
                    'decision' => 'rejected', 'decided_by' => $ctx->userId, 'decided_at' => now(), 'notes' => $reason,
                    'created_at' => now(),
                ]);
            }
            $changes = ['status' => $status, 'notes' => $reason, 'updated_at' => now()];
            $ctx->table('bank_candidates')->where('id', $id)->update($changes);
            $ctx->audit('bank.override.'.$status, 'bank_candidate', $id, $pair, $changes);
        }, 3);
    }

    private function settle(Org $ctx, object $report, object $line, float $score, string $notes, int $id): void
    {
        if (!$line->reference) {
            throw ValidationException::withMessages(['reference' => 'A verified bank reference is required. Use manual review for a credit without a reference.']);
        }
        app(Ledger::class)->confirm($ctx, $report->id, $line->reference, (string) $line->amount, 'BANK_MATCH', $line->id, $score, $notes);
        $updated = $ctx->table('bank_statement_lines')->where('id', $line->id)->whereNull('matched_report_id')
            ->update(['matched_report_id' => $report->id, 'match_confidence' => $score, 'updated_at' => now()]);
        if ($updated !== 1) {
            throw ValidationException::withMessages(['decision' => 'This bank credit has already been used.']);
        }
        $ctx->table('bank_candidates')->whereIn('status', self::ACTIVE)->where('id', '<>', $id)
            ->where(fn ($q) => $q->where('line_id', $line->id)->orWhere('report_id', $report->id))
            ->update(['status' => 'expired', 'updated_at' => now()]);
        $ctx->audit('bank.matched', 'bank_statement_line', $line->id, ['matched_report_id' => null], [
            'matched_report_id' => $report->id, 'confidence' => $score, 'reason' => $notes,
        ]);
    }
}
