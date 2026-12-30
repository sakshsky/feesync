@extends('platform.layout')
@section('title', 'Referral partners')
@section('content')
@if(!$partner)
    <h1>Partner sign-in</h1>
    <p>Use your partner account to track referrals and payouts. Sign in with your organization account at <a href="/access">workspace access</a>.</p>
    <div class="grid">
        <section class="card">
            <h2>Sign in</h2>
            <form method="post" action="/partners/login">
                @csrf
                <label>Partner email<input name="email" type="email" maxlength="190" autocomplete="username" required></label>
                <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
                <button>View referrals</button>
            </form>
        </section>
        <section class="card">
            <h2>Set a password</h2>
            <p>New partners and partners resetting their passwords need a one-time code from the platform owner.</p>
            <form method="post" action="/partners/activate">
                @csrf
                <label>Partner email<input name="email" type="email" maxlength="190" autocomplete="username" required></label>
                <label>Setup code<input name="current_password" type="password" autocomplete="one-time-code" required></label>
                <label>New password · 14 to 72 characters<input name="password" type="password" minlength="14" maxlength="72" autocomplete="new-password" required></label>
                <label>Repeat password<input name="password_confirmation" type="password" minlength="14" maxlength="72" autocomplete="new-password" required></label>
                <button>Activate access</button>
            </form>
        </section>
    </div>
@else
    <div class="row">
        <h1>{{ $partner->name }} · referrals</h1>
        <form method="post" action="/partners/logout">@csrf<button class="secondary">Sign out</button></form>
    </div>
    <section class="card">
        <h2>Your referral link</h2>
        <p>Share this link with new organizations. Signups in the same browser session are attributed for up to 30 days. Each approved referral earns INR {{ number_format($partner->award,2) }}.</p>
        <label>Copy and share<input readonly value="{{ url('/partners/refer/'.$partner->code) }}"></label>
    </section>
    @include('platform.referral-stats')
    <section class="card">
        <h2>Referral history</h2>
        <p class="muted">Your ledger uses referral numbers to protect organization and payer information.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Referral</th><th>Signup</th><th>Potential award · INR</th><th>Status</th><th>Paid on</th></tr></thead>
                <tbody>
                    @forelse($referrals as $entry)
                        <tr><td>#{{ $entry->id }}</td><td>{{ substr($entry->created_at,0,10) }}</td><td>{{ number_format($entry->amount,2) }}</td><td>{{ ucfirst($entry->status) }}</td><td>{{ $entry->paid_at ? substr($entry->paid_at,0,10) : '—' }}</td></tr>
                    @empty
                        <tr><td colspan="5">No signups yet. New referrals will appear here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('platform.referral-pages',['items'=>$referrals])
    </section>
@endif
@endsection
