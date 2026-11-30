<?php

namespace Tests\Feature;

use App\Domain\Analytics\Aggregator;
use App\Domain\Analytics\TrafficClassifier;
use App\Domain\Catalog\ArtworkWriter;
use App\Models\Artwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Etapa 8: coleta de eventos sem cookies, agregação diária, retenção e Dashboard. */
class AnalyticsTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    private const URL = '/api/v1/public/analytics/events';
    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('analytics:127.0.0.1');
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function send(array $events, string $ua = self::CHROME, string $ip = '203.0.113.7')
    {
        return $this->withHeaders(['User-Agent' => $ua])->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(self::URL, ['events' => $events]);
    }

    private function artwork(): Artwork
    {
        $this->fakeDisks();

        return app(ArtworkWriter::class)->save(null, $this->artworkPayload($this->makeTaxonomies(), [$this->makeImage()->id]));
    }

    public function test_grava_evento_sem_ip_nem_user_agent_e_sem_cookie(): void
    {
        $resp = $this->send([[
            'type' => 'page_view', 'locale' => 'pt-BR', 'path' => '/pt/galeria?serie=ecra',
            'referrer' => 'https://www.google.com.br/search?q=taigo', 'language' => 'pt-BR',
        ]]);

        $resp->assertNoContent();
        $this->assertEmpty($resp->headers->getCookies(), 'o site público não grava cookie');

        $e = DB::table('analytics_events')->sole();
        $this->assertSame('/pt/galeria', $e->path);
        $this->assertSame('gallery', $e->page_key, 'derivado do caminho');
        $this->assertSame('search', $e->channel);
        $this->assertSame('google.com.br', $e->referrer_domain);
        $this->assertSame('pt', $e->browser_language);
        $this->assertSame('desktop', $e->device_type);
        $this->assertSame(32, strlen($e->visitor_day_hash));

        $stored = json_encode((array) $e);
        $this->assertStringNotContainsString('203.0.113.7', $stored);
        $this->assertStringNotContainsString('Chrome', $stored);
    }

    public function test_aceita_corpo_text_plain_do_send_beacon(): void
    {
        $body = json_encode(['events' => [['type' => 'page_view', 'locale' => 'en', 'path' => '/en']]]);

        $this->call('POST', self::URL, [], [], [], ['HTTP_USER_AGENT' => self::IPHONE, 'CONTENT_TYPE' => 'text/plain;charset=UTF-8'], $body)
            ->assertNoContent();

        $this->assertSame('mobile', DB::table('analytics_events')->value('device_type'));
    }

    public function test_robo_e_descartado_e_tipo_invalido_e_recusado(): void
    {
        $this->send([['type' => 'page_view', 'locale' => 'pt-BR']], 'Mozilla/5.0 (compatible; Googlebot/2.1)')->assertNoContent();
        $this->assertDatabaseCount('analytics_events', 0);

        $this->send([['type' => 'contact_submit', 'locale' => 'pt-BR']])->assertUnprocessable();
        $this->send([['type' => 'page_view', 'locale' => 'fr']])->assertUnprocessable();
        $this->send(array_fill(0, 21, ['type' => 'page_view', 'locale' => 'pt-BR']))->assertUnprocessable();
    }

    public function test_mesmo_visitante_no_dia_tem_o_mesmo_hash_e_muda_com_outro_ip(): void
    {
        $this->send([['type' => 'page_view', 'locale' => 'pt-BR'], ['type' => 'page_view', 'locale' => 'pt-BR']]);
        $this->send([['type' => 'page_view', 'locale' => 'pt-BR']], self::CHROME, '198.51.100.20');

        $this->assertSame(2, DB::table('analytics_events')->distinct()->count('visitor_day_hash'));
    }

    public function test_canais_e_aparelhos(): void
    {
        $c = new TrafficClassifier();
        $site = ['localhost', 'taigomeireles.com'];

        $this->assertSame('direct', $c->channel(null, null, null, $site));
        $this->assertSame('internal', $c->channel('taigomeireles.com', null, null, $site));
        $this->assertSame('campaign', $c->channel('instagram.com', 'newsletter', null, $site));
        $this->assertSame('social', $c->channel('l.instagram.com', null, null, $site));
        $this->assertSame('search', $c->channel('duckduckgo.com', null, null, $site));
        $this->assertSame('referral', $c->channel('artsy.net', null, null, $site));
        $this->assertSame('tablet', $c->device('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)'));
        $this->assertSame('tablet', $c->device('Mozilla/5.0 (Linux; Android 14; SM-X710) Safari/537.36'));
        $this->assertSame('mobile', $c->device('Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36'));
        $this->assertTrue($c->isBot(''));
        $this->assertTrue($c->isBot('facebookexternalhit/1.1'));
    }

    public function test_obra_e_cliques_ligados_pelo_slug_e_envio_do_formulario_vira_evento(): void
    {
        $artwork = $this->artwork();
        $this->send([
            ['type' => 'artwork_view', 'locale' => 'pt-BR', 'artwork' => 'odisseu'],
            ['type' => 'whatsapp_click', 'locale' => 'pt-BR', 'artwork' => 'odisseu'],
            ['type' => 'instagram_click', 'locale' => 'pt-BR'],
        ]);
        $this->assertSame(2, DB::table('analytics_events')->where('artwork_id', $artwork->id)->count());

        $this->seed(\Database\Seeders\ContactSettingsSeeder::class);
        \Illuminate\Support\Facades\Mail::fake();
        RateLimiter::clear('contact:127.0.0.1');
        $this->withHeaders(['User-Agent' => self::CHROME])->postJson('/api/v1/public/contact-messages', [
            'name' => 'Maria', 'email' => 'maria@exemplo.com', 'message' => 'Quero saber mais da obra.',
            'locale' => 'pt-BR', 'artwork' => 'odisseu', 'website' => '', 'elapsed_ms' => 8000,
        ])->assertCreated();

        $this->assertDatabaseHas('analytics_events', ['event_type' => 'contact_submit', 'artwork_id' => $artwork->id]);
    }

    public function test_agrega_o_dia_no_fuso_do_site_e_apaga_brutos_vencidos(): void
    {
        $artwork = $this->artwork();
        // 01:30 UTC do dia 10 = 22:30 do dia 9 em São Paulo
        $this->travelTo(CarbonImmutable::parse('2026-11-10 01:30:00 UTC'));
        $this->send([['type' => 'page_view', 'locale' => 'pt-BR', 'referrer' => 'https://instagram.com/']]);
        $this->travelTo(CarbonImmutable::parse('2026-11-10 15:00:00 UTC'));
        $this->send([
            ['type' => 'page_view', 'locale' => 'en', 'referrer' => 'https://www.google.com/'],
            ['type' => 'page_view', 'locale' => 'en', 'referrer' => 'http://localhost/en'],
            ['type' => 'artwork_view', 'locale' => 'en', 'artwork' => 'odisseu'],
            ['type' => 'whatsapp_click', 'locale' => 'en', 'artwork' => 'odisseu'],
        ]);
        $this->send([['type' => 'page_view', 'locale' => 'en']], self::IPHONE, '198.51.100.20');

        $this->travelTo(CarbonImmutable::parse('2026-11-12 12:00:00 UTC'));
        $this->artisan('analytics:aggregate')->assertSuccessful();

        $day9 = DB::table('analytics_daily_totals')->where('day', '2026-11-09')->sole();
        $this->assertSame(1, (int) $day9->page_views);
        $day10 = DB::table('analytics_daily_totals')->where('day', '2026-11-10')->sole();
        $this->assertSame(3, (int) $day10->page_views);
        $this->assertSame(2, (int) $day10->unique_visitors);
        $this->assertSame(1, (int) $day10->whatsapp_clicks);

        $this->assertDatabaseHas('analytics_daily_artworks', ['day' => '2026-11-10', 'artwork_id' => $artwork->id, 'views' => 1, 'whatsapp_clicks' => 1]);
        $channels = DB::table('analytics_daily_dimensions')->where('day', '2026-11-10')->where('dimension', 'channel')
            ->pluck('page_views', 'dimension_value')->map(fn ($v) => (int) $v)->all();
        $this->assertSame(['direct' => 1, 'search' => 1], collect($channels)->sortKeys()->all(), 'navegação interna não conta como origem');
        $this->assertDatabaseHas('analytics_daily_dimensions', ['day' => '2026-11-10', 'dimension' => 'device', 'dimension_value' => 'mobile', 'page_views' => 1]);

        // Rodar de novo não duplica
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->assertSame(2, DB::table('analytics_daily_totals')->count());

        // Depois de 90 dias os brutos somem, os agregados ficam
        $this->travelTo(CarbonImmutable::parse('2027-02-20 12:00:00 UTC'));
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->assertDatabaseCount('analytics_events', 0);
        $this->assertSame(2, DB::table('analytics_daily_totals')->count());
    }

    public function test_dashboard_soma_agregados_com_hoje_ao_vivo_e_compara_com_periodo_anterior(): void
    {
        $artwork = $this->artwork();
        DB::table('analytics_daily_totals')->insert([
            ['day' => '2026-11-25', 'page_views' => 10, 'unique_visitors' => 4, 'whatsapp_clicks' => 1, 'contact_messages' => 0],
            ['day' => '2026-11-28', 'page_views' => 20, 'unique_visitors' => 6, 'whatsapp_clicks' => 2, 'contact_messages' => 1],
            ['day' => '2026-11-20', 'page_views' => 5, 'unique_visitors' => 5, 'whatsapp_clicks' => 0, 'contact_messages' => 0],
        ]);
        DB::table('analytics_daily_artworks')->insert(['day' => '2026-11-28', 'artwork_id' => $artwork->id, 'views' => 7, 'unique_visitors' => 3, 'whatsapp_clicks' => 2]);
        DB::table('analytics_daily_dimensions')->insert(['day' => '2026-11-28', 'dimension' => 'country', 'dimension_value' => 'BR', 'page_views' => 20, 'unique_visitors' => 6]);

        // Hoje (30/11, 10h em São Paulo): 2 acessos ainda não consolidados
        $this->travelTo(CarbonImmutable::parse('2026-11-30 13:00:00 UTC'));
        $this->send([['type' => 'page_view', 'locale' => 'pt-BR'], ['type' => 'page_view', 'locale' => 'pt-BR']]);

        $this->actingAs($this->makeAdmin(), 'web');
        $resp = $this->fromPanel()->getJson('/api/v1/admin/dashboard?from=2026-11-24&to=2026-11-30')->assertOk();

        $resp->assertJsonPath('data.period.days', 7)
            ->assertJsonPath('data.period.previous_from', '2026-11-17')
            ->assertJsonPath('data.period.granularity', 'day')
            ->assertJsonPath('data.kpis.page_views.value', 32)
            ->assertJsonPath('data.kpis.page_views.previous', 5)
            ->assertJsonPath('data.kpis.unique_visitors.value', 11)
            ->assertJsonPath('data.kpis.whatsapp_clicks.value', 3)
            ->assertJsonPath('data.kpis.contact_messages.value', 1)
            ->assertJsonPath('data.series.6.key', '2026-11-30')
            ->assertJsonPath('data.series.6.page_views', 2)
            ->assertJsonPath('data.top_artworks.0.title', 'Odisseu')
            ->assertJsonPath('data.contact_by_artwork.0.whatsapp', 2)
            ->assertJsonPath('data.dimensions.country.0.value', 'BR');
        $this->assertCount(7, $resp->json('data.series'));

        // "Hoje": série por hora
        $today = $this->fromPanel()->getJson('/api/v1/admin/dashboard?from=2026-11-30&to=2026-11-30')->assertOk();
        $today->assertJsonPath('data.period.granularity', 'hour')
            ->assertJsonPath('data.series.10.page_views', 2)
            ->assertJsonPath('data.series.10.unique_visitors', 1);
        $this->assertCount(24, $today->json('data.series'));
    }

    public function test_dashboard_exige_login_e_valida_periodo(): void
    {
        $this->fromPanel()->getJson('/api/v1/admin/dashboard')->assertUnauthorized();

        $this->actingAs($this->makeAdmin(), 'web');
        $this->fromPanel()->getJson('/api/v1/admin/dashboard?from=2026-11-10&to=2026-11-01')->assertUnprocessable();
        $this->fromPanel()->getJson('/api/v1/admin/dashboard?from=2024-01-01&to=2026-11-01')->assertUnprocessable();
        $this->fromPanel()->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.period.days', 7);
    }

    public function test_geoip_sem_arquivo_ou_com_ip_privado_fica_desconhecido(): void
    {
        $missing = new \App\Domain\Analytics\MmdbGeoIp('/nao/existe.mmdb');
        $this->assertNull($missing->country('8.8.8.8'));
        $this->assertNull($missing->country('192.168.0.10'));
        $this->assertNull($missing->country('não é ip'));
    }

    public function test_aggregator_ignora_dia_sem_eventos(): void
    {
        app(Aggregator::class)->store(CarbonImmutable::parse('2026-11-01'));
        $this->assertDatabaseCount('analytics_daily_totals', 0);
    }
}
