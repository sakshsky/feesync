<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
@page { margin: 42pt 40pt; }
body { font: 10pt/1.5 "DejaVu Sans", sans-serif; color: #172e3c; }
header { border-bottom: 2pt solid #0e766c; padding-bottom: 8pt; margin-bottom: 18pt; letter-spacing: .8pt; font-size: 9pt; color: #0e766c; }
header span { float: right; }
h1 { font-size: 22pt; margin: 0; line-height: 1.25; }
h2 { font-size: 13pt; color: #0e706b; margin: 18pt 0 4pt; }
p { margin: 4pt 0 10pt; }
table { width: 100%; border-collapse: collapse; margin: 12pt 0; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }
th,td { padding: 6pt; border-bottom: .5pt solid #d6e1e4; vertical-align: top; text-align: left; overflow-wrap: anywhere; }
th { background: #eaf3f3; font-size: 8pt; color: #34505b; }
strong { color: #0e6d62; }
.money { text-align: right; white-space: nowrap; }
.note { color: #526574; font-size: 8.5pt; }
.total { font-size: 13pt; font-weight: bold; background: #edf7f4; }
.hand { margin-top: 12pt; border: 1pt dashed #a8bcbf; padding: 12pt; color: #526574; }
</style>
</head><body>
<header><span>{{ isset($cycle) ? \App\Platform\Finance::month($cycle)->format('F Y').' · IST' : now('Asia/Kolkata')->format('j M Y').' · IST' }}</span><b>FEESYNC</b></header>
@if($document === 'invoice')
    <h1>{{ $event ? 'Service invoice' : 'Draft estimate' }}</h1>
    <p>{{ $data['org_name'] }} · {{ $data['cycle'] }}</p>
    @if($event)
        <p>{{ $event->invoice_id }} · Issued {{ \Carbon\Carbon::parse($event->created_at)->setTimezone('Asia/Kolkata')->format('j M Y') }} · {{ ucfirst($event->status) }}</p>
    @else
        <p>For review only. The final amount may change before issue.</p>
    @endif
    <h2>{{ \App\Platform\FinanceOwner::MODELS[$data['model']] }}</h2>
    <p>Verified receipts during the month total ₹{{ number_format($data['recovered_amount'],2) }}.</p>
    <table>
        <thead><tr><th>Service</th><th>Basis</th><th class="money">Amount (INR)</th></tr></thead>
        <tbody>
        @foreach($data['lines'] as $key => $amount)
            <tr>
                <td>{{ ['units'=>'Active records','retainer'=>'Retainer','success'=>'Success percentage','setup'=>'Setup'][$key] }}</td>
                <td>
                    @if($key==='units'){{ $data['unit'] }} count {{ $data['active_units'] }} × ₹{{ number_format($data['terms']['per_unit'], 2) }}
                    @elseif($key==='retainer'){{ $data['terms']['retainer_count'] }} × ₹{{ number_format($data['terms']['retainer'],2) }}
                    @elseif($key==='success'){{ $data['terms']['success_pct'] }}% × ₹{{ number_format($data['recovered_amount'],2) }}
                    @else One-time
                    @endif
                </td>
                <td class="money">{{ number_format($amount,2) }}</td>
            </tr>
        @endforeach
            <tr class="total"><td colspan="2">Invoice total</td><td class="money">₹{{ number_format($data['fee_amount'],2) }}</td></tr>
        </tbody>
    </table>
    <p class="note">The cycle runs from the first day of the month through its last day in India. Each verified payment contributes once, including installments. Active records are counted at issue.</p>
@elseif($document === 'statement')
    <h1>Consolidated statement</h1>
    <p>{{ $ctx->org->name }} · {{ $ctx->label('payer') }} · {{ $payer->name }}</p>
    <h2>Outstanding balance</h2>
    @forelse($balances as $currency => $amount)
        <p><strong>{{ $currency }} {{ number_format($amount/100,2) }}</strong></p>
    @empty
        <p>No linked entries.</p>
    @endforelse
    <table><thead><tr><th>{{ $ctx->label('unit') }} / {{ $ctx->label('charge') }}</th><th>Due</th><th class="money">Amount</th><th class="money">Paid</th><th class="money">Balance</th></tr></thead><tbody>
    @foreach($rows as $row)
        <tr><td>{{ $units[$row->unit_id]->name }} · {{ $units[$row->unit_id]->external_ref }}<br>{{ $row->title }} #{{ $row->id }}
            <br><span class="note">{{ ucfirst($row->status) }}
            @if($carry->has($row->id)) · Opening arrears {{ number_format($carry[$row->id],2) }} @endif</span></td>
            <td>{{ $row->due_date }}<br><span class="note">{{ $row->currency }}</span></td>
            <td class="money">{{ number_format($row->amount,2) }}</td><td class="money">{{ number_format($row->paid_amount,2) }}</td>
            <td class="money">{{ number_format($row->balance/100,2) }}</td></tr>
    @endforeach
    </tbody></table>
    <p class="note">Opening arrears show the amount carried into this month. They do not increase the current balance. Only verified payments reduce your balance.</p>
@elseif($document === 'investor-update')
    <h1>Monthly investor update</h1>
    <p>Internal draft · Portfolio totals exclude demo organizations.</p>
    <h2>Adoption and recovery</h2>
    <p>{{ $summary['active'] }} organizations are in pilot or live today, with {{ $summary['units'] }} active units. They and other customer accounts recorded ₹{{ number_format($summary['recovered']/100,2) }} in verified receipts and {{ $summary['messages'] }} outbound WhatsApp messages this month.</p>
    <h2>Service revenue</h2>
    <table><tbody>
    @foreach(['invoiced'=>'Invoices issued for cycle','paid'=>'Settled invoices for cycle','mrr'=>'Recurring base invoiced','cost'=>'Estimated service cost'] as $key=>$label)
        <tr><td>{{ $label }}</td><td class="money">₹{{ number_format($summary[$key]/100,2) }}</td></tr>
    @endforeach
        <tr><td>Estimated gross profit on invoiced accounts</td><td class="money">₹{{ number_format(($summary['invoiced']-$summary['billed_cost'])/100,2) }}</td></tr>
    </tbody></table>
    <p class="note">Recurring base excludes setup and success percentages. Cost covers active and invoiced organizations using configured hosting and per-message estimates. Receipt volume belongs to customers.</p>
    <div class="hand">Highlights to add before distribution<br><br>Risks, decisions and next month’s priorities</div>
@else
    <h1>{{ $document === 'case-study' ? 'Collection case study' : 'Pilot report' }}</h1>
    <p>{{ $ctx->org->name }} · {{ $ctx->label('charge') }} recovery</p>
    @if($document === 'case-study')
        <h2>Problem</h2>
        <p>For this due month, {{ $ctx->org->name }} needed to track ₹{{ number_format($metrics['assessed'],2) }} and reconcile transfers against individual balances.</p>
        <h2>Workflow</h2>
        <p>The team reviews reported payments, verifies credits and issues receipts. FeeSync recorded {{ $metrics['reminders'] }} WhatsApp follow-ups and {{ $metrics['contacted'] }} distinct recipients of messages in the cycle.</p>
    @endif
    <h2>Results by due month</h2>
    <table><tbody>
        <tr><td>Assessed</td><td class="money">₹{{ number_format($metrics['assessed'],2) }}</td></tr>
        <tr><td>Verified against this cohort to date</td><td class="money">₹{{ number_format($metrics['cleared'],2) }}</td></tr>
        <tr><td>Recovery rate</td><td class="money">{{ $metrics['recovery_pct'] === null ? 'No assessments' : $metrics['recovery_pct'].'%' }}</td></tr>
        @if($metrics['baseline_pct'] !== null)
        <tr><td>Before pilot</td><td class="money">{{ $metrics['baseline_pct'] }}%</td></tr>
        @if($metrics['recovery_pct'] !== null)
        <tr><td>Change</td><td class="money">{{ sprintf('%+.2f', $metrics['recovery_pct'] - $metrics['baseline_pct']) }} points</td></tr>
        @endif
        @endif
        <tr><td>Paid / Partial / Pending / Escalated</td><td class="money">{{ $metrics['paid'] }} / {{ $metrics['partial'] }} / {{ $metrics['pending'] }} / {{ $metrics['escalated'] }}</td></tr>
        <tr><td>Average time to full verification from cycle start</td><td class="money">{{ $metrics['days_to_payment'] === null ? '—' : $metrics['days_to_payment'].' days' }}</td></tr>
    </tbody></table>
    <h2>Activity during the month</h2>
    <p>Receipts totalled ₹{{ number_format($metrics['recovered_amount'],2) }} across all due dates. WhatsApp reached {{ $metrics['contacted'] }} recipients. Estimated staff time saved was {{ $metrics['hours_saved'] }} hours, assuming {{ $metrics['minutes_saved'] }} minutes per reminder or follow-up.</p>
    @if($document === 'case-study')
        <div class="hand">Customer quote · Add an approved quotation and attribution before publication.</div>
    @endif
    <p class="note">Generated {{ now('Asia/Kolkata')->format('j M Y') }}. Recovery uses the current verified balance of INR entries due that month. Waived entries and carry-forward display lines are excluded.</p>
@endif
</body></html>
