<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Proyecto 2: depurar diariamente la lista de revocación de JWT vencidos.
Schedule::command('jwt:limpiar-revocados')->daily();
