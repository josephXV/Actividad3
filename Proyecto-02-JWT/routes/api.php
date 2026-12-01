<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\MateriaController;
use App\Http\Controllers\Api\MatriculaController;
use App\Http\Middleware\AutenticarJwt;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Proyecto 2 - JSON Web Token (firebase/php-jwt)
|--------------------------------------------------------------------------
*/

// Ruta pública (con límite de intentos para mitigar fuerza bruta).
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Rutas protegidas: requieren "Authorization: Bearer <jwt>".
Route::middleware(AutenticarJwt::class)->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/estudiantes', [EstudianteController::class, 'index']);
    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);
    Route::post('/estudiantes', [EstudianteController::class, 'store']);
    Route::get('/materias', [MateriaController::class, 'index']);
    Route::get('/matriculas', [MatriculaController::class, 'index']);
});
