@extends('family.layout')
@section('title','Fee collections')
@section('content')
<p><a href="/school">School office</a> · <a href="/school/cases">Payment queue</a> · <a href="/school/ledger.csv">Full school register (CSV)</a></p>
<h1>Class collections</h1><section><form action="/school/collections/parse" method="post">@csrf<label>What should the school collect?<textarea name="instruction" required maxlength="500" placeholder="Collect INR 1500 from Class 4 for the science trip by 15 January 2027"></textarea></label><button>Prepare collection</button></form></section>
@forelse($collections as $c)<p><a href="/school/collections/{{ $c->id }}">{{ $c->purpose }} · Class {{ $c->cohort }}</a> · {{ $c->due_date }} · {{ $c->state }}</p>@empty<p>No class collections have been issued.</p>@endforelse
@include('office.pager',['items'=>$collections])@endsection
