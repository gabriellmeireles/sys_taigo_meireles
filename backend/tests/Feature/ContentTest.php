<?php

namespace Tests\Feature;

use App\Domain\Catalog\ArtworkWriter;
use App\Models\Exhibition;
use App\Models\PageSection;
use App\Models\StudioItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Etapa 7: páginas e seções, exposições, ateliê e imprensa (painel + site). */
class ContentTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    private const ADMIN = '/api/v1/admin';
    private const PUB = '/api/v1/public';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDisks();
        $this->actingAs($this->makeAdmin(), 'web');
    }

    public function test_pagina_salva_textos_e_traduz_sem_mudar_o_endereco(): void
    {
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => ['pt-BR' => [
            'title' => 'Sobre', 'intro' => 'Pintor brasileiro.', 'seo_description' => 'Biografia do artista.',
        ]]])->assertOk()
            ->assertJsonPath('data.translations.pt-BR.intro', 'Pintor brasileiro.')
            ->assertJsonPath('data.translation_states.en', 'auto');

        // EN gerado pela tradução automática; o segmento /en/about continua o mesmo
        $en = DB::table('page_translations')->join('pages', 'pages.id', '=', 'page_id')
            ->where('page_key', 'about')->where('locale_code', 'en')->first();
        $this->assertSame('[en] Pintor brasileiro.', $en->intro);
        $this->assertSame('about', $en->slug);

        $this->getJson(self::PUB.'/pages/about?locale=en')->assertOk()
            ->assertJsonPath('data.intro', '[en] Pintor brasileiro.')
            ->assertJsonPath('data.sections', []);

        // Idioma escrito à mão fica revisado e não é sobrescrito
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => [
            'pt-BR' => ['title' => 'Sobre', 'intro' => 'Pintor brasileiro.'],
            'es' => ['title' => 'Sobre el artista', 'intro' => 'Pintor brasileño.'],
        ]])->assertOk()->assertJsonPath('data.translation_states.es', 'manual');
    }

    public function test_texto_apagado_num_idioma_volta_para_a_traducao_automatica(): void
    {
        $pt = ['title' => 'Sobre', 'intro' => 'Pintor brasileiro.', 'body' => 'Vive em Goiânia.'];
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => ['pt-BR' => $pt]])->assertOk();

        // Escreve à mão no inglês e depois apaga a introdução
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => [
            'pt-BR' => $pt, 'en' => ['title' => 'About the artist', 'intro' => 'Brazilian painter.', 'body' => 'Lives in Goiânia.'],
        ]])->assertOk();
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => [
            'pt-BR' => $pt, 'en' => ['title' => 'About the artist', 'intro' => '', 'body' => 'Lives in Goiânia.'],
        ]])->assertOk()->assertJsonPath('data.translation_states.en', 'manual');

        // O campo apagado recebe a tradução automática; o resto escrito à mão fica
        $this->getJson(self::PUB.'/pages/about?locale=en')->assertOk()
            ->assertJsonPath('data.title', 'About the artist')
            ->assertJsonPath('data.intro', '[en] Pintor brasileiro.')
            ->assertJsonPath('data.body', 'Lives in Goiânia.');

        // Apagou tudo do idioma: volta a ser automático por inteiro
        $empty = array_fill_keys(['title', 'intro', 'body', 'seo_title', 'seo_description'], ''); // o que o painel envia
        $this->fromPanel()->putJson(self::ADMIN.'/pages/about', ['translations' => ['pt-BR' => $pt, 'en' => $empty]])
            ->assertOk()->assertJsonPath('data.translation_states.en', 'auto');
        $this->getJson(self::PUB.'/pages/about?locale=en')->assertOk()
            ->assertJsonPath('data.title', '[en] Sobre')
            ->assertJsonPath('data.body', '[en] Vive em Goiânia.');
    }

    public function test_banner_no_inicio_com_imagem_e_link(): void
    {
        $img = $this->makeImage();

        // Imagem obrigatória; link só para páginas do site ou endereço completo
        $this->fromPanel()->postJson(self::ADMIN.'/pages/home/sections', ['section_type' => 'banner'])
            ->assertUnprocessable()->assertJsonValidationErrors('media_file_id');
        $this->fromPanel()->postJson(self::ADMIN.'/pages/home/sections', [
            'section_type' => 'banner', 'media_file_id' => $img->id, 'settings' => ['link_page' => 'admins', 'link_url' => 'javascript:alert(1)', 'margin_top' => '200px'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['settings.link_page', 'settings.link_url', 'settings.margin_top']);
        $this->fromPanel()->postJson(self::ADMIN.'/pages/about/sections', ['section_type' => 'banner', 'media_file_id' => $img->id])
            ->assertUnprocessable();

        $this->fromPanel()->postJson(self::ADMIN.'/pages/home/sections', [
            'section_type' => 'banner', 'media_file_id' => $img->id, 'settings' => ['link_page' => 'available', 'margin_top' => 'none', 'margin_bottom' => 'large'],
            'translations' => ['pt-BR' => ['heading' => 'Obras disponíveis', 'body' => 'Pinturas a óleo.', 'cta_label' => 'Ver obras']],
        ])->assertCreated();

        $banner = collect($this->getJson(self::PUB.'/home?locale=en')->assertOk()->json('data.sections'))->firstWhere('type', 'banner');
        $this->assertSame('[en] Obras disponíveis', $banner['heading']);
        $this->assertSame('[en] Ver obras', $banner['cta_label']);
        $this->assertSame('available', $banner['settings']['link_page']);
        $this->assertSame(['none', 'large'], [$banner['settings']['margin_top'], $banner['settings']['margin_bottom']]);
        $this->assertNotNull($banner['image']['src']);
    }

    public function test_secoes_do_sobre_com_imagens_ordem_e_linha_do_tempo_traduzida(): void
    {
        $img = $this->makeImage();
        $text = $this->fromPanel()->postJson(self::ADMIN.'/pages/about/sections', [
            'section_type' => 'image_text', 'media_file_id' => $img->id, 'settings' => ['image_side' => 'right'],
            'translations' => ['pt-BR' => ['heading' => 'Biografia', 'body' => 'Nasceu em 1980.']],
        ])->assertCreated()->json('data.id');

        $timeline = $this->fromPanel()->postJson(self::ADMIN.'/pages/about/sections', [
            'section_type' => 'timeline',
            'translations' => ['pt-BR' => ['heading' => 'Trajetória', 'items' => [
                ['year' => '2012', 'text' => 'Primeira exposição'], ['year' => '', 'text' => ''],
            ]]],
        ])->assertCreated()->json('data.id');

        // Tipo de outra página e imagem obrigatória
        $this->fromPanel()->postJson(self::ADMIN.'/pages/about/sections', ['section_type' => 'hero_artwork'])->assertUnprocessable();
        $this->fromPanel()->postJson(self::ADMIN.'/pages/about/sections', ['section_type' => 'wide_image'])
            ->assertUnprocessable()->assertJsonValidationErrors('media_file_id');
        $this->fromPanel()->postJson(self::ADMIN.'/pages/gallery/sections', ['section_type' => 'text'])->assertStatus(422);

        $this->fromPanel()->putJson(self::ADMIN.'/pages/about/sections/order', ['ids' => [$timeline, $text]])->assertOk();

        $sections = $this->getJson(self::PUB.'/pages/about?locale=en')->assertOk()->json('data.sections');
        $this->assertSame(['timeline', 'image_text'], array_column($sections, 'type'));
        $this->assertEquals([['year' => '2012', 'text' => '[en] Primeira exposição']], $sections[0]['items']); // o MySQL reordena as chaves do JSON
        $this->assertSame('right', $sections[1]['settings']['image_side']);
        $this->assertNotNull($sections[1]['image']['src']);

        // Oculta não aparece no site
        PageSection::whereKey($text)->update(['is_visible' => false]);
        $this->assertCount(1, $this->getJson(self::PUB.'/pages/about')->json('data.sections'));

        $this->fromPanel()->deleteJson(self::ADMIN."/pages/about/sections/{$text}")->assertNoContent();
        $this->assertSame(1, PageSection::count());
    }

    private function exhibitionPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'start_date' => '2026-03-12', 'end_date' => '2026-04-30',
            'venue_name' => 'Museu X', 'city' => 'São Paulo', 'country_code' => 'br',
            'translations' => ['pt-BR' => ['title' => 'Horizontes', 'summary' => 'Pinturas recentes.']],
        ], $overrides);
    }

    public function test_exposicoes_crud_classificacao_por_data_e_pagina_publica(): void
    {
        Carbon::setTestNow('2026-04-01 12:00:00');
        $tax = $this->makeTaxonomies();
        $artwork = app(ArtworkWriter::class)->save(null, $this->artworkPayload($tax, [$this->makeImage()->id]));
        $cover = $this->makeImage();

        $id = $this->fromPanel()->postJson(self::ADMIN.'/exhibitions', $this->exhibitionPayload([
            'cover_media_id' => $cover->id, 'images' => [$cover->id], 'artwork_ids' => [$artwork->id],
            'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
        ]))->assertCreated()
            ->assertJsonPath('data.when', 'current')
            ->assertJsonPath('data.country_code', 'BR')
            ->assertJsonPath('data.translations.pt-BR.slug', 'horizontes')
            ->assertJsonPath('data.artworks.0.title', 'Odisseu')
            ->json('data.id');

        $this->fromPanel()->postJson(self::ADMIN.'/exhibitions', $this->exhibitionPayload([
            'start_date' => '2026-06-10', 'end_date' => null, 'translations' => ['pt-BR' => ['title' => 'Futura']],
        ]))->assertCreated()->assertJsonPath('data.when', 'upcoming');
        $this->fromPanel()->postJson(self::ADMIN.'/exhibitions', $this->exhibitionPayload([
            'start_date' => '2024-01-10', 'end_date' => '2024-02-10', 'translations' => ['pt-BR' => ['title' => 'Antiga']],
        ]))->assertCreated()->assertJsonPath('data.when', 'past');

        $this->fromPanel()->postJson(self::ADMIN.'/exhibitions', $this->exhibitionPayload(['end_date' => '2026-01-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->fromPanel()->getJson(self::ADMIN.'/exhibitions?when=past')->assertJsonCount(1, 'data');

        $this->getJson(self::PUB.'/exhibitions')->assertOk()
            ->assertJsonPath('data.current.0.title', 'Horizontes')
            ->assertJsonPath('data.upcoming.0.title', 'Futura')
            ->assertJsonPath('data.past.0.title', 'Antiga');

        $this->getJson(self::PUB.'/exhibitions/horizontes?locale=en')->assertOk()
            ->assertJsonPath('data.title', '[en] Horizontes')
            ->assertJsonPath('data.path', '/en/exhibitions/en-horizontes')
            ->assertJsonPath('data.alternates.pt-BR', '/pt/exposicoes/horizontes')
            ->assertJsonPath('data.artworks.0.title', '[en] Odisseu')
            ->assertJsonPath('data.video.youtube_id', 'dQw4w9WgXcQ');

        // HTML inicial e sitemap
        $html = $this->get('/_shell/pt/exposicoes/horizontes')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Horizontes — Taigo Meireles</title>', $html);
        $this->assertStringContainsString('"@type":"ExhibitionEvent"', $html);
        $this->get('/_shell/pt/exposicoes/nao-existe')->assertNotFound();
        $this->assertStringContainsString('<loc>http://localhost:4200/pt/exposicoes/horizontes</loc>', $this->get('/sitemap.xml')->getContent());

        // Início mostra a atual em destaque e as anteriores
        $this->getJson(self::PUB.'/home')->assertJsonPath('data.exhibitions.featured.title', 'Horizontes')
            ->assertJsonPath('data.exhibitions.past.0.title', 'Antiga');

        $this->fromPanel()->deleteJson(self::ADMIN."/exhibitions/{$id}")->assertNoContent();
        $this->assertSame(2, Exhibition::count());
        Carbon::setTestNow();
    }

    public function test_atelie_fotos_e_videos_por_tema_e_ordem(): void
    {
        $img = $this->makeImage();
        $photo = $this->fromPanel()->postJson(self::ADMIN.'/studio-items', [
            'item_type' => 'photo', 'theme' => 'space', 'media_file_id' => $img->id, 'layout_hint' => 'wide',
            'translations' => ['pt-BR' => ['caption' => 'A luz da manhã no ateliê.']],
        ])->assertCreated()->json('data.id');
        $video = $this->fromPanel()->postJson(self::ADMIN.'/studio-items', [
            'item_type' => 'video', 'theme' => 'process', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertCreated()->assertJsonPath('data.youtube_id', 'dQw4w9WgXcQ')->json('data.id');

        $this->fromPanel()->postJson(self::ADMIN.'/studio-items', ['item_type' => 'video', 'theme' => 'process', 'video_url' => 'nao-e-link'])
            ->assertUnprocessable()->assertJsonValidationErrors('video_url');
        $this->fromPanel()->postJson(self::ADMIN.'/studio-items', ['item_type' => 'photo', 'theme' => 'outro'])
            ->assertUnprocessable()->assertJsonValidationErrors(['theme', 'media_file_id']);

        $this->fromPanel()->putJson(self::ADMIN.'/studio-items/order', ['ids' => [$video, $photo]])->assertOk()
            ->assertJsonPath('data.0.id', $video);

        $this->getJson(self::PUB.'/studio-items?locale=es')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'video')
            ->assertJsonPath('data.1.caption', '[es] A luz da manhã no ateliê.')
            ->assertJsonPath('data.1.layout', 'wide');
        $this->getJson(self::PUB.'/studio-items?theme=space')->assertJsonPath('meta.total', 1);

        // Trocar foto por vídeo respeita a regra "foto OU vídeo"
        $this->fromPanel()->putJson(self::ADMIN."/studio-items/{$photo}", [
            'item_type' => 'video', 'theme' => 'space', 'video_url' => 'https://youtu.be/aaaaaaaaaaa',
        ])->assertOk()->assertJsonPath('data.media', null);
        $this->fromPanel()->deleteJson(self::ADMIN."/studio-items/{$video}")->assertNoContent();
        $this->assertSame(1, StudioItem::count());
    }

    public function test_imprensa_com_pdf_kit_e_documento_publico_so_quando_usado(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('Biografia Taigo.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $doc = $this->fromPanel()->post(self::ADMIN.'/media/documents', ['file' => $pdf], ['Accept' => 'application/json'])
            ->assertCreated()->json('data');
        $this->fromPanel()->post(self::ADMIN.'/media/documents', ['file' => UploadedFile::fake()->image('x.jpg')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $uuid = DB::table('media_files')->where('id', $doc['id'])->value('uuid');
        $this->get(self::PUB."/documents/{$uuid}")->assertNotFound(); // ainda não usado

        $this->fromPanel()->postJson(self::ADMIN.'/press-items', [
            'item_type' => 'document', 'document_media_id' => $doc['id'], 'document_locale' => 'pt-BR', 'is_press_kit' => true,
            'translations' => ['pt-BR' => ['title' => 'Biografia curta']],
        ])->assertCreated()->assertJsonPath('data.document.original_filename', 'Biografia Taigo.pdf');
        $this->fromPanel()->postJson(self::ADMIN.'/press-items', [
            'item_type' => 'article', 'outlet_name' => 'Folha', 'published_on' => '2026-02-01',
            'external_url' => 'https://folha.test/materia', 'translations' => ['pt-BR' => ['title' => 'O pintor das séries', 'summary' => 'Entrevista.']],
        ])->assertCreated();

        // Precisa levar a algum lugar; tipo documento exige PDF
        $this->fromPanel()->postJson(self::ADMIN.'/press-items', ['item_type' => 'article', 'translations' => ['pt-BR' => ['title' => 'Sem link']]])
            ->assertUnprocessable()->assertJsonValidationErrors('external_url');
        $this->fromPanel()->postJson(self::ADMIN.'/press-items', ['item_type' => 'document', 'external_url' => 'https://x.test', 'translations' => ['pt-BR' => ['title' => 'X']]])
            ->assertUnprocessable()->assertJsonValidationErrors('document_media_id');

        $this->getJson(self::PUB.'/press-items?locale=en')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '[en] O pintor das séries')
            ->assertJsonPath('data.items.0.outlet_name', 'Folha')
            ->assertJsonPath('data.press_kit.0.title', '[en] Biografia curta')
            ->assertJsonPath('data.press_kit.0.document.locale', 'pt-BR');

        $this->get(self::PUB."/documents/{$uuid}")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=biografia-taigo.pdf');
    }

    public function test_painel_exige_login(): void
    {
        auth('web')->logout();
        $this->fromPanel()->getJson(self::ADMIN.'/pages')->assertUnauthorized();
        $this->fromPanel()->postJson(self::ADMIN.'/exhibitions', [])->assertUnauthorized();
    }
}
