<?php
// Run after importing the demo and migrating a disposable fs_office_ database.
use App\Models\User;
use App\Services\CaseLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_starts_with(DB::connection()->getDatabaseName(),'fs_office_')) {throw new RuntimeException('Use a disposable fs_office_ schema.');}

if (($argv[1]??'')==='worker') {
    [,,$case,$staff,$reference,$dir,$slot]=$argv;
    file_put_contents($dir.'/ready'.$slot,'ready');
    $deadline=time()+180;
    while(!is_file($dir.'/go') && time()<$deadline){usleep(20000);clearstatcache();}
    if(!is_file($dir.'/go')){exit(2);}
    app(CaseLedger::class)->approve((int)$case,(int)$staff,['reference'=>$reference,'amount'=>'1500.00','bank_date'=>now('Asia/Kolkata')->toDateString(),'reason'=>'QA verified synthetic credit']);
    exit(0);
}

$parent=User::where('email','family.rao@example.invalid')->firstOrFail();
$staff=new User();$staff->forceFill(['name'=>'QA','email'=>Str::uuid().'@example.invalid','feesync_role'=>'admin','password'=>'disabled'])->save();
$fee=DB::table('fee_invoices')->insertGetId(['student_id'=>'DEMO-202','fee_period'=>'Race '.Str::random(8),'amount_due'=>'1500.00','due_date'=>now()->toDateString(),'status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
$reference=(string)random_int(100000000000,999999999999);
$case=app(CaseLedger::class)->submit($parent->id,['report_id'=>(string)Str::uuid(),'fee_id'=>$fee,'amount_inr'=>'1500.00','transaction_reference'=>$reference,'field_confidences'=>['amount_inr'=>.98,'transaction_reference'=>.98]]);
$dir=sys_get_temp_dir().'/feesync-race-'.Str::uuid();mkdir($dir);
$workers=[];
try {
    for ($i=0;$i<2;$i++) {
        $workers[]=proc_open([PHP_BINARY,'-d','extension=sodium',__FILE__,'worker',(string)$case->id,(string)$staff->id,$reference,$dir,(string)$i],
            [0=>['pipe','r'],1=>['file',$dir.'/out'.$i,'w'],2=>['file',$dir.'/err'.$i,'w']],$pipes,base_path(),null,['bypass_shell'=>true]);
        fclose($pipes[0]);
    }
    $limit=time()+160;
    while((!is_file($dir.'/ready0') || !is_file($dir.'/ready1')) && time()<$limit) {usleep(50000);clearstatcache();}
    if(!is_file($dir.'/ready0') || !is_file($dir.'/ready1')) {throw new RuntimeException('Both clients must reach the barrier.');}
    file_put_contents($dir.'/go','go');
    foreach($workers as $i=>$process) {if(proc_close($process)!==0){throw new RuntimeException('Concurrent approval failed: '.file_get_contents($dir.'/err'.$i));}}
    if(DB::table('fee_receipts')->where('invoice_id',$fee)->count()!==1 || DB::table('fee_case_events')->where('case_id',$case->id)->where('action','Bank credit confirmed')->count()!==1
        || DB::table('feesync_messages')->where('user_id',$parent->id)->where('event_key','receipt-'.$fee)->count()!==1){throw new RuntimeException('Settlement was not atomic.');}
    echo "PASS two independent database clients approve together: one receipt, one transition, one parent notification.\n";
}finally{
    foreach($workers as $worker){if(is_resource($worker)){proc_terminate($worker);proc_close($worker);}}
    foreach(glob($dir.'/*') as $file){unlink($file);}rmdir($dir);
}
