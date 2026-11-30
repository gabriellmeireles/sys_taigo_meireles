<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Aggregator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Consolida as métricas diárias e apaga os eventos brutos vencidos (90 dias).
 * Sem --date: todos os dias anteriores a hoje ainda não consolidados. Roda todo dia.
 */
class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate {--date= : Um dia específico (AAAA-MM-DD), no fuso do site} {--no-prune : Não apagar os brutos vencidos}';

    protected $description = 'Consolida as métricas do site por dia e apaga os eventos brutos mais antigos que a retenção';

    public function handle(Aggregator $aggregator): int
    {
        if ($date = $this->option('date')) {
            $aggregator->store(CarbonImmutable::parse($date, $aggregator->timezone()));
            $this->info("Dia {$date} consolidado.");
        } else {
            $days = $aggregator->catchUp();
            $this->info(count($days).' dia(s) consolidado(s)'.($days ? ': '.implode(', ', $days) : '').'.');
        }

        if (! $this->option('no-prune')) {
            $this->info($aggregator->prune().' evento(s) bruto(s) apagado(s).');
        }

        return self::SUCCESS;
    }
}
