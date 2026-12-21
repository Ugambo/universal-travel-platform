<?php

use App\Modules\Operations\Support\ScheduledTasks;
use Illuminate\Support\Facades\Schedule;

// Every scheduled task is defined in ScheduledTasks (also listed by the system status report).
ScheduledTasks::register(Schedule::getFacadeRoot());
