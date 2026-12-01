<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\JwtRevocado;
use App\Models\User;
use App\Services\JwtService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Autenticación con JSON Web Token (firebase/php-jwt).
 *
 * - POST /api/login    (público)   -> emite un JWT firmado (HS256).
 * - GET  /api/me       (protegido) -> identidad asociada al token + sus claims.
 * - POST /api/refresh  (protegido) -> emite un JWT nuevo y revoca el actual.
 * - POST /api/logout   (protegido) -> revoca el JWT actual (lista de revocación por jti).
 *
 * El servidor NO guarda los tokens emitidos: la validez se comprueba con la
 * firma y los claims. Solo se guarda el jti de los tokens revocados antes de
 * expirar.
 */
class AuthController extends Controller
{
    public function __construct(private JwtService $jwt) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $credenciales = $request->validated();

        $user = User::where('email', $credenciales['email'])->first();

        // Mismo mensaje para usuario inexistente o contraseña incorrecta.
        if (! $user || ! Hash::check($credenciales['password'], $user->password)) {
            return response()->json([
                'message' => 'Credenciales incorrectas',
            ], 401);
        }

        return $this->respuestaConToken($user, 'Autenticación exitosa');
    }

    public function me(Request $request): JsonResponse
    {
        $payload = $request->attributes->get('jwt');

        return response()->json([
            'user' => $request->user()->only(['id', 'name', 'email']),
            'token' => [
                'jti' => $payload->jti,
                'iss' => $payload->iss,
                'sub' => $payload->sub,
                'issued_at' => $this->fecha($payload->iat),
                'expires_at' => $this->fecha($payload->exp),
                'expires_in' => max(0, $payload->exp - now()->getTimestamp()),
            ],
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        // El índice único admite una sola rotación. Si emitir falla, se revierte la revocación.
        return DB::transaction(function () use ($request): JsonResponse {
            if (! $this->revocar($request)) {
                return response()->json([
                    'message' => 'No autenticado: credenciales ausentes, inválidas o expiradas.',
                    'error' => 'token_revocado',
                    'detalle' => 'El token fue revocado.',
                ], 401, ['WWW-Authenticate' => 'Bearer realm="api-academica-jwt", error="invalid_token"']);
            }

            return $this->respuestaConToken($request->user(), 'Token renovado');
        });
    }

    public function logout(Request $request): JsonResponse
    {
        $this->revocar($request);

        return response()->json([
            'message' => 'Sesión cerrada correctamente. El token actual fue revocado.',
        ]);
    }

    private function revocar(Request $request): bool
    {
        $payload = $request->attributes->get('jwt');

        return JwtRevocado::query()->createOrFirst(
            ['jti' => $payload->jti],
            ['user_id' => $request->user()->getKey(), 'expires_at' => $this->fecha($payload->exp)],
        )->wasRecentlyCreated;
    }

    private function respuestaConToken(User $user, string $mensaje): JsonResponse
    {
        $token = $this->jwt->emitir($user);
        $ttl = $this->jwt->ttlSegundos();

        return response()->json([
            'message' => $mensaje,
            'user' => $user->only(['id', 'name', 'email']),
            'token_type' => 'Bearer',
            'access_token' => $token,
            'expires_in' => $ttl,
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
        ]);
    }

    private function fecha(int $timestamp): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, config('app.timezone'))->toIso8601String();
    }
}
