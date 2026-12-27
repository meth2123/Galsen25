<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::command('game:check-timeouts')
    ->everyFiveSeconds()
    ->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('tournaments:sync')
    ->everyMinute()
    ->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('leagues:close-week')->weeklyOn(0, '23:59')->timezone('Africa/Dakar');
