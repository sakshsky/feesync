@extends('platform.layout')
@section('title','Access')
@section('content')
<div class="narrow card">
@if($page==='verify')
<h2>Verify your sign-in</h2><p>Enter the eight-digit code sent to your owner email. It expires in five minutes.</p>
<form action="/verify" method="post">@csrf<label>Email code<input name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}"></label><button>Verify code</button></form>
@elseif($page==='signup')
<h2>Start a pilot</h2><p>Create your workspace and first administrator.</p>
<form method="post" action="/signup">@csrf @include('platform.provision')<button>Create workspace</button></form>
@else
<h2>Welcome back</h2><p>Sign in to your FeeSync workspace.</p>
<form method="post" action="/access">@csrf<label>Email<input type="email" name="email" required autocomplete="username"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button>Sign in</button></form>
<p class="muted">Using the original portal? <a href="/login">Family login</a> · <a href="/school/login">Office login</a></p>
@if(config('platform.demo'))<form action="/demo" method="post">@csrf<button class="secondary">Explore a demo</button></form>@endif
@endif
</div>@endsection
