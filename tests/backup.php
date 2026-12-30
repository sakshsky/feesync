<?php

use App\Platform\Backup;
use App\Platform\BackupArchive;
use App\Platform\Org;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

require __DIR__.'/platform-bootstrap.php';

$root = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'feesync-test-'.bin2hex(random_bytes(10));
if (!mkdir($root,0700)) throw new RuntimeException('Cannot prepare disposable backup fixture.');
$checks = 0;
$verify = function (bool $pass, string $message) use (&$checks) {
    if (!$pass) throw new RuntimeException($message);
    ++$checks;
};

try {
    mkdir($root.'/private/nested',0700,true);
    mkdir($root.'/vault',0700);
    $key = base64_encode(random_bytes(32));
    config(['platform.backup_dir'=>$root.'/vault','platform.backup_key'=>$key,
        'filesystems.disks.local.root'=>$root.'/private']);
    $bytes = random_bytes(175000);
    file_put_contents($root.'/private/nested/synthetic.bin',$bytes);
    file_put_contents($root.'/private/info.txt','FAKE PRIVATE MARKER');
    Org::create('Synthetic co-op','society');
    $verify(Artisan::call('feesync:backup')===0, 'Backup CLI');
    $verify(DB::table('platform_runs')->where(['task'=>'backup','result'=>'ok'])->exists(),'Run status');
    $archives = glob($root.'/vault/*.fsb');
    $verify(count($archives)===1 && count(glob($root.'/vault/stage-*'))===0,'Archive published and staging removed');
    $file = basename($archives[0]);
    $encrypted = file_get_contents($archives[0]);
    $verify(str_starts_with($encrypted,'FSB1') && !str_contains($encrypted,'private/info.txt') && !str_contains($encrypted,'FAKE PRIVATE MARKER'),'Private data and names sealed');

    DB::table('organizations')->update(['name'=>'Later revision']);
    file_put_contents($root.'/private/info.txt', 'New version');
    $verify(Artisan::call('feesync:restore-drill',['archive'=>$file])===0,'Restore CLI');
    $drill = glob($root.'/vault/drill-*')[0];
    $pdo = new PDO('sqlite:'.$drill.'/database.sqlite');
    $verify($pdo->query('SELECT name FROM organizations')->fetchColumn()==='Synthetic co-op','Database snapshot recovered');
    $pdo = null;
    $verify(file_get_contents($drill.'/private/nested/synthetic.bin')===$bytes,'Multi-frame file recovered');
    $verify(file_get_contents($drill.'/private/info.txt')==='FAKE PRIVATE MARKER','Private text recovered');
    $verify(DB::table('organizations')->value('name')==='Later revision' && file_get_contents($root.'/private/info.txt')==='New version','Live fixture unchanged');
    $verify(Artisan::call('feesync:restore-drill',['archive'=>'../'.$file])!==0,'Traversal refused');

    $reject = function (string $bytes) use ($archives,$file,$verify) {
        file_put_contents($archives[0],$bytes);
        $verify(Artisan::call('feesync:restore-drill',['archive'=>$file])!==0, 'Invalid archive accepted');
    };
    $reject(substr($encrypted,0,-1));
    $reject($encrypted.'trailing bytes');
    $changed = $encrypted;
    $changed[70000] = chr(ord($changed[70000]) ^ 1);
    $reject($changed);
    config(['platform.backup_key'=>base64_encode(random_bytes(32))]);
    $reject($encrypted);
    config(['platform.backup_key'=>$key]);
    $verify(count(glob($root.'/vault/drill-*'))===1, 'Failed restores cleaned up');

    $zip = new ZipArchive();
    $zip->open($root.'/fake.zip',ZipArchive::CREATE);
    $zip->addFromString('private/../../escape.txt', 'invalid');
    $zip->close();
    $blocked = false;
    try {
        app(BackupArchive::class)->unpack($root.'/fake.zip',$drill);
    } catch (RuntimeException) {
        $blocked = true;
    }
    $verify($blocked && !file_exists($root.'/vault/escape.txt'),'Unsafe ZIP paths refused');

    config(['platform.backup_dir'=>$root.'/private']);
    $verify(Artisan::call('feesync:backup')!==0, 'Self-including backup refused');
    echo "PASS $checks isolated backup and restore checks.\n";
} finally {
    if (is_dir($root) && !is_link($root) && dirname(realpath($root))===realpath(sys_get_temp_dir())
        && preg_match('/\Afeesync-test-[0-9a-f]{20}\z/', basename($root))) {
        File::deleteDirectory($root);
    }
}
