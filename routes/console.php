<?php

use Illuminate\Support\Facades\Schedule;

// Does nothing unless automatic crawling is switched on in /settings.
Schedule::command('facebook:auto-crawl')->everyMinute()->withoutOverlapping(5);
