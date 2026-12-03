<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Configuração inicial de contato e das respostas automáticas (PT, EN, ES).
 * Os textos são ponto de partida e são editados no painel. Só cria o que falta: pode rodar
 * de novo (ex.: a cada deploy) sem apagar o que foi alterado no painel.
 */
class ContactSettingsSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('contact_settings')->insertOrIgnore([
            'id' => 1,
            'recipient_email' => 'contato@taigomeireles.com',
        ]);

        $replies = [
            'pt-BR' => [
                'subject' => 'Recebemos sua mensagem',
                'body' => "Olá, {nome}.\n\nObrigado pelo contato. Recebemos sua mensagem e responderemos em breve.\n\nAteliê Taigo Meireles",
            ],
            'en' => [
                'subject' => 'We received your message',
                'body' => "Hello, {nome}.\n\nThank you for reaching out. We received your message and will reply soon.\n\nTaigo Meireles Studio",
            ],
            'es' => [
                'subject' => 'Recibimos tu mensaje',
                'body' => "Hola, {nome}.\n\nGracias por escribirnos. Recibimos tu mensaje y responderemos pronto.\n\nTaller Taigo Meireles",
            ],
        ];

        foreach ($replies as $locale => $reply) {
            DB::table('auto_reply_templates')->insertOrIgnore(['locale_code' => $locale, 'is_enabled' => 1] + $reply);
        }

        // Mensagens pré-preenchidas do WhatsApp e referência copiada para o Instagram (P-10).
        // Variáveis: {titulo}, {ano}, {url}. Só cria se ainda não existirem.
        $messages = [
            'pt-BR' => [
                'whatsapp_general_message' => 'Olá! Vim pelo site e gostaria de mais informações sobre as obras.',
                'whatsapp_artwork_message' => 'Olá! Tenho interesse na obra "{titulo}" ({ano}): {url}',
                'instagram_copy_text' => 'Olá! Tenho interesse na obra "{titulo}" ({ano}): {url}',
            ],
            'en' => [
                'whatsapp_general_message' => 'Hello! I found your website and would like more information about the works.',
                'whatsapp_artwork_message' => 'Hello! I am interested in the work "{titulo}" ({ano}): {url}',
                'instagram_copy_text' => 'Hello! I am interested in the work "{titulo}" ({ano}): {url}',
            ],
            'es' => [
                'whatsapp_general_message' => '¡Hola! Vi el sitio y me gustaría más información sobre las obras.',
                'whatsapp_artwork_message' => '¡Hola! Me interesa la obra "{titulo}" ({ano}): {url}',
                'instagram_copy_text' => '¡Hola! Me interesa la obra "{titulo}" ({ano}): {url}',
            ],
        ];
        foreach ($messages as $locale => $values) {
            DB::table('contact_setting_translations')->insertOrIgnore(['contact_setting_id' => 1, 'locale_code' => $locale] + $values);
        }

        // Conta real do Instagram (P-28, 01/12/2026) já vem preenchida em qualquer ambiente;
        // continua editável no painel e não sobrescreve um valor já cadastrado.
        DB::table('contact_settings')->where('id', 1)->whereNull('instagram_username')->whereNull('instagram_url')
            ->update(['instagram_username' => 'taigomeireles']);

        // Canais de exemplo só no desenvolvimento local (os reais são cadastrados no painel, etapa 6).
        if (app()->environment('local')) {
            DB::table('contact_settings')->where('id', 1)->whereNull('whatsapp_number')->update([
                'whatsapp_number' => '5511999999999',
                'public_email' => 'contato@taigomeireles.com',
            ]);
        }
    }
}
