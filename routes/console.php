<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('dolisaas:remind-expiring')->dailyAt('09:00');
