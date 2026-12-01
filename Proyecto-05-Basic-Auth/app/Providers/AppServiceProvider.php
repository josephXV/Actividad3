<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // HTTP Basic envía la contraseña (en Base64) en cada solicitud:
        // en producción todas las URL generadas deben ser HTTPS.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
