<?php

namespace App\Domain\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Consolida os eventos brutos em totais diários (dia no fuso do site, P-17):
 * analytics_daily_totals, analytics_daily_artworks e analytics_daily_dimensions.
 * Os agregados ficam para sempre; os brutos são apagados depois da retenção (90 dias).
 */
class Aggregator
{
    public const DIMENSIONS = [
        'channel' => 'channel',
        'referrer_domain' => 'referrer_domain',
        'utm_source' => 'utm_source',
        'country' => 'country_code',
        'site_locale' => 'site_locale',
        'browser_language' => 'browser_language',
        'device' => 'device_type',
    ];

    /** Dimensões de origem: contam só a página de entrada (a navegação interna não é origem). */
    private const SOURCE_DIMENSIONS = ['channel', 'referrer_domain', 'utm_source'];

    public function timezone(): string
    {
        return config('platform.timezone');
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    /** Início e fim (exclusivo) do dia em UTC, como texto para o banco. */
    public function utcRange(CarbonImmutable $day): array
    {
        $start = CarbonImmutable::parse($day->toDateString(), $this->timezone())->startOfDay();

        return [
            $start->utc()->format('Y-m-d H:i:s'),
            $start->addDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Calcula um dia a partir dos eventos brutos, sem gravar (o painel usa isto para "hoje").
     * @return array{totals: array<string,int>, artworks: array<int, array<string,int>>, dimensions: array<int, array{dimension:string, dimension_value:string, page_views:int, unique_visitors:int}>}
     */
    public function compute(CarbonImmutable $day): array
    {
        [$from, $to] = $this->utcRange($day);
        $events = fn () => DB::table('analytics_events')->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to);

        $t = $events()->selectRaw("
            COALESCE(SUM(event_type = 'page_view'), 0) AS page_views,
            COUNT(DISTINCT visitor_day_hash) AS unique_visitors,
            COALESCE(SUM(event_type = 'artwork_view'), 0) AS artwork_views,
            COALESCE(SUM(event_type = 'whatsapp_click'), 0) AS whatsapp_clicks,
            COALESCE(SUM(event_type = 'instagram_click'), 0) AS instagram_clicks,
            COALESCE(SUM(event_type = 'email_cta_click'), 0) AS email_cta_clicks,
            COALESCE(SUM(event_type = 'contact_submit'), 0) AS contact_messages
        ")->first();
        $totals = array_map('intval', (array) $t);

        $artworks = [];
        $rows = $events()->whereNotNull('artwork_id')->groupBy('artwork_id')->selectRaw("
            artwork_id,
            SUM(event_type = 'artwork_view') AS views,
            COUNT(DISTINCT CASE WHEN event_type = 'artwork_view' THEN visitor_day_hash END) AS unique_visitors,
            SUM(event_type = 'whatsapp_click') AS whatsapp_clicks,
            SUM(event_type = 'instagram_click') AS instagram_clicks,
            SUM(event_type = 'email_cta_click') AS email_cta_clicks
        ")->get();
        foreach ($rows as $r) {
            $artworks[(int) $r->artwork_id] = [
                'views' => (int) $r->views,
                'unique_visitors' => (int) $r->unique_visitors,
                'whatsapp_clicks' => (int) $r->whatsapp_clicks,
                'instagram_clicks' => (int) $r->instagram_clicks,
                'email_cta_clicks' => (int) $r->email_cta_clicks,
            ];
        }

        $dimensions = [];
        foreach (self::DIMENSIONS as $dimension => $column) {
            $q = $events()->where('event_type', 'page_view');
            if (in_array($dimension, self::SOURCE_DIMENSIONS, true)) {
                $q->where('channel', '<>', 'internal');
                if ($dimension !== 'channel') {
                    $q->whereNotNull($column);
                }
            }
            $rows = $q->groupByRaw("COALESCE({$column}, '')")
                ->selectRaw("COALESCE({$column}, '') AS v, COUNT(*) AS page_views, COUNT(DISTINCT visitor_day_hash) AS unique_visitors")
                ->get();
            foreach ($rows as $r) {
                $dimensions[] = [
                    'dimension' => $dimension,
                    'dimension_value' => (string) $r->v,
                    'page_views' => (int) $r->page_views,
                    'unique_visitors' => (int) $r->unique_visitors,
                ];
            }
        }

        return compact('totals', 'artworks', 'dimensions');
    }

    /** Recalcula e grava um dia inteiro (idempotente). */
    public function store(CarbonImmutable $day): void
    {
        $data = $this->compute($day);
        $date = $day->toDateString();

        DB::transaction(function () use ($data, $date) {
            DB::table('analytics_daily_totals')->where('day', $date)->delete();
            DB::table('analytics_daily_artworks')->where('day', $date)->delete();
            DB::table('analytics_daily_dimensions')->where('day', $date)->delete();

            if (array_sum($data['totals']) === 0) {
                return; // dia sem nenhum evento: nada a guardar
            }

            DB::table('analytics_daily_totals')->insert(['day' => $date, ...$data['totals'], 'aggregated_at' => now('UTC')]);
            $artworks = [];
            foreach ($data['artworks'] as $id => $values) {
                $artworks[] = ['day' => $date, 'artwork_id' => $id, ...$values];
            }
            if ($artworks) {
                DB::table('analytics_daily_artworks')->insert($artworks);
            }
            if ($data['dimensions']) {
                DB::table('analytics_daily_dimensions')->insert(array_map(fn ($d) => ['day' => $date, ...$d], $data['dimensions']));
            }
        });
    }

    /**
     * Consolida todo dia anterior a hoje que ainda tenha brutos e esteja sem agregado
     * (ou que tenha sido agregado antes de terminar). Devolve os dias processados.
     * @return string[]
     */
    public function catchUp(): array
    {
        $first = DB::table('analytics_events')->min('occurred_at');
        if (! $first) {
            return [];
        }

        $today = $this->today();
        $day = CarbonImmutable::parse($first, 'UTC')->setTimezone($this->timezone())->startOfDay();
        $done = DB::table('analytics_daily_totals')->where('day', '>=', $day->toDateString())
            ->pluck('aggregated_at', 'day')->all();

        $processed = [];
        for (; $day->lt($today); $day = $day->addDay()) {
            $date = $day->toDateString();
            [, $end] = $this->utcRange($day);
            $at = $done[$date] ?? null;
            if ($at === null || (string) $at < $end) {
                $this->store($day);
                $processed[] = $date;
            }
        }

        return $processed;
    }

    /** Apaga os eventos brutos mais antigos que site_settings.analytics_raw_retention_days. */
    public function prune(): int
    {
        $days = (int) (DB::table('site_settings')->where('id', 1)->value('analytics_raw_retention_days') ?: 90);
        [$from] = $this->utcRange($this->today()->subDays($days));

        return DB::table('analytics_events')->where('occurred_at', '<', $from)->delete();
    }

    /**
     * Acessos e visitantes por hora de um dia (fuso do site), a partir dos brutos.
     * @return array<int, array{page_views:int, unique_visitors:int}> 24 posições
     */
    public function hourly(CarbonImmutable $day): array
    {
        [$from, $to] = $this->utcRange($day);
        $hours = array_fill(0, 24, ['page_views' => 0, 'visitors' => []]);

        $rows = DB::table('analytics_events')->where('event_type', 'page_view')
            ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)
            ->get(['occurred_at', 'visitor_day_hash']);
        foreach ($rows as $e) {
            $h = (int) CarbonImmutable::parse($e->occurred_at, 'UTC')->setTimezone($this->timezone())->format('G');
            $hours[$h]['page_views']++;
            $hours[$h]['visitors'][$e->visitor_day_hash] = true;
        }

        return array_map(fn ($h) => ['page_views' => $h['page_views'], 'unique_visitors' => count($h['visitors'])], $hours);
    }
}
