<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\TranslationWriter;
use App\Domain\Localization\TranslatableTypes;
use App\Domain\Site\SeoOverview;
use App\Http\Controllers\Controller;
use App\Models\Artwork;
use App\Models\Exhibition;
use App\Models\Locale;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * SEO (tela 4.15): visão geral por idioma e edição rápida do título e da descrição.
 * A gravação segue o mesmo ciclo do editor (TranslationWriter): mudar o português refaz as
 * traduções automáticas; mudar EN/ES marca aquele idioma como revisado.
 */
class SeoController extends Controller
{
    public function index(Request $request, SeoOverview $overview): JsonResponse
    {
        $data = $request->validate(['locale' => ['nullable', Rule::in(Locale::ALL)]]);

        return response()->json(['data' => $overview->forLocale($data['locale'] ?? Locale::SOURCE) + [
            'limits' => ['title_max' => SeoOverview::TITLE_MAX, 'description_min' => SeoOverview::DESCRIPTION_MIN, 'description_max' => SeoOverview::DESCRIPTION_MAX],
        ]]);
    }

    public function update(Request $request, TranslationWriter $writer, string $type, string $id, string $locale): JsonResponse
    {
        abort_unless(in_array($locale, Locale::ALL, true), 404);
        $model = $this->find($type, $id);

        $data = $request->validate([
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
        ], [
            'seo_title.max' => 'Até 70 caracteres (o ideal é até 60).',
            'seo_description.max' => 'Até 170 caracteres (o ideal é até 160).',
        ]);

        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $existing = DB::table($def['table'])->where($def['fk'], $model->getKey())->where('locale_code', $locale)->first();
        if (! $existing) {
            throw ValidationException::withMessages([
                'seo_title' => 'Esta página ainda não tem tradução neste idioma. Traduza o conteúdo antes (Traduções ou o editor).',
            ]);
        }

        // O escritor grava o idioma inteiro: parte do que já existe e troca só os campos de SEO
        $values = [];
        foreach ($def['fields'] as $f) {
            $values[$f] = $existing->{$f} ?? null;
        }
        $values['seo_title'] = $data['seo_title'] ?? null;
        $values['seo_description'] = $data['seo_description'] ?? null;

        $writer->save($model, [$locale => $values], $request->user());

        return response()->json(['data' => ['saved' => true]]);
    }

    private function find(string $type, string $id): Model
    {
        return match ($type) {
            'page' => Page::where('page_key', $id)->firstOrFail(),
            'artwork' => Artwork::findOrFail((int) $id),
            'exhibition' => Exhibition::findOrFail((int) $id),
            default => abort(404),
        };
    }
}
