<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lista de revocación (denylist) de JWT.
 *
 * Solo se guarda el jti (identificador del token) y su fecha de expiración,
 * nunca el token completo. Pasada la expiración el registro ya no hace falta
 * porque el token sería rechazado de todos modos (ver jwt:limpiar-revocados).
 */
class JwtRevocado extends Model
{
    protected $table = 'jwt_revocados';

    protected $fillable = ['jti', 'user_id', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
