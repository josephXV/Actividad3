<?php

namespace Database\Factories;

use App\Models\Estudiante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Estudiante>
 */
class EstudianteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->firstName(),
            'apellidos' => fake()->lastName().' '.fake()->lastName(),
            'correo' => fake()->unique()->safeEmail(),
            'identificacion' => (string) fake()->unique()->numerify('#-####-####'),
            'fecha_nacimiento' => fake()->dateTimeBetween('-30 years', '-17 years')->format('Y-m-d'),
        ];
    }
}
