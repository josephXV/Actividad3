<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Matricula;
use Illuminate\Http\JsonResponse;

class MatriculaController extends Controller
{
    public function index(): JsonResponse
    {
        $matriculas = Matricula::with(['estudiante:id,nombre,apellidos', 'materia:id,codigo,nombre'])
            ->orderByDesc('fecha_matricula')
            ->get();

        return response()->json([
            'data' => $matriculas,
            'total' => $matriculas->count(),
        ]);
    }
}
