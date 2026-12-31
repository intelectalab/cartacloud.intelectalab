<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('api:vaciar-respuestas')->dailyAt('03:00')->timezone('America/Lima');
Schedule::command('base:crear-particiones')->dailyAt('03:30')->timezone('America/Lima');
Schedule::command('comercial:calcular')->dailyAt('04:00')->timezone('America/Lima');
Schedule::command('resumenes:calcular')->dailyAt('05:00')->timezone('America/Lima');
Schedule::command('resumenes:comprobar')->dailyAt('05:30')->timezone('America/Lima');
Schedule::command('pronostico:calcular')->dailyAt('06:00')->timezone('America/Lima');
Schedule::command('locales:vigilar')->dailyAt('07:00')->timezone('America/Lima');
Schedule::command('sunat:enviar')->everyMinute()->withoutOverlapping();
Schedule::command('correo:enviar')->everyMinute()->withoutOverlapping(10);
