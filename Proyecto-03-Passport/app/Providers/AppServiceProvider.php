<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Passport::tokensCan([
            'estudiantes:read' => 'Consultar estudiantes',
            'estudiantes:write' => 'Registrar estudiantes',
            'materias:read' => 'Consultar materias',
            'matriculas:read' => 'Consultar matriculas',
        ]);

        Passport::tokensExpireIn(now()->addHour());
    }
}