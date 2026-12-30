@extends('platform.layout')
@section('title','Support')
@section('content')
<h1>Support cases</h1>
@if($ctx->role!=='viewer')<div class="card"><form method="post" action="/app/cases">@csrf<div class="grid"><label>Reason<select name="kind">@foreach(['complaint','dispute','escalation','export','deletion','false_confirmation'] as $kind)<option value="{{ $kind }}">{{ ucfirst(str_replace('_',' ',$kind)) }}</option>@endforeach</select></label>
@if(!$ctx->payerId)<label>{{ $ctx->label('payer') }} ID if relevant<input type="number" name="payer_id"></label>@endif</div>
<label>Details<textarea name="details" required maxlength="800"></textarea></label><button>Open case</button></form></div>@endif
@forelse($cases as $c)<article class="card">
<h2>#{{ $c->id }} · {{ ucfirst($c->kind) }} <span class="badge">{{ $c->status }}</span></h2>
<p>{{ $c->details }}</p><p class="muted">Due by {{ $c->due_at }} UTC @if($c->due_at<now() && $c->status!=='resolved')<b class="badge warn">Overdue</b>@endif @if(!$ctx->payerId) · Payer #{{ $c->payer_id }} · Owner #{{ $c->owner_id }}@endif</p>
@if($c->resolution)<p>{{ $c->resolution }}</p>@endif
@if($c->status!=='resolved' && in_array($ctx->role,['admin','accountant','staff']))
<form method="post" action="/app/cases/{{ $c->id }}">@csrf<div class="grid"><label>Owner<select name="owner_id">@foreach($owners as $owner)<option value="{{ $owner->user_id }}" @selected($c->owner_id===$owner->user_id)>{{ $owner->name }}</option>@endforeach</select></label><label>Resolution<input name="resolution"></label></div>
@if($c->kind==='deletion' && $ctx->role==='admin' && !$ctx->supportId)<label><input type="checkbox" name="erase"> I verified authorization. Resolving with ERASE schedules permanent anonymization.</label>@endif
<button name="status" value="assigned" class="secondary">Assign</button> <button name="status" value="resolved">Resolve</button></form>@endif
</article>@empty<p>No cases yet.</p>@endforelse {{ $cases->links() }}
@endsection
