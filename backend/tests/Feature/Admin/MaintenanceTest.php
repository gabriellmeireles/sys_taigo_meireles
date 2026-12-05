<?php

namespace Tests\Feature\Admin;

use Database\Seeders\ContactSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAdmins;
use Tests\TestCase;

/** Ajustes → Manutenção: liga pelo painel, o site recebe o estado sem cache e o HTML vira 503. */
class MaintenanceTest extends TestCase
{
    use InteractsWithAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContactSettingsSeeder::class);
    }

    private function enable(array $messages = []): array
    {
        $this->actingAs($this->makeAdmin(), 'web');

        return $this->fromPanel()->putJson('/api/v1/admin/settings/maintenance', [
            'enabled' => true,
            'messages' => $messages + ['pt-BR' => 'Voltamos dia 10.', 'en' => '', 'es' => null],
        ])->assertOk()->json('data');
    }

    public function test_desligada_por_padrao(): void
    {
        $this->getJson('/api/v1/public/maintenance')->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/_shell/pt')->assertOk();
    }

    public function test_painel_liga_e_site_mostra_mensagem_com_padrao_no_idioma_vazio(): void
    {
        $data = $this->enable();

        $this->assertTrue($data['enabled']);
        $this->assertSame('Voltamos dia 10.', $data['messages']['pt-BR']);
        $this->assertNull($data['messages']['en']);
        $this->assertStringContainsString('/?preview=', $data['preview_url']);

        $this->getJson('/api/v1/public/maintenance')->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.messages.pt-BR', 'Voltamos dia 10.')
            ->assertJsonPath('data.messages.en', 'The website is under maintenance. We will be back soon.');

        $this->get('/_shell/pt')->assertStatus(503)->assertHeader('Retry-After', '3600');
    }

    public function test_codigo_de_previsualizacao_libera_e_pode_ser_trocado(): void
    {
        $token = explode('preview=', $this->enable()['preview_url'])[1];

        $this->getJson('/api/v1/public/maintenance?preview='.$token)->assertJsonPath('data.enabled', false);
        $this->getJson('/api/v1/public/maintenance?preview=errado')->assertJsonPath('data.enabled', true);

        $novo = $this->fromPanel()->postJson('/api/v1/admin/settings/maintenance/token')->assertOk()->json('data.preview_url');
        $this->assertNotSame($token, explode('preview=', $novo)[1]);
        $this->getJson('/api/v1/public/maintenance?preview='.$token)->assertJsonPath('data.enabled', true);
    }

    public function test_desligar_volta_ao_normal_e_mantem_a_mensagem(): void
    {
        $this->enable();
        $this->fromPanel()->putJson('/api/v1/admin/settings/maintenance', ['enabled' => false])->assertOk()
            ->assertJsonPath('data.messages.pt-BR', 'Voltamos dia 10.');

        $this->getJson('/api/v1/public/maintenance')->assertJsonPath('data.enabled', false);
        $this->get('/_shell/pt')->assertOk();
    }

    public function test_so_administrador_altera(): void
    {
        $this->fromPanel()->putJson('/api/v1/admin/settings/maintenance', ['enabled' => true])->assertUnauthorized();
        $this->assertSame(0, (int) DB::table('site_settings')->where('id', 1)->value('maintenance_enabled'));
    }

    public function test_mensagem_longa_demais_e_recusada(): void
    {
        $this->actingAs($this->makeAdmin(), 'web');
        $this->fromPanel()->putJson('/api/v1/admin/settings/maintenance', [
            'enabled' => true, 'messages' => ['pt-BR' => str_repeat('a', 501)],
        ])->assertUnprocessable()->assertJsonValidationErrors('messages.pt-BR');
    }
}
