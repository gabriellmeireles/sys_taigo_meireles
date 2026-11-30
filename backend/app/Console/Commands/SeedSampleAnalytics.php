<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Aggregator;
use App\Models\Artwork;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Visitas fictícias para ver o Dashboard com volume no desenvolvimento: gera eventos brutos
 * dos últimos N dias (no formato real, com hash aleatório) e consolida os dias passados.
 * Só roda em ambiente local. --fresh apaga todas as métricas antes.
 */
class SeedSampleAnalytics extends Command
{
    protected $signature = 'dev:sample-analytics {--days=45 : quantos dias para trás} {--fresh : apaga as métricas existentes antes}';

    protected $description = 'Cria visitas de exemplo para o Dashboard (somente desenvolvimento)';

    public function handle(Aggregator $aggregator): int
    {
        if (! app()->environment('local')) {
            $this->error('Somente no ambiente local.');

            return self::FAILURE;
        }

        $artworks = Artwork::with('translations')->get()
            ->map(fn ($a) => ['id' => $a->id, 'slug' => $a->translations->firstWhere('locale_code', 'pt-BR')?->slug])
            ->filter(fn ($a) => $a['slug'])->values()->all();
        if (! $artworks) {
            $this->error('Importe as obras de teste antes (bash scripts/import-dev-artworks.sh).');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            foreach (['analytics_events', 'analytics_daily_totals', 'analytics_daily_artworks', 'analytics_daily_dimensions'] as $table) {
                DB::table($table)->delete();
            }
        }

        $tz = $aggregator->timezone();
        $days = max(1, (int) $this->option('days'));
        $now = CarbonImmutable::now($tz);
        $channels = ['direct' => 30, 'search' => 25, 'social' => 30, 'referral' => 10, 'campaign' => 5];
        $referrers = ['search' => ['google.com', 'google.com.br', 'bing.com', 'duckduckgo.com'], 'social' => ['instagram.com', 'l.instagram.com', 'facebook.com', 'pinterest.com'], 'referral' => ['artsy.net', 'saatchiart.com', 'blog.exemplo.com']];
        $countries = ['BR' => 55, 'PT' => 10, 'US' => 12, 'ES' => 6, 'AR' => 5, 'FR' => 4, 'DE' => 3, '' => 5];
        $locales = ['pt-BR' => 70, 'en' => 20, 'es' => 10];
        $languages = ['pt-BR' => 'pt', 'en' => 'en', 'es' => 'es'];
        $devices = ['mobile' => 62, 'desktop' => 32, 'tablet' => 6];
        $pages = ['home' => '/pt', 'gallery' => '/pt/galeria', 'about' => '/pt/sobre', 'contact' => '/pt/contato'];

        $rows = [];
        $count = 0;
        for ($d = $days - 1; $d >= 0; $d--) {
            $day = $now->subDays($d)->startOfDay();
            $weekendBoost = in_array($day->dayOfWeek, [0, 6], true) ? 1.3 : 1.0;
            $visitors = (int) round(random_int(18, 40) * $weekendBoost * (1 + (($days - $d) / $days) * 0.6));
            $lastHour = $d === 0 ? (int) $now->format('G') : 23;

            for ($v = 0; $v < $visitors; $v++) {
                $hash = random_bytes(32);
                $channel = $this->pick($channels);
                $referrer = isset($referrers[$channel]) ? $referrers[$channel][array_rand($referrers[$channel])] : null;
                $locale = $this->pick($locales);
                $base = [
                    'site_locale' => $locale,
                    'browser_language' => random_int(1, 10) > 8 ? 'fr' : $languages[$locale],
                    'country_code' => ($c = $this->pick($countries)) === '' ? null : $c,
                    'device_type' => $this->pick($devices),
                    'visitor_day_hash' => $hash,
                    'utm_source' => $channel === 'campaign' ? 'newsletter' : null,
                    'utm_medium' => $channel === 'campaign' ? 'email' : null,
                    'utm_campaign' => null,
                ];
                $at = $day->setTime(random_int(min(8, $lastHour), $lastHour), random_int(0, 59));
                if ($at->gt($now)) {
                    $at = $now;
                }
                $views = random_int(1, 6);
                for ($p = 0; $p < $views; $p++) {
                    $t = $at->addMinutes($p * 2)->min($now)->utc()->format('Y-m-d H:i:s');
                    $isArtwork = $p > 0 && random_int(1, 10) > 4;
                    $art = $artworks[min(count($artworks) - 1, (int) floor((random_int(0, 99) / 100) ** 2 * count($artworks)))];
                    $pageKey = array_rand($pages);
                    $rows[] = $base + [
                        'occurred_at' => $t,
                        'event_type' => 'page_view',
                        'page_key' => $isArtwork ? 'artwork' : $pageKey,
                        'path' => $isArtwork ? '/pt/obras/'.$art['slug'] : $pages[$pageKey],
                        'artwork_id' => null,
                        'channel' => $p === 0 ? $channel : 'internal',
                        'referrer_domain' => $p === 0 ? $referrer : null,
                    ];
                    if ($isArtwork) {
                        $rows[] = $base + ['occurred_at' => $t, 'event_type' => 'artwork_view', 'page_key' => 'artwork', 'path' => '/pt/obras/'.$art['slug'], 'artwork_id' => $art['id'], 'channel' => 'internal', 'referrer_domain' => null];
                        $roll = random_int(1, 100);
                        $click = $roll <= 6 ? 'whatsapp_click' : ($roll <= 9 ? 'instagram_click' : ($roll <= 11 ? 'email_cta_click' : null));
                        if ($click) {
                            $rows[] = $base + ['occurred_at' => $t, 'event_type' => $click, 'page_key' => 'artwork', 'path' => '/pt/obras/'.$art['slug'], 'artwork_id' => $art['id'], 'channel' => 'internal', 'referrer_domain' => null];
                            if ($click === 'email_cta_click' && random_int(1, 2) === 1) {
                                $rows[] = $base + ['occurred_at' => $t, 'event_type' => 'contact_submit', 'page_key' => 'contact', 'path' => '/pt/contato', 'artwork_id' => $art['id'], 'channel' => 'internal', 'referrer_domain' => null];
                            }
                        }
                    }
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('analytics_events')->insert($chunk);
            }
            $count += count($rows);
            $rows = [];
        }

        $done = $aggregator->catchUp();
        $this->info("{$count} evento(s) de exemplo criados; ".count($done).' dia(s) consolidado(s).');

        return self::SUCCESS;
    }

    /** Sorteio ponderado: ['valor' => peso]. */
    private function pick(array $weights): string
    {
        $r = random_int(1, array_sum($weights));
        foreach ($weights as $value => $w) {
            if (($r -= $w) <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_first($weights);
    }
}
