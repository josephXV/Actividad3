<?php

use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\MateriaController;
use App\Http\Controllers\Api\MatriculaController;
use App\Http\Middleware\AutenticacionPendiente;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| BASE COMÚN - rutas académicas
|--------------------------------------------------------------------------
| PENDIENTE (ver PARTES.md en la raíz del repositorio):
|  1. Agregar las rutas públicas del mecanismo (p. ej. POST /login).
|  2. Reemplazar AutenticacionPendiente por el middleware real.
|  3. Agregar POST /logout (si aplica) y GET /me.
*/

Route::middleware(AutenticacionPendiente::class)->group(function () {
    Route::get('/estudiantes', [EstudianteController::class, 'index']);
    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);
    Route::post('/estudiantes', [EstudianteController::class, 'store']);
    Route::get('/materias', [MateriaController::class, 'index']);
    Route::get('/matriculas', [MatriculaController::class, 'index']);
});
