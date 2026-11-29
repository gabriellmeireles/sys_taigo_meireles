<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\ArtworkController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ContactSettingsController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\SeriesController;
use App\Http\Controllers\Admin\TechniqueController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\Auth\PasswordController;
use App\Http\Controllers\Admin\Auth\SessionController;
use App\Http\Controllers\Public\ArtworkController as PublicArtworkController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\SiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST — prefixo /api/v1 (bootstrap/app.php)
|--------------------------------------------------------------------------
| /api/v1/public/...  site público (sem login; leitura + formulário de contato)
| /api/v1/admin/...   painel (login por sessão, Sanctum modo SPA)
| Organização por domínio: docs/05-arquitetura.md §6.3
*/

// Site público
Route::prefix('public')->middleware('throttle:public')->group(function () {
    Route::get('site', [SiteController::class, 'show']);
    Route::get('pages/{key}', [SiteController::class, 'page'])->where('key', '[a-z]+');
    Route::get('routes/resolve', [SiteController::class, 'resolve']);
    Route::get('home', [HomeController::class, 'show']);
    Route::get('filters', [PublicArtworkController::class, 'filters']);
    Route::get('artworks', [PublicArtworkController::class, 'index']);
    Route::get('artworks/available', [PublicArtworkController::class, 'available']);
    Route::get('artworks/{slug}', [PublicArtworkController::class, 'show']);
    Route::get('artworks/{slug}/related', [PublicArtworkController::class, 'related']);
    Route::post('contact-messages', [ContactController::class, 'store'])->middleware('throttle:contact');
});

Route::prefix('admin')->group(function () {

    // Autenticação
    Route::prefix('auth')->group(function () {
        Route::post('login', [SessionController::class, 'store']);
        Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:6,1');
        Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:6,1');
        Route::post('accept-invite', [PasswordController::class, 'acceptInvite'])->middleware('throttle:6,1');

        Route::middleware(['auth:sanctum', 'admin.active'])->group(function () {
            Route::get('me', [SessionController::class, 'show']);
            Route::patch('me', [SessionController::class, 'update']);
            Route::put('password', [PasswordController::class, 'update']);
            Route::post('logout', [SessionController::class, 'destroy']);
        });
    });

    // Área autenticada do painel
    Route::middleware(['auth:sanctum', 'admin.active'])->group(function () {
        Route::apiResource('admins', AdminController::class)->except('show');
        Route::post('admins/{admin}/resend-invite', [AdminController::class, 'resendInvite']);

        // Catálogo
        foreach (['categories' => CategoryController::class, 'techniques' => TechniqueController::class, 'series' => SeriesController::class] as $uri => $controller) {
            Route::put("{$uri}/order", [$controller, 'reorder']);
            Route::get($uri, [$controller, 'index']);
            Route::post($uri, [$controller, 'store']);
            Route::put("{$uri}/{id}", [$controller, 'update'])->whereNumber('id');
            Route::delete("{$uri}/{id}", [$controller, 'destroy'])->whereNumber('id');
        }

        Route::apiResource('artworks', ArtworkController::class);
        Route::patch('artworks/{artwork}/status', [ArtworkController::class, 'updateStatus']);

        // Traduções
        Route::get('translations', [TranslationController::class, 'index']);
        Route::get('translations/progress', [TranslationController::class, 'progress']);
        Route::post('translations/{type}/{id}/{locale}/auto', [TranslationController::class, 'auto'])
            ->whereNumber('id')->middleware('throttle:30,1');

        // Mensagens do formulário (caixa de entrada)
        Route::get('messages', [MessageController::class, 'index']);
        Route::get('messages/unread-count', [MessageController::class, 'unreadCount']);
        Route::patch('messages/bulk', [MessageController::class, 'bulk']);
        Route::get('messages/{message}', [MessageController::class, 'show'])->whereNumber('message');
        Route::patch('messages/{message}', [MessageController::class, 'update'])->whereNumber('message');
        Route::delete('messages/{message}', [MessageController::class, 'destroy'])->whereNumber('message');
        Route::post('messages/{message}/resend', [MessageController::class, 'resend'])->whereNumber('message')->middleware('throttle:10,1');

        // Configurações de contato e respostas automáticas
        Route::get('settings/contact', [ContactSettingsController::class, 'show']);
        Route::put('settings/contact', [ContactSettingsController::class, 'update']);
        Route::post('settings/contact/test-email', [ContactSettingsController::class, 'testEmail'])->middleware('throttle:5,1');
        Route::get('settings/auto-replies', [ContactSettingsController::class, 'autoReplies']);
        Route::put('settings/auto-replies/{locale}', [ContactSettingsController::class, 'updateAutoReply']);
        Route::post('settings/auto-replies/{locale}/test', [ContactSettingsController::class, 'testAutoReply'])->middleware('throttle:5,1');

        // Mídia (imagens)
        Route::post('media', [MediaController::class, 'store']);
        Route::get('media/{media}', [MediaController::class, 'show']);
        Route::get('media/{media}/original', [MediaController::class, 'original']);
    });
});
