<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Passport;

class AuthController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $token = $request->attributes->get('passport_token');

        $cliente = Passport::client()->newQuery()
            ->findOrFail($token->oauth_client_id);

        return response()->json([
            'cliente' => [
                'id' => $cliente->id,
                'nombre' => $cliente->name,
                'scopes' => $token->oauth_scopes,
            ],
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->attributes->get('passport_token');

        $token->revoke();

        return response()->json([
            'message' => 'Token revocado correctamente.',
        ], 200);
    }
}