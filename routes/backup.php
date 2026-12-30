<?php

use App\Platform\{Backup, Operations, Org};
use Illuminate\Support\Facades\{Artisan, Log, Schedule};

Artisan::command('feesync:backup', function () {
    try {
        $archive = app(Backup::class)->create();
        Org::record(null, 'system', null, 'backup.created', 'backup', $archive);
        app(Operations::class)->record('backup', true);
        $this->info('Backup saved as '.$archive);
        return 0;
    } catch (Throwable $error) {
        Log::error('FeeSync backup failed.', ['type'=>$error::class]);
        $this->error('Backup failed. Check storage permissions, key, PHP extensions and database tools. See docs/BACKUP.md.');
        return 1;
    }
})->purpose('Create an authenticated, encrypted database and private file backup');

Artisan::command('feesync:restore-drill {archive} {--database=} {--defaults-file=}', function () {
    // A recovery machine may have no active application database yet.
    try {
        $name = $this->argument('archive');
        $directory = app(Backup::class)->drill($name, $this->option('database'), $this->option('defaults-file'));
        Log::notice('FeeSync restore drill completed.', ['archive'=>$name]);
        $this->info('Restored into a fresh drill directory at '.$directory);
        $this->warn('Restricted plaintext files are present. Securely remove drill files and the drill database when finished.');
        return 0;
    } catch (Throwable $error) {
        Log::error('FeeSync restore drill failed.', ['type'=>$error::class]);
        $this->error('Restore failed. Verify the archive, key, destination and permissions. A failed import may leave a partial drill database.');
        return 1;
    }
})->purpose('Restore one backup in isolation without replacing application files or the active database');

if (config('platform.backup_dir')) {
    Schedule::command('feesync:backup')->dailyAt('03:45')->timezone('Asia/Kolkata')->withoutOverlapping(120);
}
