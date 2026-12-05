<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\Maintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Estado da manutenção para o site, sem cache (ligar e desligar vale na hora).
 * Com ?preview=<código do painel>, responde "desligada" para o administrador conferir o site.
 */
class MaintenanceController extends PublicController
{
    public function show(Request $request, Maintenance $maintenance): JsonResponse
    {
        $enabled = $maintenance->enabled() && ! $maintenance->accepts($request->query('preview'));

        return response()->json(['data' => [
            'enabled' => $enabled,
            'messages' => $enabled ? $maintenance->publicMessages() : null,
        ]])->header('Cache-Control', 'no-store');
    }
}
