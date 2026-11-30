<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\Aggregator;
use App\Domain\Analytics\Dashboard;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dashboard (tela 4.1): período em dias no fuso do site; padrão = últimos 7 dias. */
class DashboardController extends Controller
{
    public function show(Request $request, Dashboard $dashboard, Aggregator $aggregator): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $tz = $aggregator->timezone();
        $today = $aggregator->today();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'], $tz) : $today;
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], $tz) : $to->subDays(6);
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            $from = $to;
        }
        if ($from->diffInDays($to) > 365) {
            return response()->json(['message' => 'O período pode ter no máximo 366 dias.', 'errors' => ['from' => ['O período pode ter no máximo 366 dias.']]], 422);
        }

        return response()->json(['data' => $dashboard->build($from->startOfDay(), $to->startOfDay())]);
    }
}
