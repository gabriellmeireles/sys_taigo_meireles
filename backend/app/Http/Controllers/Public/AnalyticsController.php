<?php

namespace App\Http\Controllers\Public;

use App\Domain\Analytics\EventRecorder;
use App\Models\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Recebe os eventos do site (navigator.sendBeacon: corpo JSON como text/plain, sem cookies).
 * Responde 204 sempre que o formato é válido; eventos de robôs são descartados em silêncio.
 * contact_submit não vem do navegador: é gravado pelo próprio formulário de contato.
 */
class AnalyticsController extends PublicController
{
    public function store(Request $request, EventRecorder $recorder): Response
    {
        $payload = $request->json()->all() ?: (json_decode((string) $request->getContent(), true) ?: []);

        $data = Validator::make($payload, [
            'events' => ['required', 'array', 'min:1', 'max:20'],
            'events.*.type' => ['required', Rule::in(array_diff(EventRecorder::TYPES, ['contact_submit']))],
            'events.*.locale' => ['required', Rule::in(Locale::ALL)],
            'events.*.path' => ['nullable', 'string', 'max:300'],
            'events.*.page' => ['nullable', 'string', 'max:40'],
            'events.*.artwork' => ['nullable', 'string', 'max:220'],
            'events.*.referrer' => ['nullable', 'string', 'max:500'],
            'events.*.utm_source' => ['nullable', 'string', 'max:200'],
            'events.*.utm_medium' => ['nullable', 'string', 'max:200'],
            'events.*.utm_campaign' => ['nullable', 'string', 'max:200'],
            'events.*.language' => ['nullable', 'string', 'max:35'],
        ])->validate();

        $recorder->record($request, $data['events']);

        return response()->noContent();
    }
}
