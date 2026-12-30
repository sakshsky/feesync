<?php

namespace App\Platform;

use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BankController
{
    public function __construct(private BankReconciler $bank) {}

    private function authorize(Org $ctx): void
    {
        $ctx->allow('admin', 'accountant');
        abort_unless($ctx->org->verification_mode === 'BANK_MATCH', 403, 'Bank matching is disabled for this organization.');
    }

    private function day(Request $r): string
    {
        return $r->validate(['day' => 'sometimes|required|date_format:Y-m-d'])['day'] ?? now('Asia/Kolkata')->toDateString();
    }

    private function queue(Org $ctx)
    {
        return $ctx->table('bank_candidates')
            ->join('bank_statement_lines as l', 'l.id', '=', 'bank_candidates.line_id')->where('l.org_id', $ctx->id)
            ->join('payment_reports as r', 'r.id', '=', 'bank_candidates.report_id')->where('r.org_id', $ctx->id)
            ->whereIn('bank_candidates.status', BankReconciler::ACTIVE)
            ->where(fn ($q) => $q->whereNull('l.provider_state')->orWhere('l.provider_state', 'captured'))
            ->whereIn('r.status', BankReconciler::OPEN)->whereNull('l.matched_report_id');
    }

    /** Each unique credit belongs to exactly one bucket on its first import day (IST). */
    private function daily(Org $ctx, string $day)
    {
        $queue = $this->queue($ctx)->groupBy('bank_candidates.line_id')
            ->selectRaw('bank_candidates.line_id, COUNT(*) as choices, MAX(bank_candidates.score) as best');
        $lines = $ctx->table('bank_statement_lines')
            ->join('bank_uploads as u', 'u.id', '=', 'bank_statement_lines.upload_id')->where('u.org_id', $ctx->id)
            ->leftJoinSub($queue, 'q', 'q.line_id', '=', 'bank_statement_lines.id')
            ->where('u.uploaded_on', $day)
            ->select('bank_statement_lines.*', 'q.choices', 'q.best')
            ->selectRaw("CASE WHEN provider_state IN ('refunded','review') THEN 'ambiguous' WHEN matched_report_id IS NOT NULL THEN 'matched'
                WHEN q.choices IS NOT NULL OR bank_statement_lines.duplicate = 1 THEN 'ambiguous' ELSE 'unmatched' END AS bucket");
        return DB::query()->fromSub($lines, 'daily');
    }

    public function index(Org $ctx, Request $r)
    {
        $ctx->allow('admin', 'accountant');
        if ($ctx->org->verification_mode !== 'BANK_MATCH') {
            return view('platform.bank', ['enabled' => false]);
        }
        $day = $this->day($r);
        $from = Carbon::parse($day, 'Asia/Kolkata')->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
        $bucket = $r->validate(['bucket' => 'nullable|in:matched,ambiguous,unmatched'])['bucket'] ?? null;
        $daily = $this->daily($ctx, $day);
        $counts = (clone $daily)->groupBy('bucket')->selectRaw('bucket, COUNT(*) AS total')->pluck('total', 'bucket');
        $lines = $daily->when($bucket, fn ($q) => $q->where('bucket', $bucket))->orderBy('id')
            ->simplePaginate(25, ['*'], 'credits')->withQueryString();
        $queue = $this->queue($ctx)
            ->leftJoin('payers as p', fn ($j) => $j->on('p.id', '=', 'r.payer_id')->where('p.org_id', $ctx->id))
            ->leftJoin('billable_units as b', fn ($j) => $j->on('b.id', '=', 'r.unit_id')->where('b.org_id', $ctx->id))
            ->orderByDesc('bank_candidates.score')->orderBy('bank_candidates.id')
            ->simplePaginate(10, [
                'bank_candidates.*', 'l.date', 'l.amount', 'l.reference', 'l.payer_name as sender',
                'r.reported_date', 'r.reported_amount', 'r.reported_ref', 'r.ocr_json',
                'r.status as report_status', 'r.charge_id', 'p.name as payer', 'b.name as unit',
            ], 'matches')->withQueryString();
        $trail = $ctx->table('audit_logs')->where('action', 'like', 'bank.%')
            ->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addDay())
            ->orderByDesc('id')->simplePaginate(25, ['*'], 'audit')->withQueryString();
        $settings = $this->bank->settings($ctx);
        return view('platform.bank', compact('day', 'bucket', 'counts', 'lines', 'queue', 'trail', 'settings') + ['enabled' => true]);
    }

    public function settings(Org $ctx, Request $r)
    {
        $ctx->allow('admin');
        $values = $r->validate([
            'threshold' => 'required|numeric|min:0.50|max:1|decimal:0,4',
            'day_window' => 'required|integer|min:0|max:14',
            'tolerance' => 'required|numeric|min:0|max:10000|decimal:0,2',
            'enabled_auto' => 'sometimes|boolean',
        ]);
        $values['enabled_auto'] = $r->boolean('enabled_auto');
        DB::transaction(function () use ($ctx, $values) {
            $this->bank->lock($ctx);
            $before = $this->bank->settings($ctx);
            $ctx->table('bank_settings')->updateOrInsert(['org_id' => $ctx->id], $values + [
                'updated_at' => now(), 'created_at' => $before->created_at ?? now(),
            ]);
            $ctx->audit('bank.settings', 'organization', $ctx->id, $before, $values);
        }, 3);
        return back()->with('status', 'Matching preferences saved. They apply on the next matching run.');
    }

    private function parse(Org $ctx, Request $r): array
    {
        $this->authorize($ctx);
        $data = $r->validate([
            'file' => 'required|file|max:4096',
            'map' => 'required|array:date,amount,reference,payer_name,direction',
            'map.*' => 'required|string|max:150',
            'format' => 'required|string|max:16',
            'layout' => 'sometimes|required|in:indicator,split',
        ]);
        try {
            $statement = (new BankCsv)->parse($r->file('file')->getRealPath(), $data['map'], $data['format'],
                now('Asia/Kolkata')->toDateString(), ($data['layout'] ?? 'indicator') === 'split');
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $token = hash_hmac('sha256', json_encode([$ctx->id, $ctx->userId, $statement], JSON_THROW_ON_ERROR), config('app.key'));
        return [$statement, $token];
    }

    public function preview(Org $ctx, Request $r)
    {
        [$statement, $token] = $this->parse($ctx, $r);
        return response()->json([
            'sample' => array_slice($statement['credits'], 0, 5),
            'credits' => count($statement['credits']), 'debits' => $statement['debits'], 'token' => $token,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Org $ctx, Request $r)
    {
        [$statement, $token] = $this->parse($ctx, $r);
        if (!is_string($r->input('preview')) || !hash_equals($token, $r->input('preview'))) {
            throw ValidationException::withMessages(['file' => 'The file or mapping changed. Preview it again.']);
        }
        $upload = $this->bank->import($ctx, $statement);
        $result = $this->bank->reconcile($ctx);
        return redirect('/app/bank?day='.$upload->uploaded_on)->with('status',
            "Statement #{$upload->id} · {$upload->credits} credits, {$upload->skipped} repeats, {$upload->debits} debits ignored. "
            ."Matching run confirmed {$result['confirmed']} reports and suggested credits for {$result['suggested']}.");
    }

    public function run(Org $ctx)
    {
        $this->authorize($ctx);
        $result = $this->bank->reconcile($ctx);
        $ctx->audit('bank.run', 'organization', $ctx->id, null, $result);
        return back()->with('status', "Reviewed {$result['reviewed']} reports. Confirmed {$result['confirmed']} and suggested credits for {$result['suggested']}.");
    }

    public function decide(Org $ctx, int $pair, Request $r)
    {
        $this->authorize($ctx);
        $data = $r->validate(['action' => 'required|in:confirm,reject', 'notes' => 'required|string|max:400']);
        $this->bank->decide($ctx, $pair, $data['action'], $data['notes']);
        return back()->with('status', $data['action'] === 'confirm' ? 'Credit confirmed and receipt issued.' : 'Suggestion rejected. The payment report stays open.');
    }

    public function export(Org $ctx, Request $r)
    {
        $this->authorize($ctx);
        $day = $this->day($r);
        $query = $this->daily($ctx, $day)->orderBy('id');
        $ctx->audit('bank.export', 'reconciliation', $day);
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['line', 'upload', 'bank_date', 'amount_inr', 'reference', 'sender', 'status', 'report', 'confidence', 'open_suggestions', 'provider_payment_id', 'provider_state'], ',', '"', '');
            foreach ($query->cursor() as $line) {
                $sender = preg_match("/^[\s=+@'\-]/u", $line->payer_name ?? '') ? "'".$line->payer_name : $line->payer_name;
                fputcsv($out, [
                    $line->id, $line->upload_id, $line->date, number_format($line->amount, 2, '.', ''),
                    $line->reference, $sender, $line->bucket, $line->matched_report_id,
                    $line->match_confidence ?? $line->best, $line->choices ?? 0, $line->provider_payment_id, $line->provider_state,
                ], ',', '"', '');
            }
            fclose($out);
        }, 'reconciliation-'.$day.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
