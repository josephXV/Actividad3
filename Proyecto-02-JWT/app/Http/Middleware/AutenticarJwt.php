<?php

namespace App\Http\Middleware;

use App\Models\JwtRevocado;
use App\Models\User;
use App\Services\JwtService;
use Closure;
use DomainException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Middleware propio de autenticación JWT.
 *
 * 1. Lee "Authorization: Bearer <jwt>".
 * 2. Verifica firma, exp, nbf e iss (JwtService).
 * 3. Rechaza tokens cuyo jti esté en la lista de revocación (logout).
 * 4. Carga el usuario indicado en "sub" y lo deja como usuario autenticado.
 *
 * Cualquier fallo responde 401 sin llegar al controlador.
 */
class AutenticarJwt
{
    public function __construct(private JwtService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->noAutenticado('Falta el encabezado Authorization: Bearer <token>.', 'token_ausente');
        }

        try {
            $payload = $this->jwt->validar($token);
        } catch (ExpiredException) {
            return $this->noAutenticado('El token expiró. Inicie sesión nuevamente.', 'token_expirado');
        } catch (SignatureInvalidException) {
            return $this->noAutenticado('La firma del token no es válida.', 'firma_invalida');
        } catch (BeforeValidException) {
            return $this->noAutenticado('El token todavía no es válido.', 'token_no_vigente');
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException) {
            // Token mal formado, algoritmo distinto, iss incorrecto, claims faltantes...
            // (un error de configuración del servidor, como JWT_SECRET vacía,
            // no se captura aquí y produce 500).
            return $this->noAutenticado('El token no es válido.', 'token_invalido');
        }

        if (JwtRevocado::where('jti', $payload->jti)->exists()) {
            return $this->noAutenticado('El token fue revocado.', 'token_revocado');
        }

        $user = User::find($payload->sub);

        if (! $user) {
            return $this->noAutenticado('El usuario del token ya no existe.', 'usuario_inexistente');
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jwt', $payload);

        return $next($request);
    }

    private function noAutenticado(string $detalle, string $error): JsonResponse
    {
        return response()->json([
            'message' => 'No autenticado: credenciales ausentes, inválidas o expiradas.',
            'error' => $error,
            'detalle' => $detalle,
        ], 401, [
            // RFC 6750: desafío para esquemas Bearer.
            'WWW-Authenticate' => 'Bearer realm="api-academica-jwt", error="invalid_token"',
        ]);
    }
}
