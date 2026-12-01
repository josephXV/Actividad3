<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware TEMPORAL de la base del proyecto.
 *
 * Mientras no se implemente el mecanismo de autenticación de este proyecto,
 * se niega el acceso a TODAS las rutas protegidas (principio de "denegar por
 * defecto"). La persona responsable debe sustituirlo por el middleware real
 * en routes/api.php y luego eliminar este archivo.
 */
class AutenticacionPendiente
{
    public function handle(Request $request, Closure $next): Response
    {
        return response()->json([
            'message' => 'No autenticado: el mecanismo de autenticación de este proyecto aún no está implementado.',
        ], 401);
    }
}
