<?php

namespace App\Domain\Site;

use App\Domain\Content\FormattedText;
use App\Models\Artwork;
use App\Models\ArtworkTranslation;
use App\Models\Exhibition;
use App\Models\ExhibitionTranslation;
use App\Models\Locale;
use App\Models\MediaFile;
use App\Models\Series;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Meta de cada endereço do site (docs/05-arquitetura.md §6.9, P-16 opção C):
 * título, descrição, Open Graph, canonical, hreflang (x-default → en) e JSON-LD.
 * Usado pelo HTML inicial servido pelo Laravel e pela API (o Angular atualiza a meta ao navegar).
 */
class SeoResolver
{
    public function __construct(
        private PublicRoutes $routes,
        private SiteContent $content,
        private PublicPresenter $presenter,
        private PublicCatalog $catalog,
    ) {}

    public function resolve(string $path): array
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $redirect = DB::table('slug_redirects')->where('old_path', $path)->value('new_path');
        if ($redirect) {
            return ['status' => 301, 'location' => $redirect];
        }

        if ($path === '/') {
            // A raiz só escolhe o idioma (no navegador); a meta é a do idioma padrão.
            return ['type' => 'root'] + $this->home($this->routes->fallbackLocale(), noCanonical: true);
        }

        $route = $this->routes->parse($path);
        if (! $route) {
            return $this->notFound($this->routes->fallbackLocale());
        }

