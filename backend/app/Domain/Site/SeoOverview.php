<?php

namespace App\Domain\Site;

use App\Models\Artwork;
use App\Models\Exhibition;
use App\Models\Page;

/**
 * Visão geral de SEO por idioma (tela 4.15): cada página pública com o título e a descrição
 * que os buscadores recebem de fato (calculados pelo SeoResolver, com os mesmos padrões),
 * o que foi escrito à mão e os problemas encontrados.
 */
class SeoOverview
{
    /** Limites usuais de exibição nos resultados de busca. */
    public const TITLE_MAX = 60;
    public const DESCRIPTION_MIN = 50;
    public const DESCRIPTION_MAX = 160;

    public function __construct(
        private PublicRoutes $routes,
        private PublicCatalog $catalog,
        private SeoResolver $seo,
    ) {}

    /** @return array{items: array<int, array>, summary: array<string, int>} */
    public function forLocale(string $locale): array
    {
        $items = [];

        $pages = Page::with('translations')->get()->keyBy('page_key');
        foreach (array_keys($this->routes->pageSlugs()) as $key) {
            $page = $pages[$key] ?? null;
            $items[] = $this->item('page', $key, $page?->translations->firstWhere('locale_code', $locale), $page?->translations->firstWhere('locale_code', 'pt-BR')?->title ?? $key,
                $key === 'home' ? $this->routes->homePath($locale) : $this->routes->pagePath($key, $locale), $locale);
        }

        $this->catalog->ordered($this->catalog->visible())->with('translations')->get()->each(function (Artwork $a) use (&$items, $locale) {
            $t = $a->translations->firstWhere('locale_code', $locale);
            $source = $a->translations->firstWhere('locale_code', 'pt-BR');
            $slug = ($t ?? $source)?->slug;
            if ($slug) {
                $items[] = $this->item('artwork', (string) $a->id, $t, $source?->title ?? "Obra #{$a->id}", $this->routes->artworkPath($slug, $locale), $locale);
            }
        });

        Exhibition::with('translations')->orderByDesc('start_date')->get()->each(function (Exhibition $e) use (&$items, $locale) {
            $t = $e->translations->firstWhere('locale_code', $locale);
            $source = $e->translations->firstWhere('locale_code', 'pt-BR');
            $slug = ($t ?? $source)?->slug;
            if ($slug) {
                $items[] = $this->item('exhibition', (string) $e->id, $t, $source?->title ?? "Exposição #{$e->id}", $this->routes->exhibitionPath($slug, $locale), $locale);
            }
        });

        $this->flagDuplicates($items, 'title', 'title_duplicate');
        $this->flagDuplicates($items, 'description', 'description_duplicate');

        $summary = ['total' => count($items), 'with_issues' => 0];
        foreach ($items as $i) {
            if ($i['issues']) {
                $summary['with_issues']++;
            }
        }

        return ['items' => $items, 'summary' => $summary];
    }

    private function item(string $type, string $id, ?object $translation, string $label, string $path, string $locale): array
    {
        $meta = $this->seo->resolve($path);
        $title = (string) ($meta['title'] ?? '');
        $description = trim((string) ($meta['description'] ?? ''));

        $issues = [];
        if ($translation === null && $locale !== 'pt-BR') {
            $issues[] = 'untranslated';
        }
        if (mb_strlen($title) > self::TITLE_MAX) {
            $issues[] = 'title_long';
        }
        if ($description === '') {
            $issues[] = 'description_missing';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $issues[] = 'description_long';
        } elseif (mb_strlen($description) < self::DESCRIPTION_MIN) {
            $issues[] = 'description_short';
        }

        return [
            'type' => $type,
            'id' => $id,
            'label' => $label,
            'path' => $path,
            'url' => $this->seo->absolute($path),
            'title' => $title,
            'description' => $description ?: null,
            'seo_title' => $translation->seo_title ?? null,
            'seo_description' => $translation->seo_description ?? null,
            'translated' => $translation !== null,
            'issues' => $issues,
        ];
    }

    private function flagDuplicates(array &$items, string $field, string $issue): void
    {
        $counts = [];
        foreach ($items as $i) {
            if ($i[$field]) {
                $counts[mb_strtolower($i[$field])] = ($counts[mb_strtolower($i[$field])] ?? 0) + 1;
            }
        }
        foreach ($items as &$i) {
            if ($i[$field] && $counts[mb_strtolower($i[$field])] > 1) {
                $i['issues'][] = $issue;
            }
        }
    }
}
