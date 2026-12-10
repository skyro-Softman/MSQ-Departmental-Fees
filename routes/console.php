<?php

use Illuminate\Support\Facades\Schedule;

// Needs one cron entry on the server:  * * * * * cd /path/to/app && php artisan schedule:run
Schedule::command('payments:reverify')->everyTenMinutes()->withoutOverlapping();
Schedule::command('payments:reverify --abandoned')->hourly()->withoutOverlapping();
Schedule::command('payments:abandon-stale')->hourly()->withoutOverlapping();

// Daily database backup (NFR-04). Test the restore: see docs/DEPLOYMENT.md.
Schedule::command('backup:database')->dailyAt('02:00')->withoutOverlapping();
