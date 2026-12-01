<?php

namespace App\Console\Commands;

use App\Models\JwtRevocado;
use Illuminate\Console\Command;

class LimpiarJwtRevocados extends Command
{
    protected $signature = 'jwt:limpiar-revocados';

    protected $description = 'Elimina de la lista de revocación los JWT que ya expiraron';

    public function handle(): int
    {
        $limite = now()->subSeconds(config('jwt.leeway'));
        $borrados = JwtRevocado::where('expires_at', '<=', $limite)->delete();

        $this->info("Registros eliminados: {$borrados}");

        return self::SUCCESS;
    }
}
