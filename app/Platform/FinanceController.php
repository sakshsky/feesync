<?php

namespace App\Platform;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceController
{
    public function __construct(private Finance $finance) {}

    public static function cycle(Request $request): string
    {
        $cycle = $request->validate(['cycle' => 'sometimes|required|string|date_format:Y-m'])['cycle']
            ?? now(Finance::ZONE)->format('Y-m');
        Finance::month($cycle);
        return $cycle;
    }

    public function index(Org $ctx, Request $request)
    {
        $ctx->allow('admin', 'accountant', 'staff', 'viewer');
        $cycle = self::cycle($request);
        $month = Finance::month($cycle);
        $history = [];
        foreach ([0, 1, 2] as $offset) {
            $history[] = $this->finance->metrics($ctx, $month->subMonths($offset)->format('Y-m'));
        }
        $metrics = $history[0];
        $series = $ctx->table('charges')->where('kind', 'standard')->whereNull('parent_charge_id')
            ->whereIn('cycle', ['monthly', 'quarterly'])->orderBy('id')->simplePaginate(20, ['*'], 'series')->withQueryString();
        $arrears = $ctx->table('charges')->where('kind', 'arrears')->where('due_date', $month->toDateString())
            ->orderBy('id')->simplePaginate(20, ['*'], 'arrears')->withQueryString();
        $event = $ctx->table('billing_events')->where('cycle', $cycle)->first();
        return view('platform.finance', compact('cycle','metrics','history','series','arrears','event'));
    }

    public function generate(Org $ctx)
    {
        $ctx->allow('admin');
        if (!in_array($ctx->org->status, ['pilot','live'], true)) {
            throw ValidationException::withMessages(['cycle' => 'Activate the pilot before generating recurring entries.']);
        }
        $counts = $this->finance->generate($ctx);
        return redirect('/app/finance')->with('status', "Created {$counts['standard']} recurring entries and {$counts['arrears']} arrears lines.");
    }

    public function stop(Org $ctx, int $seed)
    {
        $ctx->allow('admin');
        DB::transaction(function () use ($ctx, $seed) {
            DB::table('organizations')->where('id', $ctx->id)->lockForUpdate()->firstOrFail();
            $row = $ctx->table('charges')->where('kind', 'standard')->whereNull('parent_charge_id')
                ->where('id', $seed)->lockForUpdate()->firstOrFail();
            if (in_array($row->cycle, ['monthly', 'quarterly'], true)) {
                $ctx->table('charges')->where('id', $seed)->update(['cycle' => 'one_time', 'updated_at' => now()]);
                $ctx->audit('cycle.stop', 'charge', $seed, ['cycle' => $row->cycle], ['cycle' => 'one_time']);
            }
        }, 3);
        return back()->with('status', 'Future occurrences stopped. Existing balances remain open.');
    }

    public function statement(Org $ctx)
    {
        $ctx->allow('payer');
        abort_unless($ctx->payerId, 403);
        $payer = $ctx->table('payers')->where('user_id', $ctx->userId)->where('id', $ctx->payerId)->firstOrFail();
        $units = $ctx->table('billable_units')->whereIn('id',
            $ctx->table('unit_payers')->where('payer_id', $payer->id)->select('unit_id'))->get()->keyBy('id');
        $rows = $ctx->table('charges')->whereIn('unit_id', $units->keys())->where('kind', 'standard')
            ->orderBy('unit_id')->orderBy('due_date')->orderBy('id')->get();
        $carry = $ctx->table('charges')->where('kind', 'arrears')
            ->where('due_date', now(Finance::ZONE)->startOfMonth()->toDateString())
            ->whereIn('parent_charge_id', $rows->pluck('id'))->pluck('amount', 'parent_charge_id');
        $balances = [];
        foreach ($rows as $row) {
            $row->balance = $row->status === 'waived' ? 0 : FinanceTerms::paise($row->amount) - FinanceTerms::paise($row->paid_amount);
            $balances[$row->currency] = ($balances[$row->currency] ?? 0) + $row->balance;
        }
        $ctx->audit('statement.export', 'payer', $payer->id);
        return self::pdf('statement', compact('ctx','payer','units','rows','carry','balances'));
    }

    public function download(Org $ctx, Request $request, string $report)
    {
        $ctx->allow('admin', 'accountant');
        $cycle = self::cycle($request);
        if ($report === 'invoice') {
            return self::invoicePdf($ctx, $cycle);
        }
        $metrics = $this->finance->metrics($ctx, $cycle);
        $ctx->audit('finance.'.$report, 'cycle', $cycle);
        return self::pdf($report, compact('ctx','cycle','metrics'));
    }

    public static function invoicePdf(Org $ctx, string $cycle, bool $allowPreview = false)
    {
        $allowPreview ? $ctx->allow('super_admin') : $ctx->allow('admin', 'accountant');
        $event = $ctx->table('billing_events')->where('cycle', $cycle)->first();
        abort_unless($event || $allowPreview, 404);
        $data = $event ? json_decode($event->snapshot_json, true, flags: JSON_THROW_ON_ERROR)
            : app(Finance::class)->snapshot($ctx, $cycle);
        $ctx->audit($event ? 'billing.export' : 'billing.preview', 'cycle', $cycle);
        return self::pdf('invoice', compact('ctx','cycle','data','event'));
    }

    public static function pdf(string $document, array $data)
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('platform.finance-pdf', $data + ['document' => $document])->render(), 'UTF-8');
        $pdf->render();
        $filename = 'FeeSync-'.$document.'-'.($data['cycle'] ?? now(Finance::ZONE)->toDateString()).'.pdf';
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Cache-Control' => 'private, no-store']);
    }
}
