<?php

namespace App\Http\Resources;

use App\Domain\Localization\TranslatableTypes;
use App\Models\MediaFile;
use Illuminate\Database\Eloquent\Model;

/** Formato comum dos editores do painel: textos por idioma com o estado da tradução e mídia. */
class AdminContent
{
    /** @return array{translations: array, translation_states: array} */
    public static function translations(Model $model): array
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $fields = array_merge($def['fields'], array_keys($def['json'] ?? []), $def['slug'] || $def['table'] === 'page_translations' ? ['slug'] : []);
        $rows = $model->relationLoaded('translations') ? $model->translations : $model->translations()->get();

        $out = [];
        foreach ($rows as $t) {
            $values = [];
            foreach ($fields as $f) {
                $v = $t->{$f} ?? null;
                $values[$f] = is_string($v) && in_array($f, array_keys($def['json'] ?? []), true) ? json_decode($v, true) : $v;
            }
            $out[$t->locale_code] = $values + [
                'translation_status' => $t->translation_status,
                'is_outdated' => (bool) $t->is_outdated,
            ];
        }

        return ['translations' => $out, 'translation_states' => TranslationStates::of($rows)];
    }

    public static function media(?MediaFile $media): ?MediaResource
    {
        return $media ? new MediaResource($media->loadMissing('variants')) : null;
    }
}
