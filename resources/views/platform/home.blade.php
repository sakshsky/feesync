@extends('platform.layout')
@section('title','Overview')
@section('content')
<h1>{{ $mine?'My payments':'Collection overview' }}</h1>
<div class="stats"><div>Received <strong>₹{{ number_format($received,2) }}</strong></div><div>Outstanding <strong>₹{{ number_format($total-$received,2) }}</strong></div><div>Recovery <strong>{{ $total?round(100*$received/$total,1):0 }}%</strong></div><div>Overdue cases <strong>{{ $overdue }}</strong></div></div>
@if($ctx->org->status==='setup' && $ctx->role==='admin')<div class="notice"><a href="/app/setup">Continue setup</a> · Step {{ $ctx->org->setup_step }} of 7</div>@endif
<section class="card"><h2>{{ $ctx->label('charge') }} ledger</h2>
<div class="table-wrap"><table><thead><tr><th>{{ $ctx->label('unit') }}</th><th>Title</th><th>Due</th><th>Amount</th><th>Balance</th><th>Status</th></tr></thead><tbody>
@forelse($charges as $c)<tr><td>{{ $units[$c->unit_id]->name }}</td><td>#{{ $c->id }} · {{ $c->title }}</td><td>{{ $c->due_date }}</td><td>₹{{ number_format($c->amount,2) }}</td><td>₹{{ number_format($c->status==='waived'?0:$c->amount-$c->paid_amount,2) }}</td><td><span class="badge">{{ $c->status }}</span> @if($mine && !$c->legacy_invoice_id && !in_array($c->status,['paid','waived']))<a href="/app/report/{{ $c->id }}">Pay or report</a>@endif</td></tr>
@empty<tr><td colspan="6">No records yet.</td></tr>@endforelse</tbody></table></div>{{ $charges->links() }}</section>
<section class="card"><h2>Payment reports</h2>
@forelse($reports as $p)
@php($ocr=json_decode($p->ocr_json??'{}',true))
<details><summary>#{{ $p->id }} · {{ $units[$p->unit_id]->name ?? 'Unassigned' }} · {{ $p->reported_amount?'₹'.number_format($p->reported_amount,2):'Check amount' }} &nbsp; <span class="badge {{ $p->status==='conflict'?'warn':'' }}">{{ $p->status }}</span></summary>
<p>{{ $ctx->label('charge') }} #{{ $p->charge_id }} · {{ $p->submitted_via }} · {{ $p->reported_date??'Unknown date' }} · {{ $p->reported_ref??'Missing reference' }}</p>
@if($p->rejection_reason)<p>{{ $p->rejection_reason }}</p>@endif
@if(isset($receipts[$p->id]))<a class="btn" href="/app/receipt/{{ $receipts[$p->id]->id }}">Receipt #{{ $receipts[$p->id]->receipt_number }} · PDF</a>
@elseif(in_array($ctx->role,['admin','accountant']) && $p->status!=='rejected')
@php($scores=(array)($ocr['confidence']??[]))
<p class="{{ !$scores || min($scores)<0.9?'notice warn':'muted' }}">OCR confidence · {{ $scores?implode(' / ',array_map(fn($s)=>round((float)$s*100).'%', $scores)):'Manual check required' }} · Payee {{ $ocr['payee']??'unreadable' }} · {{ $ocr['time']??'' }}</p>
<form action="/app/reports/{{ $p->id }}" method="post">@csrf
<div class="grid"><label>Bank reference<input name="reference" value="{{ $p->reported_ref }}"></label><label>Credited INR<input name="amount" type="number" step=".01" min=".01" value="{{ $p->reported_amount }}"></label>
<label>Reason for rejection or override<input name="reason"></label></div>
<label><input type="checkbox" name="checked" value="1"> I checked the actual bank credit and competing claims.</label>
<button name="action" value="approve">Confirm credit</button> <button class="danger" name="action" value="reject">Reject</button></form>
@endif</details>
@empty<p class="muted">No payment reports yet.</p>@endforelse
{{ $reports->links() }}</section>
<div class="card"><h2>Inbox</h2>@forelse($alerts as $a)<p><small>{{ $a->created_at }}</small> &nbsp; {{ $a->message }}</p>@empty No updates yet. @endforelse</div>
@if($mine && !$ctx->org->is_demo && $ctx->org->slug!=='legacy-school')<div class="card"><h2>Preferences</h2><p>{{ $ctx->options('compliance')['consent_text']??'' }}</p>
<form action="/app/consent" method="post" class="row">@csrf<button name="opt_in" value="1">Opt in</button><button class="secondary" name="opt_in" value="0">Stop WhatsApp</button><a href="/app/privacy/{{ $ctx->payerId }}">Export my data</a></form></div>@endif
@if(!$mine && in_array($ctx->role,['staff','admin']) && !$ctx->org->is_demo && $ctx->org->slug!=='legacy-school')<div class="card">@include('platform.import')</div>@endif
@endsection
