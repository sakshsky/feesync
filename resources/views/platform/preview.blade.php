@extends('platform.layout')
@section('title','Import review')
@section('content')
<h1>Review import</h1>
@if($issues)<section class="notice warn"><strong>Nothing saved</strong>@foreach($issues as $issue)<div>{{ $issue }}</div>@endforeach</section>@include('platform.import')
@else
<form action="/app/import/save" method="post">@csrf<input type="hidden" name="token" value="{{ $token }}"><button>Import {{ count($lines) }} rows</button> <a href="/app">Cancel</a></form>
@endif
<div class="card table-wrap"><table><tr>@foreach(\App\Platform\Setup::HEADERS as $field)<th>{{ $field }}</th>@endforeach</tr>
@foreach($lines as $row)<tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>@endforeach</table></div>@endsection
