<?php
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Services\FamilyMessages;
use Illuminate\Support\Facades\Schedule;

Artisan::command('feesync:link-parent {email} {student}', function () {
    $email = strtolower(trim($this->argument('email')));
    $student = $this->argument('student');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !DB::table('students')->where('student_id', $student)->exists()) {
        $this->error('Supply a valid school-verified parent email and an existing student ID.');
        return 1;
    }

    $user = User::where('email', $email)->first();
    if ($user && $user->feesync_role !== 'parent') {
        $this->error('This account has a different school role.');
        return 1;
    }
    $newPassword = null;
    if (!$user) {
        $newPassword = $this->secret('Enter a new parent password (at least 14 characters)');
        if (!is_string($newPassword) || strlen($newPassword) < 14) {
            $this->error('A password of at least 14 characters is required.');
            return 1;
        }
    }

    DB::transaction(function () use ($user, $newPassword, $email, $student) {
        if (!$user) {
            $user = new User();
            $user->forceFill(['name' => 'Parent', 'email' => $email, 'feesync_role' => 'parent',
                'password' => Hash::make($newPassword)])->save();
        }
        DB::table('feesync_guardians')->updateOrInsert(['user_id' => $user->id, 'student_id' => $student]);
    });
    $this->info('Parent access linked.');
    return 0;
})->purpose('Link a school-verified parent account to one student');

Artisan::command('feesync:create-school-admin {email}', function () {
    $email = strtolower(trim($this->argument('email')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists()) {
        $this->error('Enter a valid, unused school staff email address.');
        return 1;
    }
    $password = $this->secret('New school admin password (at least 14 characters)');
    if (!is_string($password) || strlen($password) < 14) {
        $this->error('A password of at least 14 characters is required.');
        return 1;
    }
    (new User())->forceFill(['name'=>'School admin','email'=>$email,'feesync_role'=>'admin',
        'password'=>Hash::make($password)])->save();
    $this->info('Staff login created. Open /school/login.');
});
Artisan::command('feesync:reminders', function (FamilyMessages $messages) {
    $messages->reminders();
    $this->info('Due reminders prepared.');
});
Artisan::command('feesync:deliver', function (FamilyMessages $messages) {
    $messages->deliver();
});
Schedule::command('feesync:reminders')->dailyAt('09:00')->timezone('Asia/Kolkata')->withoutOverlapping(15);
Schedule::command('feesync:deliver')->everyMinute()->withoutOverlapping(15);
Artisan::command('feesync:whatsapp', function (\App\Services\WhatsAppFamilies $channel) { $channel->run(); });
Schedule::command('feesync:whatsapp')->everyMinute()->withoutOverlapping(15);

Artisan::command('feesync:escalate', function () {
    $ids=DB::table('fee_cases')->whereNotNull('follow_up_at')->where('follow_up_at','<=',now())->whereNull('escalated_at')
        ->whereIn('state',['Unattributed','Missing reference','Query'])->orderBy('follow_up_at')->limit(200)->pluck('id');
    foreach($ids as $id){
        DB::transaction(function()use($id) {
            $changed=DB::table('fee_cases')->where('id',$id)->where('follow_up_at','<=',now())->whereNull('escalated_at')
                ->whereIn('state',['Unattributed','Missing reference','Query'])->update(['escalated_at'=>now(),'updated_at'=>now()]);
            if($changed){\App\Services\CaseLedger::event($id,null,'Office follow-up due');}
        });
    }
});
Schedule::command('feesync:escalate')->everyMinute()->withoutOverlapping(5);
require __DIR__.'/platform-console.php';
