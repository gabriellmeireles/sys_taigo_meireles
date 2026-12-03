<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Proxies confiáveis lidos da configuração a cada requisição (platform.trusted_proxies,
 * vindo de TRUSTED_PROXIES). Lido aqui — e não com env() no bootstrap/app.php — porque o
 * bootstrap roda antes de o .env ser carregado e, em produção, com a configuração em cache.
 * Sem isto, atrás do Caddy o Laravel veria todo visitante com o IP do proxy e tudo como http.
 */
class TrustConfiguredProxies extends TrustProxies
{
    protected function proxies()
    {
        $value = trim((string) config('platform.trusted_proxies'));
        if ($value === '') {
            return null;
        }

        return $value === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
