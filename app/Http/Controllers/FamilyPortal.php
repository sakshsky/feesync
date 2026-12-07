<?php

namespace App\Http\Controllers;

use App\Services\FamilyInbox;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FamilyPortal
{
    public function home(Request $request, FamilyInbox $inbox)
    {
        if (!$user = $request->user()) {
            return view('account');
        }
        if ($user->feesync_role === 'admin') {
            return redirect()->route('school');
        }
        abort_unless($user->feesync_role === 'parent', 403);
        $family = DB::table('feesync_guardians as g')->join('students as s','s.student_id','=','g.student_id')
            ->where('g.user_id',$user->id)->orderBy('s.full_name')->get(['s.student_id','s.full_name','s.class_section','s.parent_phone']);
        $children=$family->pluck('student_id');
        $balances=DB::table('fee_invoices')->whereIn('student_id',$children)->select('student_id')
            ->selectRaw("SUM(CASE WHEN status='Pending' THEN amount_due ELSE 0 END) AS payable, SUM(CASE WHEN status='Verification_Pending' THEN amount_due ELSE 0 END) AS awaiting")
            ->groupBy('student_id')->get()->keyBy('student_id');
        $selected=(string)$request->query('child','');
        abort_if($selected!=='' && !$children->containsStrict($selected),404);
        $invoices = DB::table('fee_invoices as i')->join('students as s', 's.student_id', '=', 'i.student_id')
            ->whereIn('i.student_id', $children)->when($selected!=='', fn($q)=>$q->where('i.student_id',$selected))->orderByDesc('i.invoice_id')
            ->paginate(20, ['i.*', 's.full_name'])->withQueryString();
        $cases=PaymentCases::visible($user->id)->orderByDesc('c.updated_at')->paginate(15,['c.*'],'cases')->withQueryString();
        $cursor = $request->validate(['before_message_id'=>'sometimes|integer|min:1']);
        $page = $inbox->page($user->id, true, $cursor['before_message_id'] ?? null);
        return view('family.home', [
            'invoices' => $invoices, 'inbox' => $page, 'cases'=>$cases,
            'family'=>$family,'balances'=>$balances,'selected'=>$selected,'wa'=>DB::table('fee_wa_accounts')->where('user_id',$user->id)->first(),
            'school' => $children->isEmpty() ? null : DB::table('school_settings')->orderBy('id')->first(),
        ]);
    }

    public function read(Request $request, int $message, FamilyInbox $inbox)
    {
        abort_unless($inbox->markRead($request->user()->id, $message), 404);
        return back()->with('status','Message marked as read.');
    }

}
