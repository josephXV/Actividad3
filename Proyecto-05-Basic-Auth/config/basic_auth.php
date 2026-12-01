<?php

/*
|--------------------------------------------------------------------------
| Proyecto 5 - HTTP Basic Authentication
|--------------------------------------------------------------------------
| Valores usados por App\Http\Middleware\AutenticacionBasica.
*/

return [

    // Nombre del "espacio protegido" que se anuncia en WWW-Authenticate.
    'realm' => env('BASIC_AUTH_REALM', 'api-academica'),

    // Si es true (valor por defecto), cualquier solicitud que no llegue por
    // HTTPS se rechaza con 403 ANTES de leer las credenciales. HTTP Basic
    // solo debe usarse sobre HTTPS; desactivarlo es solo para depurar.
    'require_https' => (bool) env('BASIC_AUTH_REQUIRE_HTTPS', true),

    // Intentos fallidos permitidos por IP en una ventana de 60 segundos
    // (cada solicitud con Basic es un intento de contraseña).
    'max_intentos' => (int) env('BASIC_AUTH_MAX_INTENTOS', 10),

];
