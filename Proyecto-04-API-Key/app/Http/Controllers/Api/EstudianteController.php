<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEstudianteRequest;
use App\Models\Estudiante;
use Illuminate\Http\JsonResponse;

/**
 * Lógica académica: no conoce el mecanismo de autenticación.
 * La protección se aplica desde routes/api.php.
 */
class EstudianteController extends Controller
{
    public function index(): JsonResponse
    {
        $estudiantes = Estudiante::orderBy('apellidos')->get();

        return response()->json([
            'data' => $estudiantes,
            'total' => $estudiantes->count(),
        ]);
    }

    public function show(Estudiante $estudiante): JsonResponse
    {
        return response()->json([
            'data' => $estudiante->load('matriculas.materia'),
        ]);
    }

    public function store(StoreEstudianteRequest $request): JsonResponse
    {
        $estudiante = Estudiante::create($request->validated());

        return response()->json([
            'message' => 'Estudiante registrado correctamente',
            'data' => $estudiante,
        ], 201);
    }
}
