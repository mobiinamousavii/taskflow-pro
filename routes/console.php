<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// هر ساعت یک‌بار این دستور رو اجرا کن تا ددلاین‌ها رو چک کنه
Schedule::command('tasks:check-deadlines')->hourly();