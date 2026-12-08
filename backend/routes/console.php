<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sauvegarde quotidienne de la base (rotation de 14 jours).
Schedule::command('sauvegarde:executer')->dailyAt('02:00');

Schedule::command('resume:hebdomadaire')->weeklyOn(1, '07:00');
Schedule::command('sante:alertes')->dailyAt('09:00');
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:00');
