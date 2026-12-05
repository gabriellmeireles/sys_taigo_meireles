<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Modo manutenção do site, ligado pelo painel (Ajustes → Manutenção): o site público mostra só
 * o logo e uma mensagem por idioma. O código de pré-visualização deixa o administrador ver o site
 * normal enquanto a manutenção está ligada. O painel e a API continuam funcionando.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE site_settings
            ADD maintenance_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER social_links,
            ADD maintenance_token CHAR(40) NULL AFTER maintenance_enabled');
        DB::statement('ALTER TABLE site_setting_translations ADD maintenance_message VARCHAR(500) NULL AFTER price_on_request_label');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE site_settings DROP maintenance_enabled, DROP maintenance_token');
        DB::statement('ALTER TABLE site_setting_translations DROP maintenance_message');
    }
};
