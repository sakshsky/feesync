<!doctype html>
<html lang="{{ str_replace('_','-',app()->getLocale()) }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>FeeSync · WhatsApp reminders and verified payment receipts</title>
<meta name="description" content="Follow up on dues, check credits against your bank and issue PDF receipts. Run a FeeSync pilot with one group for one cycle.">
<meta property="og:title" content="FeeSync · From reminder to receipt"><meta property="og:description" content="Get paid directly. Keep the follow-up and verification together.">
<meta property="og:image" content="{{ asset('assets/flow.svg') }}"><meta property="og:type" content="website">
<link rel="stylesheet" href="/assets/platform.css"><link rel="stylesheet" href="/assets/site.css">
</head><body>
<header><div class="shell row"><a class="brand" href="/"><i aria-hidden="true"></i>FeeSync</a>
<nav class="row"><a href="#how">How it works</a><a href="#tools">Features</a><a href="#pricing">Pricing</a><a href="#faq">FAQ</a></nav>
<div class="end row"><a href="/access">Sign in</a><a class="btn" href="/signup">Start pilot</a></div></div></header>
<main>
<div class="hero shell">
<div class="copy"><p class="eyebrow"><span></span> {{ __('WhatsApp fee collection') }}</p>
<h1>{{ __('From reminder to') }} <em>{{ __('receipt.') }}</em></h1>
<p class="intro">{{ __('Automate follow-ups on WhatsApp. Families pay you directly, your office checks the credit, and FeeSync sends the PDF receipt.') }}</p>
<div class="row"><a class="btn cta" href="#pilot">{{ __('Book a demo') }} <span>↗</span></a>
@if(config('platform.demo'))<form method="post" action="/demo">@csrf<button class="secondary">Explore demo</button></form>
@else<a href="#how" class="secondary btn">See the steps ↓</a>@endif</div>
<p class="fine">One group · One billing cycle · Your own bank account</p></div>
<div class="visual" aria-label="Example flow from reminder to verified receipt"><div class="orbit"></div>
<div class="paper"><div class="line"><i class="icon">↗</i> <b>Reminder sent</b><small>09:00</small></div>
<p>Hi Tara, your January dues of <b>₹1,500</b> are due on 15 January.</p>
<div class="bubble">Paid via UPI. Proof attached. <b>✓✓</b></div></div>
<div class="proof"><div class="line"><span class="file">PDF</span><div><b>Payment receipt</b><br><small>FS-0128 &nbsp; · &nbsp; January</small></div><strong>✓</strong></div>
<div class="line total"><b>₹1,500.00</b><small>Bank verified</small></div></div><small class="example">Illustrative payment</small></div></div>
<section class="dark" id="how"><div class="shell">
<div class="two"><h2>{{ __('Less chasing. A clear record for every payment.') }}</h2>
<p>A screenshot can arrive hours after the transfer. A reminder can reach a family that already paid. Keep the proof, bank decision and receipt together so the office can follow up with the right person.</p></div>
<ol class="steps">@foreach(['Remind'=>'Send a scheduled message.','Pay directly'=>'Use your UPI or bank account.','Submit proof'=>'Share a screenshot or ask for help.','Verify'=>'Review the deposit or match a statement.','Send receipt'=>'Keep a numbered PDF on file.'] as $title=>$body)
<li><strong>{{ __($title) }}</strong><br>{{ __($body) }}</li>@endforeach</ol>
</div></section>
<section class="shell block" id="tools"><p class="eyebrow">Your collection desk</p><h2>Know what needs a second look.</h2>
<div class="features">@foreach([
'WhatsApp reminders'=>'Choose approved templates, sending hours and a weekly limit.',
'Screenshot intake'=>'Route a reply to the right balance. Ask which account when several match.',
'Local OCR'=>'Read the amount, date and reference. Unclear fields stay visible for review.',
'Office verification'=>'Confirm the actual bank credit before approving a report.',
'Statement matching'=>'Import bank credits and review suggested matches or competing claims.',
'PDF receipts'=>'Issue one numbered receipt per verified payment, including partial payments.',
'Recurring entries'=>'Schedule monthly or quarterly dues and keep arrears visible.',
'Recovery reports'=>'Compare cycles, payment delays and time saved on follow-ups.',
'Your terminology'=>'Use the words your team and customers already know.'
] as $title=>$text)<article><small>0{{ $loop->iteration }}</small><h3>{{ __($title) }}</h3><p>{{ __($text) }}</p></article>@endforeach</div>
</section>
<section class="shell uses"><h2>Built for recurring payments</h2><div class="grid">
@foreach(['Schools'=>'Student · Parent · Fee','Coaching institutes'=>'Learner · Guardian · Tuition','Housing societies'=>'Flat · Resident · Maintenance','Gyms and clubs'=>'Member · Membership dues'] as $a=>$b)
<article class="card"><h3>{{ __($a) }}</h3>{{ __($b) }}</article>@endforeach</div></section>
<section class="shell two block"><div><p class="eyebrow">Verification</p><h2>Your team decides how to confirm.</h2></div>
<div><h3>01 &nbsp; Accountant review</h3><p>Compare the report with the credit in your own bank records. Enter the amount and reference to issue a receipt.</p>
<h3>02 &nbsp; Bank matching</h3><p>Upload the statement and set a confidence threshold. Strong matches can settle automatically. Review uncertain ones in the queue.</p></div></section>
<section class="light"><div class="shell two"><div><h2>Keep proof private.</h2><p>The portal reads images on the payer’s device. WhatsApp images pass through Meta for temporary processing. Provider credentials are encrypted. Manage consent, retention and deletion on exit, and keep an audit trail.</p><a href="/privacy">Read the privacy notice</a></div>
<div><h2>Measure the pilot.</h2><p>Compare your starting recovery rate with results after one cycle. A case study can be published here once a pilot customer approves it.</p><a href="/status">Check service status</a></div></div></section>
<section class="shell block two" id="pricing"><div><p class="eyebrow">Pricing</p><h2>Start with one group for one cycle.</h2><p>Ask about a free or discounted pilot. After the pilot, discuss a one-time setup fee, a retainer and a success fee based on verified collections.</p>
<a class="cta" href="/signup">Set up a pilot yourself ↗</a></div>
<form id="pilot" method="post" action="/pilot" class="card">@csrf<h2>Book a demo</h2>
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="notice warn">{{ $errors->first() }}</div>@endif
<div class="row"><label>Your name<input name="name" autocomplete="name" required value="{{ old('name') }}"></label>
<label>Organization<input name="organization" autocomplete="organization" required value="{{ old('organization') }}"></label></div>
<div class="row"><label>Type<select name="type">@foreach(\App\Platform\Org::PRESETS as $key=>$labels)<option value="{{ $key }}" @selected(old('type')===$key)>{{ ucfirst($key) }}</option>@endforeach</select></label>
<label>Number of accounts<input name="size" type="number" min="1" required value="{{ old('size') }}"></label></div>
<label>Phone with country code<input name="phone" type="tel" autocomplete="tel" placeholder="+91 …" required value="{{ old('phone') }}"></label><input name="website" hidden tabindex="-1" autocomplete="off">
<button>Request a call ↗</button><p class="fine">We’ll use these details to contact you about the pilot.</p></form>
</section>
<section class="shell block" id="faq"><h2>Common questions</h2>
@foreach(['Can a fake screenshot trigger a receipt?'=>'A screenshot creates a report. A receipt requires a confirmed bank credit or a qualifying match to a statement.',
'What if someone has no smartphone?'=>'The office can follow up manually and check the bank deposit. WhatsApp is optional.',
'How often will reminders arrive?'=>'The default weekly cap is three messages. The office can adjust sending hours. Reply STOP to opt out.',
'Who sees the payment information?'=>'Access follows the organization, account and role. Linked payers can see balances for their own units.',
'What if a match is wrong?'=>'Open a dispute in Support and include the receipt number. Staff can investigate the decision and its audit history.',
'What will the pilot cost?'=>'Agree on pilot terms before starting. Ongoing pricing is discussed after you see the results.',
'When can we go live?'=>'You can prepare the register in one session. WhatsApp activation depends on business setup, template approval and a delivery test.'
] as $q=>$a)<details><summary>{{ __($q) }}</summary><p>{{ __($a) }}</p></details>@endforeach
</section>
</main>
<footer class="shell row"><a class="brand" href="/"><i></i>FeeSync</a><a href="#pilot">Contact</a><a href="/privacy">Privacy</a><a href="/terms">Terms</a><a href="/status">Status</a><a href="/partners">Partners</a><a href="/login">Family login</a><a href="/school/login">Office login</a></footer>
<script>document.querySelectorAll('.cta').forEach(a=>a.addEventListener('click',()=>navigator.sendBeacon('/interest',new URLSearchParams({_token:document.querySelector('#pilot [name=_token]').value}))));</script></body></html>
