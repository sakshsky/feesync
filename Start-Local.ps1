param([switch]$Initialize)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
function Invoke-Php {
    & php @args
    if ($LASTEXITCODE -ne 0) { throw 'PHP command failed.' }
}
if (!(Get-Command php -ErrorAction SilentlyContinue)) { throw 'Open a terminal with PHP 8.4.1+ available, for example the Herd terminal.' }
Invoke-Php install/prepare.php
if (!(Test-Path -LiteralPath '.env')) {
    Copy-Item -LiteralPath '.env.example' -Destination '.env'
    Write-Host 'Created .env. Set your disposable MySQL database and credentials, then rerun with -Initialize.'
    return
}
if ($Initialize) {
    # Only the standalone demo uses this initializer. Existing school data follows the integration instructions.
    if (!(Select-String -Path '.env' -Pattern '^DB_DATABASE=feesync_parent_local\s*$' -Quiet)) {
        throw 'Standalone initialization uses the dedicated feesync_parent_local database.'
    }
    & composer install --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Composer install failed.' }
    if (Select-String -Path '.env' -Pattern '^APP_KEY=\s*$' -Quiet) { Invoke-Php artisan key:generate }
    Invoke-Php artisan migrate --path=database/standalone
    Invoke-Php artisan migrate --path=vendor/laravel/passport/database/migrations
    Invoke-Php artisan migrate
    Invoke-Php artisan vendor:publish --tag=mcp-views
    if (!(Test-Path -LiteralPath 'storage/oauth-private.key')) { Invoke-Php artisan passport:keys }
}
if (!(Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Run Start-Local.ps1 -Initialize first.' }
Invoke-Php artisan serve --host=127.0.0.1 --port=8027
