<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureAdminIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        // API versionada: /api/v1/public/... e /api/v1/admin/... (docs/05-arquitetura.md §6.3)
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/site.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);

        // Atrás de proxy/CDN/balanceador (produção): sem isto, IP do visitante (limites por IP,
        // métricas) e HTTPS (cookie seguro, HSTS) ficariam errados. TRUSTED_PROXIES no .env:
        // IPs/redes separados por vírgula, ou "*" quando só o proxy alcança o servidor. Vazio = nenhum.
        // Lido na requisição (TrustConfiguredProxies), porque aqui o .env ainda não foi carregado.
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustConfiguredProxies::class);

        // Sessão com cookie para requisições vindas do site e do painel (Sanctum, modo SPA).
        $middleware->statefulApi();

        // API não redireciona para tela de login: responde 401 em JSON.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');

        $middleware->alias([
            'admin.active' => EnsureAdminIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
