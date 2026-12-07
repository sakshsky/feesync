@extends('family.layout')
@section('title','School notifications')
@section('content')
<h1>School notifications</h1>
<p><a href="/school/register">Students, family accounts and fees</a></p>
<p class="meta">Delivery is set to {{ $emailEnabled ? 'parent portal and email' : 'parent portal only' }}.</p>
<section id="payments"><h2>School fee office</h2><p><a href="/school/collections">Create a class collection</a> · <a href="/school/cases">Review payment reports ({{ $summary->pending }})</a></p>
<p><a href="/school/ledger.csv">Download full fee register</a> · <a href="/school/deposits.csv">Download all deposit reports</a></p>
<p id="payment-alert" role="status" data-count="{{ $summary->pending }}" data-latest="{{ $summary->latest ?? 0 }}" data-replies="{{ $summary->replies }}"></p>
<a id="refresh-payments" hidden href="/school/cases">Show updated payment cases</a></section><script defer src="/assets/payment-alerts.js"></script>
<section><h2>Payment instructions</h2>
<form action="/school/instructions" method="post" enctype="multipart/form-data">@csrf
    <label>School name<input name="school_name" value="{{ old('school_name',$school->school_name ?? '') }}" maxlength="200" required></label>
    <label>School UPI ID<input name="upi_id" value="{{ old('upi_id',$school->upi_id ?? '') }}" required></label>
    <label>Bank details<textarea name="bank_details" rows="5" required placeholder="Account holder, bank name, account number and IFSC">{{ old('bank_details',$school->bank_details ?? '') }}</textarea></label>
    @if($school?->qr_image_url)<p><a href="{{ $school->qr_image_url }}">View current school QR</a></p>@endif
    <label>Static payment QR (PNG or JPEG, up to 2 MiB)<input type="file" name="qr" accept="image/png,image/jpeg" @required(!$school?->qr_image_url)></label>
    <button>Save payment instructions</button>
</form></section>
<section><h2>Send a notice</h2>
<form action="/school/notices" method="post">@csrf
    <input type="hidden" name="request_id" value="{{ $requestId }}">
    <label>Send to<select name="audience"><option value="one">One parent</option><option value="all">All linked parents</option></select></label>
    <label>Email for one parent<input type="email" name="email" value="{{ old('email') }}"></label>
    <label>Subject<input name="subject" maxlength="140" value="{{ old('subject') }}" required></label>
    <label>Message<textarea rows="4" name="body" maxlength="4000" required>{{ old('body') }}</textarea></label>
    <button>Send notice</button>
</form></section>
<section><h2>Recent notifications</h2>
@forelse($activity as $item)<p>{{ $item->subject }} · {{ $item->recipients }} recipient(s) · Email {{ $item->mail_status }} @if(config('whatsapp.enabled')) · WhatsApp {{ $item->wa_state }} @endif</p>
@empty<p>No notifications have been prepared yet.</p>@endforelse
</section>
@endsection
