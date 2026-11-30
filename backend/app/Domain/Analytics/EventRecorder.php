<?php

namespace App\Domain\Analytics;

use App\Domain\Site\PublicRoutes;
use App\Models\ArtworkTranslation;
use App\Models\Locale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Grava eventos de uso do site (docs/05 §6.10) sem cookies e sem dados pessoais:
 * do IP e do User-Agent só saem, em memória, o país, o tipo de aparelho e o hash do dia.
 * Robôs são descartados. Uma falha aqui nunca atrapalha a navegação.
 */
class EventRecorder
{
    public const TYPES = ['page_view', 'artwork_view', 'whatsapp_click', 'instagram_click', 'email_cta_click', 'contact_submit'];

    public function __construct(
        private readonly TrafficClassifier $classifier,
        private readonly VisitorHash $hash,
        private readonly GeoIp $geo,
        private readonly PublicRoutes $routes,
    ) {}

    /**
     * @param  array<int, array{type: string, locale: string, path?: ?string, page?: ?string, artwork?: ?string,
     *         referrer?: ?string, utm_source?: ?string, utm_medium?: ?string, utm_campaign?: ?string, language?: ?string}>  $events
     * @return int eventos gravados
     */
    public function record(Request $request, array $events): int
    {
        $ua = (string) $request->userAgent();
        if ($events === [] || $this->classifier->isBot($ua)) {
            return 0;
        }

        try {
            $ip = (string) $request->ip();
            $visitor = $this->hash->for($ip, $ua, $request->getHost());
            $country = $this->geo->country($ip);
            $device = $this->classifier->device($ua);
            $siteHosts = $this->siteHosts($request);
            $now = now('UTC')->format('Y-m-d H:i:s');
            $artworkIds = $this->artworkIds($events);

            $rows = [];
            foreach ($events as $e) {
                $referrer = $this->classifier->referrerDomain($e['referrer'] ?? null);
                $utmSource = $this->clip($e['utm_source'] ?? null, 80);
                $utmMedium = $this->clip($e['utm_medium'] ?? null, 80);
                $rows[] = [
                    'occurred_at' => $now,
                    'event_type' => $e['type'],
                    'page_key' => $this->clip($e['page'] ?? null, 40) ?? $this->pageKey($e['path'] ?? null),
                    'path' => $this->path($e['path'] ?? null),
                    'artwork_id' => isset($e['artwork']) ? ($artworkIds[$e['artwork']] ?? null) : null,
                    'site_locale' => $e['locale'],
                    'browser_language' => $this->classifier->language($e['language'] ?? null),
                    'country_code' => $country,
                    'channel' => $this->classifier->channel($referrer, $utmSource, $utmMedium, $siteHosts),
                    // Navegação dentro do próprio site não é "origem"
                    'referrer_domain' => in_array($referrer, $siteHosts, true) ? null : $referrer,
                    'utm_source' => $utmSource,
                    'utm_medium' => $utmMedium,
                    'utm_campaign' => $this->clip($e['utm_campaign'] ?? null, 120),
                    'device_type' => $device,
                    'visitor_day_hash' => $visitor,
                ];
            }
            DB::table('analytics_events')->insert($rows);

            return count($rows);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** Hosts do próprio site (para reconhecer navegação interna). */
    private function siteHosts(Request $request): array
    {
        $hosts = [parse_url(config('platform.site_url'), PHP_URL_HOST), $request->getHost()];

        return array_values(array_unique(array_filter(array_map(
            fn ($h) => is_string($h) ? mb_strtolower(preg_replace('/^www\./i', '', $h)) : null,
            $hosts,
        ))));
    }

    /** slug (qualquer idioma) => artwork_id */
    private function artworkIds(array $events): array
    {
        $slugs = array_values(array_unique(array_filter(array_column($events, 'artwork'))));
        if ($slugs === []) {
            return [];
        }

        return ArtworkTranslation::whereIn('slug', $slugs)->whereIn('locale_code', Locale::ALL)
            ->pluck('artwork_id', 'slug')->all();
    }

    /** "gallery", "contact"... a partir do caminho; "artwork"/"exhibition" nas páginas de detalhe. */
    private function pageKey(?string $path): ?string
    {
        $route = $path ? $this->routes->parse($path) : null;
        if (! $route || $route['type'] === 'unknown') {
            return null;
        }

        return $route['key'] ?? $route['type'];
    }

    private function path(?string $path): ?string
    {
        $path = $path ? parse_url($path, PHP_URL_PATH) : null;

        return is_string($path) && str_starts_with($path, '/') ? mb_substr($path, 0, 300) : null;
    }

    private function clip(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr(mb_strtolower($value), 0, $max);
    }
}
