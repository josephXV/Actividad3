<?php

namespace Tests\Feature;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas mínimas del Proyecto 2 (apartado 6 del taller) y casos extra.
 */
class JwtAuthTest extends TestCase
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
        ])->assertOk()->json('access_token');
    }

    /** Decodifica el payload SIN verificar (solo para inspeccionarlo en la prueba). */
    private function payload(string $token): array
    {
        return json_decode(JWT::urlsafeB64Decode(explode('.', $token)[1]), true);
    }

    /** Payload válido para fabricar tokens a mano. */
    private function claimsValidos(): array
    {
        return [
            'iss' => config('jwt.issuer'),
            'sub' => (string) $this->user->id,
            'iat' => time(),
            'nbf' => time(),
            'exp' => time() + 3600,
            'jti' => '11111111-2222-3333-4444-555555555555',
        ];
    }

    /** Cambia un carácter de la parte indicada (0 = header, 1 = payload, 2 = firma). */
    private function alterar(string $token, int $parte): string
    {
        $partes = explode('.', $token);
        $pos = intdiv(strlen($partes[$parte]), 2);
        $partes[$parte][$pos] = $partes[$parte][$pos] === 'A' ? 'B' : 'A';

        return implode('.', $partes);
    }

    // ---------------------------------------------------------------- login

    public function test_login_devuelve_jwt_firmado_con_claims_minimos(): void
    {
        $respuesta = $this->postJson('/api/login', [
            'email' => 'admin@academica.test',
            'password' => 'secreto-de-prueba',
        ])->assertOk()
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email'], 'token_type', 'access_token', 'expires_in', 'expires_at'])
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600)
            ->assertJsonMissingPath('user.password');

        $token = $respuesta->json('access_token');
        $this->assertCount(3, explode('.', $token), 'Un JWT tiene header.payload.firma');

        $claims = $this->payload($token);
        $this->assertSame((string) $this->user->id, $claims['sub']);
        $this->assertSame('api-academica-jwt', $claims['iss']);
        $this->assertSame(3600, $claims['exp'] - $claims['iat']);
        $this->assertArrayHasKey('jti', $claims);
        $this->assertArrayNotHasKey('password', $claims);
        $this->assertArrayNotHasKey('email', $claims);

        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $token)[0]), true);
        $this->assertSame('HS256', $header['alg']);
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

    // ------------------------------------------------------- token válido

    public function test_me_con_jwt_valido(): void
    {
        $token = $this->login();

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@academica.test')
            ->assertJsonPath('token.sub', (string) $this->user->id)
            ->assertJsonPath('token.jti', $this->payload($token)['jti']);
    }

    public function test_recursos_academicos_con_jwt_valido(): void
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

    // ------------------------------------------- credenciales ausentes/inválidas

    public function test_sin_encabezado_authorization_devuelve_401(): void
    {
        foreach (['/api/me', '/api/estudiantes', '/api/estudiantes/1', '/api/materias', '/api/matriculas'] as $ruta) {
            $this->getJson($ruta)->assertUnauthorized()
                ->assertJsonPath('error', 'token_ausente')
                ->assertHeader('WWW-Authenticate');
        }

        $this->postJson('/api/estudiantes', ['nombre' => 'X'])->assertUnauthorized();
        $this->assertDatabaseMissing('estudiantes', ['nombre' => 'X']);
    }

    public function test_modificar_un_caracter_del_payload_es_rechazado(): void
    {
        $token = $this->alterar($this->login(), 1);

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_modificar_un_caracter_de_la_firma_es_rechazado(): void
    {
        $token = $this->alterar($this->login(), 2);

        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'firma_invalida');
    }

    public function test_token_firmado_con_otra_clave_es_rechazado(): void
    {
        $token = JWT::encode($this->claimsValidos(), 'otra-clave-que-no-es-la-del-servidor-1234567890', 'HS256');

        $this->withToken($token)->getJson('/api/estudiantes')
            ->assertUnauthorized()->assertJsonPath('error', 'firma_invalida');
    }

    public function test_token_con_alg_none_es_rechazado(): void
    {
        $b64 = fn (array $d) => JWT::urlsafeB64Encode(json_encode($d));
        $token = $b64(['alg' => 'none', 'typ' => 'JWT']).'.'.$b64($this->claimsValidos()).'.';

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_token_de_otro_emisor_es_rechazado(): void
    {
        $claims = ['iss' => 'otro-sistema'] + $this->claimsValidos();
        $token = JWT::encode($claims, config('jwt.secret'), 'HS256');

        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_invalido');
    }

    public function test_texto_que_no_es_un_jwt_es_rechazado(): void
    {
        $this->withToken('esto-no-es-un-jwt')->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_invalido');
    }

    // ------------------------------------------------------------- expiración

    public function test_token_expirado_es_rechazado(): void
    {
        $token = $this->login();

        $this->travel(config('jwt.ttl') + 1)->minutes();

        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_expirado');
    }

    public function test_token_emitido_con_exp_en_el_pasado_es_rechazado(): void
    {
        $claims = ['iat' => time() - 7200, 'nbf' => time() - 7200, 'exp' => time() - 3600] + $this->claimsValidos();
        $token = JWT::encode($claims, config('jwt.secret'), 'HS256');

        $this->withToken($token)->getJson('/api/estudiantes')
            ->assertUnauthorized()->assertJsonPath('error', 'token_expirado');
    }

    // ------------------------------------------------- revocación y renovación

    public function test_logout_revoca_el_token_antes_de_expirar(): void
    {
        $token = $this->login();

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_revocado');
        $this->assertDatabaseHas('jwt_revocados', ['jti' => $this->payload($token)['jti']]);
    }

    public function test_revocar_un_token_no_afecta_a_otro_del_mismo_usuario(): void
    {
        $tokenA = $this->login();
        $tokenB = $this->login();

        $this->withToken($tokenA)->postJson('/api/logout')->assertOk();

        $this->withToken($tokenA)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($tokenB)->getJson('/api/me')->assertOk();
    }

    public function test_refresh_emite_token_nuevo_y_revoca_el_anterior(): void
    {
        $viejo = $this->login();

        $nuevo = $this->withToken($viejo)->postJson('/api/refresh')
            ->assertOk()->json('access_token');

        $this->assertNotSame($viejo, $nuevo);
        $this->withToken($nuevo)->getJson('/api/me')->assertOk();
        $this->withToken($viejo)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($viejo)->postJson('/api/refresh')
            ->assertUnauthorized()->assertJsonPath('error', 'token_revocado');
        $this->assertDatabaseCount('jwt_revocados', 1);
    }

    public function test_token_de_usuario_eliminado_es_rechazado(): void
    {
        $token = $this->login();
        $this->user->delete();

        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'usuario_inexistente');
    }

    public function test_comando_limpia_revocados_vencidos(): void
    {
        $token = $this->login();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertDatabaseCount('jwt_revocados', 1);

        $this->travel(config('jwt.ttl') + 1)->minutes();
        $this->artisan('jwt:limpiar-revocados')->assertSuccessful();

        $this->assertDatabaseCount('jwt_revocados', 0);
    }

    public function test_limpieza_conserva_la_revocacion_durante_la_tolerancia(): void
    {
        config(['jwt.leeway' => 30]);
        $this->freezeTime();
        $token = $this->login();
        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->travel(config('jwt.ttl') * 60 + 10)->seconds();
        $this->artisan('jwt:limpiar-revocados')->assertSuccessful();
        $this->withToken($token)->getJson('/api/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_revocado');

        $this->travel(21)->seconds();
        $this->artisan('jwt:limpiar-revocados')->assertSuccessful();
        $this->assertDatabaseCount('jwt_revocados', 0);
    }
}
