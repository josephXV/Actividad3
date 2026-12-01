<?php

namespace Tests\Unit;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias (sin base de datos) de la configuración de los modelos.
 */
class ModelosTest extends TestCase
{
    public function test_user_usa_el_trait_de_sanctum(): void
    {
        $this->assertContains(HasApiTokens::class, class_uses_recursive(User::class));
    }

    public function test_user_oculta_password_y_remember_token(): void
    {
        $hidden = (new User)->getHidden();

        $this->assertContains('password', $hidden);
        $this->assertContains('remember_token', $hidden);
    }

    public function test_user_guarda_la_password_con_hash(): void
    {
        $this->assertSame('hashed', (new User)->getCasts()['password'] ?? null);
    }

    public function test_relaciones_academicas(): void
    {
        $this->assertSame(HasMany::class, $this->tipoRelacion(Estudiante::class, 'matriculas'));
        $this->assertSame(HasMany::class, $this->tipoRelacion(Materia::class, 'matriculas'));
        $this->assertSame(BelongsTo::class, $this->tipoRelacion(Matricula::class, 'estudiante'));
        $this->assertSame(BelongsTo::class, $this->tipoRelacion(Matricula::class, 'materia'));
    }

    /** Tipo de relación declarado por el método (sin necesitar base de datos). */
    private function tipoRelacion(string $modelo, string $metodo): string
    {
        return (string) (new \ReflectionMethod($modelo, $metodo))->getReturnType();
    }
}
