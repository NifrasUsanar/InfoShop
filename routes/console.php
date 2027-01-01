<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('activitylog:clean --days=90')->dailyAt('02:00');

// Loyalty batches earn an expiry date when they are awarded.
Schedule::command('loyalty:expire-points')->dailyAt('02:30');

// A counter pulls from its master and pushes its sales up. The command decides
// by itself when the next round is due, so the interval the counter was
// configured with is the one that counts.
Schedule::command('pos:sync')->everyMinute()->withoutOverlapping();

// The journal of the master keeps the changes a counter can still learn about.
// A counter that was away longer than this pulls the whole table instead.
Schedule::command('pos:prune-journal --days=30')->dailyAt('03:00');