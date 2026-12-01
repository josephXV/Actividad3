<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Laravel\Passport\Exceptions\MissingScopeException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toda la API responde en JSON.
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 401: credenciales ausentes, inválidas, expiradas o revocadas.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No autenticado: credenciales ausentes, inválidas o expiradas.',
                ], 401);
            }
        });

        // 403: el token no tiene el permiso requerido.
        $exceptions->render(function (MissingScopeException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Acceso denegado: scope insuficiente.',
                ], 403);
            }
        });

        // 404: recurso inexistente.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getPrevious() instanceof ModelNotFoundException
                        ? 'Recurso no encontrado.'
                        : 'Ruta no encontrada.',
                ], 404);
            }
        });
    })->create();
