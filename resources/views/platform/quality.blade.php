@extends('platform.layout')
@section('title','Review automatic matches')
@section('content')
<h1>Review automatic matches</h1>
<p>Independently check a sample against the original bank evidence. A confirmed error opens a support case. A review never reverses a receipt.</p>
<div class="stats">@foreach($stats as $key=>$value)<div>{{ $key }}<strong>{{ $value }}</strong></div>@endforeach</div>
@forelse($items as $item)<article class="card"><h2>Receipt #{{ $item->receipt_number }} · INR {{ number_format($item->amount,2) }}</h2>
<p>{{ $item->reference }} · Report #{{ $item->payment_report_id }} · {{ $item->decided_at }} UTC · Confidence {{ $item->confidence_score }}</p>
@if($item->correct!==null)<b>{{ $item->correct?'Checked':'Error reported' }}</b> · {{ $item->reason }}
@elseif(!$ctx->supportId && !$ctx->org->is_demo)<form method="post" action="/app/quality/{{ $item->id }}">@csrf<label>Review notes<input name="reason" maxlength="500" required></label>
<button name="correct" value="1">Verified correct</button> <button class="danger" name="correct" value="0">Report error</button></form>@endif</article>
@empty<p>No automatic matches to review.</p>@endforelse {{ $items->links() }}
@endsection
