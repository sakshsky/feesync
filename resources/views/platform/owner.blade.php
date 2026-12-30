@extends('platform.layout')
@section('title','Platform')
@section('content')
<h1>Platform overview</h1>
<div class="stats">@foreach($totals as $k=>$value)<div>{{ $k }}<strong>{{ $value }}</strong></div>@endforeach</div>
<details class="card"><summary>Create organization</summary><form method="post" action="/owner/create">@csrf @include('platform.provision')<button>Create account</button></form></details>
<div class="card"><h2>Organizations</h2><div class="table-wrap"><table><tr><th>Organization</th><th>Status</th><th>Setup</th><th>Live since</th><th>Verification</th><th>Billing</th></tr>
@foreach($orgs as $o)<tr><td><a href="/owner/org/{{ $o->id }}">{{ $o->name }}</a><br><small>#{{ $o->id }} · {{ $o->type }}</small></td><td><span class="badge">{{ $o->status }}</span></td><td>{{ $o->setup_step }} / 7</td><td>{{ $o->live_at??'—' }}</td><td>{{ $o->verification_mode }}</td><td><a href="/owner/finance/{{ $o->id }}">{{ $o->billing_model }}</a></td></tr>@endforeach
</table></div>{{ $orgs->links() }}</div>
<div class="card"><h2>Pilot enquiries</h2><p class="muted">Visits {{ $events['visit']??0 }} · CTA clicks {{ $events['cta']??0 }} · Requests {{ $events['pilot']??0 }}</p>
@forelse($leads as $l)<details><summary>{{ $l->organization }} · {{ $l->status }}</summary>
<p>{{ $l->name }} · {{ $l->phone }} · {{ $l->type }} · {{ $l->size }} units</p>
<form class="row" method="post" action="/owner/lead/{{ $l->id }}">@csrf<label>Status<select name="status">@foreach(['new','contacted','pilot','closed'] as $s)<option @selected($s===$l->status)>{{ $s }}</option>@endforeach</select></label><button>Update</button></form></details>
@empty No pending enquiries. @endforelse{{ $leads->links() }}</div>
<div class="card"><h2>Service checks</h2><p>Successful uptime probes · Last 24 hours · {{ $uptime }}</p>@foreach($runs as $job)<p><span class="badge {{ $job->result==='ok'?'':'warn' }}">{{ $job->result }}</span> {{ $job->task }} · {{ $job->created_at }} UTC</p>@endforeach</div>
@endsection
