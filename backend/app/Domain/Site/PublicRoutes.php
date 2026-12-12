<?php

namespace App\Domain\Site;

use App\Models\Locale;
use Illuminate\Support\Facades\DB;

/**
 * Endereços do site público (S-01): prefixo de idioma + segmentos traduzidos.
 *   /pt                      Início
 *   /pt/galeria              página fixa (slug em page_translations)
 *   /pt/obras/{slug}         obra (slug em artwork_translations)
 *   /pt/exposicoes/{slug}    exposição (slug em exhibition_translations)
 *   /pt/galeria/{slug}       série da Galeria (slug em series_translations; "outras-obras" = obras sem série)
 * Usado pela API (alternativas de idioma), pela meta dinâmica e pelo sitemap.
 */
class PublicRoutes
{
    /** @var array<string, string>|null  locale => prefixo */
    private ?array $prefixes = null;

    /** @var array<string, array<string, string>>|null  page_key => [locale => slug] */
    private ?array $pageSlugs = null;

    /** @return array<string, string> locale => prefixo ('pt-BR' => 'pt') */
    public function prefixes(): array
    {
        return $this->prefixes ??= DB::table('locales')->orderBy('sort_order')->pluck('url_prefix', 'code')->all();
    }

    /** @return string[] */
    public function locales(): array
    {
        return array_keys($this->prefixes());
    }

    public function fallbackLocale(): string
    {
        return DB::table('locales')->where('is_fallback', true)->value('code') ?? 'en';
    }

    /** @return array<string, array<string, string>> */
    public function pageSlugs(): array
    {
        if ($this->pageSlugs !== null) {
            return $this->pageSlugs;
        }

        $rows = DB::table('page_translations as t')
            ->join('pages as p', 'p.id', '=', 't.page_id')
            ->get(['p.page_key', 't.locale_code', 't.slug']);

        $map = [];
        foreach ($rows as $row) {
            $map[$row->page_key][$row->locale_code] = $row->slug;
        }
        // Sem tradução: usa o slug do idioma de origem (P-11)
        foreach ($map as $key => $slugs) {
            foreach ($this->locales() as $locale) {
                $map[$key][$locale] ??= $slugs[Locale::SOURCE] ?? $key;
            }
        }

        return $this->pageSlugs = $map;
    }

    public function artworkSegment(string $locale): string
    {
        return config("platform.artwork_segment.{$locale}", 'obras');
    }

    public function homePath(string $locale): string
    {
        return '/'.$this->prefixes()[$locale];
    }

    public function pagePath(string $pageKey, string $locale): string
    {
        if ($pageKey === 'home') {
            return $this->homePath($locale);
        }

        return $this->homePath($locale).'/'.($this->pageSlugs()[$pageKey][$locale] ?? $pageKey);
    }

    public function artworkPath(string $slug, string $locale): string
    {
        return $this->homePath($locale).'/'.$this->artworkSegment($locale).'/'.$slug;
    }

    /** /pt/exposicoes/{slug} — dentro do segmento da página Exposições. */
    public function exhibitionPath(string $slug, string $locale): string
    {
        return $this->pagePath('exhibitions', $locale).'/'.$slug;
    }

    /** /pt/galeria/{slug} — série dentro do segmento traduzido da página Galeria. */
    public function seriesPath(string $slug, string $locale): string
    {
        return $this->pagePath('gallery', $locale).'/'.$slug;
    }

    /**
     * Interpreta um caminho do site.
     * @return array{locale: string, type: 'home'|'page'|'artwork'|'exhibition'|'series'|'unknown', key?: string, slug?: string}|null
     *         null quando nem o idioma é reconhecido.
     */
    public function parse(string $path): ?array
    {
        $segments = array_values(array_filter(explode('/', trim(parse_url($path, PHP_URL_PATH) ?? '', '/')), 'strlen'));
        $locale = array_search($segments[0] ?? '', $this->prefixes(), true);
        if ($locale === false) {
            return null;
        }

        $rest = array_slice($segments, 1);
        if ($rest === []) {
            return ['locale' => $locale, 'type' => 'home', 'key' => 'home'];
        }

        if (count($rest) === 1) {
            foreach ($this->pageSlugs() as $key => $slugs) {
                if ($key !== 'home' && $slugs[$locale] === $rest[0]) {
                    return ['locale' => $locale, 'type' => 'page', 'key' => $key];
                }
            }
        }

        if (count($rest) === 2 && $rest[0] === $this->artworkSegment($locale)) {
            return ['locale' => $locale, 'type' => 'artwork', 'slug' => rawurldecode($rest[1])];
        }

        if (count($rest) === 2 && $rest[0] === ($this->pageSlugs()['exhibitions'][$locale] ?? null)) {
            return ['locale' => $locale, 'type' => 'exhibition', 'slug' => rawurldecode($rest[1])];
        }

        if (count($rest) === 2 && $rest[0] === ($this->pageSlugs()['gallery'][$locale] ?? null)) {
            return ['locale' => $locale, 'type' => 'series', 'slug' => rawurldecode($rest[1])];
        }

        return ['locale' => $locale, 'type' => 'unknown'];
    }
}
