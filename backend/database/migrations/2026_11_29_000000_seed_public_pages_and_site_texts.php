<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Etapa 5 (site público): títulos e segmentos de URL das 10 páginas fixas nos três idiomas
 * e os textos globais do site (site_setting_translations). São pontos de partida: o painel
 * passa a editá-los na etapa 7. Só insere o que ainda não existe (não sobrescreve edições).
 *
 * O segmento de "home" não aparece na URL (/pt, /en, /es), mas a coluna é obrigatória e única.
 */
return new class extends Migration
{
    private const PAGES = [
        'home' => [
            'pt-BR' => ['Início', 'inicio'], 'en' => ['Home', 'home'], 'es' => ['Inicio', 'inicio']],
        'about' => [
            'pt-BR' => ['Sobre', 'sobre'], 'en' => ['About', 'about'], 'es' => ['Sobre el artista', 'sobre']],
        'gallery' => [
            'pt-BR' => ['Galeria', 'galeria'], 'en' => ['Gallery', 'gallery'], 'es' => ['Galería', 'galeria']],
        'available' => [
            'pt-BR' => ['Obras disponíveis', 'disponiveis'], 'en' => ['Available works', 'available'], 'es' => ['Obras disponibles', 'disponibles']],
        'exhibitions' => [
            'pt-BR' => ['Exposições', 'exposicoes'], 'en' => ['Exhibitions', 'exhibitions'], 'es' => ['Exposiciones', 'exposiciones']],
        'studio' => [
            'pt-BR' => ['Ateliê', 'atelie'], 'en' => ['Studio', 'studio'], 'es' => ['Taller', 'taller']],
        'press' => [
            'pt-BR' => ['Imprensa', 'imprensa'], 'en' => ['Press', 'press'], 'es' => ['Prensa', 'prensa']],
        'contact' => [
            'pt-BR' => ['Contato', 'contato'], 'en' => ['Contact', 'contact'], 'es' => ['Contacto', 'contacto']],
        'privacy' => [
            'pt-BR' => ['Política de Privacidade', 'privacidade'], 'en' => ['Privacy Policy', 'privacy'], 'es' => ['Política de Privacidad', 'privacidad']],
        'terms' => [
            'pt-BR' => ['Termos de Uso', 'termos'], 'en' => ['Terms of Use', 'terms'], 'es' => ['Términos de Uso', 'terminos']],
    ];

    private const INTROS = [
        'available' => [
            'pt-BR' => 'Obras disponíveis para aquisição. Consulte valores e condições diretamente com o ateliê.',
            'en' => 'Works available for acquisition. Ask the studio directly about prices and terms.',
            'es' => 'Obras disponibles para adquisición. Consulta precios y condiciones directamente con el taller.',
        ],
    ];

    private const SITE_TEXTS = [
        'pt-BR' => [
            'site_name' => 'Taigo Meireles',
            'seo_title_suffix' => ' — Taigo Meireles',
            'default_seo_description' => 'Taigo Meireles, artista plástico. Galeria de obras, obras disponíveis, exposições e contato com o ateliê.',
            'footer_tagline' => 'Pintura contemporânea',
            'sold_notice' => 'Obra vendida — pertence a uma coleção particular.',
            'reserved_notice' => 'Esta obra está reservada.',
            'price_on_request_label' => 'Preço sob consulta',
        ],
        'en' => [
            'site_name' => 'Taigo Meireles',
            'seo_title_suffix' => ' — Taigo Meireles',
            'default_seo_description' => 'Taigo Meireles, visual artist. Gallery of works, available works, exhibitions and studio contact.',
            'footer_tagline' => 'Contemporary painting',
            'sold_notice' => 'Sold — this work belongs to a private collection.',
            'reserved_notice' => 'This work is reserved.',
            'price_on_request_label' => 'Price on request',
        ],
        'es' => [
            'site_name' => 'Taigo Meireles',
            'seo_title_suffix' => ' — Taigo Meireles',
            'default_seo_description' => 'Taigo Meireles, artista plástico. Galería de obras, obras disponibles, exposiciones y contacto con el taller.',
            'footer_tagline' => 'Pintura contemporánea',
            'sold_notice' => 'Obra vendida — pertenece a una colección privada.',
            'reserved_notice' => 'Esta obra está reservada.',
            'price_on_request_label' => 'Precio a consultar',
        ],
    ];

    public function up(): void
    {
        $pageIds = DB::table('pages')->pluck('id', 'page_key');

        foreach (self::PAGES as $key => $locales) {
            foreach ($locales as $locale => [$title, $slug]) {
                DB::table('page_translations')->insertOrIgnore([
                    'page_id' => $pageIds[$key],
                    'locale_code' => $locale,
                    'title' => $title,
                    'slug' => $slug,
                    'intro' => self::INTROS[$key][$locale] ?? null,
                    'translation_status' => 'manual',
                ]);
            }
        }

        foreach (self::SITE_TEXTS as $locale => $values) {
            DB::table('site_setting_translations')->insertOrIgnore(
                ['site_setting_id' => 1, 'locale_code' => $locale, 'translation_status' => 'manual'] + $values,
            );
        }
    }

    public function down(): void
    {
        DB::table('site_setting_translations')->delete();
        DB::table('page_translations')->delete();
    }
};
