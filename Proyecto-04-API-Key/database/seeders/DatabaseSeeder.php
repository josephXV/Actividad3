<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Usuarios de prueba (datos ficticios). La contraseña se toma de la
     * variable de entorno DEMO_USER_PASSWORD y siempre se guarda con hash.
     */
    public function run(): void
    {
        $password = env('DEMO_USER_PASSWORD') ?: 'password';

        User::updateOrCreate(
            ['email' => 'admin@academica.test'],
            ['name' => 'Administrador Académico', 'password' => Hash::make($password)]
        );

        User::updateOrCreate(
            ['email' => 'docente@academica.test'],
            ['name' => 'Docente de Prueba', 'password' => Hash::make($password)]
        );

        $this->call(AcademicoSeeder::class);
    }
}
