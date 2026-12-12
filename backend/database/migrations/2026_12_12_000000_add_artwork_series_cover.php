<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Galeria por séries: a obra marcada como "Capa da galeria" é a capa da série dela na página
 * Galeria. Uma por série (ao marcar uma, a marca sai das outras da mesma série — ArtworkWriter).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE artworks ADD is_series_cover TINYINT(1) NOT NULL DEFAULT 0 AFTER show_price');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE artworks DROP is_series_cover');
    }
};
