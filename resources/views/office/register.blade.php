@extends('family.layout')
@section('title','School fee register')
@section('content')
<p><a href="/school">Payment settings, proofs and notices</a></p><h1>School fee register</h1>
<p>School totals · Collected ₹{{ $totals->collected }} · Outstanding ₹{{ $totals->outstanding }}</p>
<nav><a href="#students">Students &amp; families</a> · <a href="#invoices">Invoices</a> · <a href="/school/cases">Review reported payments</a> · <a href="#csv">CSV files</a></nav>
@if(session('invitation'))<section><h2>Parent setup link</h2><p>Share privately with the verified guardian. This link can set the account password once and expires in 24 hours.</p><input readonly autocomplete="off" aria-label="Parent setup link" value="{{ session('invitation') }}"></section>@endif
<form method="get"><label>Find a student or invoice<input name="q" placeholder="Student name, ID, class or invoice number" value="{{ $q }}"></label><button>Search</button> <a href="/school/register">Clear</a></form>
<section id="students"><h2>Students &amp; families</h2>
@forelse($students as $s)<article><h3>{{ $s->full_name }}</h3><p>{{ $s->student_id }} · {{ $s->class_section }} · {{ $s->parent_name }} · {{ $s->parent_phone }}</p>
@forelse($families->get($s->student_id,collect()) as $parent)<details><summary>{{ $parent->email }}</summary>
<form action="/school/register/families/{{ $parent->id }}/{{ rawurlencode($s->student_id) }}" method="post">@csrf @method('DELETE')
<button>Remove this parent's access to {{ $s->full_name }}</button></form></details>
@empty<p>No linked parent login.</p>@endforelse</article>@empty<p>No matching students.</p>@endforelse
@include('office.pager',['items'=>$students])
<details><summary>Add or update a student</summary>
<form method="post" action="/school/register/save/students">@csrf
<label>Permanent student ID<input name="student_id" maxlength="30" required></label><label>Student name<input name="full_name" required maxlength="100"></label>
<label>Class and section<input name="class_section" maxlength="20" required></label><label>Parent name<input name="parent_name" maxlength="100"></label>
<label>Registered parent phone with country code<input name="parent_phone" type="tel" required></label><button>Save student</button></form></details>
<details><summary>Link a parent to a child</summary><form action="/school/register/save/families" method="post">@csrf
<label>School-verified parent email<input type="email" name="parent_email" required></label><label>Student ID<input name="student_id" required></label>
<button>Link child to parent</button></form><p>For siblings, use the same parent email once for each student ID.</p></details>
<details><summary>Give a parent access or reset their password</summary><form action="/school/register/invitation" method="post">@csrf
<label>Verified parent email<input type="email" name="email" required></label><button>Create private setup link</button></form></details></section>
<section id="invoices"><h2>Fee invoices</h2>
@forelse($invoices as $i)<p><strong>#{{ $i->invoice_id }} · {{ $i->full_name }}</strong> · {{ $i->student_id }} · {{ $i->fee_period }} · ₹{{ $i->amount_due }} · Due {{ $i->due_date }} · {{ str_replace('_',' ',$i->status) }}
@if($i->receipt_url==='/receipts/'.$i->invoice_id)<a href="/receipts/{{ $i->invoice_id }}">PDF receipt</a>@endif</p>@empty<p>No matching invoices.</p>@endforelse
@include('office.pager',['items'=>$invoices])
<details><summary>Add or update a fee</summary><form action="/school/register/save/fees" method="post">@csrf
<label>Student ID<input name="student_id" required></label><label>Fee period or installment<input name="fee_period" required maxlength="50"></label>
<label>Amount (INR)<input name="amount_due" type="number" step=".01" min=".01" required></label><label>Due date<input type="date" name="due_date" required></label><button>Save fee</button></form></details></section>
<section id="csv"><h2>CSV import and export</h2>
<label id="type-label" hidden>Choose a register<select v-model="selected"><option value="students">Student database</option><option value="families">Guardian links</option><option value="fees">Fee invoices</option></select></label>
@foreach(['students'=>'Student database','families'=>'Guardian links','fees'=>'Fee invoices'] as $kind=>$label)
<div v-show="selected==='{{ $kind }}'"><h3>{{ $label }}</h3><p><a href="/school/register/export/{{ $kind }}?template=1">Blank template</a> · <a href="/school/register/export/{{ $kind }}">Export CSV</a></p>
<form action="/school/register/import/{{ $kind }}" method="post" enctype="multipart/form-data">@csrf
<label>UTF-8 CSV, up to 4 MiB<input name="csv" type="file" accept=".csv,text/csv" required></label>
<button>Import {{ strtolower($label) }}</button></form></div>@endforeach</section>
<script src="/assets/vue.global.prod.js" defer></script><script src="/assets/fee-register.js" defer></script>
@endsection
