<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\ArtworkWriter;
use Database\Seeders\ContactSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** SEO (tela 4.15): visão geral por idioma e edição rápida. */
class SeoTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDisks();
        $this->seed(ContactSettingsSeeder::class);
        $this->actingAs($this->makeAdmin(), 'web');
    }

    private function item(array $items, string $type, string $id): array
    {
        return collect($items)->first(fn ($i) => $i['type'] === $type && $i['id'] === $id);
    }

    public function test_visao_geral_mostra_o_titulo_real_e_os_problemas(): void
    {
        $tax = $this->makeTaxonomies();
        $long = app(ArtworkWriter::class)->save(null, $this->artworkPayload($tax, [$this->makeImage()->id], [
            'translations' => ['pt-BR' => ['title' => 'Um título de obra realmente muito comprido para os buscadores mostrarem inteiro']],
        ]));
        app(ArtworkWriter::class)->save(null, $this->artworkPayload($tax, [$this->makeImage()->id], ['translations' => ['pt-BR' => ['title' => 'Tigre']]]));

        $data = $this->fromPanel()->getJson('/api/v1/admin/seo?locale=pt-BR')->assertOk()->json('data');

        $gallery = $this->item($data['items'], 'page', 'gallery');
        $this->assertSame('/pt/galeria', $gallery['path']);
        $this->assertNotEmpty($gallery['title']);

        $artwork = $this->item($data['items'], 'artwork', (string) $long->id);
        $this->assertContains('title_long', $artwork['issues']);
        $this->assertSame($data['summary']['total'], count($data['items']));

        // Em inglês a obra ainda não foi traduzida
        DB::table('artwork_translations')->where('artwork_id', $long->id)->where('locale_code', 'en')->delete();
        $en = $this->fromPanel()->getJson('/api/v1/admin/seo?locale=en')->json('data');
        $this->assertContains('untranslated', $this->item($en['items'], 'artwork', (string) $long->id)['issues']);
    }

    public function test_edicao_rapida_grava_so_o_seo_e_aparece_no_html(): void
    {
        $this->fromPanel()->putJson('/api/v1/admin/seo/page/gallery/pt-BR', [
            'seo_title' => 'Galeria de pinturas — Taigo Meireles',
            'seo_description' => 'Todas as pinturas de Taigo Meireles: séries, técnicas e obras disponíveis.',
        ])->assertOk();

        $row = DB::table('page_translations')->join('pages', 'pages.id', '=', 'page_translations.page_id')
            ->where('pages.page_key', 'gallery')->where('locale_code', 'pt-BR')->first();
        $this->assertSame('Galeria de pinturas — Taigo Meireles', $row->seo_title);
        $this->assertNotNull($row->title, 'o título da página continua lá');

        $html = $this->get('/_shell/pt/galeria')->getContent();
        $this->assertStringContainsString('<title>Galeria de pinturas — Taigo Meireles</title>', $html);

        $item = $this->item($this->fromPanel()->getJson('/api/v1/admin/seo')->json('data.items'), 'page', 'gallery');
        $this->assertSame('Galeria de pinturas — Taigo Meireles', $item['seo_title']);
        $this->assertNotContains('description_missing', $item['issues']);

        $this->fromPanel()->putJson('/api/v1/admin/seo/page/gallery/pt-BR', ['seo_title' => str_repeat('a', 71)])
            ->assertUnprocessable()->assertJsonValidationErrors(['seo_title']);
        $this->fromPanel()->putJson('/api/v1/admin/seo/page/inexistente/pt-BR', ['seo_title' => 'x'])->assertNotFound();
    }

    public function test_idioma_sem_traducao_nao_pode_receber_seo(): void
    {
        $tax = $this->makeTaxonomies();
        $artwork = app(ArtworkWriter::class)->save(null, $this->artworkPayload($tax, [$this->makeImage()->id]));
        DB::table('artwork_translations')->where('artwork_id', $artwork->id)->where('locale_code', 'es')->delete();

        $this->fromPanel()->putJson("/api/v1/admin/seo/artwork/{$artwork->id}/es", ['seo_title' => 'Odiseo'])
            ->assertUnprocessable()->assertJsonValidationErrors(['seo_title']);
    }
}
