<?php

namespace Database\Factories;

use App\Models\Estudiante;
use App\Models\Materia;
use App\Models\Matricula;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Matricula>
 */
class MatriculaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'estudiante_id' => Estudiante::factory(),
            'materia_id' => Materia::factory(),
            'periodo' => '2026-'.fake()->numberBetween(1, 3),
            'fecha_matricula' => fake()->dateTimeBetween('-6 months')->format('Y-m-d'),
        ];
    }
}
