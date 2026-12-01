<?php

use App\Models\ApiClient;
use App\Services\ApiKeyService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('apikey:crear {nombre}', function (ApiKeyService $apiKeys, string $nombre): int {
    $nombre = trim($nombre);

    if ($nombre === '' || mb_strlen($nombre) > 120) {
        $this->error('El nombre debe tener entre 1 y 120 caracteres.');

        return Command::FAILURE;
    }

    $resultado = $apiKeys->crear($nombre);
    $this->info('ID del cliente: '.$resultado['cliente']->id);
    $this->line('API Key: '.$resultado['clave']);

    return Command::SUCCESS;
})->purpose('Crear un consumidor y mostrar su clave una sola vez');

Artisan::command('apikey:desactivar {id}', function (string $id): int {
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $cliente = $id === false ? null : ApiClient::find($id);

    if (! $cliente) {
        $this->error('Consumidor no encontrado.');

        return Command::FAILURE;
    }

    $cliente->forceFill(['activo' => false])->save();
    $this->info("Consumidor {$cliente->id} desactivado.");

    return Command::SUCCESS;
})->purpose('Desactivar la clave del consumidor indicado');

Artisan::command('apikey:listar', function (): void {
    $clientes = ApiClient::orderBy('id')->get();
    $this->table(['ID', 'Nombre', 'Prefijo', 'Estado', 'Último uso'], $clientes->map(fn (ApiClient $cliente) => [
        $cliente->id,
        $cliente->nombre,
        $cliente->key_prefix,
        $cliente->activo ? 'Activa' : 'Inactiva',
        $cliente->last_used_at?->toIso8601String() ?? '—',
    ])->all());
})->purpose('Listar consumidores sin revelar claves ni hashes');
