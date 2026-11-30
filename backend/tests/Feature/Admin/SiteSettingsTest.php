<?php

namespace Tests\Feature\Admin;

use Database\Seeders\ContactSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Configurações → Site (tela 4.18) e SEO geral (tela 4.15). */
class SiteSettingsTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContactSettingsSeeder::class);
        $this->actingAs($this->makeAdmin(), 'web');
    }

    private function sitePayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'translations' => [
                'pt-BR' => ['site_name' => 'Taigo Meireles', 'footer_tagline' => 'Pintor brasileiro', 'sold_notice' => 'Obra vendida.', 'reserved_notice' => 'Obra reservada.', 'price_on_request_label' => 'Preço sob consulta'],
                'en' => ['site_name' => '', 'footer_tagline' => 'Brazilian painter', 'sold_notice' => '', 'reserved_notice' => null, 'price_on_request_label' => 'Price on request'],
                'es' => ['site_name' => null, 'footer_tagline' => null, 'sold_notice' => null, 'reserved_notice' => null, 'price_on_request_label' => null],
            ],
            'hide_price_unless_available' => true,
            'artwork_frame_bg' => 'mist',
            'message_retention_days' => 365,
            'analytics_raw_retention_days' => 60,
            'social_links' => ['https://www.facebook.com/taigo', '  ', 'https://www.youtube.com/@taigo'],
        ], $overrides);
    }

    public function test_salva_configuracoes_do_site_e_vazio_em_outro_idioma_usa_o_portugues(): void
    {
        $this->fromPanel()->putJson('/api/v1/admin/settings/site', $this->sitePayload())->assertOk()
            ->assertJsonPath('data.artwork_frame_bg', 'mist')
            ->assertJsonPath('data.message_retention_days', 365)
            ->assertJsonPath('data.analytics_raw_retention_days', 60)
            ->assertJsonPath('data.social_links', ['https://www.facebook.com/taigo', 'https://www.youtube.com/@taigo'])
            ->assertJsonPath('data.translations.en.footer_tagline', 'Brazilian painter')
            ->assertJsonPath('data.translations.en.sold_notice', null)
            ->assertJsonPath('data.timezone', 'America/Sao_Paulo');

        // Site público: EN sem aviso de vendida → português; nome vazio em EN → nome em PT
        $this->getJson('/api/v1/public/site')->assertOk()
            ->assertJsonPath('data.texts.en.sold_notice', 'Obra vendida.')
            ->assertJsonPath('data.texts.en.footer_tagline', 'Brazilian painter')
            ->assertJsonPath('data.texts.es.site_name', 'Taigo Meireles')
            ->assertJsonPath('data.artwork_frame_bg', 'mist');

        // Perfis sociais entram nos dados estruturados do artista
        $this->assertStringContainsString('https://www.youtube.com/@taigo', $this->get('/_shell/pt')->getContent());
    }

    public function test_mensagens_ate_exclusao_manual_e_validacoes(): void
    {
        $this->fromPanel()->putJson('/api/v1/admin/settings/site', $this->sitePayload(['message_retention_days' => null]))->assertOk()
            ->assertJsonPath('data.message_retention_days', null);
        $this->assertNull(DB::table('site_settings')->value('message_retention_days'));

        $this->fromPanel()->putJson('/api/v1/admin/settings/site', $this->sitePayload([
            'translations' => ['pt-BR' => ['site_name' => '']],
            'analytics_raw_retention_days' => 400,
            'social_links' => ['http://inseguro.com'],
            'artwork_frame_bg' => 'black',
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'translations.pt-BR.site_name', 'analytics_raw_retention_days', 'social_links.0', 'artwork_frame_bg',
        ]);
    }

    public function test_seo_geral_texto_padrao_e_imagem_social(): void
    {
        $this->fakeDisks();
        $image = $this->makeImage();

        $this->fromPanel()->putJson('/api/v1/admin/settings/seo', [
            'translations' => ['pt-BR' => ['seo_title_suffix' => '| Taigo', 'default_seo_description' => 'Pinturas de Taigo Meireles.'], 'en' => ['default_seo_description' => 'Paintings by Taigo Meireles.']],
            'default_og_media_id' => $image->id,
        ])->assertOk()
            ->assertJsonPath('data.translations.pt-BR.seo_title_suffix', '| Taigo')
            ->assertJsonPath('data.default_og_media_id', $image->id)
            ->assertJsonPath('data.indexable', false);

        $this->assertNotNull($this->fromPanel()->getJson('/api/v1/admin/settings/seo')->json('data.default_og_thumb'));
        // O sufixo ganha o espaço antes ao montar o título da página
        $this->assertStringContainsString('<title>Galeria | Taigo</title>', $this->get('/_shell/pt/galeria')->getContent());
        // A tela SEO não mexe nos textos da tela Site
        $this->assertSame('Taigo Meireles', DB::table('site_setting_translations')->where('locale_code', 'pt-BR')->value('site_name'));

        $this->fromPanel()->putJson('/api/v1/admin/settings/seo', [
            'translations' => ['pt-BR' => ['default_seo_description' => str_repeat('a', 171)]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['translations.pt-BR.default_seo_description']);
    }

    public function test_exige_login(): void
    {
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->fromPanel()->getJson('/api/v1/admin/settings/site')->assertUnauthorized();
    }
}
