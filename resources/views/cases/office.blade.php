@extends('family.layout')
@section('title','Office payment queue')
@section('content')
<p><a href="/school">School office</a> · <a href="/school/collections">Collections and CSV</a></p><h1>Payment cases</h1>
<p id="payment-alert" role="status" data-count="{{ $summary->pending }}" data-latest="{{ $summary->latest??0 }}" data-replies="{{ $summary->replies }}"></p><a id="refresh-payments" href="{{ request()->fullUrl() }}" hidden>Show updated cases</a><script defer src="/assets/payment-alerts.js"></script>
<form method="get"><label>Student, case number or bank reference<input name="q" value="{{ request('q') }}"></label>
<label>Show<select name="state">@foreach(['Open','Review','Query','Unattributed','Missing reference','Conflict','Follow up','Paid','Duplicate','All'] as $s)<option @selected($state===$s)>{{ $s }}</option>@endforeach</select></label><button>Filter cases</button></form>
<p>{{ $cases->total() }} matching cases · oldest first</p>
@foreach($cases as $c)<article><h2>#{{ $c->id }} · {{ $c->full_name ?? 'Child selection needed' }}</h2><p>{{ $c->fee_period }} · {{ $c->state }} @if($c->escalated_at) · Office follow-up due @endif</p>
@if(isset($c->office_due))<p>Office follow-up by end of {{ $c->office_due }} (India).</p>@endif
@if($c->flag)<p class="case-note">{{ $c->flag }}</p>@endif
<p>Fee due INR {{ $c->amount_due ?? '—' }} · Reported INR {{ $c->amount_inr ?? 'unknown' }} · Reference {{ $c->transaction_reference ?? 'unknown' }}</p>
<p>Printed {{ $c->printed_date ?? 'date unknown' }} {{ $c->printed_time ?? 'time unknown' }} · Payee {{ $c->payee ?? 'unknown' }} · Received {{ $c->created_at }} (app time)</p>
@foreach((json_decode($c->confidence,true) ?: []) as $field=>$score) @if($score < config('fees.high'))<span>{{ str_replace('_',' ',$field) }} · check field ({{ round($score*100) }}%) </span>@endif @endforeach
<details><summary>Case history</summary>@foreach($history->get($c->id,collect()) as $entry)<p>{{ $entry->created_at }} · {{ $entry->action }} · {{ $entry->detail }}</p>@endforeach</details>
@if(!in_array($c->state,['Paid','Duplicate']))
@if(isset($choices[$c->id]))<form method="post" action="/school/cases/{{ $c->id }}/choose">@csrf<label>Family-confirmed fee<select name="fee_id" required><option value="">Choose</option>@foreach($choices[$c->id] as $f)<option value="{{ $f->invoice_id }}">{{ $f->full_name }} · {{ $f->fee_period }} · INR {{ $f->amount_due }}</option>@endforeach</select></label><button>Assign fee</button></form>@endif
@if($c->invoice_id)<details><summary>Verify bank credit and approve</summary><form action="/school/cases/{{ $c->id }}/approve" method="post">@csrf
<label>Verified bank reference<input name="reference" value="{{ $c->transaction_reference }}" required pattern="[0-9]{12}"></label><label>Verified amount (INR)<input name="amount" type="number" step=".01" min=".01" value="{{ $c->amount_inr }}" required></label><label>Bank transaction date<input type="date" name="bank_date" required value="{{ $c->printed_date }}"></label>
<label>Reason for correction or conflict resolution<textarea name="reason" maxlength="500"></textarea></label><label><input style="width:auto" name="checked" value="1" type="checkbox" required> I checked the deposit in the school account.</label><button>Confirm fee received</button></form></details>@endif
@if($c->parent_id)<details><summary>Ask the family</summary><form action="/school/cases/{{ $c->id }}/ask" method="post">@csrf<label>Question<textarea name="question" maxlength="500" required></textarea></label><button>Send question</button></form></details>@endif
<details><summary>Resolve duplicate</summary><form action="/school/cases/{{ $c->id }}/duplicate" method="post">@csrf<label>Settled case number<input name="target" type="number" min="1" required></label><label>Reason<input name="reason" required maxlength="500"></label><button>Link duplicate</button></form></details>
@endif</article>@endforeach
@include('office.pager',['items'=>$cases])
@endsection
