<!doctype html><html lang="en"><body>
<h1>{{ $notice->subject }}</h1>
@if ($invoice)
    <p>The fee of ₹{{ $invoice->amount_due }} for {{ $invoice->full_name }} is pending. Invoice #{{ $invoice->invoice_id }} covers {{ $invoice->fee_period }} and is due {{ $invoice->due_date }}.</p>
    @include('family.instructions')
    <p><a href="{{ url('/family/report/'.$invoice->invoice_id) }}">Open this fee and choose your payment screenshot on your phone.</a></p>
@else
    <p style="white-space:pre-line">{{ $notice->body }}</p>
@endif
<p><a href="{{ route('login') }}">Open the FeeSync parent portal</a></p>
</body></html>
