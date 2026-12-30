@extends('platform.layout')
@section('title', 'Bank matching')
@section('content')
<h1>Bank matching</h1>
@if(!$enabled)
<section class="card">
    <h2>Manual verification is active</h2>
    <p>Ask an organization administrator to enable bank matching before importing a statement.</p>
</section>
@else
<p class="muted">Match incoming INR credits to payment reports. Manual verification remains available for exceptions.</p>
<section class="card">
    <details @if(!$counts->sum() && !$queue->count()) open @endif>
        <summary><strong>Import a bank or UPI statement</strong></summary>
        <p>Use a UTF-8 CSV with up to 5,000 records. The file stays temporary. Only mapped credit data is saved.</p>
        <form id="bank-upload" method="post" action="/app/bank/import" enctype="multipart/form-data">
            @csrf
            <div class="grid">
                <label>Statement · up to 4 MB
                    <input required type="file" name="file" accept=".csv,.tsv,text/csv">
                </label>
                <label>Statement layout
                    <select name="layout">
                        <option value="indicator">Amount and CR/DR indicator</option>
                        <option value="split">Separate credit and debit amounts</option>
                    </select>
                </label>
                <label>Date format
                    <select name="format">
                        @foreach(['Y-m-d'=>'2026-12-31','d/m/Y'=>'31/12/2026','d-m-Y'=>'31-12-2026','m/d/Y'=>'12/31/2026','d M Y'=>'31 Dec 2026'] as $value=>$label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <h3>Map columns</h3>
            <div class="grid">
                @foreach(\App\Platform\BankCsv::FIELDS as $key=>$label)
                    <label><span data-label="{{ $key }}">{{ $label }}</span>
                        <select name="map[{{ $key }}]" required data-column="{{ $key }}">
                            <option value="">Select a file first</option>
                        </select>
                    </label>
                @endforeach
            </div>
            <div class="row">
                <button class="secondary" id="bank-preview" type="button">Preview credits</button>
                <button id="bank-save" disabled>Import and run matching</button>
            </div>
            <input name="preview" type="hidden">
            <p aria-live="polite" id="bank-summary"></p>
            <div class="table-wrap" id="bank-sample"></div>
            <noscript>Enable JavaScript to map columns and preview the statement.</noscript>
        </form>
    </details>
    @if(\App\Platform\BankFeed::allowed($ctx) && (request()->isSecure() || app()->environment('testing')))
        <details>
            <summary><strong>Sync Razorpay UPI payments</strong></summary>
            <p>Fetch one day of INR UPI payments for this organization. Eligible captures can issue receipts immediately under your matching preferences. Review bank settlement and any later refunds separately.</p>
            <form method="post" action="/app/bank/razorpay" autocomplete="off">
                @csrf
                <div class="grid">
                    <label>Payment creation date · India time<input name="day" type="date" value="{{ now('Asia/Kolkata')->toDateString() }}" max="{{ now('Asia/Kolkata')->toDateString() }}" required></label>
                    <label>Live key ID<input name="current_password" type="password" autocomplete="off" required></label>
                    <label>Key secret<input name="password" type="password" autocomplete="off" required></label>
                </div>
                <p class="muted">The credentials are used for this request only. Use the merchant account belonging to this organization.</p>
                <button>Fetch payments and run matching</button>
            </form>
        </details>
    @endif
    @if($ctx->role === 'admin')
        <details>
            <summary><strong>Matching preferences</strong></summary>
            <p>A match needs a unique reference, an exact amount, a date in range and a score at or above the threshold for automatic approval. Amount differences only produce review suggestions.</p>
            <form method="post" action="/app/bank/settings">
                @csrf
                <div class="grid">
                    <label>Threshold · 0.50 to 1<input required type="number" name="threshold" min="0.5" max="1" step="0.0001" value="{{ $settings->threshold }}"></label>
                    <label>Date window · ± days<input required type="number" name="day_window" min="0" max="14" value="{{ $settings->day_window }}"></label>
                    <label>Amount tolerance · ± INR<input required type="number" name="tolerance" min="0" max="10000" step=".01" value="{{ $settings->tolerance }}"></label>
                </div>
                <label><input type="checkbox" name="enabled_auto" value="1" @checked($settings->enabled_auto)> Automatically confirm eligible credits and issue receipts</label>
                <button>Save preferences</button>
            </form>
        </details>
    @endif
</section>
<section class="card">
    <div class="row">
        <h2>Daily reconciliation</h2>
        <a class="btn secondary" href="/app/bank/daily.csv?day={{ $day }}">Download CSV</a>
    </div>
    <form method="get" class="row">
        <label>Import day · India time<input type="date" name="day" value="{{ $day }}" required></label>
        <label>Credits
            <select name="bucket">
                <option value="">All</option>
                @foreach(['matched','ambiguous','unmatched'] as $filter)
                    <option value="{{ $filter }}" @selected($bucket===$filter)>{{ ucfirst($filter) }}</option>
                @endforeach
            </select>
        </label>
        <button class="secondary">Show day</button>
    </form>
    <div class="row">
        @foreach(['matched','ambiguous','unmatched'] as $filter)
            <a class="badge" href="/app/bank?day={{ $day }}&amp;bucket={{ $filter }}">{{ ucfirst($filter) }} · {{ $counts[$filter] ?? 0 }}</a>
        @endforeach
    </div>
    <p class="muted">Each credit appears on the day it was first imported. Ambiguous credits include suggestions awaiting review.</p>
    @if($lines->count())
        <div class="table-wrap">
            <table>
                <thead><tr><th>Credit</th><th>Bank date</th><th>Sender</th><th>Reference</th><th>INR</th><th>Status</th><th>Report</th><th>Score</th></tr></thead>
                <tbody>
                    @foreach($lines as $line)
                        <tr>
                            <td>#{{ $line->id }}</td><td>{{ $line->date }}</td><td>{{ $line->payer_name }}</td>
                            <td>{{ $line->reference ?? 'Missing' }} @if($line->provider_payment_id)<br><small>Razorpay · {{ $line->provider_payment_id }} · {{ $line->provider_state }}</small>@endif</td><td>{{ number_format($line->amount,2) }}</td>
                            <td>{{ ucfirst($line->bucket) }} {{ $line->duplicate ? '· repeated row' : '' }}</td>
                            <td>{{ $line->matched_report_id ? '#'.$line->matched_report_id : '—' }}</td>
                            <td>{{ ($line->match_confidence ?? $line->best) !== null ? round(($line->match_confidence ?? $line->best)*100,2).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('platform.bank-pager', ['page'=>$lines])
    @else
        <p>No credits for this selection.</p>
    @endif
</section>
<div class="row">
    <h2>Suggested matches · all days</h2>
    <form method="post" action="/app/bank/run">@csrf<button class="secondary">Run matching again</button></form>
</div>
@forelse($queue as $candidate)
    <article class="card">
        <div class="row">
            <h3>Report #{{ $candidate->report_id }} · {{ $candidate->unit }} · {{ $ctx->label('charge') }} #{{ $candidate->charge_id }}</h3>
            <span class="badge">{{ round($candidate->score*100,2) }}% · {{ ucfirst($candidate->status) }}</span>
        </div>
        <p>{{ $candidate->notes }}</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Source</th><th>Name</th><th>Date</th><th>Reference</th><th>INR</th></tr></thead>
                <tbody>
                    <tr><th>{{ $ctx->label('payer') }}</th><td>{{ $candidate->payer }}</td><td>{{ $candidate->reported_date ?? 'Missing' }}</td><td>{{ $candidate->reported_ref ?? 'Missing' }}</td><td>{{ $candidate->reported_amount !== null ? number_format($candidate->reported_amount,2) : 'Missing' }}</td></tr>
                    <tr><th>Credit #{{ $candidate->line_id }}</th><td>{{ $candidate->sender }}</td><td>{{ $candidate->date }}</td><td>{{ $candidate->reference ?? 'Missing' }}</td><td>{{ number_format($candidate->amount,2) }}</td></tr>
                </tbody>
            </table>
        </div>
        @php($scores = \App\Platform\BankMatcher::confidence($candidate))
        @if($scores)
            <p>OCR confidence
                @foreach($scores as $field=>$score)
                    <span class="badge {{ $score < 0.90 ? 'warn' : '' }}">{{ str_replace('_',' ',$field) }} {{ round($score*100) }}% {{ $score < 0.90 ? '· check' : '' }}</span>
                @endforeach
            </p>
        @endif
        @if($candidate->report_status === 'conflict')
            <p><strong>Competing claims.</strong> Confirm the correct {{ strtolower($ctx->label('unit')) }} with the sender before overriding the hold.</p>
        @endif
        <form action="/app/bank/decisions/{{ $candidate->id }}" method="post">
            @csrf
            <label>Reason for this decision<input name="notes" required maxlength="400" placeholder="Record how you checked this credit"></label>
            <div class="row">
                @if($candidate->reference)
                    <button name="action" value="confirm">Confirm INR {{ number_format($candidate->amount,2) }} and issue receipt</button>
                @else
                    <span>Use manual verification for a missing bank reference.</span>
                @endif
                <button class="secondary" name="action" value="reject">Reject this suggestion</button>
            </div>
        </form>
    </article>
@empty
    <p class="card">No suggestions awaiting review.</p>
@endforelse
@include('platform.bank-pager', ['page'=>$queue])
<section class="card">
    <h2>Matching activity · {{ $day }}</h2>
    @forelse($trail as $event)
        <details>
            <summary>{{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone('Asia/Kolkata')->format('H:i') }} IST · {{ $event->action }} · {{ $event->actor_type }} {{ $event->actor_id }} · {{ $event->entity_type }} #{{ $event->entity_id }}</summary>
            <p style="overflow-wrap:anywhere">{{ $event->after_json }}</p>
        </details>
    @empty
        <p>No matching activity on this day.</p>
    @endforelse
    @include('platform.bank-pager', ['page'=>$trail])
</section>
@include('platform.bank-map')
@endif
@endsection
