<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FamilyInbox
{
    private function visible(int $user): Builder
    {
        $today = now('Asia/Kolkata');
        return DB::table('feesync_messages as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('fee_invoices as i', 'i.invoice_id', '=', 'm.invoice_id')
            ->leftJoin('students as s', 's.student_id', '=', 'i.student_id')
            ->where('m.user_id', $user)->where('u.feesync_role','parent')
            ->whereExists(function ($links) {
                $links->selectRaw('1')->from('feesync_guardians as g')->whereColumn('g.user_id','m.user_id')
                    ->where(fn($f)=>$f->where('m.event_key','not like','receipt-%')->orWhereExists(fn($r)=>$r->selectRaw('1')->from('fee_receipts as rec')
                        ->whereColumn('rec.student_code','g.student_id')->whereRaw("m.event_key=CONCAT('receipt-',rec.invoice_id)")))
                    ->where(fn ($f) => $f->whereNull('m.invoice_id')->orWhereColumn('g.student_id','i.student_id'));
            })->where(fn ($f) => $f->whereNull('m.invoice_id')
                ->orWhere(fn ($initial) => $initial->where('m.event_key','like','issued-%')->where('i.status','Pending'))
                ->orWhere(fn ($followup) => $followup->where('m.event_key','like','question-%')
                    ->where('i.status','Verification_Pending')->whereExists(fn ($q) => $q->selectRaw('1')->from('fee_review_questions as q')
                        ->whereColumn('q.parent_id','m.user_id')->whereRaw("m.event_key=CONCAT('question-',q.id)")->whereNull('q.answered_at')))
                ->orWhere(fn ($due) => $due->where('m.event_key','like','due-%')->where('i.status','Pending')
                ->where('i.due_date','<=',$today->copy()->addDays(3)->toDateString())
                ->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('feesync_messages as n')
                    ->whereColumn('n.user_id','m.user_id')->whereColumn('n.invoice_id','m.invoice_id')
                    ->where('n.event_key','like','due-%')->whereColumn('n.id','>','m.id'))));
    }

    public function page(int $user, bool $includeRead = false, ?int $before = null): array
    {
        $query = $this->visible($user);
        if (!$includeRead) {
            $query->whereNull('m.read_at');
        }
        if ($before !== null) {
            $query->where('m.id','<',$before);
        }
        $rows = $query->orderByDesc('m.id')->limit(21)->get([
            'm.event_key','m.id AS message_id','m.subject','m.body','m.created_at','m.read_at','m.invoice_id',
            's.full_name AS student','i.amount_due AS amount_inr','i.due_date','i.status AS invoice_status',
        ]);
        $messages = $rows->take(20)->values();
        foreach ($messages as $message) {
            if (str_starts_with($message->event_key,'question-')) {
                $message->reply_url = rtrim(config('app.url'),'/').'/';
            }
            if($message->invoice_id && !isset($message->reply_url)){$message->fee_url=rtrim(config('app.url'),'/').'/family/report/'.$message->invoice_id;}
            unset($message->event_key);
        }
        $instructions = $messages->contains(fn ($m) => $m->invoice_id !== null && !isset($m->reply_url))
            ? DB::table('school_settings')->orderBy('id')->first(['school_name','upi_id','qr_image_url','bank_details']) : null;
        return ['messages'=>$messages, 'payment_instructions'=>$instructions,
            'next_before_message_id'=>$rows->count() > 20 ? $messages->last()->message_id : null];
    }

    public function markRead(int $user, int $message): bool
    {
        if (!$this->visible($user)->where('m.id',$message)->exists()) {
            return false;
        }
        DB::table('feesync_messages')->where('id',$message)->where('user_id',$user)->whereNull('read_at')
            ->update(['read_at'=>now()]);
        return true;
    }
}
