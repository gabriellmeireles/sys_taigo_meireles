<?php

namespace App\Domain\Site;

use App\Models\Locale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Modo manutenção do site público (Ajustes → Manutenção). Lido a cada pedido, sem cache,
 * para ligar e desligar na hora.
 */
class Maintenance
{
    /** Mensagem usada quando o campo do idioma está vazio (e o português também). */
    public const DEFAULT_MESSAGES = [
        'pt-BR' => 'O site está em manutenção. Voltamos em breve.',
        'en' => 'The website is under maintenance. We will be back soon.',
        'es' => 'El sitio está en mantenimiento. Volvemos pronto.',
    ];

    public function enabled(): bool
    {
        return (bool) DB::table('site_settings')->where('id', 1)->value('maintenance_enabled');
    }

    /** Código que deixa ver o site durante a manutenção; criado na primeira vez. */
    public function token(): string
    {
        $token = DB::table('site_settings')->where('id', 1)->value('maintenance_token');
        if (! $token) {
            $token = Str::random(40);
            DB::table('site_settings')->updateOrInsert(['id' => 1], ['maintenance_token' => $token]);
        }

        return $token;
    }

    public function renewToken(): string
    {
        DB::table('site_settings')->updateOrInsert(['id' => 1], ['maintenance_token' => $token = Str::random(40)]);

        return $token;
    }

    public function accepts(?string $token): bool
    {
        $current = DB::table('site_settings')->where('id', 1)->value('maintenance_token');

        return is_string($token) && $token !== '' && is_string($current) && hash_equals($current, $token);
    }

    /** Mensagens gravadas por idioma (null quando vazias). */
    public function messages(): array
    {
        $rows = DB::table('site_setting_translations')->where('site_setting_id', 1)->pluck('maintenance_message', 'locale_code');
        $out = [];
        foreach (Locale::ALL as $locale) {
            $value = trim((string) ($rows[$locale] ?? ''));
            $out[$locale] = $value === '' ? null : $value;
        }

        return $out;
    }

    /** Mensagem exibida em cada idioma: a do idioma, senão a padrão daquele idioma. */
    public function publicMessages(): array
    {
        $out = [];
        foreach ($this->messages() as $locale => $message) {
            $out[$locale] = $message ?? self::DEFAULT_MESSAGES[$locale] ?? self::DEFAULT_MESSAGES[Locale::SOURCE];
        }

        return $out;
    }

    public function sitePreviewUrl(): string
    {
        return config('platform.site_url').'/?preview='.$this->token();
    }
}
