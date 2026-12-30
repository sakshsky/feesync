<!doctype html><meta charset="utf-8"><style>body{font:13px "DejaVu Sans";color:#122e40;padding:22px}h2{color:#006c62;border-bottom:2px solid;padding-bottom:15px}h1{margin:30px 0}p{padding:8px 0;border-bottom:1px solid #cee1df}</style>
<h2>{{ $s['org'] }}</h2><b>PAYMENT RECEIPT #{{ $r->receipt_number }}</b>
<h1>INR {{ number_format($r->amount,2) }}</h1>
<p>{{ $s['unit_label'] }} &nbsp; {{ $s['unit'] }}</p><p>{{ $s['charge_label'] }} &nbsp; {{ $s['title'] }}</p>
<p>Bank reference &nbsp; {{ $r->reference }}</p><p>Issued &nbsp; {{ $r->issued_at }} UTC</p>
<p>Balance at issue &nbsp; INR {{ number_format($s['balance'],2) }}</p>
