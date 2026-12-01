<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas do Laravel (API, HTML inicial do site,
 * sitemap, PDFs). Arquivos estáticos (imagens em /storage e o build do Angular) recebem
 * os seus no nginx (docker/nginx/default.conf).
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Respostas de dados (JSON) nunca são páginas: nada pode ser carregado ou executado
        // a partir delas, nem dentro de um iframe
        if (str_contains((string) $headers->get('Content-Type'), 'json')) {
            $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        }

        // Painel: dados de administração nunca ficam em cache (navegador ou proxy)
        if ($request->is('api/v1/admin/*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        // HTTPS: obriga o navegador a voltar sempre por HTTPS (atrás de proxy, depende de TRUSTED_PROXIES)
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
