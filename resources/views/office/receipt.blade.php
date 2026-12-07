<!doctype html><html lang="en"><meta charset="utf-8"><title>Receipt REC-{{ $receipt->invoice_id }}</title>
<style>body{font:12pt "DejaVu Sans",sans-serif;color:#174132}h1{font-size:20pt}td{padding:7pt 10pt 7pt 0;border-bottom:1px solid #bbb}</style>
<h1>{{ $receipt->school_name }}</h1><h2>Fee receipt REC-{{ $receipt->invoice_id }}</h2>
<table>@foreach(['Student'=>$receipt->student_name,'Student ID'=>$receipt->student_code,'Fee period'=>$receipt->fee_period,'Invoice'=>$receipt->invoice_id,
'Amount received'=>'INR '.$receipt->amount,'Bank reference'=>$receipt->utr,(($receipt->bank_txn_id || $receipt->case_id) ? 'Bank payment date' : 'Confirmation date')=>$receipt->paid_on] as $label=>$value)
<tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>@endforeach</table><p>{{ $receipt->confirmed_by ? 'Receipt of funds confirmed by the school administrator.' : 'Verified against the school bank statement.' }}</p></html>
