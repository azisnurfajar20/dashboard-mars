<?php

use App\Services\AutomationRunner;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    $runner = app(AutomationRunner::class);
    $runner->processOverdueFollowUps();
    $runner->processScheduledReminders();
})
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->name('mars-overdue-follow-up-automation')
    ->withoutOverlapping();
