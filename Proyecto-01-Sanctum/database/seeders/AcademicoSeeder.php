<?php

namespace Database\Seeders;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\Matricula;
use Illuminate\Database\Seeder;

/**
 * Datos académicos ficticios comunes a los cinco proyectos.
 */
class AcademicoSeeder extends Seeder
{
    public function run(): void
    {
        $materias = collect([
            ['codigo' => 'ITI-621', 'nombre' => 'Tecnologías y Sistemas Web III', 'creditos' => 4],
            ['codigo' => 'ITI-522', 'nombre' => 'Bases de Datos II', 'creditos' => 4],
            ['codigo' => 'ITI-413', 'nombre' => 'Programación Orientada a Objetos', 'creditos' => 3],
            ['codigo' => 'ITI-714', 'nombre' => 'Seguridad Informática', 'creditos' => 3],
            ['codigo' => 'ITI-305', 'nombre' => 'Redes de Computadoras', 'creditos' => 3],
        ])->map(fn (array $m) => Materia::updateOrCreate(['codigo' => $m['codigo']], $m));

        $estudiantes = Estudiante::factory()->count(10)->create();

        foreach ($estudiantes as $estudiante) {
            foreach ($materias->random(2) as $materia) {
                Matricula::create([
                    'estudiante_id' => $estudiante->id,
                    'materia_id' => $materia->id,
                    'periodo' => '2026-3',
                    'fecha_matricula' => now()->subDays(rand(1, 60))->toDateString(),
                ]);
            }
        }
    }
}
