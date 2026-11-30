<?php

namespace App\Domain\Analytics;

/** País a partir do IP, resolvido em memória (o IP não é gravado). P-19. */
interface GeoIp
{
    /** Código ISO de 2 letras em maiúsculas, ou null se desconhecido. */
    public function country(string $ip): ?string;
}
