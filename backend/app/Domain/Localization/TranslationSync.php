<?php

namespace App\Domain\Localization;

use App\Domain\Catalog\Slugger;
use App\Jobs\TranslateEntity;
use App\Models\Admin;
use App\Models\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo das traduções (docs/07-banco-de-dados.md §8.4):
 *  - salvou o português → idiomas sem tradução ou com tradução automática são
 *    (re)traduzidos na fila; traduções revisadas à mão NÃO são sobrescritas e
 *    ficam marcadas como desatualizadas;
 *  - alguém editou um idioma → vira "revisada" (manual) e deixa de estar desatualizada;
 *  - "Retraduzir automaticamente" sobrescreve de propósito, e volta a "automática".
 */
class TranslationSync
{
    public function __construct(private Translator $translator, private Slugger $slugger) {}

    /** Hash do texto de origem nos campos traduzíveis (detecta mudança). */
    public function sourceHash(Model $model): ?string
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $source = $this->row($def, $model->getKey(), Locale::SOURCE);
        if (! $source) {
            return null;
        }

        $values = [];
        foreach ($def['fields'] as $field) {
            $values[$field] = trim((string) ($source->{$field} ?? ''));
        }
        foreach ($def['json'] ?? [] as $field => $key) {
            $values[$field] = $source->{$field} ?? null;
        }

