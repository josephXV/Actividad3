<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HTTP Basic no tiene login ni logout: no se emite ningún token y las
 * credenciales se envían en CADA solicitud. Solo existe GET /api/me para
 * demostrar qué usuario autenticó el middleware AutenticacionBasica.
 */
class AuthController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()->only(['id', 'name', 'email']),
            'autenticacion' => [
                'mecanismo' => 'HTTP Basic',
                'esquema' => 'Basic',
                'realm' => config('basic_auth.realm'),
                'token' => null,
                'https' => $request->isSecure(),
                'nota' => 'Las credenciales se verifican en cada solicitud; no hay sesión ni token.',
            ],
        ]);
    }
}
