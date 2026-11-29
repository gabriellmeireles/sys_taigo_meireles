<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Base da API pública: somente leitura, idioma por ?locale=pt-BR|en|es (padrão: origem). */
abstract class PublicController extends Controller
{
    protected function locale(Request $request): string
    {
        $locale = (string) $request->query('locale', Locale::SOURCE);

        return in_array($locale, Locale::ALL, true) ? $locale : Locale::SOURCE;
    }

    /** Cache HTTP curto: o conteúdo é publicado na hora em que é salvo (sem rascunho). */
    protected function cached(JsonResponse $response, int $seconds = 60): JsonResponse
    {
        return $response->setPublic()->setMaxAge($seconds);
    }
}
