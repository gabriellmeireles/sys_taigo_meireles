<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\PublicCatalog;
use App\Domain\Site\Maintenance;
use App\Domain\Site\PublicRoutes;
use App\Domain\Site\SeoResolver;
use App\Domain\Site\SiteShell;
use App\Http\Controllers\Controller;
use App\Models\Exhibition;
use App\Models\Series;
use App\Models\Locale;
use Illuminate\Http\Response;

/**
 * HTML inicial do site com a meta de cada rota, sitemap.xml e robots.txt.
 * Rotas sem sessão nem cookies (routes/site.php). O servidor web do site encaminha
 * para cá tudo o que não é arquivo estático (ver docker/nginx/default.conf).
 */
class ShellController extends Controller
{
    public function page(SeoResolver $seo, SiteShell $shell, Maintenance $maintenance, string $path = ''): Response
    {
        $meta = $seo->resolve('/'.$path);

        if (($meta['status'] ?? 200) === 301) {
            // Location relativo: vale para o host do site, seja qual for
            return response('', 301)->header('Location', $meta['location']);
        }

        // Manutenção: buscadores recebem 503 (volta depois, sem tirar as páginas do índice).
        // O HTML é o mesmo; quem tem o código de pré-visualização vê o site normal no navegador.
        if ($maintenance->enabled()) {
            return response($shell->render($meta), 503)
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('Retry-After', '3600')
                ->header('Cache-Control', 'no-store');
        }

        return response($shell->render($meta), $meta['status'] ?? 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=60');
    }

    /** Sitemap com alternativas por idioma (hreflang). */
    public function sitemap(PublicRoutes $routes, PublicCatalog $catalog, SeoResolver $seo): Response
    {
        $entries = [];
        foreach (array_keys($routes->pageSlugs()) as $key) {
            $alternates = [];
            foreach ($routes->locales() as $code) {
                $alternates[$code] = $routes->pagePath($key, $code);
            }
            $entries[] = ['alternates' => $alternates, 'lastmod' => null];
        }

        $catalog->visible()->with('translations')->orderBy('id')->chunk(200, function ($artworks) use (&$entries, $routes) {
            foreach ($artworks as $artwork) {
                $alternates = [];
                foreach ($routes->locales() as $code) {
                    $slug = $artwork->translation($code)?->slug;
                    if ($slug) {
                        $alternates[$code] = $routes->artworkPath($slug, $code);
                    }
                }
                $entries[] = ['alternates' => $alternates, 'lastmod' => $artwork->updated_at?->toDateString()];
            }
        });

        Exhibition::with('translations')->orderBy('id')->each(function (Exhibition $e) use (&$entries, $routes) {
            $alternates = [];
            foreach ($routes->locales() as $code) {
                if ($slug = $e->translation($code)?->slug) {
                    $alternates[$code] = $routes->exhibitionPath($slug, $code);
                }
            }
            $entries[] = ['alternates' => $alternates, 'lastmod' => $e->updated_at?->toDateString()];
        });

        // Séries da Galeria com obras no site (e "Outras obras", quando houver obra sem série)
        $seriesIds = $catalog->visible()->toBase()->whereNotNull('series_id')->distinct()->pluck('series_id');
        Series::with('translations')->whereIn('id', $seriesIds)->orderBy('sort_order')->each(function (Series $s) use (&$entries, $routes) {
            $alternates = [];
            foreach ($routes->locales() as $code) {
                if ($slug = $s->translation($code)?->slug) {
                    $alternates[$code] = $routes->seriesPath($slug, $code);
                }
            }
            $entries[] = ['alternates' => $alternates, 'lastmod' => null];
        });

        $fallback = $routes->fallbackLocale();
        $xml = ['<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'];
        foreach ($entries as $entry) {
            foreach ($entry['alternates'] as $path) {
                $xml[] = '  <url>';
                $xml[] = '    <loc>'.e($seo->absolute($path)).'</loc>';
                if ($entry['lastmod']) {
                    $xml[] = '    <lastmod>'.$entry['lastmod'].'</lastmod>';
                }
                foreach ($entry['alternates'] as $code => $altPath) {
                    $xml[] = '    <xhtml:link rel="alternate" hreflang="'.e($code).'" href="'.e($seo->absolute($altPath)).'"/>';
                }
                $default = $entry['alternates'][$fallback] ?? $entry['alternates'][Locale::SOURCE] ?? null;
                if ($default) {
                    $xml[] = '    <xhtml:link rel="alternate" hreflang="x-default" href="'.e($seo->absolute($default)).'"/>';
                }
                $xml[] = '  </url>';
            }
        }
        $xml[] = '</urlset>';

        return response(implode("\n", $xml)."\n", 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /** Homologação e desenvolvimento bloqueiam robôs; produção libera (SITE_INDEXABLE=true). */
    public function robots(SeoResolver $seo): Response
    {
        $body = config('platform.site_indexable')
            ? "User-agent: *\nAllow: /\n\nSitemap: ".$seo->absolute('/sitemap.xml')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
