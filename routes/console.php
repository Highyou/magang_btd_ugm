<?php

use App\Jobs\CloseStaleRevisionJob;
use App\Jobs\ExpireContentJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ExpireContentJob)->everyMinute();
Schedule::job(new CloseStaleRevisionJob)
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
