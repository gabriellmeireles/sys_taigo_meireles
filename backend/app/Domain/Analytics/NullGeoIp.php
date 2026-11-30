<?php

namespace App\Domain\Analytics;

/** Sem base de geolocalização: o país fica "desconhecido". */
class NullGeoIp implements GeoIp
{
    public function country(string $ip): ?string
    {
        return null;
    }
}
