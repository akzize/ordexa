<?php

use Illuminate\Support\Facades\Schedule;

/*
| Shared hosting runs no persistent workers: cron calls `php artisan schedule:run`,
| and each run does bounded work (see config/queue.php worker_max_time).
*/

Schedule::command('queue:work', [
    '--stop-when-empty',
    '--max-time' => config('queue.worker_max_time'),
    '--tries' => 3,
    '--backoff' => 30,
])
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('bounded-queue-worker');

Schedule::command('ops:backup')
    ->dailyAt((string) config('backup.at'))
    ->withoutOverlapping(120)
    ->when(fn (): bool => filled(config('backup.key')))
    ->name('encrypted-backup');
