<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConsumidorController
{
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'cliente' => $request->attributes->get('api_client')->only(['id', 'nombre']),
        ]);
    }
}
