@extends('family.layout')
@section('title','Check collection details')
@section('content')<h1>Check the collection details</h1><p>{{ $instruction }}</p>
@if($needs)<p class="case-note">Needs review · @foreach($needs as $key) {{ $key }} ({{ round($scores[$key]*100) }}%) @endforeach</p>@endif
<p>Review each suggestion. For an instruction that says “before”, enter the last day families may pay. Fill every required detail before previewing the class.</p>
<form method="post" action="/school/collections/preview">@csrf
<label>Fee purpose<input name="purpose" maxlength="50" value="{{ $fields['purpose'] }}" required></label><label>Class or exact section<input name="cohort" maxlength="20" value="{{ $fields['cohort'] }}" required></label>
<label>Amount per student (INR)<input type="number" name="amount" min=".01" step=".01" value="{{ $fields['amount'] }}" required></label>
<label>Last date to pay (inclusive)<input type="date" name="due" min="{{ now('Asia/Kolkata')->toDateString() }}" value="{{ $fields['due'] }}" required></label><button>Preview students and total</button></form>@endsection
