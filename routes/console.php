<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('webhooks:retry-due')->everyMinute()->withoutOverlapping();
