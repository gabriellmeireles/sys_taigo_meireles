<?php

namespace App\Domain\Analytics;

use MaxMind\Db\Reader;
use Throwable;

/**
 * Base local no formato MMDB (DB-IP Lite ou GeoLite2 "Country"), atualizada
 * todo mês por "php artisan geoip:update". Sem o arquivo, devolve null.
 */
class MmdbGeoIp implements GeoIp
{
    private ?Reader $reader = null;
    private bool $opened = false;

    public function __construct(private readonly string $path) {}

    public function country(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        $reader = $this->reader();
        if (! $reader) {
            return null;
        }
        try {
            $code = $reader->get($ip)['country']['iso_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    private function reader(): ?Reader
    {
        if (! $this->opened) {
            $this->opened = true;
            try {
                $this->reader = is_file($this->path) ? new Reader($this->path) : null;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->reader;
    }
}
