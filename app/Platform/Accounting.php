<?php

namespace App\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use XMLWriter;

final class Accounting
{
    private function batch(Org $ctx, Request $request): array
    {
        $ctx->allow('admin', 'accountant');
        abort_if($ctx->supportId || $ctx->org->is_demo || $ctx->org->slug === 'legacy-school'
            || !in_array($ctx->org->status, ['pilot','live'], true), 403);
        $cycle = FinanceController::cycle($request);
        $month = Finance::month($cycle);
        $until = $month->addMonth();
        $charges = $ctx->table('charges')->where('kind','standard')->whereNull('legacy_invoice_id')
            ->where('currency','INR')->where('status','!=','waived');
        $due = (clone $charges)->where('due_date','>=',$month->toDateString())->where('due_date','<',$until->toDateString())
            ->orderBy('id')->get(['id','amount','due_date']);
        $receipts = $ctx->table('receipts')->whereIn('charge_id',$charges->select('id'))
            ->where('issued_at','>=',$month->setTimezone(config('app.timezone'))->toDateTimeString())
            ->where('issued_at','<',$until->setTimezone(config('app.timezone'))->toDateTimeString())
            ->orderBy('id')->get(['id','charge_id','receipt_number','payment_report_id','amount','issued_at']);
        $matched = $ctx->table('bank_statement_lines')->whereIntegerInRaw('matched_report_id',$receipts->pluck('payment_report_id'))
            ->pluck('id','matched_report_id');
        $summary = [
            'assessed'=>$due->sum(fn($row)=>FinanceTerms::paise($row->amount)),
            'verified'=>$receipts->sum(fn($row)=>FinanceTerms::paise($row->amount)),
            'charges'=>$due->count(), 'receipts'=>$receipts->count(), 'matched'=>$matched->count(),
        ];
        $revision = hash('sha256',json_encode([$ctx->id,$cycle,$due,$receipts,$matched], JSON_THROW_ON_ERROR));
        if ($request->isMethod('POST')) {
            $request->validate(['reviewed'=>'accepted','revision'=>'required|string','cycle'=>'required|date_format:Y-m']);
            if (!$summary['assessed'] && !$summary['verified']) $this->fail('There are no entries in this cycle.');
            if (!hash_equals($revision,$request->input('revision'))) $this->fail('The cycle changed. Review the updated preview.');
        }
        return compact('cycle','due','receipts','matched','summary','revision');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['accounting'=>$message]);
    }

    public function index(Org $ctx, Request $request)
    {
        $data = $this->batch($ctx,$request);
        $data['sync'] = $ctx->table('accounting_batches')->where('cycle',$data['cycle'])->first();
        return view('platform.accounting',$data);
    }

    private function mapping(Request $request, bool $api): array
    {
        $valid = $api ? 'regex:/^[0-9]{1,30}$/D' : 'regex:/^[^\x00-\x1F\x7F]{1,100}$/uD';
        $rules = [];
        foreach (['receivable','income','bank'] as $key) $rules[$key] = ['required','string',$valid];
        $map = $request->validate($rules);
        if (count(array_unique(array_map('mb_strtolower',$map))) !== 3) $this->fail('Choose three distinct accounts.');
        return $map;
    }

    private function vouchers(Org $ctx, array $batch, array $map): \Generator
    {
        foreach ($batch['due'] as $row) {
            $ref = "FS{$ctx->id}C{$row->id}";
            yield ['Sales',$ref,$row->due_date,$row->amount,$map['receivable'],$map['income'],$ref];
        }
        foreach ($batch['receipts'] as $row) {
            $ref = "FS{$ctx->id}R{$row->receipt_number}";
            $line = $batch['matched']->get($row->payment_report_id);
            $note = "FS{$ctx->id}C{$row->charge_id} / ".($line ? "Bank line $line" : 'No linked bank line');
            $date = CarbonImmutable::parse($row->issued_at)->setTimezone(Finance::ZONE)->toDateString();
            yield ['Receipt',$ref,$date,$row->amount,$map['bank'],$map['receivable'],$note];
        }
    }

    public function quickbooks(Org $ctx, Request $request)
    {
        $batch = $this->batch($ctx,$request);
        $map = $this->mapping($request,false);
        foreach ($map as $name) {
            if (preg_match('/^[\s\p{Z}\p{Cf}]*[=+@-]/u', $name)) $this->fail('Use a plain ledger name without a formula prefix.');
        }
        $out = fopen('php://temp','w+b');
        fputcsv($out,['Journal No.','Journal Date','Account Name','Journal/Description','Debits','Credits'],',','"','',"\r\n");
        foreach ($this->vouchers($ctx,$batch,$map) as [$type,$ref,$date,$amount,$dr,$cr,$note]) {
            $value = FinanceTerms::decimal(FinanceTerms::paise($amount));
            $day = CarbonImmutable::parse($date)->format('m/d/Y');
            fputcsv($out,[$ref,$day,$dr,$type.' '.$note,$value,''],',','"','',"\r\n");
            fputcsv($out,[$ref,$day,$cr,$type.' '.$note,'',$value],',','"','',"\r\n");
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        $ctx->audit('accounting.quickbooks','cycle',$batch['cycle'],null,$batch['summary']);
        return response($csv,200,['Content-Type'=>'text/csv; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="feesync-quickbooks-'.$batch['cycle'].'.csv"','Cache-Control'=>'private, no-store']);
    }

    public function tally(Org $ctx, Request $request)
    {
        $batch = $this->batch($ctx,$request);
        $map = $this->mapping($request,false);
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0','UTF-8');
        $xml->startElement('ENVELOPE');
        $xml->startElement('HEADER');
        foreach (['VERSION'=>'1','TALLYREQUEST'=>'Import','TYPE'=>'Data','ID'=>'Vouchers'] as $key=>$value) {
            $xml->writeElement($key,$value);
        }
        $xml->endElement();
        $xml->startElement('BODY');
        $xml->writeElement('DESC','');
        $xml->startElement('DATA');
        foreach ($this->vouchers($ctx,$batch,$map) as $voucher) $this->voucher($xml, ...$voucher);
        $xml->endDocument();
        $ctx->audit('accounting.tally','cycle',$batch['cycle'],null,$batch['summary']);
        return response($xml->outputMemory(),200,['Content-Type'=>'application/xml; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="feesync-tally-'.$batch['cycle'].'.xml"','Cache-Control'=>'private, no-store']);
    }

    private function voucher(XMLWriter $xml, string $type, string $ref, string $date, string $amount,
        string $debit, string $credit, string $note): void
    {
        $xml->startElement('TALLYMESSAGE');
        $xml->startElement('VOUCHER');
        $xml->writeAttribute('ACTION','Create');
        $xml->writeAttribute('VCHTYPE',$type);
        foreach (['DATE'=>str_replace('-','',$date),'VOUCHERTYPENAME'=>$type,'VOUCHERNUMBER'=>$ref,
            'PERSISTEDVIEW'=>'Accounting Voucher View','ISINVOICE'=>'No','NARRATION'=>$note] as $key=>$value) {
            $xml->writeElement($key,$value);
        }
        foreach ([$debit,$credit] as $i=>$name) {
            $xml->startElement('LEDGERENTRIES.LIST');
            $xml->writeElement('LEDGERNAME',$name);
            $xml->writeElement('ISDEEMEDPOSITIVE',$i ? 'No' : 'Yes');
            $xml->writeElement('AMOUNT',FinanceTerms::decimal(($i ? 1 : -1)*FinanceTerms::paise($amount)));
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
    }

    public function zoho(Org $ctx, Request $request)
    {
        // This short-lived token is used in memory only. Remove it before validating or redirecting.
        abort_unless($request->isSecure() || app()->environment('testing'),403);
        $token = $request->request->get('password');
        $request->request->remove('password');
        if ($request->isJson()) $request->json()->remove('password');
        abort_unless($ctx->options('channels')['api'] ?? false,403);
        $batch = $this->batch($ctx,$request);
        $cycle = $batch['cycle'];
        if ($cycle >= now(Finance::ZONE)->format('Y-m')) $this->fail('Choose a closed month for Zoho Books.');
        if (!is_string($token) || !preg_match('/^[a-zA-Z0-9_.-]{10,2048}$/D',$token)) $this->fail('Supply a current Zoho OAuth access token.');
        $account = $this->mapping($request,true);
        $data = $request->validate(['region'=>'required|in:in,com,eu','company'=>['required','string','regex:/^[0-9]{1,30}$/D']]);
        $destination = $data['region'].'/'.$data['company'];
        $reference = 'FS-'.$ctx->id.'-'.$cycle;
        $url = 'https://www.zohoapis.'.$data['region'].'/books/v3/journals';
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(15)
            ->withToken($token,'Zoho-oauthtoken');
        $prior = $ctx->table('accounting_batches')->where('cycle',$cycle)->first();
        if ($prior?->state === 'draft') return back()->with('status','This month already has a Zoho draft.');
        if ($prior && $prior->destination !== $destination) $this->fail('Check the previously selected Zoho organization.');
        try {
            $lookup = $http->get($url,['organization_id'=>$data['company'],'reference_number'=>$reference]);
        } catch (\Throwable) {
            $this->fail('Zoho lookup unavailable. No draft sent.');
        }
        if (!$lookup->successful() || $lookup->json('code') !== 0 || !is_array($lookup->json('journals'))) {
            $this->fail('Zoho could not search journals. Check the selected region, token and access scopes.');
        }
        if ($prior || count($lookup->json('journals')) > 0) {
            $ctx->audit('accounting.duplicate-check','cycle',$cycle,null,['reference'=>$reference,'matches'=>count($lookup->json('journals'))]);
            $this->fail('Previous attempt or matching reference found. Check '.$reference.' in Zoho before reconciling. No repeat creation.');
        }

        $summary = $batch['summary'];
        $lines = [];
        foreach ([['assessed','receivable','income'],['verified','bank','receivable']] as [$key,$dr,$cr]) {
            if (!$summary[$key]) continue;
            foreach (['debit'=>$dr,'credit'=>$cr] as $side=>$ledger) {
                $lines[] = ['account_id'=>$account[$ledger],'amount'=>$summary[$key]/100,'debit_or_credit'=>$side];
            }
        }
        $payload = ['journal_date'=>Finance::month($cycle)->endOfMonth()->toDateString(),
            'reference_number'=>$reference,'status'=>'draft','line_items'=>$lines,
            'notes'=>"FeeSync {$summary['charges']} assessments, {$summary['receipts']} receipts, {$summary['matched']} matched bank lines."];

        // Commit the unique reservation before network I/O. An interrupted send must never be replayed automatically.
        $id = DB::transaction(function () use ($ctx,$cycle,$destination,$reference,$summary,$account) {
            $org = DB::table('organizations')->where('id',$ctx->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($org->status,['pilot','live'],true) && (json_decode($org->channels_json,true)['api'] ?? false),403);
            if ($ctx->table('accounting_batches')->where('cycle',$cycle)->exists()) $this->fail('Another sync already reserved this month.');
            $id = $ctx->table('accounting_batches')->insertGetId(['org_id'=>$ctx->id,'cycle'=>$cycle,'destination'=>$destination,
                'reference'=>$reference,'state'=>'sending','summary_json'=>json_encode($summary,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            $ctx->audit('accounting.sending','accounting_batch',$id,null,compact('cycle','reference','destination','summary','account'));
            return $id;
        },3);
        $state = 'review';
        $remote = null;
        try {
            $result = $http->post($url.'?organization_id='.$data['company'],$payload);
            if ($result->successful() && $result->json('code') === 0
                && $result->json('journal.reference_number') === $reference
                && $result->json('journal.status') === 'draft' && ctype_digit((string)$result->json('journal.journal_id'))) {
                $state = 'draft';
                $remote = $result->json('journal.journal_id');
            }
        } catch (\Throwable) {
            // Never expose response bodies or authorization headers. Keep the reservation for manual review.
        }
        DB::transaction(function () use ($ctx,$id,$state,$remote,$reference) {
            $ctx->table('accounting_batches')->where('id',$id)->update(['state'=>$state,'remote_id'=>$remote,'updated_at'=>now()]);
            $ctx->audit('accounting.'.$state,'accounting_batch',$id,'sending',compact('state','remote'));
            if ($state === 'review') $ctx->notify('accounting','Review Zoho journal '.$reference.' before reconciling.');
        });
        return back()->with('status',$state === 'draft' ? 'Draft created. Review it in Zoho Books.' : 'Check '.$reference.' in Zoho. Automatic resend is blocked.');
    }
}
