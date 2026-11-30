<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\ArtworkWriter;
use App\Models\MediaFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Biblioteca de mídia (tela 4.12). */
class MediaLibraryTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    private const URL = '/api/v1/admin/media';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDisks();
        $this->actingAs($this->makeAdmin(), 'web');
    }

    public function test_lista_com_uso_e_filtros(): void
    {
        $used = $this->makeImage();
        $loose = $this->makeImage(800, 600);
        app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$used->id]));

        $list = $this->fromPanel()->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 2)->json('data');
        $byId = collect($list)->keyBy('id');
        $this->assertSame(1, $byId[$used->id]['usage_count']);
        $this->assertSame(0, $byId[$loose->id]['usage_count']);
        $this->assertFalse($byId[$loose->id]['has_alt']);

        $this->fromPanel()->getJson(self::URL.'?filter=unused')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $loose->id);
        $this->fromPanel()->getJson(self::URL.'?filter=no_alt')->assertJsonPath('meta.total', 2);
        $this->fromPanel()->getJson(self::URL.'?kind=document')->assertJsonPath('meta.total', 0);
    }

    public function test_detalhe_mostra_onde_e_usada_e_texto_alternativo_vai_para_o_site(): void
    {
        $media = $this->makeImage();
        $artwork = app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$media->id]));

        $this->fromPanel()->getJson(self::URL."/{$media->id}/details")->assertOk()
            ->assertJsonPath('data.usage.0.type', 'Obra')
            ->assertJsonPath('data.usage.0.title', 'Odisseu')
            ->assertJsonPath('data.usage.0.link', "/obras/{$artwork->id}");

        $this->fromPanel()->putJson(self::URL."/{$media->id}", ['translations' => [
            'pt-BR' => ['alt_text' => 'Pintura a óleo de Odisseu no mar', 'caption' => 'Detalhe'],
            'en' => ['alt_text' => 'Oil painting of Odysseus at sea', 'caption' => ''],
        ]])->assertOk()->assertJsonPath('data.translations.en.alt_text', 'Oil painting of Odysseus at sea');

        $this->getJson('/api/v1/public/artworks/odisseu?locale=pt-BR')->assertOk()
            ->assertJsonPath('data.images.0.alt', 'Pintura a óleo de Odisseu no mar');

        $this->fromPanel()->getJson(self::URL.'?filter=no_alt')->assertJsonPath('meta.total', 0);
    }

    public function test_excluir_so_sem_uso_e_apaga_os_arquivos(): void
    {
        $used = $this->makeImage();
        app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$used->id]));
        $loose = $this->makeImage();

        $this->fromPanel()->deleteJson(self::URL."/{$used->id}")->assertUnprocessable()->assertJsonValidationErrors(['media']);
        $this->assertModelExists($used);

        $original = $loose->original_path;
        $this->fromPanel()->deleteJson(self::URL."/{$loose->id}")->assertNoContent();
        $this->assertModelMissing($loose);
        Storage::disk('local')->assertMissing($original);
    }

    public function test_reprocessar_imagem_com_falha(): void
    {
        $media = $this->makeImage();
        $media->forceFill(['processing_status' => MediaFile::STATUS_FAILED, 'processing_error' => 'erro'])->save();
        DB::table('media_variants')->where('media_file_id', $media->id)->delete();

        // Fila síncrona nos testes: volta pronta
        $this->fromPanel()->postJson(self::URL."/{$media->id}/reprocess")->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.error', null);
        $this->assertGreaterThan(0, DB::table('media_variants')->where('media_file_id', $media->id)->count());
    }
}
