@if ($school)
    <h2>Pay {{ $school->school_name }}</h2>
    @if ($school->upi_id)<p>UPI ID <strong>{{ $school->upi_id }}</strong></p>@endif
    @if ($school->bank_details)<p class="lines" style="white-space:pre-line">{{ $school->bank_details }}</p>@endif
    @if ($school->qr_image_url)
        <p><a href="{{ $school->qr_image_url }}"><img src="{{ $school->qr_image_url }}" width="160" class="qr" alt="Scan the school payment QR"></a></p>
        <p><a href="{{ $school->qr_image_url }}">Open payment QR</a></p>
    @endif
@else
    <p>Contact the school for its payment instructions.</p>
@endif
