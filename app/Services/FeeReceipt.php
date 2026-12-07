<?php
namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

final class FeeReceipt
{
    public function pdf(int $invoice): string
    {
        $receipt=DB::table('fee_receipts')->where('invoice_id',$invoice)->first();
        abort_unless($receipt,404);
        $opts=new Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'defaultFont'=>'DejaVu Sans']);
        $pdf=new Dompdf($opts);
        $pdf->loadHtml(view('office.receipt',compact('receipt'))->render(),'UTF-8');
        $pdf->setPaper('A5');
        $pdf->render();
        return $pdf->output();
    }
}
