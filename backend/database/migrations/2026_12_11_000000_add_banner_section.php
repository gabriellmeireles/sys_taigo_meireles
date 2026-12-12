<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Seção "Banner" no Início: imagem larga (mesmas dimensões da chamada do Ateliê) com título, texto
 * curto e botão opcionais. O link do botão fica em settings (link_page = página do site, ou link_url).
 */
return new class extends Migration
{
    private const TYPES = "'hero_artwork','manifesto','intro','recent_artworks','exhibitions',
        'studio_teaser','instagram','contact_cta',
        'text','image_text','quote','wide_image','image_pair','timeline'";

    public function up(): void
    {
        DB::statement('ALTER TABLE page_sections MODIFY section_type ENUM('.self::TYPES.",'banner') NOT NULL");
    }

    public function down(): void
    {
        DB::table('page_sections')->where('section_type', 'banner')->delete();
        DB::statement('ALTER TABLE page_sections MODIFY section_type ENUM('.self::TYPES.') NOT NULL');
    }
};
