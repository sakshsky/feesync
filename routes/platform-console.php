<?php
use App\Platform\{Access,BankReconciler,ChatEngine,Finance,Legacy,Org};
use Illuminate\Support\Facades\{Artisan,DB,Schedule};

Artisan::command('feesync:owner {email}',function() {
    $email=strtolower($this->argument('email'));
    $password=$this->secret('New owner password (14 to 72 characters)');
    $v=validator(compact('email','password'),['email'=>'required|email|max:190|unique:users,email','password'=>'required|string|min:14|max:72'])->validate();
    $id=Access::account($v+['name'=>'Platform owner'],'super_admin');
    Org::record(null,'system',null,'owner.created','user',$id);
    $this->info('Sign in at /access with the password and the email code.');
});
Artisan::command('feesync:sync-legacy',fn()=>app(Legacy::class)->sync());
Artisan::command('feesync:chat',function(ChatEngine $engine) { $engine->run(); });
Artisan::command('feesync:cycles',function(Finance $finance) {
    foreach(DB::table('organizations')->whereIn('status',['pilot','live'])->where('is_demo',false)->where('slug','!=','legacy-school')->pluck('id') as $id)
        $finance->generate(Org::system($id));
});
Artisan::command('feesync:match',function(BankReconciler $bank) {
    foreach(DB::table('organizations')->whereIn('status',['pilot','live'])->where('is_demo',false)->where('verification_mode','BANK_MATCH')->where('slug','!=','legacy-school')->pluck('id') as $id)
        $bank->reconcile(Org::system($id));
});
Schedule::command('feesync:chat')->everyMinute()->withoutOverlapping(10);
Schedule::command('feesync:match')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('feesync:cycles')->dailyAt('00:05')->timezone('Asia/Kolkata')->withoutOverlapping(60);
Schedule::command('feesync:sync-legacy')->dailyAt('01:00')->timezone('Asia/Kolkata')->withoutOverlapping(60);
foreach (['backup','operations'] as $module) if (is_file(__DIR__.'/'.$module.'.php')) require __DIR__.'/'.$module.'.php';
