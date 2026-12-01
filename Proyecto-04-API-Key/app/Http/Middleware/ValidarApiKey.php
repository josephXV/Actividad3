<?php

namespace App\Http\Middleware;

use App\Services\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidarApiKey
{
    public function __construct(private ApiKeyService $apiKeys) {}

    public function handle(Request $request, Closure $next): Response
    {
        $claves = $request->headers->all('x-api-key');
        $cliente = count($claves) === 1 ? $this->apiKeys->identificar($claves[0]) : null;

        if (! $cliente?->activo) {
            return response()->json([
                'message' => 'No autenticado: API Key ausente o inválida.',
            ], 401);
        }

        $request->attributes->set('api_client', $cliente);

        return $next($request);
    }
}
