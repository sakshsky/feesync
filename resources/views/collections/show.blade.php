@extends('family.layout')
@section('title','Class collection')
@section('content')<p><a href="/school/collections">Collections</a> · <a href="/school/cases">Payment queue</a></p><h1>{{ $c->purpose }}</h1>
<p>Class {{ $c->cohort }} · {{ count($roster) }} students · INR {{ $c->amount_inr }} each · Due {{ $c->due_date }}</p><p><b>Expected INR {{ number_format(count($roster)*(float)$c->amount_inr,2) }}</b> · {{ $c->state }}</p>
@if($unlinked)<p class="case-note">{{ $unlinked }} students have no linked guardian. Link them in the school register for family access.</p>@endif
@if($overlap)<p class="error">{{ $overlap }} overlapping student fees for the same purpose and due date. Review the register.</p>@endif
<details @if($c->state==='Draft')open @endif><summary>Students in this collection</summary>@foreach($roster as $s)<p>{{ $s['full_name'] }} · {{ $s['student_id'] }} · {{ $s['class_section'] }}</p>@endforeach</details>
@if($c->state==='Draft')<form action="/school/collections/{{ $c->id }}/start" method="post">@csrf<button @disabled($overlap)>Start collection</button></form>
@else @foreach($totals as $group)<p>{{ str_replace('_',' ',$group->status) }} · {{ $group->students }} students · INR {{ $group->amount }}</p>@endforeach
<form action="/school/ledger.csv"><input type="hidden" name="collection" value="{{ $c->id }}"><label>Download CSV<select name="status">@foreach(['All','Paid','Awaiting confirmation','Unpaid','Overdue'] as $s)<option>{{ $s }}</option>@endforeach</select></label><label>Fee due from<input type="date" name="from"></label><label>Fee due through<input type="date" name="to"></label><button>Download class CSV</button></form>
@if($c->state==='Active')<details><summary>Close this collection</summary><form action="/school/collections/{{ $c->id }}/close" method="post">@csrf<p>Scheduled reminders stop. The ledger, receipts and statements remain available.</p><button>Close collection</button></form></details>@endif @endif @endsection
