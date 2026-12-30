<section class="grid" aria-label="Referral totals">
    @foreach(['pending'=>'Awaiting review', 'approved'=>'Approved for payout', 'paid'=>'Paid'] as $state=>$label)
        <article class="card"><p class="muted">{{ $label }}</p><strong>INR {{ number_format($totals[$state] ?? 0,2) }}</strong></article>
    @endforeach
</section>
