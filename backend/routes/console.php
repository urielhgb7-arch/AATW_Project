<?php

use App\Jobs\MarkOverdueFees;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new MarkOverdueFees)->dailyAt('00:00')->timezone('Africa/Porto-Novo');

// Rappels J-7 et J-2 exécutés entre 8h et 20h heure du Bénin (US-38).
Schedule::command('reminders:send-due')
    ->hourly()
    ->between('08:00', '20:00')
    ->timezone('Africa/Porto-Novo')
    ->withoutOverlapping();
