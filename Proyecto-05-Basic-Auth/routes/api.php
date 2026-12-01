<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\MateriaController;
use App\Http\Controllers\Api\MatriculaController;
use App\Http\Middleware\AutenticacionBasica;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Proyecto 5 - HTTP Basic Authentication
|--------------------------------------------------------------------------
| No hay POST /login ni POST /logout: el cliente envía
| "Authorization: Basic base64(correo:contraseña)" en cada solicitud y no se
| genera token ni sesión. Todas las rutas requieren credenciales válidas.
*/

Route::middleware(AutenticacionBasica::class)->group(function () {
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/estudiantes', [EstudianteController::class, 'index']);
    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);
    Route::post('/estudiantes', [EstudianteController::class, 'store']);
    Route::get('/materias', [MateriaController::class, 'index']);
    Route::get('/matriculas', [MatriculaController::class, 'index']);
});
