<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Support\Str;
use RuntimeException;
use TypeError;
use UnexpectedValueException;

/**
 * Emisión y validación de JWT firmados con HS256 (firebase/php-jwt).
 *
 * Claims que se emiten:
 *   iss  emisor (JWT_ISSUER)
 *   sub  id del usuario (identidad)
 *   iat  fecha de emisión
 *   nbf  no válido antes de
 *   exp  fecha de expiración (iat + JWT_TTL minutos)
 *   jti  identificador único del token (permite revocarlo)
 *
 * NO se incluyen contraseñas ni datos personales: el payload solo está
 * codificado en Base64URL y cualquiera que tenga el token puede leerlo.
 */
class JwtService
{
    public function emitir(User $user): string
    {
        $ahora = now()->getTimestamp();

        $payload = [
            'iss' => config('jwt.issuer'),
            'sub' => (string) $user->getKey(),
            'iat' => $ahora,
            'nbf' => $ahora,
            'exp' => $ahora + $this->ttlSegundos(),
            'jti' => (string) Str::uuid(),
        ];

        return JWT::encode($payload, $this->clave(), config('jwt.algo'));
    }

    /**
     * Verifica firma, exp, nbf, iat e iss. Devuelve el payload si es válido.
     *
     * @throws ExpiredException token vencido
     * @throws SignatureInvalidException firma alterada u otra clave
     * @throws BeforeValidException nbf/iat en el futuro
     * @throws UnexpectedValueException token mal formado o claims inválidos
     */
    public function validar(string $token): object
    {
        // La biblioteca usa time(); se sincroniza con el reloj de Laravel
        // (permite simular el paso del tiempo en las pruebas).
        $ahora = now()->getTimestamp();
        $tolerancia = config('jwt.leeway');
        $timestampAnterior = JWT::$timestamp;
        $toleranciaAnterior = JWT::$leeway;
        JWT::$timestamp = $ahora;
        JWT::$leeway = $tolerancia;

        try {
            // El algoritmo lo fija el servidor a través de Key, no el token.
            $payload = JWT::decode($token, new Key($this->clave(), config('jwt.algo')));
        } catch (TypeError $error) {
            throw new UnexpectedValueException('Formato del token inválido', 0, $error);
        } finally {
            JWT::$timestamp = $timestampAnterior;
            JWT::$leeway = $toleranciaAnterior;
        }

        if (($payload->iss ?? null) !== config('jwt.issuer')) {
            throw new UnexpectedValueException('Emisor (iss) no válido');
        }

        foreach (['sub', 'iat', 'exp', 'jti'] as $claim) {
            if (! isset($payload->{$claim})) {
                throw new UnexpectedValueException("Falta el claim requerido: {$claim}");
            }
        }

        if (! is_string($payload->sub) || ! preg_match('/\A[1-9][0-9]*\z/', $payload->sub)
            || ! is_string($payload->jti) || ! Str::isUuid($payload->jti)) {
            throw new UnexpectedValueException('Identidad o identificador de token inválido');
        }

        $inicio = $payload->nbf ?? $payload->iat;
        if (! is_int($payload->iat) || ! is_int($payload->exp) || ! is_int($inicio)
            || $inicio < $payload->iat || $payload->exp <= $inicio) {
            throw new UnexpectedValueException('Vigencia del token inválida');
        }

        if ($payload->iat > $ahora + $tolerancia) {
            throw new BeforeValidException('La emisión del token está en el futuro');
        }

        return $payload;
    }

    public function ttlSegundos(): int
    {
        return config('jwt.ttl') * 60;
    }

    private function clave(): string
    {
        $clave = (string) config('jwt.secret');

        if (strlen($clave) < 32) {
            throw new RuntimeException('JWT_SECRET no está configurada o tiene menos de 32 caracteres.');
        }

        return $clave;
    }
}
