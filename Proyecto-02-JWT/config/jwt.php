<?php

/*
|--------------------------------------------------------------------------
| Configuración de JSON Web Token (Proyecto 2)
|--------------------------------------------------------------------------
| Todos los valores sensibles vienen de variables de entorno (.env).
| La clave NUNCA se escribe en el código ni se sube a Git.
*/

return [

    // Clave secreta para firmar y verificar (HMAC-SHA256). Debe tener al
    // menos 32 bytes; se genera con:
    //   php -r "echo base64_encode(random_bytes(64)), PHP_EOL;"
    'secret' => env('JWT_SECRET'),

    // Algoritmo fijo: se ignora el "alg" que venga en el encabezado del
    // token (evita ataques de tipo alg=none o cambio de algoritmo).
    'algo' => 'HS256',

    // Vigencia del token en minutos.
    'ttl' => (int) env('JWT_TTL', 60),

    // Emisor esperado (claim "iss").
    'issuer' => env('JWT_ISSUER', 'api-academica-jwt'),

    // Tolerancia en segundos para diferencias de reloj entre servidores.
    'leeway' => max(0, (int) env('JWT_LEEWAY', 0)),

];
