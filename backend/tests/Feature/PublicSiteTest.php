<?php

namespace Tests\Feature;

use App\Domain\Catalog\ArtworkWriter;
use App\Models\Artwork;
use App\Models\MediaFile;
use App\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Etapa 5: API pública, meta dinâmica (P-16), sitemap e robots. */
class PublicSiteTest extends TestCase
{
    use InteractsWithCatalog, RefreshDatabase;

    private const API = '/api/v1/public';

    private array $tax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDisks();
        $this->seed(\Database\Seeders\ContactSettingsSeeder::class);
        $this->tax = $this->makeTaxonomies();
        $this->tax['technique']->saveTranslation('en', ['name' => 'Oil on canvas', 'slug' => 'oil-on-canvas']);
    }

    private function artwork(array $overrides = []): Artwork
    {
        $media = $this->makeImage();

        return app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->tax, [$media->id], $overrides));
    }

    public function test_configuracao_do_site_traz_rotas_traduzidas_sem_o_email_destinatario(): void
    {
        $resp = $this->getJson(self::API.'/site')->assertOk()
            ->assertJsonPath('data.fallback_locale', 'en')
            ->assertJsonPath('data.pages.gallery.pt-BR.slug', 'galeria')
            ->assertJsonPath('data.pages.gallery.en.slug', 'gallery')
            ->assertJsonPath('data.pages.available.es.slug', 'disponibles')
            ->assertJsonPath('data.texts.en.price_on_request_label', 'Price on request');

        $this->assertStringNotContainsString('contato@taigomeireles.com', $resp->getContent());

        // Crédito da DB-IP (CC BY 4.0) só quando a base de países está ligada
        $resp->assertJsonPath('data.geoip_attribution', false);
        config(['platform.geoip.driver' => 'mmdb']);
        $this->getJson(self::API.'/site')->assertJsonPath('data.geoip_attribution', true);
    }

    public function test_galeria_por_series_com_capa_quantidade_e_pagina_da_serie(): void
    {
        $lazarus = Series::create(['sort_order' => 0]);
        $lazarus->saveTranslation('pt-BR', ['name' => 'Lazarus', 'slug' => 'lazarus']);
        $lazarus->saveTranslation('en', ['name' => 'Lazarus', 'slug' => 'lazarus-en']);
        Series::create(['sort_order' => 2])->saveTranslation('pt-BR', ['name' => 'Vazia', 'slug' => 'vazia']);

        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Primeira']]]);
        $capa = $this->artwork(['translations' => ['pt-BR' => ['title' => 'Capa']], 'is_series_cover' => true]);
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Lázaro']], 'series_id' => $lazarus->id, 'year' => 2024]);

        // Uma capa por série: marcar outra obra da mesma série tira a marca da anterior
        $nova = $this->artwork(['translations' => ['pt-BR' => ['title' => 'Nova capa']], 'is_series_cover' => true]);
        $this->assertFalse($capa->fresh()->is_series_cover);
        $this->assertTrue($nova->fresh()->is_series_cover);

        // Na ordem do painel, só séries com obras; capa = obra marcada
        $data = $this->getJson(self::API.'/series?locale=pt-BR')->assertOk()->json('data');
        $this->assertSame(['Lazarus', 'Ecrã'], array_column($data, 'name'));
        $this->assertSame([1, 3], array_column($data, 'count'));
        $this->assertSame('lazarus-en', $data[0]['slugs']['en']);
        $this->assertSame($nova->primaryImage->media_file_id, $data[1]['image']['id']);

        // Obras e filtros da série
        $this->getJson(self::API.'/artworks?series=ecra')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson(self::API.'/filters?series=lazarus')->assertOk()->assertJsonPath('data.year.0.value', 2024)
            ->assertJsonCount(1, 'data.year');

        // Endereços: /pt/galeria/{série}; outro idioma redireciona; série vazia ou inexistente = 404
        $this->getJson(self::API.'/routes/resolve?path=/pt/galeria/ecra')->assertOk()
            ->assertJsonPath('data.type', 'series')
            ->assertJsonPath('data.alternates.en', '/en/gallery/ecra');
        $this->getJson(self::API.'/routes/resolve?path=/pt/galeria/lazarus-en')->assertJsonPath('data.status', 301)
            ->assertJsonPath('data.location', '/pt/galeria/lazarus');
        $this->getJson(self::API.'/routes/resolve?path=/pt/galeria/vazia')->assertJsonPath('data.status', 404);

        $sitemap = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('/pt/galeria/lazarus', $sitemap);
        $this->assertStringNotContainsString('/pt/galeria/vazia', $sitemap);
    }

    public function test_galeria_filtra_busca_sem_acento_e_pagina(): void
    {
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Maré alta']], 'year' => 2024]);
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre']], 'status' => 'sold', 'year' => 2019]);

        $this->getJson(self::API.'/artworks?q=mare')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Maré alta');

        $this->getJson(self::API.'/artworks?status=sold')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Tigre');
        $this->getJson(self::API.'/artworks?year=2019,2024')->assertJsonPath('meta.total', 2);
        $this->getJson(self::API.'/artworks?technique=oleo-sobre-tela&year=2024')->assertJsonPath('meta.total', 1);
        // Slug da técnica no idioma pedido
        $this->getJson(self::API.'/artworks?locale=en&technique=oil-on-canvas')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.technique', 'Oil on canvas');
        $this->getJson(self::API.'/artworks?technique=inexistente')->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/artworks/available')->assertJsonPath('meta.total', 1);
    }

    public function test_obra_sem_imagem_pronta_nao_aparece(): void
    {
        $artwork = $this->artwork();
        MediaFile::query()->update(['processing_status' => MediaFile::STATUS_PROCESSING]);

        $this->getJson(self::API.'/artworks')->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/artworks/'.$artwork->translation()->slug)->assertNotFound();
    }

    public function test_preco_so_aparece_pela_regra_e_na_moeda_do_idioma(): void
    {
        $available = $this->artwork(['show_price' => true, 'price_brl' => 18000, 'price_usd' => 3500,
            'translations' => ['pt-BR' => ['title' => 'Disponível']]]);
        $this->artwork(['show_price' => true, 'price_brl' => 9000, 'price_usd' => 1800, 'status' => 'reserved',
            'translations' => ['pt-BR' => ['title' => 'Reservada']]]);

        $slug = $available->translation()->slug;
        $this->getJson(self::API."/artworks/{$slug}")
            ->assertJsonPath('data.show_price', true)
            ->assertJsonPath('data.price_brl', 18000)
            ->assertJsonPath('data.price_usd', null);
        $this->getJson(self::API."/artworks/{$slug}?locale=en")
            ->assertJsonPath('data.price_brl', null)
            ->assertJsonPath('data.price_usd', 3500);

        $this->getJson(self::API.'/artworks/reservada')
            ->assertJsonPath('data.show_price', false)
            ->assertJsonPath('data.price_brl', null);
    }

    public function test_obra_traz_alternativas_de_idioma_e_relacionadas(): void
    {
        $a = $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre I'], 'en' => ['title' => 'Tiger I']]]);
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre II']]]);

        $this->getJson(self::API.'/artworks/tiger-i?locale=en')->assertOk()
            ->assertJsonPath('data.title', 'Tiger I')
            ->assertJsonPath('data.path', '/en/artworks/tiger-i')
            ->assertJsonPath('data.alternates.pt-BR', '/pt/obras/tigre-i')
            ->assertJsonPath('data.alternates.en', '/en/artworks/tiger-i')
            ->assertJsonPath('data.series.name', 'Ecrã')
            ->assertJsonPath('data.dimensions.height_cm', 162);

        // Slug do idioma de origem também é aceito em outro idioma (P-11); o texto vem traduzido
        $this->getJson(self::API.'/artworks/tigre-ii?locale=es')->assertOk()->assertJsonPath('data.title', '[es] Tigre II');

        $this->getJson(self::API.'/artworks/tigre-i/related')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Tigre II');
        $this->assertNotNull($a);
    }

    public function test_filtros_tem_contagem_e_slugs_dos_tres_idiomas(): void
    {
        $this->artwork();
        $this->artwork(['status' => 'sold']);

        $this->getJson(self::API.'/filters?locale=en')->assertOk()
            ->assertJsonPath('data.technique.0.name', 'Oil on canvas')
            ->assertJsonPath('data.technique.0.slugs.pt-BR', 'oleo-sobre-tela')
            ->assertJsonPath('data.technique.0.count', 2)
            ->assertJsonPath('data.year.0.value', 2020)
            ->assertJsonPath('data.status.0.value', 'available');
    }

    public function test_inicio_traz_destaque_e_recentes(): void
    {
        $this->artwork(['year' => 2018, 'translations' => ['pt-BR' => ['title' => 'Antiga']]]);
        $this->artwork(['year' => 2025, 'translations' => ['pt-BR' => ['title' => 'Nova']]]);

        $this->getJson(self::API.'/home')->assertOk()
            ->assertJsonPath('data.hero.artwork.title', 'Nova')
            ->assertJsonCount(1, 'data.recent')
            ->assertJsonPath('data.available_count', 2);
    }

    public function test_inicio_traz_as_secoes_na_ordem_do_painel_com_o_destaque(): void
    {
        $art = $this->artwork();
        $home = DB::table('pages')->where('page_key', 'home')->value('id');
        foreach ([['intro', 1, null], ['manifesto', 2, null], ['hero_artwork', 3, $art->id]] as [$type, $order, $artworkId]) {
            $id = DB::table('page_sections')->insertGetId([
                'page_id' => $home, 'section_type' => $type, 'sort_order' => $order, 'artwork_id' => $artworkId,
            ]);
            DB::table('page_section_translations')->insert([
                'page_section_id' => $id, 'locale_code' => 'pt-BR', 'heading' => ucfirst($type),
            ]);
        }

        $sections = $this->getJson(self::API.'/home')->assertOk()->json('data.sections');
        $this->assertSame(['intro', 'manifesto', 'hero_artwork'], array_column($sections, 'type'));
    }

    public function test_html_inicial_traz_meta_da_obra_sem_cookies(): void
    {
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre "I" <b>'], 'en' => ['title' => 'Tiger I']]]);

        $resp = $this->get('/_shell/en/artworks/tiger-i')->assertOk();
        $html = $resp->getContent();

        $this->assertStringContainsString('<html lang="en"', $html);
        $this->assertStringContainsString('<title>Tiger I — Taigo Meireles</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost:4200/en/artworks/tiger-i" />', $html);
        $this->assertStringContainsString('hreflang="pt-BR" href="http://localhost:4200/pt/obras/tigre-i-b"', $html);
        $this->assertStringContainsString('hreflang="x-default" href="http://localhost:4200/en/artworks/tiger-i"', $html);
        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringContainsString('"@type":"VisualArtwork"', $html);
        $this->assertStringContainsString('noindex', $html); // fora de produção
        $this->assertEmpty($resp->headers->getCookies());

        // Título com aspas e tags é escapado no HTML
        $pt = $this->get('/_shell/pt/obras/tigre-i-b')->getContent();
        $this->assertStringContainsString('<title>Tigre &quot;I&quot; &lt;b&gt; — Taigo Meireles</title>', $pt);
    }

    /** @return array<int, array> blocos JSON-LD do HTML */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true, flags: JSON_THROW_ON_ERROR), $m[1]);
    }

    public function test_dados_estruturados_oferta_so_com_preco_exibido_e_artista_unico(): void
    {
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Com preço']], 'show_price' => true, 'price_brl' => 18000, 'price_usd' => 3500]);
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Sem preço']], 'show_price' => false, 'price_brl' => 9000]);
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Vendida']], 'status' => 'sold', 'show_price' => true, 'price_brl' => 7000, 'price_usd' => 1300]);

        $withPrice = $this->jsonLd($this->get('/_shell/pt/obras/com-preco')->getContent())[0];
        $this->assertSame('VisualArtwork', $withPrice['@type']);
        $this->assertSame(['@type' => 'Offer', 'price' => 18000, 'priceCurrency' => 'BRL'], array_intersect_key($withPrice['offers'], array_flip(['@type', 'price', 'priceCurrency'])));
        $this->assertSame('http://localhost:4200/#artist', $withPrice['creator']['@id']);

        $this->assertArrayNotHasKey('offers', $this->jsonLd($this->get('/_shell/pt/obras/sem-preco')->getContent())[0]);
        $this->assertArrayNotHasKey('offers', $this->jsonLd($this->get('/_shell/pt/obras/vendida')->getContent())[0], 'vendida nunca mostra preço');

        $home = $this->jsonLd($this->get('/_shell/en')->getContent());
        $this->assertSame(['Person', 'WebSite'], array_column($home, '@type'));
        $this->assertSame('http://localhost:4200/#artist', $home[0]['@id']);
        $this->assertSame('en', $home[1]['inLanguage']);
    }

    public function test_slug_de_outro_idioma_redireciona_e_desconhecido_e_404(): void
    {
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre I'], 'en' => ['title' => 'Tiger I']]]);

        $this->get('/_shell/en/artworks/tigre-i')->assertStatus(301)->assertHeader('Location', '/en/artworks/tiger-i');
        $this->get('/_shell/pt/nao-existe')->assertNotFound();
        $this->get('/_shell/pt/obras/nao-existe')->assertNotFound();

        DB::table('slug_redirects')->insert(['locale_code' => 'pt-BR', 'old_path' => '/pt/obras/antigo', 'new_path' => '/pt/obras/tigre-i']);
        $this->get('/_shell/pt/obras/antigo')->assertStatus(301)->assertHeader('Location', '/pt/obras/tigre-i');

        $this->getJson(self::API.'/routes/resolve?path=/es/galeria')->assertOk()
            ->assertJsonPath('data.page_key', 'gallery')
            ->assertJsonPath('data.alternates.en', '/en/gallery');
    }

    public function test_sitemap_e_robots(): void
    {
        $this->artwork(['translations' => ['pt-BR' => ['title' => 'Tigre I'], 'en' => ['title' => 'Tiger I']]]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>http://localhost:4200/en/artworks/tiger-i</loc>', $xml);
        $this->assertStringContainsString('hreflang="pt-BR" href="http://localhost:4200/pt/obras/tigre-i"', $xml);
        $this->assertStringContainsString('<loc>http://localhost:4200/es/galeria</loc>', $xml);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        config(['platform.site_indexable' => true]);
        $this->get('/robots.txt')->assertSee('Sitemap: http://localhost:4200/sitemap.xml');
    }
}
