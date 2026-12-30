@extends('platform.layout')
@section('title','Organization')
@section('content')
<h1>{{ $o->org->name }}</h1><div class="row"><a href="/owner/finance/{{ $o->id }}">Billing terms and invoices</a><a href="/owner/audit?org_id={{ $o->id }}">Audit history</a></div>
<div class="stats">@foreach($stats as $k=>$value)<div>{{ $k }}<strong>{{ $value }}</strong></div>@endforeach</div>
<p class="muted">Health averages delivery rate, verification rate and the share without an open case. Empty groups count as 100%. A reported error requires investigation before it can be counted as a false match.</p>
@if($o->org->status!=='deleted')
<div class="card"><h2>Access & features</h2>
<form method="post" action="/owner/org/{{ $o->id }}">@csrf<div class="grid">
@foreach(['status'=>['setup','pilot','live','suspended','churned','deleted'],'verification_mode'=>['ADMIN','BANK_MATCH'],'billing_model'=>['PER_STUDENT','RETAINER','SUCCESS_FEE','HYBRID']] as $field=>$options)
<label>{{ ucfirst(str_replace('_',' ',$field)) }}<select name="{{ $field }}">@foreach($options as $k)<option @selected($o->org->$field===$k)>{{ $k }}</option>@endforeach</select></label>@endforeach</div>
<div class="row">@foreach(['portal','whatsapp','email','chat','api','voice'] as $k)<label><input type="checkbox" name="{{ $k }}" @checked($o->options('channels')[$k]??false)>{{ ucfirst($k) }}</label>@endforeach</div>
<p class="muted">API access allows supported provider connections. Voice is reserved for a future rollout.</p>
<label>Requests per minute for this workspace<input type="number" name="requests_per_minute" min="60" max="10000" value="{{ $o->options('settings')['requests_per_minute']??600 }}"></label>
<label><input type="checkbox" name="lock_channels" @checked($o->options('settings')['lock_channels']??false)> Only platform owners can change channels and verification mode</label>
<label><input type="checkbox" name="confirm_delete"> Confirm permanent closure if Deleted is selected. Exit policies can anonymize personal data.</label><br><button>Save changes</button></form></div>
@if(in_array($o->org->status,['pilot','setup','live']))<div class="card"><h2>Audited support</h2>
@foreach($members as $m)<form class="row" method="post" action="/owner/support/{{ $o->id }}">@csrf<input type="hidden" name="user" value="{{ $m->id }}">{{ $m->name }} · {{ $m->role }}<button class="secondary">Start support session</button></form>@endforeach</div>@endif
@endif
<section class="grid"><div class="card"><h2>Templates</h2>@forelse($templates as $t)<p>{{ $t->name }} · {{ $t->language }} · {{ $t->status }}</p>@empty No templates. @endforelse</div>
<div class="card"><h2>Delivery issues</h2>@forelse($deliveryErrors as $item)<p>{{ $item->created_at }} · {{ $item->kind }} · {{ $item->status }} · {{ $item->error_code }}</p>@empty None reported. @endforelse</div></section>
<div class="grid"><div class="card"><h2>Support & privacy</h2>@forelse($disputes as $c)<p>#{{ $c->id }} · {{ $c->kind }} · {{ $c->status }} · {{ $c->due_at }}</p>@empty No requests. @endforelse</div>
<div class="card"><h2>Consent history</h2><p>Retention · {{ $o->options('compliance')['retention_days']??365 }} days</p>@foreach($registry as $c)<p>#{{ $c->payer_id }} · v{{ $c->version }} · {{ $c->opt_in?'Opted in':'Opted out' }} · {{ $c->created_at }}</p>@endforeach</div></div>
@endsection
