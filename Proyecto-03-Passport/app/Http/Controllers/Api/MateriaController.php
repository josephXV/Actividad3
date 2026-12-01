<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Materia;
use Illuminate\Http\JsonResponse;

class MateriaController extends Controller
{
    public function index(): JsonResponse
    {
        $materias = Materia::orderBy('codigo')->get();

        return response()->json([
            'data' => $materias,
            'total' => $materias->count(),
        ]);
    }
}
