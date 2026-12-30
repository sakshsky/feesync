<?php

use App\Platform\Operations;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;

foreach (['operations','purge','uptime'] as $task) {
    Artisan::command('feesync:'.$task, function (Operations $ops) use ($task) {
        return $ops->check($task) ? 0 : 1;
    });
}
Schedule::command('feesync:operations')->everyMinute()->withoutOverlapping(10);
Schedule::command('feesync:purge')->dailyAt('02:10')->timezone('Asia/Kolkata')->withoutOverlapping(90);
Schedule::command('feesync:uptime')->everyFiveMinutes()->withoutOverlapping(5);

Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event) {
    $command = (string)($event->task->command ?? '');
    if (preg_match('/feesync:([a-z-]+)/',$command,$matches)
        && !in_array($matches[1],['operations','purge','uptime'],true)) {
        app(Operations::class)->record($matches[1],false);
    }
});
