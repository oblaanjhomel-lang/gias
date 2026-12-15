<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reminders: overdue reports, signatures, evaluation windows / reviews, Monday digest.
// Locally: `php artisan schedule:work`. In production: a cron entry for `schedule:run`.
Schedule::command('gias:send-reminders')
    ->dailyAt('08:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

// Module 5R: auto-submit timed skills attempts whose time ran out.
Schedule::command('gias:close-expired-attempts')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Module 11: delete GIAS Assistant conversations past gias.assistant.retention_days.
Schedule::command('gias:prune-assistant')
    ->dailyAt('02:30')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

// Photo check-in: delete check-in photos 90 days (gias.check_in.photo_retention_days) after
// the deployment closes or is withdrawn; the times and statuses stay.
Schedule::command('gias:purge-check-in-photos')
    ->dailyAt('02:45')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();
