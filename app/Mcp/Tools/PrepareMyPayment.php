<?php
namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('prepare_my_payment')]
#[IsReadOnly(true)]
#[Description('Find the linked child and fee for a payment report. Returns choices or a preview. Writes nothing. If there are several choices ask for the invoice before continuing.')]
final class PrepareMyPayment extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['child'=>$schema->string()->description('Student name or school ID'), 'invoice_id'=>$schema->integer()->min(1)];
    }

    public function handle(Request $request): Response
    {
        $args = $request->validate(['child'=>'sometimes|string|min:1|max:100','invoice_id'=>'sometimes|integer|min:1']);
        $query = DB::table('feesync_guardians as g')->join('students as s','s.student_id','=','g.student_id')
            ->join('fee_invoices as i','i.student_id','=','s.student_id')
            ->join('users as u','u.id','=','g.user_id')->where('u.feesync_role','parent')
            ->where('g.user_id',$request->user()->getAuthIdentifier());
        if (isset($args['child'])) {
            $name = trim($args['child']);
            $query->where(fn($q) => $q->where('s.student_id',$name)->orWhereRaw('LOCATE(?, s.full_name) > 0',[$name]));
        }
        if (isset($args['invoice_id'])) {
            $query->where('i.invoice_id',$args['invoice_id']);
        } else {
            $query->whereIn('i.status',['Pending','Verification_Pending']);
        }
        $rows = $query->orderBy('i.due_date')->orderBy('i.invoice_id')->limit(21)->get([
            's.full_name','s.student_id','s.class_section','i.invoice_id','i.fee_period','i.amount_due','i.due_date','i.status'
        ]);
        $step = match (true) {
            $rows->isEmpty() => 'no_matching_invoice', $rows->count()>1 => 'choose_invoice',
            $rows[0]->status==='Verification_Pending' => 'already_under_review',
            $rows[0]->status!=='Pending' => 'check_invoice_status', default => 'review_before_submission',
        };
        $link=rtrim(config('app.url'),'/').'/family/report';
        if ($step==='review_before_submission') {$link.='/'.$rows[0]->invoice_id;}
        return Response::text(json_encode(['portal_url'=>$link,'next_step'=>$step, 'currency'=>'INR', 'choices'=>$rows->take(20)->values(),
            'more_choices'=>$rows->count()>20], JSON_THROW_ON_ERROR));
    }
}
