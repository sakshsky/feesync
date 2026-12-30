@extends('platform.layout')
@section('title',ucfirst($page))
@section('content')
<article class="card narrow"><h1>{{ ucfirst($page) }}</h1>
@if($page==='status')<p>The application responded to your request.</p><p>{{ $probe?'Last scheduled check · '.$probe->created_at.' UTC · '.$probe->result:'Scheduled monitoring has no results yet.' }}</p>
@elseif($page==='privacy')<p>FeeSync records contact details, balances, reported payment fields, consent and a history of account actions. Portal screenshots are read on your device. WhatsApp attachments pass through Meta and are processed temporarily by the configured server.</p><p>Organizations set retention and exit policies. Some financial and audit records remain after personal details are removed. You can reply STOP, download your records or request deletion in Support.</p><p>Pilot requests save your name, organization, size and phone for follow-up. This site counts visits and form actions without advertising cookies. A session cookie protects forms and sign-in.</p>
@else<p>Pay the organization directly. Check its name and account before sending money. FeeSync records reports and receipts and does not hold funds. A report is provisional until a bank credit is confirmed.</p><p>Use your own account and report discrepancies through Support. Pilot scope, fees and service commitments are agreed with the organization before a paid rollout.</p>@endif
<a href="/#pilot">Contact FeeSync</a></article>@endsection
