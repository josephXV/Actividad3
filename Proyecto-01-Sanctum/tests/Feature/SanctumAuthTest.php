<?php

namespace Tests\Feature;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Pruebas mínimas del Proyecto 1 (apartado 5 del taller).
 */
class SanctumAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create([
            'email' => 'admin@academica.test',
            'password' => 'secreto-de-prueba',
        ]);
        Materia::factory()->count(3)->create();
        Estudiante::factory()->count(2)->create();
    }

    private function login(): string
    {
        return $this->postJson('/api/login', [
            'email' => 'admin@academica.test',
            'password' => 'secreto-de-prueba',
        ])->assertOk()->json('token');
    }

    /** Sanctum cachea el usuario resuelto entre peticiones del mismo test. */
    private function nuevaPeticion(): void
    {
        Auth::forgetGuards();
    }

    public function test_login_con_credenciales_correctas_devuelve_token(): void
    {
        $this->postJson('/api/login', [
            'email' => 'admin@academica.test',
            'password' => 'secreto-de-prueba',
        ])->assertOk()
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email'], 'token', 'token_type'])
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_login_con_contrasena_incorrecta_devuelve_401(): void
    {
        $this->postJson('/api/login', [
            'email' => 'admin@academica.test',
            'password' => 'incorrecta',
        ])->assertUnauthorized()->assertJson(['message' => 'Credenciales incorrectas']);
    }

    public function test_login_sin_datos_devuelve_422(): void
    {
        $this->postJson('/api/login', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_me_con_token_valido(): void
    {
        $token = $this->login();

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@academica.test');
    }

    public function test_estudiantes_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/estudiantes')->assertUnauthorized();
    }

    public function test_estudiantes_con_token_invalido_devuelve_401(): void
    {
        $this->withToken('99|token-falso-inventado')->getJson('/api/estudiantes')
            ->assertUnauthorized();
    }

    public function test_estudiantes_y_materias_con_token_valido(): void
    {
        $token = $this->login();

        $this->withToken($token)->getJson('/api/estudiantes')->assertOk()->assertJsonPath('total', 2);
        $this->withToken($token)->getJson('/api/materias')->assertOk()->assertJsonPath('total', 3);
        $this->withToken($token)->getJson('/api/matriculas')->assertOk();
    }

    public function test_registrar_estudiante_valida_y_crea(): void
    {
        $token = $this->login();

        $this->withToken($token)->postJson('/api/estudiantes', [])->assertUnprocessable();

        $this->withToken($token)->postJson('/api/estudiantes', [
            'nombre' => 'Ana',
            'apellidos' => 'Mora Solís',
            'correo' => 'ana.mora@academica.test',
            'identificacion' => '1-1111-1111',
            'fecha_nacimiento' => '2003-05-10',
        ])->assertCreated()->assertJsonPath('data.correo', 'ana.mora@academica.test');
    }

    public function test_estudiante_inexistente_devuelve_404(): void
    {
        $token = $this->login();

        $this->withToken($token)->getJson('/api/estudiantes/9999')->assertNotFound();
    }

    public function test_logout_revoca_el_token(): void
    {
        $token = $this->login();

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->nuevaPeticion();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_dos_tokens_revocar_solo_el_actual(): void
    {
        $tokenA = $this->login();
        $tokenB = $this->login();
        $this->assertDatabaseCount('personal_access_tokens', 2);

        $this->withToken($tokenA)->postJson('/api/logout')->assertOk();
        $this->nuevaPeticion();

        $this->withToken($tokenA)->getJson('/api/me')->assertUnauthorized();
        $this->nuevaPeticion();
        $this->withToken($tokenB)->getJson('/api/me')->assertOk();
    }

    public function test_token_expirado_es_rechazado(): void
    {
        $token = $this->login();

        $this->travel(config('sanctum.expiration') + 1)->minutes();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }
}
