<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Estudiante;
use App\Models\Materia;
use App\Services\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ApiKeyAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_materias_acepta_clave_activa_y_registra_uso_sin_credenciales(): void
    {
        $resultado = app(ApiKeyService::class)->crear('Sistema de Biblioteca');
        $materia = Materia::factory()->create();
        Log::spy();

        $this->getJson('/api/materias', ['X-API-Key' => $resultado['clave']])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.codigo', $materia->codigo);

        $cliente = $resultado['cliente']->refresh();
        $this->assertNotNull($cliente->last_used_at);
        $this->assertSame(hash('sha256', $resultado['clave']), $cliente->key_hash);
        $this->assertSame(substr($resultado['clave'], 0, 8), $cliente->key_prefix);
        $this->assertArrayNotHasKey('key_hash', $cliente->toArray());
        Log::shouldHaveReceived('info')->once()->with('api_client.request', Mockery::on(
            fn (array $context) => array_keys($context) === ['api_client_id', 'metodo', 'ruta', 'ip', 'fecha']
                && $context['api_client_id'] === $cliente->id
                && $context['ruta'] === 'api/materias'
                && ! str_contains(json_encode($context), $resultado['clave']),
        ));
    }

    public function test_rechaza_clave_ausente_inexistente_incorrecta_o_mal_formada(): void
    {
        $resultado = app(ApiKeyService::class)->crear('Sistema de Biblioteca');
        $clave = $resultado['clave'];
        $incorrecta = substr($clave, 0, -1).(str_ends_with($clave, '0') ? '1' : '0');

        $this->getJson('/api/materias')->assertUnauthorized();
        $this->getJson('/api/materias', ['X-API-Key' => 'ak_'.bin2hex(random_bytes(32))])->assertUnauthorized();
        $this->getJson('/api/materias', ['X-API-Key' => $incorrecta])->assertUnauthorized();
        $this->getJson('/api/materias', ['X-API-Key' => 'clave-invalida'])->assertUnauthorized();
        $this->assertNull($resultado['cliente']->refresh()->last_used_at);
    }

    public function test_la_misma_clave_deja_de_funcionar_despues_de_desactivarla(): void
    {
        $resultado = app(ApiKeyService::class)->crear('Aplicación temporal');
        $headers = ['X-API-Key' => $resultado['clave']];

        $this->getJson('/api/materias', $headers)->assertOk();
        $this->artisan('apikey:desactivar', ['id' => $resultado['cliente']->id])->assertSuccessful();
        $this->getJson('/api/materias', $headers)->assertUnauthorized();
        $this->assertFalse($resultado['cliente']->refresh()->activo);
    }

    public function test_cada_aplicacion_obtiene_su_propia_identidad(): void
    {
        $apiKeys = app(ApiKeyService::class);

        foreach (['Sistema de Biblioteca', 'Sistema de Registro'] as $nombre) {
            $resultado = $apiKeys->crear($nombre);
            $headers = ['X-API-Key' => $resultado['clave']];
            $this->getJson('/api/materias', $headers)->assertOk();
            $this->getJson('/api/me', $headers)->assertOk()
                ->assertExactJson(['cliente' => ['id' => $resultado['cliente']->id, 'nombre' => $nombre]]);
        }
    }

    public function test_estado_es_publico_y_todas_las_rutas_academicas_requieren_clave(): void
    {
        $this->getJson('/api/estado')->assertOk()->assertJsonPath('estado', 'operativo');
        $estudiante = Estudiante::factory()->create();

        foreach (['/api/me', '/api/estudiantes', "/api/estudiantes/{$estudiante->id}", '/api/materias', '/api/matriculas'] as $ruta) {
            $this->getJson($ruta)->assertUnauthorized();
        }

        $this->postJson('/api/estudiantes', ['nombre' => 'Sin autorización'])->assertUnauthorized();
        $this->assertDatabaseCount('estudiantes', 1);
    }

    public function test_recursos_academicos_con_clave_valida(): void
    {
        $resultado = app(ApiKeyService::class)->crear('Sistema de Registro');
        $headers = ['X-API-Key' => $resultado['clave']];
        $estudiante = Estudiante::factory()->create();

        $this->getJson('/api/estudiantes', $headers)->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/estudiantes/{$estudiante->id}", $headers)->assertOk()->assertJsonPath('data.id', $estudiante->id);
        $this->getJson('/api/estudiantes/999999', $headers)->assertNotFound();
        $this->getJson('/api/matriculas', $headers)->assertOk();
        $this->postJson('/api/estudiantes', [], $headers)->assertUnprocessable();
        $this->postJson('/api/estudiantes', [
            'nombre' => 'Ana',
            'apellidos' => 'Mora Solís',
            'correo' => 'ana.mora@academica.test',
            'identificacion' => '1-123456789',
            'fecha_nacimiento' => '2003-05-10',
        ], $headers)->assertCreated()->assertJsonPath('data.correo', 'ana.mora@academica.test');
    }

    public function test_limite_se_comparte_entre_rutas_y_se_aplica_por_aplicacion(): void
    {
        $apiKeys = app(ApiKeyService::class);
        $biblioteca = $apiKeys->crear('Sistema de Biblioteca');
        $registro = $apiKeys->crear('Sistema de Registro');
        $this->freezeTime();

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/materias', ['X-API-Key' => $biblioteca['clave']])->assertOk();
        }

        $this->getJson('/api/me', ['X-API-Key' => $biblioteca['clave']])->assertTooManyRequests();
        $this->getJson('/api/materias', ['X-API-Key' => $registro['clave']])->assertOk();
    }

    public function test_comandos_muestran_la_clave_solo_al_crear(): void
    {
        $this->assertSame(0, Artisan::call('apikey:crear', ['nombre' => 'Sistema de Biblioteca']));
        $this->assertSame(1, preg_match('/API Key: (ak_[a-f0-9]{64})/', Artisan::output(), $matches));
        $cliente = ApiClient::sole();

        $this->assertSame(hash('sha256', $matches[1]), $cliente->key_hash);
        $this->assertSame(0, Artisan::call('apikey:listar'));
        $this->assertStringContainsString($cliente->key_prefix, Artisan::output());
        $this->assertStringNotContainsString($matches[1], Artisan::output());
        $this->assertStringNotContainsString($cliente->key_hash, Artisan::output());
        $this->artisan('apikey:crear', ['nombre' => ' '])->assertFailed();
        $this->artisan('apikey:desactivar', ['id' => '999999'])->assertFailed();
    }
}
