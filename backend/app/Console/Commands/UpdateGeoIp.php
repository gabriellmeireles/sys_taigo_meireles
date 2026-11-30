<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Throwable;

/**
 * P-19: baixa a base gratuita de país por IP (DB-IP "IP to Country Lite", licença CC BY 4.0,
 * atualizada todo mês) e troca o arquivo local só se o novo abrir corretamente.
 * Só roda com GEOIP_DRIVER=mmdb.
 */
class UpdateGeoIp extends Command
{
    protected $signature = 'geoip:update {--url= : Endereço do arquivo .mmdb.gz (padrão: DB-IP Lite do mês)}';

    protected $description = 'Atualiza a base local de geolocalização por país (DB-IP Lite)';

    public function handle(): int
    {
        $path = config('platform.geoip.path');
        $month = now('UTC')->format('Y-m');
        $url = $this->option('url') ?: "https://download.db-ip.com/free/dbip-country-lite-{$month}.mmdb.gz";

        $this->info("Baixando {$url}…");
        try {
            $response = Http::timeout(120)->withOptions(['stream' => false])->get($url);
            if (! $response->successful()) {
                // No começo do mês o arquivo novo pode ainda não existir: tenta o do mês anterior
                $prev = now('UTC')->subMonthNoOverflow()->format('Y-m');
                if (! $this->option('url')) {
                    $url = "https://download.db-ip.com/free/dbip-country-lite-{$prev}.mmdb.gz";
                    $this->warn("Indisponível; tentando {$url}…");
                    $response = Http::timeout(120)->get($url);
                }
                if (! $response->successful()) {
                    $this->error('Falha no download (HTTP '.$response->status().'). A base atual foi mantida.');

                    return self::FAILURE;
                }
            }

            $bytes = str_ends_with($url, '.gz') ? gzdecode($response->body()) : $response->body();
            if ($bytes === false || $bytes === '') {
                $this->error('Arquivo inválido. A base atual foi mantida.');

                return self::FAILURE;
            }

            @mkdir(dirname($path), 0775, true);
            $tmp = $path.'.new';
            file_put_contents($tmp, $bytes);
            (new Reader($tmp))->close(); // valida antes de trocar
            rename($tmp, $path);
        } catch (Throwable $e) {
            report($e);
            @unlink(($path ?? '').'.new');
            $this->error('Erro: '.$e->getMessage().' A base atual foi mantida.');

            return self::FAILURE;
        }

        $this->info('Base atualizada: '.$path.' ('.round(filesize($path) / 1048576, 1).' MB).');

        return self::SUCCESS;
    }
}
