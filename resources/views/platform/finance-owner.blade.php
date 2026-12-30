@extends('platform.layout')
@section('title','Organization billing')
@section('content')
<a href="/owner/finance?cycle={{ $cycle }}">← Portfolio economics</a>
<h1>{{ $account->org->name }}</h1>
<section class="card">
    <form class="row" method="get">
        <label>Cycle in India <input type="month" name="cycle" value="{{ $cycle }}" required></label>
        <button class="secondary">View cycle</button>
    </form>
    <h2>{{ $event?->invoice_id ?? 'Invoice preview' }} · ₹{{ number_format($metrics['fee_amount'],2) }}</h2>
    <p>{{ \App\Platform\FinanceOwner::MODELS[$event?->model ?? $metrics['model']] }} · ₹{{ number_format($event?->recovered_amount ?? $metrics['recovered_amount'],2) }} verified · {{ $event?->status ?? 'Draft' }}</p>
    <div class="row">
        <a class="btn secondary" href="/owner/finance/{{ $account->id }}/invoice.pdf?cycle={{ $cycle }}">{{ $event ? 'Download invoice PDF' : 'Preview PDF' }}</a>
        @if(!$event && !$account->org->is_demo && $account->org->billing_json && $cycle < now('Asia/Kolkata')->format('Y-m'))
            <details>
                <summary>Issue invoice</summary>
                <form method="post" action="/owner/finance/{{ $account->id }}/issue">@csrf
                    <input type="hidden" name="cycle" value="{{ $cycle }}">
                    <p>This freezes the amount and sends an office notice.</p>
                    <button>Issue ₹{{ number_format($metrics['fee_amount'],2) }}</button>
                </form>
            </details>
        @elseif($event && $event->status === 'issued')
            <details><summary>Record settlement</summary>
                <form method="post" action="/owner/finance/{{ $account->id }}/paid/{{ $event->id }}">@csrf
                    <p>Confirm receipt of the full invoice amount before proceeding.</p>
                    <button>Mark ₹{{ number_format($event->fee_amount,2) }} paid</button>
                </form>
            </details>
        @endif
    </div>
    @if(!$event)
    <p class="muted">Save terms, then select a closed month to issue an invoice. The first invoice includes setup. The active count uses the roster at issue. Demos are excluded.</p>
    @endif
</section>
<section class="card">
    <h2>Billing terms</h2>
    <p class="muted">Rates are in INR. Enter 1 for a single monthly retainer, or enter the number of contracted sections. Success pricing applies to the month's verified receipts, including partial payments.</p>
    <form method="post" action="/owner/finance/{{ $account->id }}/terms">@csrf
        <div class="grid">
            <label>Billing model
                <select name="model">
                    @foreach(\App\Platform\FinanceOwner::MODELS as $key => $value)
                    <option value="{{ $key }}" @selected(old('model',$account->org->billing_model)===$key)>{{ $value }}</option>
                    @endforeach
                </select>
            </label>
            @foreach(['per_unit'=>'Per active '.$account->label('unit'),'retainer'=>'Retainer per section','retainer_count'=>'Sections billed','success_pct'=>'Success rate (%)','setup_fee'=>'One-time setup'] as $key => $label)
            <label>{{ $label }}
                <input type="number" name="{{ $key }}" step="{{ $key === 'retainer_count' ? '1' : '0.01' }}" min="{{ $key === 'retainer_count' ? 1 : 0 }}" max="{{ $key === 'success_pct' ? 100 : ($key === 'retainer_count' ? 100000 : '99999999.99') }}" value="{{ old($key,$terms[$key]) }}" required>
            </label>
            @endforeach
        </div>
        <h3>Estimates and pilot comparison</h3>
        <p class="muted">Each successful reminder represents one manual follow-up avoided. Leave baseline blank if prior recovery is unknown.</p>
        <div class="grid">
            @foreach(['minutes_saved'=>'Minutes per follow-up','api_cost'=>'API cost per sent message','hosting_cost'=>'Monthly hosting cost','acquisition_cost'=>'Acquisition cost','baseline_pct'=>'Prior recovery (%)'] as $key => $label)
            <label>{{ $label }}
                <input type="number" name="{{ $key }}" min="0" step="{{ $key === 'minutes_saved' ? '1' : '0.01' }}" max="{{ $key === 'baseline_pct' ? 100 : ($key === 'minutes_saved' ? 1440 : '99999999.99') }}" value="{{ old($key,$terms[$key]) }}" @required($key !== 'baseline_pct')>
            </label>
            @endforeach
        </div>
        <button>Save terms</button>
    </form>
</section>
<section class="card">
    <h2>Issued invoices</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Cycle</th><th>Invoice</th><th>Recovered</th><th>Billed</th><th>Status</th></tr></thead>
        <tbody>@forelse($events as $past)
        <tr><td><a href="/owner/finance/{{ $account->id }}?cycle={{ $past->cycle }}">{{ $past->cycle }}</a></td>
            <td>{{ $past->invoice_id }}</td><td>₹{{ number_format($past->recovered_amount,2) }}</td>
            <td>₹{{ number_format($past->fee_amount,2) }}</td><td>{{ ucfirst($past->status) }}</td></tr>
        @empty<tr><td colspan="5">No invoices issued yet.</td></tr>@endforelse</tbody>
    </table></div>
    @if($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">Previous</a>@endif
    @if($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">Next</a>@endif
</section>
@endsection
