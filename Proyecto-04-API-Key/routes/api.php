<?php

use App\Http\Controllers\Api\ConsumidorController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\MateriaController;
use App\Http\Controllers\Api\MatriculaController;
use App\Http\Middleware\RegistrarUsoApiKey;
use App\Http\Middleware\ValidarApiKey;
use Illuminate\Support\Facades\Route;

Route::get('/estado', fn () => response()->json(['estado' => 'operativo']));

Route::middleware([ValidarApiKey::class, 'throttle:api-key', RegistrarUsoApiKey::class])->group(function () {
    Route::get('/me', [ConsumidorController::class, 'me']);
    Route::get('/estudiantes', [EstudianteController::class, 'index']);
    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);
    Route::post('/estudiantes', [EstudianteController::class, 'store']);
    Route::get('/materias', [MateriaController::class, 'index']);
    Route::get('/matriculas', [MatriculaController::class, 'index']);
});
