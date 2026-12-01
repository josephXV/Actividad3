<?php

namespace Database\Seeders;

use App\Models\ApiClient;
use App\Services\ApiKeyService;
use Illuminate\Database\Seeder;

class ApiClientSeeder extends Seeder
{
    public function run(ApiKeyService $apiKeys): void
    {
        foreach (['Sistema de Biblioteca', 'Sistema de Registro'] as $nombre) {
            if (ApiClient::where('nombre', $nombre)->exists()) {
                $this->command?->warn("{$nombre} ya existe. Su clave no se vuelve a mostrar.");

                continue;
            }

            $resultado = $apiKeys->crear($nombre);
            $this->command?->line("{$nombre} (ID {$resultado['cliente']->id}): {$resultado['clave']}");
        }
    }
}
