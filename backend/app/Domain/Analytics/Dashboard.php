<?php

namespace App\Domain\Analytics;

use App\Models\ArtworkTranslation;
use App\Models\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Números do Dashboard do painel (docs/07 §8.7) para um período de dias no fuso do site.
 * Dias passados vêm dos agregados; hoje é calculado na hora a partir dos brutos.
 * "Visitantes únicos" de um período = soma dos únicos de cada dia (P-18).
 */
class Dashboard
{
    public const KPIS = [
        'page_views', 'unique_visitors', 'contact_messages', 'whatsapp_clicks',
        'instagram_clicks', 'email_cta_clicks', 'artwork_views',
    ];

    private const TOP = 10;

    public function __construct(private readonly Aggregator $aggregator) {}

    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $prevTo = $from->subDay();
        $prevFrom = $prevTo->subDays($days - 1);

        $current = $this->load($from, $to);
        $previous = $this->load($prevFrom, $prevTo, totalsOnly: true);

        $kpis = [];
        foreach (self::KPIS as $k) {
            $kpis[$k] = ['value' => $current['sum'][$k], 'previous' => $previous['sum'][$k]];
        }

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'previous_from' => $prevFrom->toDateString(),
                'previous_to' => $prevTo->toDateString(),
                'timezone' => $this->aggregator->timezone(),
                'granularity' => $days === 1 ? 'hour' : 'day',
            ],
            'kpis' => $kpis,
            'series' => $days === 1 ? $this->hourSeries($from) : $this->daySeries($from, $to, $current['days']),
            'top_artworks' => $this->topArtworks($current['artworks']),
            'contact_by_artwork' => $this->contactByArtwork($current['artworks']),
            'dimensions' => $this->dimensions($current['dimensions']),
        ];
    }

    /** Soma totais, obras e dimensões do período (agregados + hoje ao vivo). */
    private function load(CarbonImmutable $from, CarbonImmutable $to, bool $totalsOnly = false): array
    {
        $today = $this->aggregator->today();
        $f = $from->toDateString();
        $t = $to->toDateString();
        $lastStored = min($t, $today->subDay()->toDateString());

        $days = [];
        foreach (DB::table('analytics_daily_totals')->whereBetween('day', [$f, $lastStored])->get() as $row) {
            $days[$row->day] = array_map('intval', array_intersect_key((array) $row, array_flip(self::KPIS)));
        }

        $artworks = [];
        $dimensions = [];
        if (! $totalsOnly) {
            $rows = DB::table('analytics_daily_artworks')->whereBetween('day', [$f, $lastStored])
                ->groupBy('artwork_id')
                ->selectRaw('artwork_id, SUM(views) views, SUM(unique_visitors) unique_visitors, SUM(whatsapp_clicks) whatsapp_clicks, SUM(instagram_clicks) instagram_clicks, SUM(email_cta_clicks) email_cta_clicks')
                ->get();
            foreach ($rows as $r) {
                $artworks[(int) $r->artwork_id] = array_map('intval', array_diff_key((array) $r, ['artwork_id' => 1]));
            }
            $rows = DB::table('analytics_daily_dimensions')->whereBetween('day', [$f, $lastStored])
                ->groupBy('dimension', 'dimension_value')
                ->selectRaw('dimension, dimension_value, SUM(page_views) page_views, SUM(unique_visitors) unique_visitors')
                ->get();
            foreach ($rows as $r) {
                $dimensions[$r->dimension][$r->dimension_value] = ['page_views' => (int) $r->page_views, 'unique_visitors' => (int) $r->unique_visitors];
            }
        }

        // Hoje (ainda não consolidado): calculado na hora
        if ($today->toDateString() >= $f && $today->toDateString() <= $t) {
            $live = $this->aggregator->compute($today);
            $days[$today->toDateString()] = array_intersect_key($live['totals'], array_flip(self::KPIS));
            if (! $totalsOnly) {
                foreach ($live['artworks'] as $id => $values) {
                    foreach ($values as $k => $v) {
                        $artworks[$id][$k] = ($artworks[$id][$k] ?? 0) + $v;
                    }
                }
                foreach ($live['dimensions'] as $d) {
                    $cell = &$dimensions[$d['dimension']][$d['dimension_value']];
                    $cell = [
                        'page_views' => ($cell['page_views'] ?? 0) + $d['page_views'],
                        'unique_visitors' => ($cell['unique_visitors'] ?? 0) + $d['unique_visitors'],
                    ];
                    unset($cell);
                }
            }
        }

        $sum = array_fill_keys(self::KPIS, 0);
        foreach ($days as $values) {
            foreach (self::KPIS as $k) {
                $sum[$k] += $values[$k] ?? 0;
            }
        }

        return compact('days', 'sum', 'artworks', 'dimensions');
    }

    private function daySeries(CarbonImmutable $from, CarbonImmutable $to, array $days): array
    {
        $series = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $key = $d->toDateString();
            $series[] = [
                'key' => $key,
                'page_views' => $days[$key]['page_views'] ?? 0,
                'unique_visitors' => $days[$key]['unique_visitors'] ?? 0,
            ];
        }

        return $series;
    }

    /** Por hora só enquanto os brutos existem (90 dias); depois disso, devolve vazio. */
    private function hourSeries(CarbonImmutable $day): array
    {
        return array_map(
            fn ($h, $values) => ['key' => sprintf('%02d', $h), ...$values],
            array_keys($hours = $this->aggregator->hourly($day)),
            $hours,
        );
    }

    private function topArtworks(array $artworks): array
    {
        $rows = array_filter($artworks, fn ($a) => $a['views'] > 0);
        uasort($rows, fn ($a, $b) => [$b['views'], $b['unique_visitors']] <=> [$a['views'], $a['unique_visitors']]);
        $rows = array_slice($rows, 0, self::TOP, true);
        $titles = $this->titles(array_keys($rows));

        return array_values(array_map(fn ($id, $a) => [
            'id' => $id,
            'title' => $titles[$id] ?? null,
            'views' => $a['views'],
            'unique_visitors' => $a['unique_visitors'],
        ], array_keys($rows), $rows));
    }

    private function contactByArtwork(array $artworks): array
    {
        $rows = [];
        foreach ($artworks as $id => $a) {
            $total = $a['whatsapp_clicks'] + $a['instagram_clicks'] + $a['email_cta_clicks'];
            if ($total > 0) {
                $rows[$id] = ['whatsapp' => $a['whatsapp_clicks'], 'instagram' => $a['instagram_clicks'], 'email' => $a['email_cta_clicks'], 'total' => $total];
            }
        }
        uasort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);
        $rows = array_slice($rows, 0, self::TOP, true);
        $titles = $this->titles(array_keys($rows));

        return array_values(array_map(fn ($id, $r) => ['id' => $id, 'title' => $titles[$id] ?? null, ...$r], array_keys($rows), $rows));
    }

    private function dimensions(array $dimensions): array
    {
        $out = [];
        foreach (array_keys(Aggregator::DIMENSIONS) as $dimension) {
            $rows = [];
            foreach ($dimensions[$dimension] ?? [] as $value => $v) {
                $rows[] = ['value' => (string) $value, ...$v];
            }
            usort($rows, fn ($a, $b) => $b['page_views'] <=> $a['page_views']);
            $out[$dimension] = array_slice($rows, 0, self::TOP);
        }

        return $out;
    }

    /** Título em pt-BR (idioma de origem). */
    private function titles(array $ids): array
    {
        return $ids ? ArtworkTranslation::whereIn('artwork_id', $ids)->where('locale_code', Locale::SOURCE)
            ->pluck('title', 'artwork_id')->all() : [];
    }
}
