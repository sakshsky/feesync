param([string]$Php='php',[int]$Port=8028)
$ErrorActionPreference='Stop'
Set-Location -LiteralPath $PSScriptRoot
if (Test-Path '.env') {throw 'Use a clean release directory, separate from any configured site.'}
if (Test-Path 'bootstrap/cache/config.php') {throw 'Use an unconfigured copy without cached settings.'}
if (!(Test-Path 'vendor/autoload.php')) {
    & tar.exe -xf install/fresh-runtime.zip vendor
    if ($LASTEXITCODE) {throw 'Extract install/fresh-runtime.zip first.'}
}
$env:APP_NAME='FeeSync Preview'
$env:APP_ENV='local'
$env:APP_URL="http://127.0.0.1:$Port"
$env:APP_DEBUG='false'
$env:APP_KEY='base64:'+[Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes([guid]::NewGuid().ToString('N')))
$env:FEESYNC_DEMO='true'
$env:FEESYNC_PREVIEW='true'
$env:DB_CONNECTION='sqlite'
$env:DB_URL=''
$env:DB_DATABASE=Join-Path $PSScriptRoot ('storage\app\private\sandbox-'+[guid]::NewGuid().ToString('N')+'.sqlite')
$env:SESSION_DRIVER='file'
$env:SESSION_COOKIE='feesync_preview_session'
$env:MAIL_MAILER='array'
$env:CACHE_STORE='file'
$env:QUEUE_CONNECTION='sync'
& $Php install/demo-db.php
if ($LASTEXITCODE) {throw 'Preview setup failed. Check PHP 8.4.1+, PDO SQLite and file permissions.'}
Write-Host "Open $env:APP_URL and choose Explore demo. Use sample data only. Press Ctrl+C to stop."
Set-Location public
& $Php -S "127.0.0.1:$Port" ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
