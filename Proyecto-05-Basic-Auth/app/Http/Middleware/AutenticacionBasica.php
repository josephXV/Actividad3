<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware propio de HTTP Basic Authentication (RFC 7617).
 *
 * 1. Exige HTTPS cuando config('basic_auth.require_https') es true.
 * 2. Lee "Authorization: Basic <base64(correo:contraseña)>".
 * 3. Decodifica el Base64 en modo estricto y separa por el PRIMER ":".
 * 4. Busca el usuario por correo y verifica la contraseña con Hash::check.
 * 5. Si todo es correcto, Auth::setUser($user) SIN crear sesión ni token:
 *    las credenciales viajan en cada solicitud.
 *
 * Respuestas:
 *  - 401 + WWW-Authenticate: credenciales ausentes, otro esquema o incorrectas.
 *  - 400: credenciales mal formadas (Base64 inválido, sin ":" o correo vacío).
 *  - 403: solicitud sin HTTPS cuando es obligatorio.
 *  - 429: demasiados intentos fallidos desde la misma IP.
 *
 * Nunca se registra el encabezado Authorization ni la contraseña en los logs.
 */
class AutenticacionBasica
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('basic_auth.require_https') && ! $request->isSecure()) {
            return $this->error(403, 'https_requerido',
                'HTTP Basic solo se acepta por HTTPS: las credenciales viajan en Base64, que no es cifrado.');
        }

        $claveLimite = 'basic-auth:'.$request->ip();

        if (RateLimiter::tooManyAttempts($claveLimite, config('basic_auth.max_intentos'))) {
            return $this->error(429, 'demasiados_intentos',
                'Demasiados intentos fallidos. Intente de nuevo más tarde.')
                ->header('Retry-After', (string) RateLimiter::availableIn($claveLimite));
        }

        $encabezado = (string) $request->header('Authorization', '');

        // El esquema no distingue mayúsculas (RFC 9110, sección 11.1).
        if (! preg_match('/^Basic\s+(\S+)\s*$/i', $encabezado, $coincidencia)) {
            return $this->desafio(
                $encabezado === ''
                    ? 'Falta el encabezado Authorization: Basic <credenciales>.'
                    : 'El encabezado Authorization debe usar el esquema Basic.',
                $encabezado === '' ? 'credenciales_ausentes' : 'esquema_invalido',
            );
        }

        $decodificado = base64_decode($coincidencia[1], true);

        if ($decodificado === false || ! str_contains($decodificado, ':')) {
            $this->registrarFallo($request, $claveLimite, 'mal_formadas');

            return $this->error(400, 'credenciales_mal_formadas',
                'Las credenciales deben ser base64("correo:contraseña").');
        }

        // Se separa por el PRIMER ":" (la contraseña sí puede contener ":").
        [$correo, $contrasena] = explode(':', $decodificado, 2);

        if ($correo === '' || ! mb_check_encoding($decodificado, 'UTF-8')) {
            $this->registrarFallo($request, $claveLimite, 'mal_formadas');

            return $this->error(400, 'credenciales_mal_formadas',
                'Las credenciales deben ser base64("correo:contraseña") en UTF-8.');
        }

        $user = User::where('email', $correo)->first();

        // Si el usuario no existe se verifica igual contra un hash ficticio
        // para que el tiempo de respuesta no revele qué correos existen.
        $valida = Hash::check($contrasena, $user?->password ?? $this->hashFicticio());

        if (! $user || ! $valida) {
            $this->registrarFallo($request, $claveLimite, 'incorrectas');

            return $this->desafio('Correo o contraseña incorrectos.', 'credenciales_invalidas');
        }

        // Autenticado solo para esta solicitud (no hay sesión ni token).
        Auth::setUser($user);

        return $next($request);
    }

    private function registrarFallo(Request $request, string $claveLimite, string $motivo): void
    {
        RateLimiter::hit($claveLimite, 60);

        // Solo datos no sensibles: nunca el encabezado ni la contraseña.
        Log::warning('Intento fallido de HTTP Basic', [
            'motivo' => $motivo,
            'ip' => $request->ip(),
            'ruta' => $request->method().' '.$request->path(),
        ]);
    }

    private function hashFicticio(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('usuario-inexistente');
    }

    /** 401 con el desafío WWW-Authenticate que pide RFC 7617. */
    private function desafio(string $detalle, string $codigo): JsonResponse
    {
        return $this->error(401, $codigo, $detalle)->header(
            'WWW-Authenticate',
            sprintf('Basic realm="%s", charset="UTF-8"', config('basic_auth.realm')),
        );
    }

    private function error(int $estado, string $codigo, string $detalle): JsonResponse
    {
        return response()->json([
            'message' => match ($estado) {
                401 => 'No autenticado: credenciales ausentes, inválidas o expiradas.',
                400 => 'Solicitud mal formada.',
                403 => 'Acceso denegado.',
                429 => 'Demasiadas solicitudes.',
                default => 'Error de autenticación.',
            },
            'error' => $codigo,
            'detalle' => $detalle,
        ], $estado);
    }
}
