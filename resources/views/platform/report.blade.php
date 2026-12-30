@extends('platform.layout')
@section('title','Report payment')
@section('content')
<h1>{{ $unit->name }} · {{ $c->title }}</h1>
@php($pay=$ctx->options('payment_details'))
<section class="card"><h2>Pay ₹{{ number_format($c->amount-$c->paid_amount,2) }} directly to {{ $ctx->org->name }}</h2>
@if(!empty($pay['upi']))<p>UPI ID · {{ $pay['upi'] }}</p><a class="btn" href="{{ 'upi://pay?'.http_build_query(['pa'=>$pay['upi'],'pn'=>$ctx->org->name,'am'=>number_format($c->amount-$c->paid_amount,2,'.',''),'cu'=>'INR'],'','&',PHP_QUERY_RFC3986) }}">Pay with UPI</a>@endif
@if(!empty($pay['qr']))<a href="{{ $pay['qr'] }}" rel="noopener noreferrer" target="_blank">View payment QR</a>@endif
<p>{{ $pay['bank']??'' }}</p></section>
<section class="card" data-reader data-endpoint="/app/reports" data-parent="{{ $ctx->id }}-{{ $ctx->payerId }}" data-fee="{{ $c->id }}" data-low="0.60" data-token="{{ csrf_token() }}">
<h2>Report a payment</h2><p>The image stays on your device. Check the extracted details before sending.</p>
<label>Screenshot<input type="file" accept="image/jpeg,image/png,image/webp"></label><p data-status role="status"></p><ul data-fields></ul>
<button type="button" data-send hidden>Send payment report</button> <button type="button" class="secondary" data-help>Ask for help</button>
</section><script defer src="/assets/ocr/tesseract.min.js"></script><script defer src="/assets/fee-reader.js"></script>@endsection
