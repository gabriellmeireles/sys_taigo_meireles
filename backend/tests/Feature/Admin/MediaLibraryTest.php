<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\ArtworkWriter;
use App\Domain\Media\ImageVariantGenerator;
use App\Domain\Media\MediaLibrary;
use App\Models\MediaFile;
use Illuminate\Http\UploadedFile;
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

    public function test_filtro_onde_e_usado(): void
    {
        $inArtwork = $this->makeImage();
        $seoImage = $this->makeImage();
        $this->makeImage(); // sem uso
        app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$inArtwork->id]));
        DB::table('site_settings')->updateOrInsert(['id' => 1], ['default_og_media_id' => $seoImage->id]);

        $this->fromPanel()->getJson(self::URL.'?used_in=artwork')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $inArtwork->id);
        $this->fromPanel()->getJson(self::URL.'?used_in=seo')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $seoImage->id);
        $this->fromPanel()->getJson(self::URL.'?used_in=any')->assertJsonPath('meta.total', 2);
        $this->fromPanel()->getJson(self::URL.'?used_in=exhibition')->assertJsonPath('meta.total', 0);
        $this->fromPanel()->getJson(self::URL.'?used_in=nada')->assertUnprocessable();
    }

    public function test_substituir_imagem_mantem_os_vinculos_e_o_texto_alternativo(): void
    {
        $media = $this->makeImage(1200, 1500);
        $artwork = app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$media->id]));
        $this->fromPanel()->putJson(self::URL."/{$media->id}", ['translations' => ['pt-BR' => ['alt_text' => 'Odisseu no mar']]])->assertOk();
        $old = ['uuid' => $media->uuid, 'original' => $media->original_path, 'variant' => DB::table('media_variants')->where('media_file_id', $media->id)->value('path')];

        $new = UploadedFile::fake()->image('odisseu-nova.png', 2000, 1000);
        $this->fromPanel()->post(self::URL."/{$media->id}/replace", ['file' => $new], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.id', $media->id)
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.original_filename', 'odisseu-nova.png')
            ->assertJsonPath('data.width', 2000)
            ->assertJsonPath('data.height', 1000)
            ->assertJsonPath('data.translations.pt-BR.alt_text', 'Odisseu no mar')
            ->assertJsonPath('data.usage.0.link', "/obras/{$artwork->id}");

        $media->refresh();
        $this->assertNotSame($old['uuid'], $media->uuid, 'endereço novo: o navegador não mostra a imagem antiga do cache');
        $this->assertSame('image/png', $media->mime_type);
        Storage::disk('local')->assertMissing($old['original']);
        Storage::disk('local')->assertExists($media->original_path);
        Storage::disk('public')->assertMissing($old['variant']);
        $paths = DB::table('media_variants')->where('media_file_id', $media->id)->pluck('path');
        $this->assertNotEmpty($paths);
        $this->assertTrue($paths->every(fn ($p) => str_contains($p, $media->uuid)));

        // A obra continua com a mesma mídia, agora mostrando a imagem nova
        $image = $this->getJson('/api/v1/public/artworks/odisseu?locale=pt-BR')->assertOk()
            ->assertJsonPath('data.images.0.alt', 'Odisseu no mar')->json('data.images.0');
        $this->assertStringContainsString($media->uuid, json_encode($image));
    }

    public function test_substituir_imagem_que_falha_ao_processar_mantem_o_arquivo_atual(): void
    {
        $media = $this->makeImage();
        $before = $media->only(['uuid', 'original_path', 'original_filename', 'width', 'height', 'checksum_sha256']);
        $variants = DB::table('media_variants')->where('media_file_id', $media->id)->count();

        $this->mock(ImageVariantGenerator::class)->shouldReceive('generate')->andThrow(new \RuntimeException('Imagick quebrou'));

        $this->fromPanel()->post(self::URL."/{$media->id}/replace", ['file' => UploadedFile::fake()->image('outra.jpg', 900, 900)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $media->refresh();
        $this->assertSame($before, $media->only(array_keys($before)));
        $this->assertSame(MediaFile::STATUS_READY, $media->processing_status);
        $this->assertSame($variants, DB::table('media_variants')->where('media_file_id', $media->id)->count());
        Storage::disk('local')->assertExists($before['original_path']);
        $this->assertCount(1, Storage::disk('local')->allFiles('media/originals'), 'o original novo enviado é apagado');
    }

    public function test_substituir_so_pelo_mesmo_tipo_e_nao_durante_o_processamento(): void
    {
        $media = $this->makeImage();
        $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n%fim\n");
        $this->fromPanel()->post(self::URL."/{$media->id}/replace", ['file' => $pdf], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $media->forceFill(['processing_status' => MediaFile::STATUS_PROCESSING])->save();
        $this->fromPanel()->post(self::URL."/{$media->id}/replace", ['file' => UploadedFile::fake()->image('x.jpg', 100, 100)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'Esta imagem ainda está sendo processada. Aguarde terminar para substituí-la.');
    }

    public function test_substituir_pdf_mantem_o_endereco_publico(): void
    {
        $doc = app(MediaLibrary::class)->storeUploadedDocument(UploadedFile::fake()->createWithContent('release.pdf', "%PDF-1.4\nantigo\n"));
        $old = $doc->only(['uuid', 'original_path']);

        $this->fromPanel()->post(self::URL."/{$doc->id}/replace",
            ['file' => UploadedFile::fake()->createWithContent('release-2026.pdf', "%PDF-1.7\nnovo conteudo\n")],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.original_filename', 'release-2026.pdf');

        $doc->refresh();
        $this->assertSame($old['uuid'], $doc->uuid);
        Storage::disk('local')->assertMissing($old['original_path']);
        $this->assertStringContainsString('novo conteudo', Storage::disk('local')->get($doc->original_path));

        // PDF falso não substitui
        $this->fromPanel()->post(self::URL."/{$doc->id}/replace",
            ['file' => UploadedFile::fake()->createWithContent('falso.pdf', '<script>x</script>')],
            ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertStringContainsString('novo conteudo', Storage::disk('local')->get($doc->refresh()->original_path));
    }
}
