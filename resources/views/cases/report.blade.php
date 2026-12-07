@extends('family.layout')
@section('title','Report a fee payment')
@section('content')
<p><a href="/">My fee book</a></p><h1>Report a payment</h1>
@if($invoice)<section><h2>{{ $invoice->full_name }} · INR {{ $invoice->amount_due }}</h2><p>{{ $invoice->fee_period }} · Invoice #{{ $invoice->invoice_id }} · Due {{ $invoice->due_date }}</p>
@if($invoice->status==='Pending' && $school?->upi_id)
<p><a class="pay" href="{{ 'upi://pay?'.http_build_query(['pa'=>$school->upi_id,'pn'=>$school->school_name,'am'=>$invoice->amount_due,'cu'=>'INR','tn'=>'School fee '.$invoice->invoice_id],'','&',PHP_QUERY_RFC3986) }}">Pay INR {{ $invoice->amount_due }} with UPI</a></p>
@endif
@if($invoice->status==='Pending')<details><summary>QR and bank details</summary>@include('family.instructions')</details>@endif</section>@endif
<section data-reader data-endpoint="{{ $retry ? '/family/cases/'.$retry->id.'/reread' : '/family/cases' }}" data-case="{{ $retry?->id }}" data-parent="{{ auth()->id() }}" data-child="{{ $invoice?->student_id }}" data-fee="{{ $invoice?->invoice_id }}" data-low="{{ config('fees.low') }}" data-token="{{ csrf_token() }}">
<h2>I’ve paid</h2><p>Select the screenshot from your banking app. It is read on this device. Only the payment details go to the school.</p>
<label>Payment screenshot <input type="file" accept="image/jpeg,image/png,image/webp"></label>
<p role="status" aria-live="polite" data-status></p><ul data-fields></ul>
<button type="button" data-send hidden>Send report to school</button> <button type="button" data-help>Ask the office for help</button>
</section><script defer src="/assets/ocr/tesseract.min.js"></script><script defer src="/assets/fee-reader.js"></script>
@endsection
