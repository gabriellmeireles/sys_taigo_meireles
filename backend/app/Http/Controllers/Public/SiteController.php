<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\PublicRoutes;
use App\Domain\Site\SeoResolver;
use App\Domain\Site\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Configuração carregada uma vez pelo site: idiomas, rotas traduzidas, contato e textos. */
class SiteController extends PublicController
{
    public function __construct(private PublicRoutes $routes, private SiteContent $content) {}

    public function show(): JsonResponse
    {
        $locales = [];
        $texts = [];
        $pages = [];
        foreach ($this->routes->prefixes() as $code => $prefix) {
            $locales[] = ['code' => $code, 'prefix' => $prefix, 'artwork_segment' => $this->routes->artworkSegment($code)];
            $texts[$code] = $this->content->texts($code);
        }
        foreach ($this->routes->pageSlugs() as $key => $slugs) {
            foreach ($slugs as $code => $slug) {
                $pages[$key][$code] = ['slug' => $slug, 'title' => $this->content->page($key, $code)['title'] ?? $key];
            }
        }
        $settings = $this->content->settings();

        return $this->cached(response()->json(['data' => [
            'locales' => $locales,
            'fallback_locale' => $this->routes->fallbackLocale(),
            'pages' => $pages,
            'texts' => $texts,
            'contact' => $this->content->contact(),
            'hide_price_unless_available' => (bool) ($settings->hide_price_unless_available ?? true),
            'artwork_frame_bg' => $settings->artwork_frame_bg ?? 'white',
        ]]), 300);
    }

    /** Página fixa no idioma: título, introdução e corpo (Disponíveis, Privacidade…). */
    public function page(Request $request, string $key): JsonResponse
    {
        $page = $this->content->page($key, $this->locale($request));
        abort_unless($page, 404);

        return $this->cached(response()->json(['data' => $page]));
    }

    /**
     * Resolve um caminho do site: tipo, idioma, alternativas e meta (título, descrição, OG,
     * canonical, hreflang). O mesmo cálculo alimenta o HTML inicial da meta dinâmica.
     */
    public function resolve(Request $request, SeoResolver $seo): JsonResponse
    {
        $path = (string) $request->validate(['path' => ['required', 'string', 'max:500']])['path'];

        return $this->cached(response()->json(['data' => $seo->resolve($path)]));
    }
}
