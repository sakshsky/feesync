@extends('family.layout')
@section('title','Family fees')
@section('content')
<h1>Family fees</h1><p class="meta">Signed in as {{ auth()->user()->email }}</p>
<p><a href="/family/report">Report a payment</a></p>
@if($cases->isNotEmpty())<section><h2>My payment reports</h2>@foreach($cases as $c)<p><a href="/family/cases/{{ $c->id }}">Case #{{ $c->id }}</a> · {{ $c->state==='Query'?'School needs a reply':$c->state }} @if(!$c->invoice_id && $c->state!=='Duplicate') · Choose child and fee @endif</p>@endforeach
@include('office.pager',['items'=>$cases])</section>@endif
<form action="/family/statement.pdf"><details><summary>Download family fee statement</summary><label>Child<select name="child"><option value="">All linked children</option>@foreach($family as $child)<option value="{{ $child->student_id }}">{{ $child->full_name }}</option>@endforeach</select></label><label>Fees due from<input type="date" name="from"></label><label>Through<input type="date" name="to"></label><button>Download PDF statement</button></details></form>
@if($family->isNotEmpty())
<section><h2>My children</h2>
@foreach($family as $child)<p><a href="{{ url('/').'?'.http_build_query(['child'=>$child->student_id]).'#invoices' }}">{{ $child->full_name }} · {{ $child->class_section }}</a>
 · Due ₹{{ $balances->get($child->student_id)->payable ?? '0.00' }}
@if((float)($balances->get($child->student_id)->awaiting ?? 0)>0) · Awaiting verification ₹{{ $balances[$child->student_id]->awaiting }} @endif</p>@endforeach
</section>@endif
<section><h2>Notifications</h2>
@forelse($inbox['messages'] as $notice)
<article><h3>{{ $notice->subject }}</h3><small>{{ substr($notice->created_at, 0, 10) }} · {{ $notice->read_at ? 'Read' : 'Unread' }}</small>
@if(isset($notice->reply_url))<p>{{ $notice->student }} · Invoice #{{ $notice->invoice_id }}</p><p class="lines">{{ $notice->body }}</p><a href="{{ $notice->reply_url }}">Reply to the school</a>
@elseif($notice->invoice_id)<p><a href="/family/report/{{ $notice->invoice_id }}">Open this fee</a> · {{ $notice->student }} · ₹{{ $notice->amount_inr }} due {{ $notice->due_date }} · Invoice #{{ $notice->invoice_id }}</p>
@else<p class="lines">{{ $notice->body }}</p>@endif
@unless($notice->read_at)<form method="post" action="/messages/{{ $notice->message_id }}/read">@csrf<button>Mark as read</button></form>@endunless
</article>
@empty<p>No school messages.</p>@endforelse
@if($inbox['next_before_message_id'])<a href="?before_message_id={{ $inbox['next_before_message_id'] }}">Older messages</a>@endif
</section>
<section>@include('family.instructions')</section>
<h2 id="invoices">Invoices</h2>
@if(count($family)>1)<form method="get" action="/">
<label>Choose a child<select name="child"><option value="">All my children</option>
@foreach($family as $child)<option value="{{ $child->student_id }}" @selected($selected===$child->student_id)>{{ $child->full_name }} · {{ $child->class_section }} · {{ $child->student_id }}</option>@endforeach
</select></label><button>Show fees</button></form>@endif
@forelse($invoices as $invoice)
<article>
    <h3>{{ $invoice->full_name }} · ₹{{ $invoice->amount_due }}</h3>
    <p>Invoice #{{ $invoice->invoice_id }} · {{ $invoice->fee_period }} · Due {{ $invoice->due_date }}</p>
    @if($invoice->status === 'Verification_Pending')
    <p class="case-note"><strong>Payment reported · awaiting school confirmation</strong><br>You do not need to pay this invoice again while the school checks it.</p>
    @else<p><strong>{{ $invoice->status === 'Pending' ? 'Payment due' : $invoice->status }}</strong></p>@endif
    @if($invoice->status==='Paid' && $invoice->receipt_url==='/receipts/'.$invoice->invoice_id)<p><a href="/receipts/{{ $invoice->invoice_id }}">Download receipt REC-{{ $invoice->invoice_id }} (PDF)</a></p>@endif
    @if($invoice->status==='Pending')<a href="/family/report/{{ $invoice->invoice_id }}">Pay or report this fee</a>@endif
</article>
@empty
<p>No invoices are linked to this parent account.</p>
@endforelse
@if($invoices->previousPageUrl())<a href="{{ $invoices->previousPageUrl() }}">Newer invoices</a>@endif
@if($invoices->nextPageUrl())<a href="{{ $invoices->nextPageUrl() }}">Older invoices</a>@endif
@if(config('whatsapp.enabled')) @include('office.whatsapp') @endif

@endsection
