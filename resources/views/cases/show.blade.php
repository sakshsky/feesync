@extends('family.layout')
@section('title','Payment case')
@section('content')
<p><a href="/">My fee book</a></p><h1>Payment report #{{ $item->id }}</h1>
@if($selected)<h2>{{ $selected->full_name }} · {{ $selected->fee_period }}</h2>@endif
@if($item->state==='Paid')<p>Payment confirmed.</p><a href="/receipts/{{ $item->invoice_id }}">Download fee receipt</a>
@elseif($item->state==='Duplicate')<p>The office has already received a report for this transfer. Check your fee book for the status of this fee.</p>
@else<p>Your report is with the office. You don’t need to pay again while it is checked.</p>
@if(!$item->invoice_id)<form method="post" action="/family/cases/{{ $item->id }}/choose">@csrf
<label>Which child and fee was this payment for?<select required name="fee_id"><option value="">Choose a fee</option>
@foreach($fees as $f)<option value="{{ $f->invoice_id }}">{{ $f->full_name }} · {{ $f->class_section }} · {{ $f->fee_period }} · INR {{ $f->amount_due }} · #{{ $f->invoice_id }}</option>@endforeach
</select></label><button>Use this fee</button></form><p>You can return later. The office can already see this unassigned case.</p>@endif
@if($item->question)<form method="post" action="/family/cases/{{ $item->id }}/reply">@csrf<p>{{ $item->question }}</p><label>Your reply<textarea name="answer" maxlength="500" required></textarea></label><button>Reply to school</button></form>@endif
@if($item->state==='Missing reference' || $item->state==='Query')<p><a href="/family/report?case={{ $item->id }}">Choose a clearer screenshot for this case</a></p>@endif
@endif
@endsection