        return hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE));
    }

    /** Depois de salvar o idioma de origem. */
    public function sourceSaved(Model $model): void
    {
        $type = TranslatableTypes::typeOf($model);
        $def = TranslatableTypes::get($type);
        $hash = $this->sourceHash($model);
        if (! $hash) {
            return;
        }

        $this->update($def, $model->getKey(), Locale::SOURCE, ['source_hash' => $hash]);

        foreach ($this->targets() as $locale) {
            $row = $this->row($def, $model->getKey(), $locale);

            if ($row && $row->translation_status === 'manual') {
                if ($row->source_hash === null) {
                    // Revisada antes de existir o controle: passa a valer contra o texto atual
                    $this->update($def, $model->getKey(), $locale, ['source_hash' => $hash]);
                } elseif ($row->source_hash !== $hash && ! $row->is_outdated) {
                    $this->update($def, $model->getKey(), $locale, ['is_outdated' => true]);
                }
                continue;
            }

            if ($def['auto'] && (! $row || $row->source_hash !== $hash)) {
                TranslateEntity::dispatch($type, $model->getKey(), $locale)->afterCommit();
            }
        }
    }

    /** Depois que um administrador gravou um idioma de destino. */
    public function markReviewed(Model $model, string $locale, ?Admin $by = null): void
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $values = [
            'translation_status' => 'manual',
            'is_outdated' => false,
            'source_hash' => $this->sourceHash($model),
        ];
        if (in_array('reviewed_at', $def['audit'], true)) {
            $values['reviewed_at'] = now();
        }
        if (in_array('reviewed_by_admin_id', $def['audit'], true)) {
            $values['reviewed_by_admin_id'] = $by?->getKey();
        }
        $this->update($def, $model->getKey(), $locale, $values);
    }

    /**
     * Tradução automática de um idioma. Sem $force, não toca em tradução revisada.
     *
     * @throws TranslationFailed
     */
    public function translate(Model $model, string $locale, bool $force = false): bool
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $source = $this->row($def, $model->getKey(), Locale::SOURCE);
        $current = $this->row($def, $model->getKey(), $locale);
        if (! $source || ($current?->translation_status === 'manual' && ! $force)) {
            return false;
        }

        $texts = [];
        foreach ($def['fields'] as $field) {
            $texts[$field] = (string) ($source->{$field} ?? '');
        }
        // Textos dentro de JSON (ex.: linha do tempo [{"year":2016,"text":"…"}]) viram chaves "items.0"
        $jsonItems = [];
        foreach ($def['json'] ?? [] as $field => $key) {
            $jsonItems[$field] = json_decode((string) ($source->{$field} ?? 'null'), true) ?: [];
            foreach ($jsonItems[$field] as $i => $item) {
                $texts["{$field}.{$i}"] = (string) ($item[$key] ?? '');
            }
        }
        $translated = $this->translator->translate($texts, Locale::SOURCE, $locale);

        $values = [];
        foreach ($def['fields'] as $field) {
            $values[$field] = $translated[$field] ?? null;
        }
        foreach ($def['json'] ?? [] as $field => $key) {
            foreach ($jsonItems[$field] as $i => $item) {
                $jsonItems[$field][$i][$key] = $translated["{$field}.{$i}"] ?? $item[$key] ?? null;
            }
            $values[$field] = $jsonItems[$field] ? json_encode($jsonItems[$field], JSON_UNESCAPED_UNICODE) : null;
        }
        if ($def['title_required'] ?? true) {
            $values[$def['title']] = trim((string) ($values[$def['title']] ?? '')) ?: $source->{$def['title']};
        }
        if ($def['slug']) {
            $values['slug'] = $this->slugger->unique($def['table'], $def['fk'], $model->getKey(), $locale, $values[$def['title']], $def['slug_max']);
        } elseif (isset($current->slug)) {
            $values['slug'] = $current->slug; // slug fixo (páginas): mantém o segmento da URL
        } elseif ($def['table'] === 'page_translations') {
            return false; // página sem linha no idioma: o segmento da URL vem só da migração
        }
        $values['translation_status'] = 'auto';
        $values['is_outdated'] = false;
        $values['source_hash'] = $this->sourceHash($model);
        foreach (['translated_at' => now(), 'reviewed_at' => null, 'reviewed_by_admin_id' => null] as $column => $value) {
            if (in_array($column, $def['audit'], true)) {
                $values[$column] = $value;
            }
        }

        DB::table($def['table'])->upsert(
            [array_merge([$def['fk'] => $model->getKey(), 'locale_code' => $locale], $values, ['updated_at' => now()])],
            [$def['fk'], 'locale_code'],
            array_merge(array_keys($values), ['updated_at']),
        );

        return true;
    }

    /**
     * Completa, com a tradução automática, só os campos que ficaram vazios num idioma
     * revisado à mão (o administrador apagou o texto). O que foi escrito à mão fica.
     *
     * @throws TranslationFailed
     */
    public function fillEmpty(Model $model, string $locale): bool
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $source = $this->row($def, $model->getKey(), Locale::SOURCE);
        $current = $this->row($def, $model->getKey(), $locale);
        if (! $source || ! $current) {
            return false;
        }

        $texts = [];
        foreach ($def['fields'] as $field) {
            if (trim((string) ($current->{$field} ?? '')) === '' && trim((string) ($source->{$field} ?? '')) !== '') {
                $texts[$field] = (string) $source->{$field};
            }
        }
        $jsonItems = [];
        foreach ($def['json'] ?? [] as $field => $key) {
            $mine = json_decode((string) ($current->{$field} ?? 'null'), true) ?: [];
            $theirs = json_decode((string) ($source->{$field} ?? 'null'), true) ?: [];
            if (! $mine && $theirs) {
                $jsonItems[$field] = $theirs;
                foreach ($theirs as $i => $item) {
                    $texts["{$field}.{$i}"] = (string) ($item[$key] ?? '');
                }
            }
        }
        if (! $texts) {
            return false;
        }

        $translated = $this->translator->translate($texts, Locale::SOURCE, $locale);
        $values = [];
        foreach ($def['fields'] as $field) {
            if (array_key_exists($field, $texts) && trim((string) ($translated[$field] ?? '')) !== '') {
                $values[$field] = $translated[$field];
            }
        }
        foreach ($jsonItems as $field => $items) {
            $key = $def['json'][$field];
            foreach ($items as $i => $item) {
                $items[$i][$key] = $translated["{$field}.{$i}"] ?? $item[$key] ?? null;
            }
            $values[$field] = json_encode($items, JSON_UNESCAPED_UNICODE);
        }
        if (! $values) {
            return false;
        }
        $this->update($def, $model->getKey(), $locale, $values);

        return true;
    }

    /**
     * O administrador apagou todo o texto de um idioma: ele volta a ser automático
     * e é retraduzido na fila (sourceSaved), em vez de ficar vazio.
     */
    public function resetToAuto(Model $model, string $locale): void
    {
        $def = TranslatableTypes::get(TranslatableTypes::typeOf($model));
        $this->update($def, $model->getKey(), $locale, [
            'translation_status' => 'auto',
            'is_outdated' => false,
            'source_hash' => null,
        ]);
    }

    /** @return string[] idiomas de destino */
    public function targets(): array
    {
        return array_values(array_diff(Locale::ALL, [Locale::SOURCE]));
    }

    private function row(array $def, int $id, string $locale): ?object
    {
        return DB::table($def['table'])->where($def['fk'], $id)->where('locale_code', $locale)->first();
    }

    private function update(array $def, int $id, string $locale, array $values): void
    {
        DB::table($def['table'])->where($def['fk'], $id)->where('locale_code', $locale)
            ->update($values + ['updated_at' => now()]);
    }
}
