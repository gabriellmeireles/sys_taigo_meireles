<?php

use App\Models\Locale;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Etapa 7: as páginas passam a ter textos editáveis (introdução, corpo, SEO) com tradução
 * automática. As linhas EN/ES criadas pela migração 2026_11_29_000000 só tinham título e
 * segmento de URL; marcadas como "auto", serão traduzidas quando o português for salvo
 * (o segmento da URL nunca muda). Páginas já revisadas no painel não são afetadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('page_translations')
            ->where('locale_code', '!=', Locale::SOURCE)
            ->whereNull('source_hash')
            ->whereNull('reviewed_at')
            ->update(['translation_status' => 'auto']);
    }

    public function down(): void
    {
        DB::table('page_translations')
            ->where('locale_code', '!=', Locale::SOURCE)
            ->whereNull('source_hash')
            ->update(['translation_status' => 'manual']);
    }
};
