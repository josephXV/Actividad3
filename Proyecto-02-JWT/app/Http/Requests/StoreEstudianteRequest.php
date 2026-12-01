<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEstudianteRequest extends FormRequest
{
    /**
     * La autenticación ya la resolvió el middleware de la ruta;
     * aquí no se aplica una regla de autorización adicional.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:150'],
            'correo' => ['required', 'email', 'max:255', 'unique:estudiantes,correo'],
            'identificacion' => ['required', 'string', 'max:30', 'unique:estudiantes,identificacion'],
            'fecha_nacimiento' => ['required', 'date', 'before:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'correo.unique' => 'Ya existe un estudiante con ese correo.',
            'identificacion.unique' => 'Ya existe un estudiante con esa identificación.',
            'fecha_nacimiento.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
        ];
    }
}
