<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title','Workspace') · FeeSync</title><link rel="stylesheet" href="/assets/platform.css">@stack('styles')</head>
<body><header class="bar"><div class="row shell">
<a class="brand" href="{{ isset($ctx)?'/app':(auth()->user()?->feesync_role==='super_admin'?'/owner':'/') }}"><i aria-hidden="true"></i>FeeSync</a>
@if(isset($ctx))<strong>{{ $ctx->org->name }}</strong><span class="badge">{{ ucfirst($ctx->role) }}</span>
@elseif(auth()->user()?->feesync_role==='super_admin')<span class="badge">Platform owner</span>@endif
@if(auth()->check())<form method="post" action="/logout" class="end">@csrf<button class="secondary">Sign out</button></form>@else<a class="end" href="/">Back to site</a>@endif
</div></header>
<main class="shell">
@if(config('platform.preview'))<div class="notice warn">Local preview · Use example data only. Email and external services are off.</div>@endif
@if(isset($ctx))
@if($ctx->supportId)<form class="notice row" method="post" action="/owner/exit">@csrf <b>Audited support session · Acting as {{ $ctx->role }}</b><button>End session</button></form>@endif
@if($ctx->org->is_demo)<form class="notice row" method="post" action="/demo">@csrf Example data only. External messages are off.<button>Reset demo</button></form>@endif
@if($ctx->org->slug==='legacy-school')<div class="notice">This is a read-only copy. <a href="{{ $ctx->role==='payer'?'/login':'/school' }}">Open the original portal</a> to make changes.</div>@endif
<nav class="tabs"><a href="/app">Overview</a>
@if($ctx->role==='payer')<a href="/app/finance/statement">Statement PDF</a>
@else
@if($ctx->org->verification_mode==='BANK_MATCH' && in_array($ctx->role,['admin','accountant']))<a href="/app/bank">Bank matching</a>@endif
<a href="/app/finance">Analytics & billing</a>
@if($ctx->org->slug!=='legacy-school' && in_array($ctx->role,['admin','staff','accountant']))<a href="/app/office">Office register</a>@endif
@if(!$ctx->supportId && !$ctx->org->is_demo && $ctx->org->slug!=='legacy-school' && in_array($ctx->role,['admin','accountant']) && in_array($ctx->org->status,['pilot','live']))
<a href="/app/accounting">Accounting</a>
@if($ctx->org->verification_mode==='BANK_MATCH')<a href="/app/quality">Match reviews</a>@endif
@endif
@if(!$ctx->org->is_demo && $ctx->org->slug!=='legacy-school')
@unless(config('platform.preview'))<a href="/app/chat">WhatsApp</a>@endunless
@if(in_array($ctx->role,['admin','staff']))<a href="/app/team">People & privacy</a>@endif
@if($ctx->role==='admin')<a href="/app/setup">Setup</a>@endif
@endif
@endif
<a href="/app/cases">Support</a></nav>
@elseif(auth()->user()?->feesync_role==='super_admin')
<nav class="tabs"><a href="/owner">Platform</a><a href="/owner/finance">Revenue</a><a href="/owner/referrals">Partners</a><a href="/owner/audit">Audit log</a></nav>
@endif
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if(isset($errors) && $errors->any())<div class="notice warn" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
@yield('content')
</main><footer class="shell">FeeSync &nbsp; · &nbsp; <a href="/privacy">Privacy</a> &nbsp; <a href="/status">Service status</a></footer>@stack('scripts')</body></html>
