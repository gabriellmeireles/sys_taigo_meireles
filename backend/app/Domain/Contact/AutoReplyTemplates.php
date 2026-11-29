<?php

namespace App\Domain\Contact;

use App\Models\Locale;
use Illuminate\Support\Facades\DB;

/**
 * Confirmações automáticas por idioma (auto_reply_templates), editadas à mão no painel
 * (sem tradução automática). Variáveis: {nome}, {mensagem}, {site}.
 */
class AutoReplyTemplates
{
    public const VARIABLES = ['{nome}', '{mensagem}', '{site}'];

    /** @return array{locale_code: string, is_enabled: bool, subject: string, body: string}|null */
    public function for(string $locale): ?array
    {
        $row = DB::table('auto_reply_templates')->where('locale_code', $locale)->first()
            ?? DB::table('auto_reply_templates')->where('locale_code', Locale::SOURCE)->first();

        return $row ? [
            'locale_code' => $row->locale_code,
            'is_enabled' => (bool) $row->is_enabled,
            'subject' => $row->subject,
            'body' => $row->body,
        ] : null;
    }

    /** Texto final com as variáveis preenchidas (texto puro; o HTML é escapado na view). */
    public function render(string $text, string $name, string $message): string
    {
        return str_replace(self::VARIABLES, [$name, $message, config('platform.site_url')], $text);
    }
}
