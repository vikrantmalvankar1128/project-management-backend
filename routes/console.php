<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reminders:due', function () {
    app(\App\Http\Controllers\API\EmailNotificationController::class)
        ->dueReminders(request());
    $this->info('Due date reminders processed.');
})->purpose('Send due soon and overdue task emails');

Schedule::command('reminders:due')->hourly();
