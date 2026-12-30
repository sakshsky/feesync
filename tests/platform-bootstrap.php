<?php
// An isolated, transient database. Never read a host's active connection for tests.
require __DIR__.'/../vendor/autoload.php';
foreach (['APP_ENV'=>'testing','DB_CONNECTION'=>'sqlite','DB_DATABASE'=>':memory:','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)), 'SESSION_DRIVER'=>'array','MAIL_MAILER'=>'array','CACHE_STORE'=>'array','QUEUE_CONNECTION'=>'sync'] as $k=>$v) {
    putenv("$k=$v"); $_ENV[$k]=$_SERVER[$k]=$v;
}
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sandbox','database.connections.sandbox'=>['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true], 'mail.default'=>'array','platform.demo'=>true]);
(require database_path('standalone/2026_01_01_000000_create_users.php'))->up();
foreach(glob(database_path('migrations/2026_12_30_*.php')) as $migration) (require $migration)->up();
return $app;
