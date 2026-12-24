<?php

use App\Jobs\AutoCancelUnconfirmedAppointmentJob;
use App\Jobs\GenerateRecurringAppointments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:appointment-approved-delay-command')->everyFifteenMinutes();

Schedule::job(new GenerateRecurringAppointments)->daily();

Schedule::job(new AutoCancelUnconfirmedAppointmentJob)->everyTwentySeconds();

Schedule::command('app:release-funds-for-completed-appointments')->everyFifteenMinutes();
Schedule::command('app:send-provider-subscription-reminders')->daily();
Schedule::command('app:send-client-appointment-reminders')->everyFifteenMinutes();
Schedule::command('app:retry-failed-booking-refunds')->hourly()->withoutOverlapping();
Schedule::command('app:demo-shop --refresh')->dailyAt('04:00')->withoutOverlapping();
