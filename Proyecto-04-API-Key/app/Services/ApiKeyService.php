<?php

namespace App\Services;

use App\Models\ApiClient;

class ApiKeyService
{
    /** @return array{cliente: ApiClient, clave: string} */
    public function crear(string $nombre): array
    {
        $clave = 'ak_'.bin2hex(random_bytes(32));
        $cliente = ApiClient::create([
            'nombre' => $nombre,
            'key_prefix' => substr($clave, 0, 8),
            'key_hash' => hash('sha256', $clave),
        ]);

        return ['cliente' => $cliente, 'clave' => $clave];
    }

    public function identificar(string $clave): ?ApiClient
    {
        if (! preg_match('/\Aak_[a-f0-9]{64}\z/', $clave)) {
            return null;
        }

        $hash = hash('sha256', $clave);

        return ApiClient::where('key_prefix', substr($clave, 0, 8))->get()
            ->first(fn (ApiClient $cliente) => hash_equals($cliente->key_hash, $hash));
    }
}