        return match ($route['type']) {
            'home' => $this->home($route['locale']),
            'page' => $this->page($route['key'], $route['locale']),
            'artwork' => $this->artwork($route['slug'], $route['locale']),
            'exhibition' => $this->exhibition($route['slug'], $route['locale']),
            'series' => $this->series($route['slug'], $route['locale']),
            default => $this->notFound($route['locale']),
        };
    }

    private function home(string $locale, bool $noCanonical = false): array
    {
        $texts = $this->content->texts($locale);
        $page = $this->content->page('home', $locale);
        $alternates = $this->alternates(fn ($code) => $this->routes->homePath($code));
        $contact = $this->content->contact();

        $person = [
            '@context' => 'https://schema.org',
            ...$this->artist($texts['site_name']),
            'url' => $this->absolute($this->routes->homePath($locale)),
            'jobTitle' => $texts['footer_tagline'],
        ];
        $sameAs = array_values(array_filter([$contact['instagram_url'], ...array_values((array) json_decode($this->content->settings()->social_links ?? '[]', true))]));
        if ($sameAs) {
            $person['sameAs'] = $sameAs;
        }

        $website = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => $this->absolute('/#site'),
            'name' => $texts['site_name'],
            'url' => $this->absolute($this->routes->homePath($locale)),
            'inLanguage' => $locale,
            'author' => ['@id' => $this->absolute('/#artist')],
        ];

        return $this->meta($locale, [
            'type' => 'home',
            'page_key' => 'home',
            'title' => $page['seo_title'] ?? $texts['site_name'],
            'description' => $page['seo_description'] ?? $texts['default_seo_description'],
            'og_title' => $page['og_title'] ?? null,
            'og_description' => $page['og_description'] ?? null,
            'image' => $this->ogImage($page['og_image_media_id'] ?? null),
            'path' => $noCanonical ? null : $this->routes->homePath($locale),
            'alternates' => $alternates,
            'json_ld' => [$person, $website],
        ]);
    }

    private function page(string $key, string $locale): array
    {
        $texts = $this->content->texts($locale);
        $page = $this->content->page($key, $locale);
        $title = $page['seo_title'] ?? (($page['title'] ?? $key).$texts['seo_title_suffix']);

        return $this->meta($locale, [
            'type' => 'page',
            'page_key' => $key,
            'title' => $title,
            'description' => $page['seo_description'] ?? $this->excerpt($page['intro'] ?? null) ?? $texts['default_seo_description'],
            'og_title' => $page['og_title'] ?? null,
            'og_description' => $page['og_description'] ?? null,
            'image' => $this->ogImage($page['og_image_media_id'] ?? null),
            'path' => $this->routes->pagePath($key, $locale),
            'alternates' => $this->alternates(fn ($code) => $this->routes->pagePath($key, $code)),
            'json_ld' => [$this->breadcrumbs($locale, [[$page['title'] ?? $key, $this->routes->pagePath($key, $locale)]])],
        ]);
    }

    private function artwork(string $slug, string $locale): array
    {
        $id = ArtworkTranslation::query()
            ->whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
            ->where('slug', $slug)
            ->orderByRaw('locale_code = ? desc', [$locale])
            ->value('artwork_id');
        $artwork = $id ? $this->catalog->visible()->with(PublicPresenter::DETAIL_RELATIONS)->find($id) : null;
        if (! $artwork) {
            return $this->notFound($locale);
        }

        $t = $artwork->translation($locale);
        // Slug de outro idioma (ou antigo) → endereço canônico deste idioma
        if ($t->slug !== $slug) {
            return ['status' => 301, 'location' => $this->routes->artworkPath($t->slug, $locale)];
        }

        $texts = $this->content->texts($locale);
        $detail = $this->presenter->detail($artwork, $locale);
        $dims = $this->dimensions($detail['dimensions']);
        $fallbackDescription = trim(implode(' ', array_filter([
            "{$detail['title']}, {$detail['year']}.",
            $detail['technique'] ? $detail['technique'].($dims ? ", {$dims}." : '.') : null,
            $this->excerpt($t->description, 110),
        ])));

        $image = $this->ogImage($t->og_image_media_id) ?? ($detail['images'][0]['og'] ?? null);
        $path = $this->routes->artworkPath($t->slug, $locale);
        $galleryPath = $this->routes->pagePath('gallery', $locale);

        $visual = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'VisualArtwork',
            'name' => $detail['title'],
            'url' => $this->absolute($path),
            'image' => $detail['images'][0]['src'] ?? null,
            'dateCreated' => (string) $detail['year'],
            'artMedium' => $detail['technique'],
            'artform' => $detail['category']['name'] ?? null,
            'creator' => $this->artist($texts['site_name']),
            'height' => $detail['dimensions']['height_cm'] ? ['@type' => 'QuantitativeValue', 'value' => $detail['dimensions']['height_cm'], 'unitCode' => 'CMT'] : null,
            'width' => $detail['dimensions']['width_cm'] ? ['@type' => 'QuantitativeValue', 'value' => $detail['dimensions']['width_cm'], 'unitCode' => 'CMT'] : null,
            'description' => $this->excerpt($t->description, 300),
        ]);
        if ($detail['show_price']) {
            $visual['offers'] = [
                '@type' => 'Offer',
                'price' => $detail['price_brl'] ?? $detail['price_usd'],
                'priceCurrency' => $detail['price_brl'] !== null ? 'BRL' : 'USD',
                'availability' => 'https://schema.org/InStock',
                'url' => $this->absolute($path),
            ];
        }

        return $this->meta($locale, [
            'type' => 'artwork',
            'artwork_slug' => $t->slug,
            'title' => $t->seo_title ?: $detail['title'].$texts['seo_title_suffix'],
            'description' => $t->seo_description ?: Str::limit($fallbackDescription, 165),
            'og_title' => $t->og_title,
            'og_description' => $t->og_description,
            'og_type' => 'article',
            'image' => $image,
            'path' => $path,
            'alternates' => $detail['alternates'],
            'json_ld' => [
                $visual,
                $this->breadcrumbs($locale, [
                    [$this->content->page('gallery', $locale)['title'] ?? 'Galeria', $galleryPath],
                    [$detail['title'], $path],
                ]),
            ],
        ]);
    }

    private function exhibition(string $slug, string $locale): array
    {
        $id = ExhibitionTranslation::query()
            ->whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
            ->where('slug', $slug)
            ->orderByRaw('locale_code = ? desc', [$locale])
            ->value('exhibition_id');
        $e = $id ? Exhibition::with(['translations', 'cover.variants', 'images.variants'])->find($id) : null;
        if (! $e) {
            return $this->notFound($locale);
        }

        $t = $e->translation($locale);
        if ($t->slug !== $slug) {
            return ['status' => 301, 'location' => $this->routes->exhibitionPath($t->slug, $locale)];
        }

        $texts = $this->content->texts($locale);
        $path = $this->routes->exhibitionPath($t->slug, $locale);
        $listPath = $this->routes->pagePath('exhibitions', $locale);
        $cover = $e->cover ?? $e->images->first();
        $alternates = [];
        foreach ($this->routes->locales() as $code) {
            if ($s = $e->translation($code)?->slug) {
                $alternates[$code] = $this->routes->exhibitionPath($s, $code);
            }
        }
        $place = implode(', ', array_filter([$e->venue_name, $e->city]));
        $dates = $e->start_date->format('d/m/Y').($e->end_date ? ' – '.$e->end_date->format('d/m/Y') : '');

        $event = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'ExhibitionEvent',
            'name' => $t->title,
            'url' => $this->absolute($path),
            'startDate' => $e->start_date->toDateString(),
            'endDate' => ($e->end_date ?? $e->start_date)->toDateString(),
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => array_filter([
                '@type' => 'Place',
                'name' => $e->venue_name,
                'url' => $e->venue_url,
                'address' => array_filter(['@type' => 'PostalAddress', 'addressLocality' => $e->city, 'addressCountry' => $e->country_code]),
            ]),
            'image' => $cover?->variants->firstWhere('variant', 'og')?->url(),
            'description' => $this->excerpt($t->summary ?: $t->description, 300),
            // O artista expõe; quem organiza é o local (nem sempre conhecido)
            'performer' => $this->artist($texts['site_name']),
        ]);

        return $this->meta($locale, [
            'type' => 'exhibition',
            'title' => $t->seo_title ?: $t->title.$texts['seo_title_suffix'],
            'description' => $t->seo_description ?: Str::limit(trim("{$place} · {$dates}. ".($this->excerpt($t->summary ?: $t->description, 120) ?? '')), 165),
            'og_title' => $t->og_title,
            'og_description' => $t->og_description,
            'og_type' => 'article',
            'image' => $this->ogImage($t->og_image_media_id) ?? $cover?->variants->firstWhere('variant', 'og')?->url(),
            'path' => $path,
            'alternates' => $alternates,
            'json_ld' => [$event, $this->breadcrumbs($locale, [
                [$this->content->page('exhibitions', $locale)['title'] ?? 'Exposições', $listPath],
                [$t->title, $path],
            ])],
        ]);
    }

    /** Série da Galeria (ou "Outras obras"): só existe enquanto tiver obra no site. */
    private function series(string $slug, string $locale): array
    {
        $texts = $this->content->texts($locale);
        $gallery = $this->content->page('gallery', $locale)['title'] ?? 'Galeria';
        $galleryPath = $this->routes->pagePath('gallery', $locale);

        $id = $this->catalog->seriesId($slug, $locale);
        $series = $id ? Series::with('translations')->find($id) : null;
        if (! $series || ! $this->catalog->visible()->where('series_id', $series->id)->exists()) {
            return $this->notFound($locale);
        }

        $t = $series->translation($locale);
        if ($t->slug !== $slug) {
            return ['status' => 301, 'location' => $this->routes->seriesPath($t->slug, $locale)];
        }

        $path = $this->routes->seriesPath($t->slug, $locale);
        $cover = $this->catalog->ordered($this->catalog->visible()->where('series_id', $series->id)->reorder()->orderByDesc('is_series_cover'))
            ->with('primaryImage.media.variants')->first();
        $alternates = [];
        foreach ($this->routes->locales() as $code) {
            if ($s = $series->translation($code)?->slug) {
                $alternates[$code] = $this->routes->seriesPath($s, $code);
            }
        }

        return $this->meta($locale, [
            'type' => 'series',
            'title' => $t->seo_title ?: $t->name.' — '.$gallery.$texts['seo_title_suffix'],
            'description' => $t->seo_description ?: ($this->excerpt($t->description) ?? $texts['default_seo_description']),
            'og_title' => $t->og_title,
            'og_description' => $t->og_description,
            'image' => $this->ogImage($t->og_image_media_id) ?? $cover?->primaryImage?->media?->variants->firstWhere('variant', 'og')?->url(),
            'path' => $path,
            'alternates' => $alternates,
            'json_ld' => [$this->breadcrumbs($locale, [[$gallery, $galleryPath], [$t->name, $path]])],
        ]);
    }

    private function notFound(string $locale): array
    {
        $titles = ['pt-BR' => 'Página não encontrada', 'en' => 'Page not found', 'es' => 'Página no encontrada'];
        $texts = $this->content->texts($locale);

        return $this->meta($locale, [
                'status' => 404,
                'type' => 'not_found',
                'title' => $titles[$locale].$texts['seo_title_suffix'],
                'description' => $texts['default_seo_description'],
                'path' => null,
                'alternates' => [],
                'robots' => 'noindex',
                'json_ld' => [],
            ]);
    }

    /** Monta a resposta comum, com URLs absolutas. */
    private function meta(string $locale, array $m): array
    {
        $texts = $this->content->texts($locale);
        $image = $m['image'] ?? $this->ogImage($this->content->defaultOgMediaId());
        $hreflang = [];
        foreach ($m['alternates'] as $code => $path) {
            $hreflang[$code] = $this->absolute($path);
        }
        $fallback = $this->routes->fallbackLocale();
        if ($hreflang) {
            $hreflang['x-default'] = $hreflang[$fallback] ?? reset($hreflang);
        }

        return [
            'status' => $m['status'] ?? 200,
            'type' => $m['type'],
            'locale' => $locale,
            'page_key' => $m['page_key'] ?? null,
            'artwork_slug' => $m['artwork_slug'] ?? null,
            'title' => $m['title'],
            'description' => $m['description'],
            'canonical' => $m['path'] ? $this->absolute($m['path']) : null,
            'alternates' => $m['alternates'],
            'hreflang' => $hreflang,
            'robots' => config('platform.site_indexable') ? ($m['robots'] ?? 'index, follow') : 'noindex, nofollow',
            'og' => [
                'type' => $m['og_type'] ?? 'website',
                'title' => ($m['og_title'] ?? null) ?: $m['title'],
                'description' => ($m['og_description'] ?? null) ?: $m['description'],
                'image' => $image,
                'url' => $m['path'] ? $this->absolute($m['path']) : null,
                'site_name' => $texts['site_name'],
                'locale' => str_replace('-', '_', $locale === 'en' ? 'en_US' : ($locale === 'es' ? 'es_ES' : $locale)),
            ],
            'json_ld' => $m['json_ld'],
        ];
    }

    /** @param callable(string): string $pathFor */
    private function alternates(callable $pathFor): array
    {
        $out = [];
        foreach ($this->routes->locales() as $code) {
            $out[$code] = $pathFor($code);
        }

        return $out;
    }

    private function breadcrumbs(string $locale, array $trail): array
    {
        $items = [[$this->content->texts($locale)['site_name'], $this->routes->homePath($locale)], ...$trail];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($item, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $item[0], 'item' => $this->absolute($item[1]),
            ], $items, array_keys($items)),
        ];
    }

    private function ogImage(?int $mediaId): ?string
    {
        if (! $mediaId) {
            return null;
        }
        $media = MediaFile::with('variants')->find($mediaId);

        return $media?->variants->firstWhere('variant', 'og')?->url();
    }

    private function dimensions(array $d): ?string
    {
        $values = array_filter([$d['height_cm'], $d['width_cm'], $d['depth_cm']]);
        if (count($values) < 2) {
            return null;
        }

        return implode(' × ', array_map(fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'), $values)).' cm';
    }

    private function excerpt(?string $html, int $limit = 165): ?string
    {
        // Sem os marcadores de formatação do painel (**negrito**, ## título…)
        $text = trim(preg_replace('/\s+/', ' ', FormattedText::plain(html_entity_decode(strip_tags((string) $html)))));

        return $text === '' ? null : Str::limit($text, $limit);
    }

    /** O artista com um identificador fixo: obras, exposições e o site apontam para a mesma pessoa. */
    private function artist(string $name): array
    {
        return ['@type' => 'Person', '@id' => $this->absolute('/#artist'), 'name' => $name];
    }

    public function absolute(string $path): string
    {
        return config('platform.site_url').$path;
    }
}
