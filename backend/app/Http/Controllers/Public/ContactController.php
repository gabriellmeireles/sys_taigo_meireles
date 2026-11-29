<?php

namespace App\Http\Controllers\Public;

use App\Domain\Contact\ContactInbox;
use App\Domain\Contact\SpamGuard;
use App\Models\ArtworkTranslation;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Formulário de contato (docs/02 §3.9). Validação igual à do site:
 * nome 2–120, e-mail válido, telefone opcional 6–30, mensagem 10–5000.
 * Envio de robô (armadilha ou rápido demais) recebe a mesma resposta de sucesso e é descartado.
 */
class ContactController extends PublicController
{
    public function store(Request $request, SpamGuard $spam, ContactInbox $inbox): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'min:6', 'max:30'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'locale' => ['required', Rule::in(Locale::ALL)],
            'artwork' => ['nullable', 'string', 'max:220'],
            'source_path' => ['nullable', 'string', 'max:300'],
        ]);

        if ($spam->isSpam($request)) {
            return response()->json(['data' => ['received' => true]], 201);
        }

        if (! empty($data['artwork'])) {
            $data['artwork_id'] = ArtworkTranslation::where('slug', $data['artwork'])
                ->whereIn('locale_code', array_unique([$data['locale'], Locale::SOURCE]))
                ->value('artwork_id');
        }

        $inbox->receive(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data));

        return response()->json(['data' => ['received' => true]], 201);
    }
}
