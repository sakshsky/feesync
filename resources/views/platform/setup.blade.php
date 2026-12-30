@extends('platform.layout')
@section('title','Setup')
@section('content')
<h1>Set up {{ $ctx->org->name }}</h1>
<nav class="tabs">@foreach(\App\Platform\Setup::STEPS as $i=>$name)
@if($i+1<=$ctx->org->setup_step)<a class="{{ $i+1===$step?'badge':'' }}" href="/app/setup?step={{ $i+1 }}">{{ $i+1 }}. {{ $name }}</a>@else<span class="muted">{{ $i+1 }}. {{ $name }}</span>@endif
@endforeach</nav>
@php($pay=$ctx->options('payment_details'))
<div class="card">
@if($step===5)@include('platform.import')<p>{{ $ctx->table('charges')->count() }} ledger entries saved.</p>@endif
<form method="post" action="/app/setup/{{ $step }}">@csrf
@if($step===1)
<h2>Organization details</h2><div class="grid"><label>Name<input required name="name" value="{{ $ctx->org->name }}"></label>
<label>Preset<select name="type">@foreach(\App\Platform\Org::PRESETS as $k=>$item)<option value="{{ $k }}" @selected($ctx->org->type===$k)>{{ ucfirst($k) }} · {{ implode(' / ',array_slice($item,0,3)) }}</option>@endforeach</select></label></div>
@elseif($step===2)
<h2>What words do you use?</h2><div class="grid">@foreach(['unit','payer','charge'] as $key)<label>{{ ucfirst($key) }} label<input required name="{{ $key }}" value="{{ $ctx->label($key) }}"></label>@endforeach
<label>Default cycle<select name="cycle">@foreach(['one_time','monthly','quarterly','custom'] as $cycle)<option @selected(($ctx->options('settings')['cycle']??'')===$cycle) value="{{ $cycle }}">{{ ucfirst(str_replace('_',' ',$cycle)) }}</option>@endforeach</select></label></div>
@elseif($step===3)
<h2>Where should payments go?</h2><p>Check the destination before sharing it. Money goes directly to this account.</p>
<label>UPI ID<input name="upi" value="{{ $pay['upi']??'' }}"></label><label>Payment QR link · HTTPS<input name="qr" type="url" value="{{ $pay['qr']??'' }}"></label><label>Bank details<textarea name="bank">{{ $pay['bank']??'' }}</textarea></label>
@elseif($step===4)
<h2>Communication & verification</h2>
@if($ctx->options('settings')['lock_channels']??false)<p>Channel and verification settings are managed by the platform owner.</p><fieldset disabled>@endif
@foreach(['portal'=>'Payer portal','whatsapp'=>'WhatsApp Cloud API','email'=>'Email notifications'] as $key=>$title)<label><input type="checkbox" name="{{ $key }}" value="1" @checked($ctx->options('channels')[$key]??false)>{{ $title }}</label>@endforeach
<label>Verification<select name="verification_mode"><option value="ADMIN">Accountant checks every credit</option><option value="BANK_MATCH" @selected($ctx->org->verification_mode==='BANK_MATCH')>Bank matching with an exception queue</option></select></label>
@if($ctx->options('settings')['lock_channels']??false)</fieldset>@endif
@elseif($step===6)
<h2>Prepare WhatsApp templates</h2>
@foreach(\App\Platform\ChatService::defaults($ctx) as $k=>$example)<p><b>{{ ucfirst(str_replace('_',' ',$k)) }}</b> · {{ $example }}</p>@endforeach
<p>Continue to save missing drafts. <a href="/app/chat">Manage languages and submit for approval</a>.</p>
@elseif($step===7)
<h2>Launch review</h2><p>{{ $ctx->org->name }} · {{ $ctx->table('billable_units')->count() }} records · {{ $ctx->org->verification_mode }} · {{ implode(', ',array_keys(array_filter($ctx->options('channels')))) }}</p>
<p>Confirm the account details, invite your team and check delivery using an authorized test contact. <a href="/app/team">People & privacy</a> · <a href="/app/chat">Template approvals</a></p>
<label>Stage<select name="status"><option value="pilot">Pilot</option><option value="live" @selected($ctx->org->status==='live')>Live</option></select></label>
@endif
<button>{{ $step===7?'Activate workspace':'Save and continue' }}</button>
</form></div>@endsection
