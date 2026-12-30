@extends('platform.layout')
@section('title','Portfolio economics')
@section('content')
<div class="row">
    <h1>Portfolio economics</h1>
    <form class="row" method="get"><label>Cycle in India <input type="month" name="cycle" value="{{ $cycle }}" required></label><button class="secondary">View cycle</button></form>
    <a class="btn" href="/owner/finance/update.pdf?cycle={{ $cycle }}">Investor update PDF</a>
</div>
<div class="grid">
@foreach(['invoiced'=>'Invoices issued','paid'=>'Paid invoices','mrr'=>'Recurring base billed','recovered'=>'Verified receipts','cost'=>'Estimated service cost'] as $key=>$title)
    <section class="card"><span class="muted">{{ $title }}</span><h2>₹{{ number_format($summary[$key]/100,2) }}</h2></section>
@endforeach
</div>
<section class="card">
    <h2>Organizations</h2>
    <p class="muted">Amounts are in INR. Totals exclude demos. The recurring base includes billed retainers and active-unit revenue. Cost includes active and invoiced accounts. Forecasts use the current terms and active roster.</p>
    <div class="table-wrap"><table>
        <thead><tr><th>Organization</th><th>Invoice</th><th>Recovered</th><th>Revenue</th><th>Cost</th><th>Gross profit</th><th>Margin</th><th>Payback</th></tr></thead>
        <tbody>@forelse($rows as $row)
        @php($m = $row['metrics'])
        <tr><td><a href="/owner/finance/{{ $row['org']->id }}?cycle={{ $cycle }}">{{ $row['org']->name }}</a></td>
            <td>{{ $row['event']?->status ?? ($row['org']->billing_json ? 'Forecast' : 'Set terms') }}</td>
            @foreach(['recovered_amount','fee_amount','cost','margin'] as $key)<td>{{ number_format($m[$key],2) }}</td>@endforeach
            <td>{{ $m['margin_pct'] === null ? '—' : $m['margin_pct'].'%' }}</td><td>{{ $m['payback_months'] === null ? '—' : $m['payback_months'].' mo' }}</td></tr>
        @empty<tr><td colspan="8">No customer organizations yet.</td></tr>@endforelse</tbody>
    </table></div>
    <p class="muted">Payback divides acquisition cost by estimated monthly gross profit excluding setup. A dash indicates no positive monthly contribution.</p>
</section>
@endsection
