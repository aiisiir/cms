<?php

use Illuminate\Support\Facades\Schedule;

// Needs `php artisan schedule:run` every minute on the host (docs/deployment-checklist.md).
Schedule::command('cms:purge-trash')->dailyAt('03:30')->withoutOverlapping();
