<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('api:vaciar-respuestas')->dailyAt('03:00')->timezone('America/Lima');
