<?php

namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class FinanceOwner
{
    public const MODELS = [
        'PER_STUDENT' => 'Per active unit', 'RETAINER' => 'Retainer',
        'SUCCESS_FEE' => 'Success percentage', 'HYBRID' => 'Retainer + success percentage',
    ];

    public function __construct(private Finance $finance) {}

    private function portfolio(string $cycle): array
    {
        $rows = [];
        $summary = ['active' => 0, 'invoiced' => 0, 'paid' => 0, 'recovered' => 0,
            'messages' => 0, 'units' => 0, 'mrr' => 0, 'cost' => 0, 'billed_cost' => 0];
        foreach (DB::table('organizations')->where('is_demo', false)->where('status', '!=', 'deleted')->orderBy('name')->get() as $org) {
            $account = new Org($org, 'super_admin', auth()->id());
            $event = $account->table('billing_events')->where('cycle', $cycle)->first();
            $metrics = $this->finance->metrics($account, $cycle);
            $active = in_array($org->status, ['pilot','live'], true);
            $summary['active'] += (int) $active;
            $summary['units'] += $active ? $metrics['active_units'] : 0;
            $summary['recovered'] += FinanceTerms::paise($metrics['recovered_amount']);
            $summary['messages'] += $metrics['messages'];
            $summary['cost'] += ($active || $event) ? FinanceTerms::paise($metrics['cost']) : 0;
            if ($event) {
                $summary['invoiced'] += FinanceTerms::paise($event->fee_amount);
                $summary['paid'] += $event->status === 'paid' ? FinanceTerms::paise($event->fee_amount) : 0;
                $summary['mrr'] += FinanceTerms::paise($metrics['lines']['retainer'] ?? $metrics['lines']['units'] ?? 0);
                $summary['billed_cost'] += FinanceTerms::paise($metrics['cost']);
            }
            $rows[] = compact('org', 'metrics', 'event');
        }
        return compact('summary','rows','cycle');
    }

    public function index(Request $request)
    {
        $cycle = FinanceController::cycle($request);
        Org::record(null, 'super_admin', auth()->id(), 'billing.portfolio', 'cycle', $cycle);
        return view('platform.finance-portfolio', $this->portfolio($cycle));
    }

    public function updatePdf(Request $request)
    {
        $cycle = FinanceController::cycle($request);
        $summary = $this->portfolio($cycle)['summary'];
        Org::record(null, 'super_admin', auth()->id(), 'billing.investor-export', 'cycle', $cycle);
        return FinanceController::pdf('investor-update', compact('cycle','summary'));
    }

    public function show(Request $request, int $org)
    {
        $account = Org::owner($org);
        $cycle = FinanceController::cycle($request);
        $terms = Finance::terms($account);
        $metrics = $this->finance->snapshot($account, $cycle);
        $event = $account->table('billing_events')->where('cycle', $cycle)->first();
        $events = $account->table('billing_events')->orderByDesc('cycle')->simplePaginate(24)->withQueryString();
        $account->audit('billing.view', 'cycle', $cycle);
        return view('platform.finance-owner', compact('account','cycle','terms','metrics','event','events'));
    }

    public function terms(Request $request, int $org)
    {
        $rules = ['model' => ['required', Rule::in(array_keys(self::MODELS))],
            'retainer_count' => 'required|integer|between:1,100000',
            'success_pct' => 'required|numeric|decimal:0,2|between:0,100',
            'baseline_pct' => 'nullable|numeric|decimal:0,2|between:0,100',
            'minutes_saved' => 'required|integer|between:0,1440'];
        foreach (['per_unit', 'retainer', 'setup_fee', 'api_cost', 'hosting_cost', 'acquisition_cost'] as $key) {
            $rules[$key] = 'required|numeric|decimal:0,2|between:0,99999999.99';
        }
        $terms = $request->validate($rules);
        $model = $terms['model'];
        unset($terms['model']);
        foreach (['per_unit', 'retainer', 'success_pct', 'setup_fee', 'api_cost', 'hosting_cost', 'acquisition_cost'] as $key) {
            $terms[$key] = number_format((float) $terms[$key], 2, '.', '');
        }
        DB::transaction(function () use ($org, $model, $terms) {
            $before = DB::table('organizations')->where('id', $org)->lockForUpdate()->firstOrFail();
            abort_if($before->status === 'deleted', 404);
            $account = new Org($before, 'super_admin', auth()->id());
            $old = ['model' => $before->billing_model, 'terms' => $account->options('billing')];
            DB::table('organizations')->where('id', $org)->update([
                'billing_model' => $model, 'billing_json' => json_encode($terms, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            $account->audit('billing.terms', 'organization', $org, $old, compact('model','terms'));
        }, 3);
        return back()->with('status', 'Billing terms saved. Issued invoices keep their original amounts.');
    }

    public function issue(Request $request, int $org)
    {
        $account = Org::owner($org);
        abort_if($account->org->status === 'deleted' || $account->org->is_demo, 403);
        $cycle = FinanceController::cycle($request);
        $event = $this->finance->invoice($account, $cycle);
        return redirect('/owner/finance/'.$org.'?cycle='.$cycle)->with('status', 'Invoice '.$event->invoice_id.' is ready.');
    }

    public function paid(int $org, int $event)
    {
        $this->finance->markPaid(Org::owner($org), $event);
        return back()->with('status', 'Payment recorded.');
    }

    public function download(Request $request, int $org)
    {
        return FinanceController::invoicePdf(Org::owner($org), FinanceController::cycle($request), true);
    }
}
