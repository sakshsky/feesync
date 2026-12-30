@extends('platform.layout')
@section('title', 'Partner referrals')
@section('content')
<h1>Partner referrals</h1>
<p>Approve referral awards, arrange transfers separately and record the payment reference here. FeeSync does not move funds.</p>
@if(session('partner_setup'))
    <section class="card" role="status">
        <h2>Setup code for partner #{{ session('partner_setup')[0] }}</h2>
        <p>Send the code privately with the <a href="/partners">partner sign-in link</a>. It appears once, expires in 24 hours and works for a single password setup.</p>
        <input aria-label="One-time setup code" readonly autocomplete="off" value="{{ session('partner_setup')[1] }}">
    </section>
@endif
<section class="card">
    <h2>Invite a partner</h2>
    <form method="post" action="/owner/referrals/partners">
        @csrf
        <div class="grid">
            <label>Name<input name="name" maxlength="130" required></label>
            <label>Email<input name="email" type="email" maxlength="190" required></label>
            <label>Award per approved signup · INR<input name="award" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
        </div>
        <button>Create partner and setup code</button>
    </form>
</section>
<section class="card">
    <h2>Partner access</h2>
    <p class="muted">Disable access to stop new referrals and end partner sessions. Resetting a password ends current access and generates a new one-time code.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Partner</th><th>Email</th><th>Award · INR</th><th>Access</th><th>Manage</th></tr></thead>
            <tbody>
                @forelse($partners as $person)
                    <tr>
                        <td><a href="/owner/referrals?partner={{ $person->id }}">#{{ $person->id }} · {{ $person->name }}</a></td>
                        <td>{{ $person->email }}</td>
                        <td>{{ number_format($person->award,2) }}</td>
                        <td>{{ !$person->active ? 'Disabled' : ($person->setup_expires ? (now()->gte($person->setup_expires) ? 'Code expired' : 'Invited') : 'Enabled') }}</td>
                        <td>
                            <form method="post" action="/owner/referrals/partners/{{ $person->id }}" class="row">
                                @csrf
                                @if($person->active)
                                    <button class="secondary" name="action" value="reset">Reset password</button>
                                    <button class="secondary" name="action" value="disable">Disable</button>
                                @else
                                    <button name="action" value="enable">Enable</button>
                                @endif
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Invite the first referral partner above.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('platform.referral-pages',['items'=>$partners])
</section>
<h2>Referral ledger @if(!empty($filters['partner'])) · partner #{{ $filters['partner'] }} @endif</h2>
@include('platform.referral-stats')
<form method="get" class="row">
    @if(!empty($filters['partner']))<input type="hidden" name="partner" value="{{ $filters['partner'] }}">@endif
    <label>Decision
        <select name="status">
            <option value="">All</option>
            @foreach(['pending','approved','paid','declined'] as $state)
                <option value="{{ $state }}" @selected(($filters['status']??null)===$state)>{{ ucfirst($state) }}</option>
            @endforeach
        </select>
    </label>
    <button class="secondary">Filter</button>
    <a href="/owner/referrals">Clear filters</a>
</form>
@forelse($referrals as $entry)
    <article class="card">
        <div class="row">
            <h3>Referral #{{ $entry->id }} · {{ $entry->organization }}</h3>
            <span class="badge">{{ ucfirst($entry->status) }} · INR {{ number_format($entry->amount,2) }}</span>
        </div>
        <p>{{ $entry->partner }} · {{ substr($entry->created_at,0,10) }} · Organization status {{ $entry->org_status }}</p>
        @if($entry->decided_at)<p>Decision by #{{ $entry->decided_by }} on {{ $entry->decided_at }} · {{ $entry->decision_note }}</p>@endif
        @if($entry->status === 'pending')
            <form method="post" action="/owner/referrals/awards/{{ $entry->id }}">
                @csrf
                <label>Reason for approval or decline<input name="note" maxlength="400" required></label>
                <div class="row">
                    <button name="action" value="approved">Approve award</button>
                    <button class="secondary" name="action" value="declined">Decline</button>
                </div>
            </form>
        @elseif($entry->status === 'approved')
            <form method="post" action="/owner/referrals/awards/{{ $entry->id }}">
                @csrf
                <label>Completed transfer reference<input name="reference" minlength="3" maxlength="100" required></label>
                <button name="action" value="paid">Record external payout</button>
            </form>
        @elseif($entry->status === 'paid')
            <p>Transfer {{ $entry->payout_reference }} recorded by #{{ $entry->paid_by }} on {{ $entry->paid_at }}.</p>
        @endif
    </article>
@empty
    <p class="card">No matching referrals.</p>
@endforelse
@include('platform.referral-pages',['items'=>$referrals])
@endsection
