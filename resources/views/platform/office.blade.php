@extends('platform.layout')
@section('title','Office')
@section('content')
<h1>Office register</h1>
@if(in_array($ctx->role,['admin','staff']))
<details class="card"><summary>New {{ strtolower($ctx->label('charge')) }}</summary>
<form method="post" action="/app/office">@csrf<input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
<div class="grid"><label>{{ $ctx->label('unit') }}<select name="unit_id" required>@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->external_ref }} · {{ $u->name }}</option>@endforeach</select></label>
<label>Title<input name="title" required></label><label>Amount in INR<input type="number" min=".01" step=".01" name="amount" required></label>
<label>Due date<input type="date" name="due_date" required></label><label>Cycle<select name="cycle">@foreach(['one_time','monthly','quarterly','custom'] as $c)<option value="{{ $c }}" @selected(($ctx->options('settings')['cycle']??'')===$c)>{{ str_replace('_',' ',$c) }}</option>@endforeach</select></label></div>
<button>Create entry</button></form></details>@endif
<section class="card"><h2>Outstanding balances</h2><p>Record a reported payment for someone without portal access. Verify the bank credit before issuing a receipt.</p>
@forelse($items as $item)
<details><summary>#{{ $item->id }} · {{ $units[$item->unit_id]->name??'Inactive' }} · {{ $item->title }} · ₹{{ number_format($item->amount-$item->paid_amount,2) }} · {{ $item->status }}</summary>
<p>Due {{ $item->due_date }}</p>
@if(isset($contacts[$item->unit_id]))
<form method="post" action="/app/office/{{ $item->id }}/report">@csrf<input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
<div class="grid"><label>{{ $ctx->label('payer') }}<select name="payer_id" required>@foreach($contacts[$item->unit_id] as $payer)<option value="{{ $payer->payer_id }}">{{ $payer->name }}</option>@endforeach</select></label>
<label>Reference<input name="ref"></label><label>Reported INR<input name="amount" type="number" step=".01" min=".01" required></label><label>Payment date<input name="date" type="date" required></label></div><button>Send to review</button></form>@endif
@if($ctx->role!=='staff')<form method="post" class="row" action="/app/office/{{ $item->id }}/state">@csrf<label>Reason<input name="reason" required></label>
<button class="secondary" name="decision" value="{{ $item->status==='escalated'?'reopen':'escalate' }}">{{ $item->status==='escalated'?'Resume reminders':'Escalate' }}</button>
@if(!$item->paid_amount || (float)$item->paid_amount===0.0)<button class="danger" name="decision" value="waive">Waive balance</button>@endif</form>@endif
</details>
@empty<p>No open balances.</p>@endforelse{{ $items->links() }}</section>
@endsection
