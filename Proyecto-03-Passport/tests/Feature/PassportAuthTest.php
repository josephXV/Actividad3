<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use RuntimeException;
use Tests\TestCase;

class PassportAuthTest extends TestCase
{
    use RefreshDatabase;

    private static ?array $clavesDePrueba = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(self::$clavesDePrueba ??= self::generarClavesDePrueba());

        Passport::tokensExpireIn(now()->addHour());
        Passport::tokensCan([
            'estudiantes:read' => 'Consultar estudiantes',
            'estudiantes:write' => 'Registrar estudiantes',
            'materias:read' => 'Consultar materias',
            'matriculas:read' => 'Consultar matriculas',
        ]);
    }

    private static function generarClavesDePrueba(): array
    {
        $par = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if ($par === false || ! openssl_pkey_export($par, $privada)) {
            throw new RuntimeException('OpenSSL no pudo generar la clave RSA de las pruebas de Passport.');
        }

        $detalles = openssl_pkey_get_details($par);

        if ($detalles === false) {
            throw new RuntimeException('OpenSSL no pudo obtener la clave pública de las pruebas de Passport.');
        }

        return ['passport.private_key' => $privada, 'passport.public_key' => $detalles['key']];
    }

    public function test_client_credentials_issuance_returns_a_real_access_token(): void
    {
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Prueba Biblioteca');

        $response = $this->post('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $client->id,
            'client_secret' => $client->plainSecret,
            'scope' => 'estudiantes:read',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in']);

        $this->assertSame(3600, $response->json('expires_in'));
        $this->assertStringNotContainsString(' ', $response->json('access_token'));
    }

    public function test_valid_token_can_access_a_scoped_resource(): void
    {
        $token = $this->issueToken(['estudiantes:read']);

        $this->withToken($token)
            ->getJson('/api/estudiantes')
            ->assertOk();
    }

    public function test_request_without_token_is_rejected(): void
    {
        $this->getJson('/api/estudiantes')->assertUnauthorized();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->withToken('token-completamente-invalido')
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        Passport::tokensExpireIn(now()->subMinute());
        $token = $this->issueToken(['estudiantes:read']);

        $this->withToken($token)
            ->getJson('/api/estudiantes')
            ->assertUnauthorized();
    }

    public function test_insufficient_scope_is_rejected_with_forbidden(): void
    {
        $token = $this->issueToken(['estudiantes:read']);

        $this->withToken($token)
            ->postJson('/api/estudiantes', [])
            ->assertForbidden();
    }

    public function test_logout_revokes_the_token_and_it_is_rejected_afterwards(): void
    {
        $token = $this->issueToken(['estudiantes:read']);

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    private function issueToken(array $scopes): string
    {
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Prueba token '.uniqid());

        $response = $this->post('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $client->id,
            'client_secret' => $client->plainSecret,
            'scope' => implode(' ', $scopes),
        ]);

        $response->assertOk();

        return $response->json('access_token');
    }
}
