<?php

namespace App\Domain\Site;

use App\Models\Artwork;
use App\Models\Locale;
use App\Models\MediaFile;
use App\Models\Series;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consultas do catálogo no site público.
 * Só aparecem obras com imagem principal já processada (publicação imediata, sem rascunho).
 * Filtros (docs/06 §7.2): E entre grupos, OU dentro do grupo; busca no título do idioma
 * atual e do de origem, ignorando acentos e caixa (collation utf8mb4_0900_ai_ci).
 */
class PublicCatalog
{
    public function visible(): Builder
    {
        return Artwork::query()->whereHas('primaryImage.media', fn ($q) => $q->where('processing_status', MediaFile::STATUS_READY));
    }

    /** Ordem manual com ano decrescente como reserva (P-31). */
    public function ordered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('year')->orderByDesc('id');
    }

    /**
     * @param array{q?: ?string, category?: string[], technique?: string[], series?: string[], year?: int[], status?: string[]} $filters
     *        Taxonomias por slug no idioma pedido (ou no de origem).
     */
    public function filtered(array $filters, string $locale): Builder
    {
        $query = $this->visible();

        $term = trim((string) ($filters['q'] ?? ''));
        if (mb_strlen($term) >= 2) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->whereHas('translations', fn ($t) => $t
                ->whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
                ->where('title', 'like', $like));
        }

        foreach (['category' => 'category_translations', 'technique' => 'technique_translations', 'series' => 'series_translations'] as $group => $table) {
            $slugs = $filters[$group] ?? [];
            if ($slugs === []) {
                continue;
            }
            $ids = DB::table($table)
                ->whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
                ->whereIn('slug', $slugs)
                ->pluck("{$group}_id");
            $query->whereIn("{$group}_id", $ids->all() ?: [0]);
        }

        if ($years = $filters['year'] ?? []) {
            $query->whereIn('year', $years);
        }
        if ($statuses = $filters['status'] ?? []) {
            $query->whereIn('status', $statuses);
        }

        return $this->ordered($query);
    }

    /**
     * Opções dos filtros com contagem de obras visíveis (só as que têm obras).
     * Cada opção traz os slugs dos três idiomas, para os filtros sobreviverem à troca de idioma.
     */
    public function filterOptions(string $locale, bool $onlyAvailable = false, ?string $series = null): array
    {
        // Dentro de uma série da Galeria, as opções (e contagens) são só as das obras dela
        $base = $this->visible()->when($onlyAvailable, fn ($q) => $q->where('status', 'available'))
            ->when($series !== null, fn ($q) => $q->where('series_id', $this->seriesId($series, $locale) ?? 0));

        $out = [];
        foreach (['category' => 'categories', 'technique' => 'techniques', 'series' => 'series'] as $group => $table) {
            $counts = (clone $base)->toBase()
                ->select("{$group}_id as id", DB::raw('COUNT(*) as total'))
                ->groupBy("{$group}_id")
                ->pluck('total', 'id');

            $translations = DB::table("{$group}_translations")
                ->whereIn("{$group}_id", $counts->keys())
                ->get(["{$group}_id as id", 'locale_code', 'name', 'slug'])
                ->groupBy('id');

            $order = DB::table($table)->whereIn('id', $counts->keys())->orderBy('sort_order')->orderBy('id')->pluck('id');

            $out[$group] = $order->map(function ($id) use ($translations, $counts, $locale) {
                $rows = $translations[$id]->keyBy('locale_code');
                $current = $rows[$locale] ?? $rows[Locale::SOURCE] ?? $rows->first();
                $slugs = [];
                foreach (Locale::ALL as $code) {
                    $slugs[$code] = ($rows[$code] ?? $rows[Locale::SOURCE] ?? $current)->slug;
                }

                return ['id' => $id, 'name' => $current->name, 'slug' => $current->slug, 'slugs' => $slugs, 'count' => (int) $counts[$id]];
            })->values()->all();
        }

        $out['year'] = (clone $base)->toBase()
            ->select('year', DB::raw('COUNT(*) as total'))
            ->groupBy('year')->orderByDesc('year')
            ->get()->map(fn ($r) => ['value' => (int) $r->year, 'count' => (int) $r->total])->all();

        $out['status'] = $onlyAvailable ? [] : (clone $base)->toBase()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get()->sortBy(fn ($r) => array_search($r->status, ['available', 'reserved', 'sold'], true))
            ->map(fn ($r) => ['value' => $r->status, 'count' => (int) $r->total])->values()->all();

        return $out;
    }

    /** Série pelo slug (de preferência do idioma pedido, depois do de origem, depois de qualquer idioma). */
    public function seriesId(string $slug, string $locale): ?int
    {
        $id = DB::table('series_translations')
            ->where('slug', $slug)
            ->orderByRaw('locale_code = ? desc, locale_code = ? desc', [$locale, Locale::SOURCE])
            ->value('series_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Página Galeria: as séries com obras no site, na ordem do painel, cada uma com a capa (a obra
     * marcada como "Capa da galeria"; sem marca, a primeira da série) e a quantidade de obras.
     *
     * @return list<array>
     */
    public function seriesOverview(string $locale, PublicPresenter $presenter): array
    {
        $counts = $this->visible()->toBase()
            ->select('series_id', DB::raw('COUNT(*) as total'))->groupBy('series_id')->pluck('total', 'series_id');

        $series = Series::with('translations')->whereIn('id', $counts->keys())->orderBy('sort_order')->orderBy('id')->get();
        $cover = fn ($query) => $this->ordered($query->reorder()->orderByDesc('is_series_cover'))
            ->with(PublicPresenter::CARD_RELATIONS)->first();

        return $series->map(function (Series $s) use ($locale, $counts, $cover, $presenter) {
            $t = $s->translation($locale);
            $slugs = [];
            foreach (Locale::ALL as $code) {
                $slugs[$code] = $s->translation($code)?->slug ?? $t?->slug;
            }
            $artwork = $cover($this->visible()->where('series_id', $s->id));

            return [
                'id' => $s->id,
                'name' => $t?->name,
                'slug' => $t?->slug,
                'slugs' => $slugs,
                'description' => $t?->description,
                'count' => (int) $counts[$s->id],
                'image' => $artwork ? $presenter->card($artwork, $locale)['image'] : null,
            ];
        })->values()->all();
    }
}
