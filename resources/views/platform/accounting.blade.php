@extends('platform.layout')
@section('title','Accounting')
@section('content')
<h1>Accounting</h1>
<form method="get" class="row">
    <label>Cycle in India <input type="month" name="cycle" value="{{ $cycle }}" required></label>
    <button class="secondary">Preview</button>
</form>
<div class="stats">
    <div>Due in {{ $cycle }}<strong>₹{{ number_format($summary['assessed']/100,2) }}</strong>{{ $summary['charges'] }} entries</div>
    <div>Verified in {{ $cycle }}<strong>₹{{ number_format($summary['verified']/100,2) }}</strong>{{ $summary['receipts'] }} receipts</div>
    <div>Receipts with a bank link<strong>{{ $summary['matched'] }} / {{ $summary['receipts'] }}</strong></div>
</div>
<p>Only standard INR entries and issued receipts are included. Receipts can settle older entries. A linked bank line adds context without creating a second payment.</p>
@if($summary['assessed'] || $summary['verified'])
<section class="card">
    <h2>TallyPrime and QuickBooks Online</h2>
    <p>Enter existing ledger names for your chosen system. Import a file once and compare the totals. Repeated imports can duplicate entries. For QuickBooks choose a clearing account that accepts journal entries without contact names and use MM/DD/YYYY dates.</p>
    <form method="post" action="/app/accounting/tally">@csrf
        <input type="hidden" name="cycle" value="{{ $cycle }}"><input type="hidden" name="revision" value="{{ $revision }}">
        <div class="grid">
            @foreach(['receivable'=>'Receivables ledger','income'=>'Income ledger','bank'=>'Bank ledger'] as $field=>$label)
            <label>{{ $label }}<input name="{{ $field }}" maxlength="100" required></label>
            @endforeach
        </div>
        <label><input type="checkbox" name="reviewed" value="1" required> I reviewed these totals and ledger names.</label>
        <div class="row"><button>Download Tally XML</button><button class="secondary" formaction="/app/accounting/quickbooks">Download QuickBooks CSV</button></div>
    </form>
</section>
<section class="card">
    <h2>Zoho Books</h2>
    @if($sync)
        <p>Reference {{ $sync->reference }} · {{ $sync->state }} @if($sync->remote_id) · Journal {{ $sync->remote_id }} @endif</p>
        <p>Review this reference in Zoho Books. A second sync is blocked.</p>
    @elseif(!($ctx->options('channels')['api'] ?? false))
        <p>Zoho Books requires the platform owner to enable API access for this organization.</p>
    @elseif(!request()->isSecure() && !app()->environment('testing'))
        <p>Open this page over HTTPS to enter your Zoho token.</p>
    @elseif($cycle >= now('Asia/Kolkata')->format('Y-m'))
        <p>Select a closed month to create a draft journal.</p>
    @else
        <p>Creates one draft in the selected INR organization using monthly totals and bank match counts. No payer names or bank references are sent. Use an OAuth access token with journal read and create scopes. FeeSync does not save the token.</p>
        <form method="post" action="/app/accounting/zoho" autocomplete="off">@csrf
            <input type="hidden" name="cycle" value="{{ $cycle }}"><input type="hidden" name="revision" value="{{ $revision }}">
            <div class="grid">
                <label>Data center<select name="region"><option value="in">India</option><option value="com">United States</option><option value="eu">Europe</option></select></label>
                <label>Organization ID<input name="company" inputmode="numeric" required></label>
                <label>Access token<input type="password" name="password" autocomplete="new-password" required></label>
                @foreach(['receivable'=>'Receivables account ID','income'=>'Income account ID','bank'=>'Bank account ID'] as $field=>$label)
                <label>{{ $label }}<input name="{{ $field }}" inputmode="numeric" required></label>
                @endforeach
            </div>
            <label><input type="checkbox" name="reviewed" value="1" required> I verified the INR company, accounts and totals and authorize sending this draft.</label>
            <button>Create Zoho draft</button>
        </form>
    @endif
</section>
@endif
@endsection
