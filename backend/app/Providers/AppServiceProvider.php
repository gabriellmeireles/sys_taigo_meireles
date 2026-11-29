<?php

namespace App\Providers;

use App\Domain\Localization\LibreTranslateTranslator;
use App\Domain\Localization\NullTranslator;
use App\Domain\Localization\Translator;
use App\Domain\Contact\HoneypotSpamGuard;
use App\Domain\Contact\SpamGuard;
use App\Domain\Site\PublicRoutes;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fornecedor de tradução automática escolhido no .env (P-28)
        $this->app->bind(Translator::class, fn () => match (config('translation.provider')) {
            'libretranslate' => new LibreTranslateTranslator(
                config('translation.libretranslate.url'),
                config('translation.libretranslate.api_key'),
                config('translation.libretranslate.timeout'),
            ),
            default => new NullTranslator(),
        });

        // Mapa de rotas do site: lido do banco uma vez por requisição
        $this->app->scoped(PublicRoutes::class);

        // Anti-spam do formulário de contato (P-21: sem fornecedor por enquanto)
        $this->app->bind(SpamGuard::class, fn () => new HoneypotSpamGuard(config('platform.contact_min_seconds')));
    }

    public function boot(): void
    {
        // API pública: generosa para quem navega, mas limita raspagem em massa
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));

        // Formulário de contato: poucos envios por IP (docs/02 §3.9)
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinutes(10, 5)->by('contact:'.$request->ip()),
            Limit::perDay(30)->by('contact-day:'.$request->ip()),
        ]);
    }
}
