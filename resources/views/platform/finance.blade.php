@extends('platform.layout')
@section('title', 'Recovery & billing')
@section('content')
<div class="row">
    <h1>Recovery &amp; billing</h1>
    <form class="row" method="get" action="/app/finance">
        <label>Cycle in India <input type="month" name="cycle" value="{{ $cycle }}" required></label>
        <button class="secondary">View cycle</button>
    </form>
</div>
<div class="grid">
    <section class="card">
        <span class="muted">Recovery by due date</span>
        <h2>{{ $metrics['recovery_pct'] === null ? '—' : $metrics['recovery_pct'].'%' }}</h2>
        <p>₹{{ number_format($metrics['cleared'],2) }} of ₹{{ number_format($metrics['assessed'],2) }}</p>
        @if($metrics['baseline_pct'] !== null)
            <small>Baseline {{ $metrics['baseline_pct'] }}% @if($metrics['recovery_pct'] !== null) · {{ sprintf('%+.2f', $metrics['recovery_pct'] - $metrics['baseline_pct']) }} points @endif</small>
        @endif
    </section>
    <section class="card">
        <span class="muted">Verified this month</span>
        <h2>₹{{ number_format($metrics['recovered_amount'], 2) }}</h2>
        <p>Includes late and partial receipts.</p>
    </section>
    <section class="card">
        <span class="muted">Average time to full payment</span>
        <h2>{{ $metrics['days_to_payment'] === null ? '—' : $metrics['days_to_payment'].' days' }}</h2>
        <p>From cycle start to final verification.</p>
    </section>
    <section class="card">
        <span class="muted">Estimated time saved</span>
        <h2>{{ $metrics['hours_saved'] }} h</h2>
        <p>{{ $metrics['reminders'] }} follow-ups × {{ $metrics['minutes_saved'] }} minutes</p>
    </section>
</div>
<section class="card">
    <h2>{{ $ctx->label('charge') }} by due month</h2>
    <p class="muted">Recovery and counts reflect current balances for each due month. Contacted counts distinct WhatsApp recipients reached during that month. Amounts are in INR.</p>
    <div class="table-wrap"><table>
        <thead><tr><th>Due month</th><th>Contacted</th><th>Paid</th><th>Partial</th><th>Pending</th><th>Escalated</th><th>Recovery</th></tr></thead>
        <tbody>@foreach($history as $item)
        <tr>
            <td><a href="/app/finance?cycle={{ $item['cycle'] }}">{{ \App\Platform\Finance::month($item['cycle'])->format('M Y') }}</a></td>
            @foreach(['contacted','paid','partial','pending','escalated'] as $key)<td>{{ $item[$key] }}</td>@endforeach
            <td>{{ $item['recovery_pct'] === null ? '—' : $item['recovery_pct'].'%' }}</td>
        </tr>
        @endforeach</tbody>
    </table></div>
    @if(in_array($ctx->role, ['admin','accountant'], true))
    <p class="row">
        <a class="btn" href="/app/finance/pilot.pdf?cycle={{ $cycle }}">Pilot report PDF</a>
        <a class="btn secondary" href="/app/finance/case-study.pdf?cycle={{ $cycle }}">Case study PDF</a>
        @if($event)
            <a class="btn secondary" href="/app/finance/invoice.pdf?cycle={{ $cycle }}">Invoice {{ $event->invoice_id }} · ₹{{ number_format($event->fee_amount,2) }} · {{ $event->status }}</a>
        @endif
    </p>
    @endif
</section>
<section class="card">
    <h2>Arrears carried into {{ $cycle }}</h2>
    <p class="muted">These opening balances point to the original entries. Record payments against the original entry to avoid counting them twice.</p>
    <div class="table-wrap"><table>
        <thead><tr><th>Original entry</th><th>{{ $ctx->label('charge') }}</th><th>Opening balance</th></tr></thead>
        <tbody>@forelse($arrears as $row)
        <tr><td>#{{ $row->parent_charge_id }}</td><td>{{ $row->title }}</td><td>{{ $row->currency }} {{ number_format($row->amount,2) }}</td></tr>
        @empty<tr><td colspan="3">No carry-forward lines for this month.</td></tr>@endforelse</tbody>
    </table></div>
    @if($arrears->previousPageUrl())<a href="{{ $arrears->previousPageUrl() }}">Previous</a>@endif
    @if($arrears->nextPageUrl())<a href="{{ $arrears->nextPageUrl() }}">Next</a>@endif
</section>
<section class="card">
    <h2>Recurring schedule</h2>
    <p class="muted">Entries for active records follow the original due day, or the last day of shorter months. Stopping a series keeps all previously issued entries.</p>
    @if($ctx->role === 'admin' && $ctx->org->slug !== 'legacy-school' && in_array($ctx->org->status,['pilot','live'],true))
        <form method="post" action="/app/finance/generate">@csrf
            <button class="secondary">Generate entries for {{ now('Asia/Kolkata')->format('F Y') }}</button>
        </form>
    @endif
    <div class="table-wrap"><table><thead><tr><th>Original</th><th>{{ $ctx->label('charge') }}</th><th>Start</th><th>Frequency</th><th>Amount</th><th></th></tr></thead>
        <tbody>@forelse($series as $row)
        <tr><td>#{{ $row->id }}</td><td>{{ $row->title }}</td><td>{{ $row->due_date }}</td><td>{{ ucfirst($row->cycle) }}</td><td>{{ $row->currency }} {{ number_format($row->amount,2) }}</td>
            <td>@if($ctx->role === 'admin' && $ctx->org->slug !== 'legacy-school')
                <details><summary>Stop series</summary><form method="post" action="/app/finance/stop/{{ $row->id }}">@csrf<button class="danger">Stop future entries</button></form></details>
            @endif</td></tr>
        @empty<tr><td colspan="6">No recurring schedule yet.</td></tr>@endforelse</tbody>
    </table></div>
    @if($series->previousPageUrl())<a href="{{ $series->previousPageUrl() }}">Previous</a>@endif
    @if($series->nextPageUrl())<a href="{{ $series->nextPageUrl() }}">Next</a>@endif
</section>
@endsection
