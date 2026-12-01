<?php

namespace Tests\Feature;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Pruebas mínimas del Proyecto 5 (apartado 9 del taller) y casos extra.
 */
class BasicAuthTest extends TestCase
{
    use RefreshDatabase;

    private const CORREO = 'admin@academica.test';

    private const CONTRASENA = 'secreto-de-prueba';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create([
            'name' => 'Administrador Académico',
            'email' => self::CORREO,
            'password' => self::CONTRASENA,
        ]);
        Materia::factory()->count(3)->create();
        Estudiante::factory()->count(2)->create();
        Matricula::factory()->create();
    }

    private function basic(string $correo = self::CORREO, string $contrasena = self::CONTRASENA): array
    {
        return $this->encabezado('Basic '.base64_encode($correo.':'.$contrasena));
    }

    private function encabezado(string $valor): array
    {
        return ['Authorization' => $valor, 'Accept' => 'application/json'];
    }

    // ------------------------------------------------------- caso correcto

    public function test_estudiantes_con_credenciales_validas(): void
    {
        $this->getJson('/api/estudiantes', $this->basic())
            ->assertOk()
            ->assertJsonPath('total', 3);
    }

    public function test_me_con_credenciales_validas_devuelve_el_usuario(): void
    {
        $this->getJson('/api/me', $this->basic())
            ->assertOk()
            ->assertJsonPath('user.email', self::CORREO)
            ->assertJsonPath('autenticacion.mecanismo', 'HTTP Basic')
            ->assertJsonPath('autenticacion.token', null)
            ->assertJsonMissingPath('user.password');
    }

    public function test_recursos_academicos_con_credenciales_validas(): void
    {
        $this->getJson('/api/estudiantes/1', $this->basic())->assertOk()->assertJsonPath('data.id', 1);
        $this->getJson('/api/materias', $this->basic())->assertOk()->assertJsonPath('total', 4);
        $this->getJson('/api/matriculas', $this->basic())->assertOk()->assertJsonPath('total', 1);
    }

    public function test_esquema_basic_no_distingue_mayusculas(): void
    {
        $this->getJson('/api/me', $this->encabezado('basic '.base64_encode(self::CORREO.':'.self::CONTRASENA)))
            ->assertOk();
    }

    public function test_contrasena_con_dos_puntos_se_separa_por_el_primero(): void
    {
        User::factory()->create(['email' => 'docente@academica.test', 'password' => 'a:b:c']);

        $this->getJson('/api/me', $this->basic('docente@academica.test', 'a:b:c'))
            ->assertOk()
            ->assertJsonPath('user.email', 'docente@academica.test');
    }

    public function test_no_crea_sesion_ni_cookie(): void
    {
        $respuesta = $this->getJson('/api/me', $this->basic())->assertOk();

        $this->assertEmpty($respuesta->headers->getCookies());
    }

    // ------------------------------------------- credenciales incorrectas

    public function test_contrasena_incorrecta_devuelve_401_con_desafio(): void
    {
        $this->getJson('/api/estudiantes', $this->basic(contrasena: 'incorrecta'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="api-academica", charset="UTF-8"')
            ->assertJsonPath('error', 'credenciales_invalidas')
            ->assertJsonMissingPath('data');
    }

    public function test_usuario_inexistente_devuelve_el_mismo_401(): void
    {
        $this->getJson('/api/estudiantes', $this->basic('nadie@academica.test'))
            ->assertUnauthorized()
            ->assertJsonPath('error', 'credenciales_invalidas')
            ->assertJsonPath('detalle', 'Correo o contraseña incorrectos.');
    }

    public function test_sin_encabezado_authorization_devuelve_401_en_todas_las_rutas(): void
    {
        foreach (['/api/me', '/api/estudiantes', '/api/estudiantes/1', '/api/materias', '/api/matriculas'] as $ruta) {
            $this->getJson($ruta)
                ->assertUnauthorized()
                ->assertHeader('WWW-Authenticate')
                ->assertJsonPath('error', 'credenciales_ausentes');
        }

        $this->postJson('/api/estudiantes', [])->assertUnauthorized();
    }

    public function test_sin_credenciales_no_se_registra_un_estudiante(): void
    {
        $this->postJson('/api/estudiantes', $this->datosEstudiante())->assertUnauthorized();

        $this->assertDatabaseMissing('estudiantes', ['correo' => 'nuevo@academica.test']);
    }

    // ---------------------------------------- credenciales mal formadas

    public function test_esquema_distinto_de_basic_devuelve_401(): void
    {
        $this->getJson('/api/me', $this->encabezado('Bearer abc.def.ghi'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate')
            ->assertJsonPath('error', 'esquema_invalido');
    }

    public function test_base64_invalido_devuelve_400(): void
    {
        $this->getJson('/api/me', $this->encabezado('Basic esto-no-es-base64!!'))
            ->assertStatus(400)
            ->assertJsonPath('error', 'credenciales_mal_formadas');
    }

    public function test_credenciales_sin_dos_puntos_devuelven_400(): void
    {
        $this->getJson('/api/me', $this->encabezado('Basic '.base64_encode('sindospuntos')))
            ->assertStatus(400)
            ->assertJsonPath('error', 'credenciales_mal_formadas');
    }

    public function test_correo_vacio_devuelve_400(): void
    {
        $this->getJson('/api/me', $this->encabezado('Basic '.base64_encode(':'.self::CONTRASENA)))
            ->assertStatus(400);
    }

    public function test_esquema_sin_credenciales_devuelve_401(): void
    {
        $this->getJson('/api/me', $this->encabezado('Basic'))
            ->assertUnauthorized()
            ->assertJsonPath('error', 'esquema_invalido');
    }

    // ------------------------------------------------- almacenamiento seguro

    public function test_la_contrasena_se_guarda_con_hash_y_no_se_devuelve(): void
    {
        $guardada = $this->user->fresh()->getAttributes()['password'];

        $this->assertNotSame(self::CONTRASENA, $guardada);
        $this->assertTrue(Hash::isHashed($guardada));
        $this->assertTrue(Hash::check(self::CONTRASENA, $guardada));

        $cuerpo = $this->getJson('/api/me', $this->basic())->assertOk()->getContent();
        $this->assertStringNotContainsString(self::CONTRASENA, $cuerpo);
        $this->assertStringNotContainsString($guardada, $cuerpo);
    }

    public function test_los_fallos_se_registran_sin_credenciales(): void
    {
        Log::spy();

        $this->getJson('/api/me', $this->basic(contrasena: 'Clave-Equivocada-99'))->assertUnauthorized();

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $mensaje, array $contexto) {
            $texto = $mensaje.json_encode($contexto);

            return ! str_contains($texto, 'Clave-Equivocada-99')
                && ! str_contains($texto, 'Basic ')
                && $contexto['motivo'] === 'incorrectas';
        });
    }

    // ------------------------------------------------------ HTTPS y límites

    public function test_https_es_obligatorio_por_defecto(): void
    {
        $this->assertTrue(config('basic_auth.require_https'));

        // Por HTTP se rechaza antes de mirar las credenciales (aquí ni se envían).
        $this->getJson('http://localhost/api/me')
            ->assertForbidden()
            ->assertJsonPath('error', 'https_requerido')
            ->assertHeaderMissing('WWW-Authenticate');

        $this->getJson('http://localhost/api/estudiantes', $this->basic())
            ->assertForbidden()
            ->assertJsonMissingPath('data');

        // Por HTTPS se atiende normalmente.
        $this->getJson('https://localhost/api/me', $this->basic())->assertOk();
    }

    public function test_demasiados_intentos_fallidos_devuelven_429(): void
    {
        config(['basic_auth.max_intentos' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/me', $this->basic(contrasena: 'incorrecta'))->assertUnauthorized();
        }

        $this->getJson('/api/me', $this->basic())
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    // ------------------------------------------------------ base académica

    public function test_registrar_estudiante_valida_y_crea(): void
    {
        $this->postJson('/api/estudiantes', [], $this->basic())->assertStatus(422);

        $this->postJson('/api/estudiantes', $this->datosEstudiante(), $this->basic())
            ->assertCreated()
            ->assertJsonPath('data.correo', 'nuevo@academica.test');
    }

    public function test_estudiante_inexistente_devuelve_404(): void
    {
        $this->getJson('/api/estudiantes/9999', $this->basic())
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');
    }

    public function test_no_existen_rutas_de_login_ni_logout(): void
    {
        $this->postJson('/api/login', ['email' => self::CORREO, 'password' => self::CONTRASENA])->assertNotFound();
        $this->postJson('/api/logout', [], $this->basic())->assertNotFound();
    }

    private function datosEstudiante(): array
    {
        return [
            'nombre' => 'Ana',
            'apellidos' => 'Rojas Mora',
            'correo' => 'nuevo@academica.test',
            'identificacion' => '1-1111-1111',
            'fecha_nacimiento' => '2004-05-10',
        ];
    }
}
