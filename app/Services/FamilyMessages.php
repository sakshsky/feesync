<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class FamilyMessages
{
    public function emailEnabled(): bool
    {
        return config('customer.email_enabled') && in_array(config('mail.default'), ['smtp', 'sendmail'], true);
    }

    public function reminders(): void
    {
        $today = now('Asia/Kolkata');
        DB::statement("INSERT INTO feesync_messages
            (user_id, invoice_id, event_key, subject, mail_status, available_at, created_at, updated_at)
            SELECT u.id, i.invoice_id, CONCAT('due-', i.invoice_id, '-', ?), 'School fee reminder', ?, NOW(), NOW(), NOW()
            FROM fee_invoices i JOIN feesync_guardians g ON g.student_id=i.student_id JOIN users u ON u.id=g.user_id
            WHERE u.feesync_role='parent' AND i.status='Pending' AND i.due_date<=? AND NOT EXISTS (SELECT 1 FROM fee_collections k WHERE k.id=i.collection_id AND k.state='Closed')
            ON DUPLICATE KEY UPDATE id=feesync_messages.id",
            [$today->toDateString(), $this->emailEnabled() ? 'queued' : 'portal', $today->addDays(3)->toDateString()]);
    }

    public function announce(string $requestId, string $subject, string $body, ?string $email): int
    {
        $filter = $email === null ? '' : ' AND u.email=?';
        $params = ['notice-'.$requestId, $subject, $body, $this->emailEnabled() ? 'queued' : 'portal'];
        if ($email !== null) {
            $params[] = $email;
        }
        return DB::affectingStatement("INSERT INTO feesync_messages
            (user_id, event_key, subject, body, mail_status, available_at, created_at, updated_at)
            SELECT u.id, ?, ?, ?, ?, NOW(), NOW(), NOW() FROM users u
            WHERE u.feesync_role='parent' AND EXISTS (SELECT 1 FROM feesync_guardians g WHERE g.user_id=u.id)".$filter."
            ON DUPLICATE KEY UPDATE id=feesync_messages.id", $params);
    }

    public function deliver(): void
    {
        if (!$this->emailEnabled()) {
            return;
        }
        // An interrupted SMTP handoff has an unknown result. Hold it for review
        // instead of automatically sending the same message again.
        DB::table('feesync_messages')->where('mail_status', 'sending')
            ->whereRaw('updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)')->update(['mail_status' => 'review']);
        $pending = DB::table('feesync_messages')->where('mail_status', 'queued')
            ->whereRaw('available_at <= NOW()')->orderBy('id')->limit(50)->get();
        foreach ($pending as $notice) {
            $row = DB::table('feesync_messages')->where('id', $notice->id);
            if (!(clone $row)->where('mail_status', 'queued')->update(['mail_status'=>'sending', 'updated_at'=>DB::raw('NOW()')])) {
                continue;
            }
            try {
                $user = DB::table('users')->where('id', $notice->user_id)->where('feesync_role', 'parent')->first();
                $links = DB::table('feesync_guardians')->where('user_id', $notice->user_id);
                if (str_starts_with($notice->event_key,'receipt-')) {
                    $links->whereIn('student_id',DB::table('fee_receipts')->where('invoice_id',substr($notice->event_key,8))->select('student_code'));
                }
                $invoice = null;
                if ($notice->invoice_id) {
                    $invoice = DB::table('fee_invoices as i')->join('students as s', 's.student_id', '=', 'i.student_id')
                        ->whereIn('i.student_id', (clone $links)->select('student_id'))
                        ->where('i.invoice_id', $notice->invoice_id)->where('i.status','Pending')
                        ->whereNotExists(fn($q)=>$q->from('fee_collections as k')->whereColumn('k.id','i.collection_id')->where('k.state','Closed'))
                        ->when(!str_starts_with($notice->event_key,'issued-'),fn($q)=>$q->where('i.due_date','<=',now('Asia/Kolkata')->addDays(3)->toDateString()))
                        ->first(['i.*', 's.full_name']);
                    if (!str_starts_with($notice->event_key,'issued-') && !str_ends_with($notice->event_key, '-'.now('Asia/Kolkata')->toDateString())) {
                        $invoice = null;
                    }
                }
                if (!$user || !$links->exists() || str_ends_with(strtolower($user->email), '.invalid') || ($notice->invoice_id && !$invoice)) {
                    $row->update(['mail_status' => 'skipped']);
                    continue;
                }
                $school = DB::table('school_settings')->orderBy('id')->first();
                if ($invoice && (!$school?->upi_id || !$school->qr_image_url || !$school->bank_details)) {
                    $row->update(['mail_status'=>'queued', 'available_at'=>DB::raw('DATE_ADD(NOW(), INTERVAL 15 MINUTE)')]);
                    continue;
                }
                Mail::send('family.email', compact('notice','invoice','school'), function ($mail) use ($user,$notice) {
                    $mail->to($user->email)->subject($notice->subject);
                });
                $row->update(['mail_status' => 'sent', 'updated_at'=>DB::raw('NOW()')]);
            } catch (Throwable $e) {
                $row->update(['mail_status' => 'review', 'updated_at'=>DB::raw('NOW()')]);
                Log::error('FeeSync message delivery needs review.', ['message_id'=>$notice->id, 'error'=>get_class($e)]);
            }
        }
    }
}
