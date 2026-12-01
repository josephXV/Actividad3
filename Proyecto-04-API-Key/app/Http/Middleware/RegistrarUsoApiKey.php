<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RegistrarUsoApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $cliente = $request->attributes->get('api_client');
        $ahora = now();
        $cliente->forceFill(['last_used_at' => $ahora])->save();

        Log::info('api_client.request', [
            'api_client_id' => $cliente->id,
            'metodo' => $request->method(),
            'ruta' => $request->route()->uri(),
            'ip' => $request->ip(),
            'fecha' => $ahora->toIso8601String(),
        ]);

        return $next($request);
    }
}
