<?php

namespace App\Domain\Content;

use App\Domain\Catalog\Slugger;
use App\Domain\Localization\TranslatableTypes;
use App\Domain\Localization\TranslationSync;
use App\Jobs\TranslateEntity;
use App\Models\Admin;
use App\Models\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Grava os textos de um conteúdo nos três idiomas, com o mesmo ciclo do editor de obra
 * (docs/07 §8.4): origem primeiro; idiomas alterados por um administrador viram "revisados";
 * depois os demais são (re)traduzidos na fila ou marcados como desatualizados.
 */
class TranslationWriter
{
    public function __construct(private TranslationSync $sync, private Slugger $slugger) {}

    /** @param array<string, array<string, mixed>> $incoming locale => campos */
    public function save(Model $model, array $incoming, ?Admin $by = null): void
    {
        $type = TranslatableTypes::typeOf($model);
        $def = TranslatableTypes::get($type);

        if (isset($incoming[Locale::SOURCE])) {
            $this->saveLocale($model, $def, Locale::SOURCE, (array) $incoming[Locale::SOURCE]);
        }
        foreach ($incoming as $locale => $values) {
            if ($locale !== Locale::SOURCE && in_array($locale, Locale::ALL, true)
                && $this->saveLocale($model, $def, $locale, (array) $values)) {
                $this->sync->markReviewed($model, $locale, $by);
                if ($def['auto']) {
                    // Campo apagado neste idioma: volta a ter a tradução automática (não o português)
                    TranslateEntity::dispatch($type, $model->getKey(), $locale, onlyEmpty: true)->afterCommit();
                }
            }
        }
        $this->sync->sourceSaved($model);
    }

    /** Devolve false quando nada mudou (mantém o estado da tradução). */
    private function saveLocale(Model $model, array $def, string $locale, array $values): bool
    {
        $fields = Arr::only($values, $def['fields']);
        $fields = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), $fields);
        foreach ($def['json'] ?? [] as $field => $key) {
            if (array_key_exists($field, $values)) {
                $items = array_values(array_filter((array) $values[$field], fn ($i) => is_array($i) && trim((string) ($i[$key] ?? '')) !== ''));
                $fields[$field] = $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;
            }
        }

        $existing = DB::table($def['table'])->where($def['fk'], $model->getKey())->where('locale_code', $locale)->first();

        if ($locale !== Locale::SOURCE && $def['auto'] && $this->allEmpty($def, $fields, $existing)) {
            // Tudo apagado neste idioma: volta a ser tradução automática (refeita em sourceSaved)
            if ($existing && $existing->translation_status === 'manual') {
                $this->sync->resetToAuto($model, $locale);
            }

            return false;
        }

        $titleRequired = $def['title_required'] ?? true;
        if ($titleRequired && empty($fields[$def['title']])) {
            return false; // sem título não há tradução (o idioma cai para o de origem)
        }
        if (! $titleRequired && collect($fields)->filter()->isEmpty() && $locale !== Locale::SOURCE) {
            return false; // nada escrito neste idioma
        }

        if ($existing && $this->same($existing, $fields)) {
            return false;
        }

        if ($def['slug']) {
            $title = $fields[$def['title']];
            $fields['slug'] = $existing && $existing->{$def['title']} === $title
                ? $existing->slug
                : $this->slugger->unique($def['table'], $def['fk'], $model->getKey(), $locale, $title, $def['slug_max']);
        } elseif ($this->hasSlugColumn($def)) {
            if (! $existing) {
                return false; // páginas: o slug (segmento da URL) é criado só pela migração
            }
            $fields['slug'] = $existing->slug; // o upsert do MySQL exige a coluna mesmo atualizando
        }

        $model->saveTranslation($locale, $fields, 'manual');

        return true;
    }

    /** Nenhum texto no idioma depois desta gravação (contando os campos que o painel não enviou). */
    private function allEmpty(array $def, array $fields, ?object $existing): bool
    {
        foreach (array_merge($def['fields'], array_keys($def['json'] ?? [])) as $field) {
            $value = array_key_exists($field, $fields) ? $fields[$field] : ($existing->{$field} ?? null);
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function same(object $row, array $fields): bool
    {
        foreach ($fields as $field => $value) {
            $current = $row->{$field} ?? null;
            if (trim((string) $current) !== trim((string) $value)) {
                return false;
            }
        }

        return true;
    }

    private function hasSlugColumn(array $def): bool
    {
        return $def['table'] === 'page_translations';
    }
}
