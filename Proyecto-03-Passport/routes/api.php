<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EstudianteController;
use App\Http\Controllers\Api\MateriaController;
use App\Http\Controllers\Api\MatriculaController;
use App\Http\Middleware\AutenticacionPassport;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Proyecto 03 - Passport / OAuth 2.0
|--------------------------------------------------------------------------
| Flujo: Client Credentials
| Cliente: Sistema de Biblioteca
|--------------------------------------------------------------------------
*/

Route::middleware(AutenticacionPassport::class)->group(function () {

    Route::get('/me', [AuthController::class, 'me']);

    Route::post('/logout', [AuthController::class, 'logout']);

});

Route::middleware(
    AutenticacionPassport::class . ':estudiantes:read'
)->group(function () {

    Route::get('/estudiantes', [EstudianteController::class, 'index']);

    Route::get('/estudiantes/{estudiante}', [EstudianteController::class, 'show']);

});

Route::post('/estudiantes', [EstudianteController::class, 'store'])
    ->middleware(AutenticacionPassport::class . ':estudiantes:write');

Route::get('/materias', [MateriaController::class, 'index'])
    ->middleware(AutenticacionPassport::class . ':materias:read');

Route::get('/matriculas', [MatriculaController::class, 'index'])
    ->middleware(AutenticacionPassport::class . ':matriculas:read');