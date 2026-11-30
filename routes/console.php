<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Online courses: retry portal access, flag payments the bank has not confirmed.
// Needs the server cron: * * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('elearning:process')->everyFiveMinutes()->withoutOverlapping();
