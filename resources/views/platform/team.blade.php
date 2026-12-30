@extends('platform.layout')
@section('title','People & privacy')
@section('content')
<h1>People & privacy</h1>
@php($admin=$ctx->role==='admin' && !$ctx->supportId)
@if($admin)
<details class="card"><summary>Create a login</summary><form method="post" action="/app/team">@csrf
<div class="grid"><label>Name<input name="name" required></label><label>Verified email<input name="email" type="email" required></label><label>Password<input type="password" name="password" minlength="14" autocomplete="new-password" required></label>
<label>Role<select name="role">@foreach(['staff','accountant','viewer','payer'] as $role)<option value="{{ $role }}">{{ ucfirst($role) }}</option>@endforeach</select></label>
<label>{{ $ctx->label('payer') }} ID for payer role<input name="payer_id" type="number" min="1"></label></div>
<p>Verify the linked identity before granting access. Deliver credentials privately.</p><button>Create account</button></form></details>
@endif
<div class="card"><h2>Office access</h2>
@foreach($team as $m)<div class="row"><b>{{ $m->name }}</b> · {{ $m->email }} · {{ $m->role }}
@if($admin && $m->role!=='admin')<form method="post" action="/app/team/{{ $m->id }}" class="row">@csrf<label>Change role<select name="role">@foreach(['staff','accountant','viewer','disabled'] as $role)<option @selected($m->role===$role)>{{ $role }}</option>@endforeach</select></label><button>Update</button></form>@endif</div>@endforeach</div>
<div class="card"><h2>{{ $ctx->label('payer') }} registry</h2>
@foreach($payers as $p)
<details><summary>#{{ $p->id }} · {{ $p->name }} · {{ $p->whatsapp_opt_in?'Opted in':($p->opt_out_at?'Opted out':'Manual') }} · {{ $p->user_id?'Login active':'No login' }}</summary>
<p>{{ $p->phone }} · {{ $p->email }} · {{ $p->opt_out_at??$p->consent_given_at }}</p>
@if($admin)<form method="post" action="/app/consent" class="row">@csrf<input type="hidden" name="payer_id" value="{{ $p->id }}"><label><input type="checkbox" name="evidence"> I verified consent for this version.</label><button value="1" name="opt_in">Record consent</button><button value="0" name="opt_in" class="secondary">Opt out</button><a href="/app/privacy/{{ $p->id }}">Export</a></form>@endif</details>
@endforeach{{ $payers->links() }}</div>
@if($admin)
@php($policy=$ctx->options('compliance'))
<div class="card"><h2>Data policy</h2><form method="post" action="/app/privacy">@csrf<label>Consent text · v{{ $policy['version']??1 }}<textarea required name="consent_text">{{ $policy['consent_text']??'' }}</textarea></label>
<div class="grid"><label>Retention days<input type="number" min="1" max="3650" name="retention_days" required value="{{ $policy['retention_days']??365 }}"></label>
<label>On exit<select name="deletion_policy"><option value="retain">Retain financial records and apply schedule</option><option value="delete_on_exit" @selected(($policy['deletion_policy']??'')==='delete_on_exit')>Anonymize personal data on exit</option></select></label></div>
<button>Save policy</button></form></div>@endif
<details class="card"><summary>Recent consent changes</summary>@foreach($history as $event)<p>{{ $event->created_at }} · #{{ $event->payer_id }} · {{ $event->opt_in?'in':'out' }} · v{{ $event->version }} · {{ $event->source }}</p>@endforeach</details>
@endsection
