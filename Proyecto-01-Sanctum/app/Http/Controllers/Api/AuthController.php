<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Autenticación con tokens personales de Laravel Sanctum.
 *
 * - POST /api/login      (público)    -> emite un token personal.
 * - GET  /api/me         (protegido)  -> identidad del portador del token.
 * - POST /api/logout     (protegido)  -> revoca SOLO el token actual.
 * - POST /api/logout-all (protegido)  -> revoca todos los tokens del usuario.
 *
 * Sanctum guarda en personal_access_tokens el hash SHA-256 del token;
 * el valor en texto plano solo se muestra una vez, en la respuesta del login.
 */
class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credenciales = $request->validated();

        $user = User::where('email', $credenciales['email'])->first();

        // Mismo mensaje para usuario inexistente o contraseña incorrecta
        // (no se revela cuál de los dos falló).
        if (! $user || ! Hash::check($credenciales['password'], $user->password)) {
            return response()->json([
                'message' => 'Credenciales incorrectas',
            ], 401);
        }

        $nombreToken = $credenciales['device_name'] ?? 'api-academica';
        $expira = config('sanctum.expiration')
            ? now()->addMinutes((int) config('sanctum.expiration'))
            : null;

        $token = $user->createToken($nombreToken, ['*'], $expira);

        return response()->json([
            'message' => 'Autenticación exitosa',
            'user' => $user->only(['id', 'name', 'email']),
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
            'expires_at' => $expira?->toIso8601String(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        return response()->json([
            'user' => $request->user()->only(['id', 'name', 'email']),
            'token' => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
            ],
            'tokens_activos' => $request->user()->tokens()->count(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente. El token actual fue revocado.',
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $revocados = $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Se revocaron todos los tokens del usuario.',
            'tokens_revocados' => $revocados,
        ]);
    }
}
