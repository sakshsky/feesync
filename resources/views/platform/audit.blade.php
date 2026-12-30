@extends('platform.layout')
@section('title','Audit log')
@section('content')
<h1>Audit history</h1><form class="card" method="get" action="/owner/audit"><div class="row">
@foreach(['org_id','actor_type','actor_id','action','date'] as $key)<label>{{ ucfirst(str_replace('_',' ',$key)) }}<input name="{{ $key }}" type="{{ $key==='date'?'date':'text' }}" value="{{ $filters[$key]??'' }}"></label>@endforeach</div><button>Filter</button> <a class="btn secondary" href="{{ url('/owner/audit.csv').'?'.http_build_query($filters) }}">Download CSV</a></form>
<div class="card">@foreach($logs as $log)<details><summary>{{ $log->created_at }} UTC · {{ $log->action }} · {{ $log->actor_type }} #{{ $log->actor_id }} · Org {{ $log->org_id??'—' }}</summary>
<p>{{ $log->entity_type }} {{ $log->entity_id }}</p><b>Before</b><pre>{{ $log->before_json }}</pre><b>After</b><pre>{{ $log->after_json }}</pre></details>@endforeach{{ $logs->links() }}</div>
@endsection
