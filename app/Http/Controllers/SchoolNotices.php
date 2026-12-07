<?php

namespace App\Http\Controllers;

use App\Services\FamilyMessages;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SchoolNotices
{
    public function paymentAlerts()
    {
        $stats=DB::table('fee_cases')->whereNotIn('state',['Paid','Duplicate'])->selectRaw('COUNT(*) AS pending, MAX(id) AS latest')->first();
        $stats->replies=DB::table('fee_case_events')->max('id')??0;
        return response()->json($stats)->header('Cache-Control','no-store');
    }

    public function home(FamilyMessages $messages)
    {
        $activity = DB::table('feesync_messages')->select('event_key','subject','mail_status','wa_state')
            ->selectRaw('COUNT(*) AS recipients, MAX(id) AS last_id')
            ->groupBy('event_key','subject','mail_status','wa_state')->orderByDesc('last_id')->limit(20)->get();
        $summary=$this->paymentAlerts()->getData();
        return view('family.school', [
            'school' => DB::table('school_settings')->orderBy('id')->first(),
            'activity' => $activity, 'emailEnabled' => $messages->emailEnabled(),
            'requestId' => (string) Str::uuid(),
            'summary'=>$summary,
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'school_name'=>['required','string','max:200'], 'upi_id'=>['required','string','max:150','regex:/\A[\w.+-]+@[\w.-]+\z/'],
            'bank_details'=>['required','string','max:2000'],
            'qr'=>['nullable','file','mimetypes:image/png,image/jpeg','dimensions:min_width=1,min_height=1','max:2048'],
        ]);
        $existing = DB::table('school_settings')->orderBy('id')->first();
        $values = ['school_name'=>$data['school_name'], 'upi_id'=>$data['upi_id'], 'bank_details'=>$data['bank_details'], 'updated_at'=>now()];
        if ($file = $request->file('qr')) {
            $name = hash_file('sha256', $file->getRealPath()).($file->getMimeType() === 'image/png' ? '.png' : '.jpg');
            abort_unless($file->storeAs('fee-qr', $name, 'local'), 500);
            $values['qr_image_url'] = route('family.qr', ['name'=>$name]);
        } elseif (!$existing?->qr_image_url) {
            return back()->withErrors(['qr'=>'Choose the school’s payment QR image.'])->withInput();
        }
        DB::table('school_settings')->updateOrInsert(['id'=>$existing->id ?? 1], $values);
        return back()->with('status','School payment instructions saved.');
    }

    public function announce(Request $request, FamilyMessages $messages)
    {
        $data = $request->validate([
            'request_id'=>['required','uuid'], 'audience'=>['required','in:all,one'],
            'email'=>['exclude_unless:audience,one','required','email','max:254'],
            'subject'=>['required','string','max:140','not_regex:/[\r\n]/'], 'body'=>['required','string','max:4000'],
        ]);
        $count = $messages->announce($data['request_id'], $data['subject'], $data['body'], $data['email'] ?? null);
        return back()->with('status', $count ? "Notice published for {$count} parent account(s)." : 'No new recipients. Check the parent link or the recent activity below.');
    }

    public function qr(string $name)
    {
        $disk = Storage::disk('local');
        $path = 'fee-qr/'.$name;
        abort_unless($disk->exists($path), 404);
        return $disk->response($path, $name, ['Content-Type'=>str_ends_with($name,'.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options'=>'nosniff', 'Cache-Control'=>'public, max-age=86400'], 'inline');
    }
}
