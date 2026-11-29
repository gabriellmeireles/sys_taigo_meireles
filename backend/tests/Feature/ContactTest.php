<?php

namespace Tests\Feature;

use App\Domain\Catalog\ArtworkWriter;
use App\Mail\ContactAutoReplyMail;
use App\Mail\ContactNotificationMail;
use App\Models\ContactMessage;
use Database\Seeders\ContactSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Etapa 6: formulário de contato, e-mails, caixa de entrada, configurações e retenção. */
class ContactTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    private const URL = '/api/v1/public/contact-messages';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContactSettingsSeeder::class);
        Mail::fake();
        RateLimiter::clear('contact:127.0.0.1');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Maria Souza',
            'email' => 'Maria@Exemplo.com',
            'phone' => '+55 11 99999-0000',
            'message' => 'Olá, gostaria de saber mais sobre a obra.',
            'locale' => 'en',
            'source_path' => '/en/contact',
            'website' => '',
            'elapsed_ms' => 8000,
        ], $overrides);
    }

    public function test_envio_grava_e_manda_notificacao_e_confirmacao_no_idioma(): void
    {
        $this->postJson(self::URL, $this->payload())->assertCreated()->assertJsonPath('data.received', true);

        $m = ContactMessage::sole();
        $this->assertSame('maria@exemplo.com', $m->email);
        $this->assertSame('en', $m->locale_code);
        $this->assertFalse($m->is_read);
        $this->assertSame('sent', $m->notification_status);
        $this->assertSame('sent', $m->auto_reply_status);

        Mail::assertSent(ContactNotificationMail::class, fn ($mail) => $mail->hasTo('contato@taigomeireles.com')
            && $mail->hasReplyTo('maria@exemplo.com'));
        Mail::assertSent(ContactAutoReplyMail::class, fn ($mail) => $mail->hasTo('maria@exemplo.com')
            && $mail->subjectLine === 'We received your message'
            && str_contains($mail->bodyText, 'Hello, Maria Souza.'));
    }

    public function test_envio_a_partir_do_site_nao_exige_sessao_nem_csrf_e_nao_cria_cookies(): void
    {
        $resp = $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/pt/contato'])
            ->postJson(self::URL, $this->payload())
            ->assertCreated();

        $this->assertEmpty($resp->headers->getCookies());
        $this->assertSame(1, ContactMessage::count());
    }

    public function test_consulta_sobre_uma_obra_guarda_a_obra(): void
    {
        Mail::fake();
        $this->fakeDisks();
        $tax = $this->makeTaxonomies();
        $artwork = app(ArtworkWriter::class)->save(null, $this->artworkPayload($tax, [$this->makeImage()->id]));

        $this->postJson(self::URL, $this->payload(['artwork' => 'odisseu', 'locale' => 'pt-BR']))->assertCreated();

        $this->assertSame($artwork->id, ContactMessage::sole()->artwork_id);
        Mail::assertSent(ContactNotificationMail::class, fn ($mail) => str_contains($mail->envelope()->subject, 'Odisseu'));
    }

    public function test_validacao_dos_campos(): void
    {
        $this->postJson(self::URL, $this->payload(['name' => 'A', 'email' => 'nao-e-email', 'message' => 'curta', 'phone' => '12']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'message', 'phone']);
        $this->assertSame(0, ContactMessage::count());
    }

    public function test_robo_recebe_sucesso_mas_nada_e_gravado(): void
    {
        $this->postJson(self::URL, $this->payload(['website' => 'http://spam.test']))->assertCreated();
        $this->postJson(self::URL, $this->payload(['elapsed_ms' => 900]))->assertCreated();
        $this->postJson(self::URL, collect($this->payload())->except('elapsed_ms')->all())->assertCreated();

        $this->assertSame(0, ContactMessage::count());
        Mail::assertNothingSent();
    }

    public function test_limite_de_envios_por_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, $this->payload())->assertCreated();
        }
        $this->postJson(self::URL, $this->payload())->assertStatus(429);
    }

    public function test_confirmacao_desligada_no_idioma(): void
    {
        DB::table('auto_reply_templates')->where('locale_code', 'es')->update(['is_enabled' => false]);

        $this->postJson(self::URL, $this->payload(['locale' => 'es']))->assertCreated();

        $this->assertSame('disabled', ContactMessage::sole()->auto_reply_status);
        Mail::assertNotSent(ContactAutoReplyMail::class);
        Mail::assertSent(ContactNotificationMail::class);
    }

    public function test_falha_no_envio_fica_registrada_e_pode_ser_reenviada(): void
    {
        DB::table('contact_settings')->where('id', 1)->update(['recipient_email' => '']);
        $this->postJson(self::URL, $this->payload())->assertCreated();
        $m = ContactMessage::sole();
        $this->assertSame('failed', $m->notification_status);
        $this->assertStringContainsString('destinatário', $m->last_mail_error);

        DB::table('contact_settings')->where('id', 1)->update(['recipient_email' => 'novo@taigomeireles.com']);
        $this->actingAs($this->makeAdmin(), 'web');
        $this->fromPanel()->postJson("/api/v1/admin/messages/{$m->id}/resend")->assertOk()
            ->assertJsonPath('data.notification_status', 'sent')
            ->assertJsonPath('data.last_mail_error', null);
        Mail::assertSent(ContactNotificationMail::class, fn ($mail) => $mail->hasTo('novo@taigomeireles.com'));
    }

    public function test_caixa_de_entrada_lista_filtra_abre_e_marca(): void
    {
        $this->postJson(self::URL, $this->payload(['name' => 'Maria Souza']))->assertCreated();
        $this->postJson(self::URL, $this->payload(['name' => 'John Smith', 'message' => 'Hello, I saw your work at the fair.']))->assertCreated();
        [$maria, $john] = ContactMessage::orderBy('id')->get();

        $this->actingAs($this->makeAdmin(), 'web');
        $this->fromPanel()->getJson('/api/v1/admin/messages/unread-count')->assertJsonPath('data.unread', 2);
        $this->fromPanel()->getJson('/api/v1/admin/messages?q=fair')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'John Smith');

        // Abrir marca como lida
        $this->fromPanel()->getJson("/api/v1/admin/messages/{$maria->id}")->assertOk()
            ->assertJsonPath('data.is_read', true)->assertJsonPath('data.phone', '+55 11 99999-0000');
        $this->fromPanel()->getJson('/api/v1/admin/messages?status=unread')->assertJsonCount(1, 'data');

        $this->fromPanel()->patchJson("/api/v1/admin/messages/{$maria->id}", ['is_read' => false])->assertJsonPath('data.is_read', false);
        $this->fromPanel()->patchJson('/api/v1/admin/messages/bulk', ['ids' => [$maria->id, $john->id], 'action' => 'read'])
            ->assertJsonPath('data.affected', 2);
        $this->fromPanel()->getJson('/api/v1/admin/messages/unread-count')->assertJsonPath('data.unread', 0);

        $this->fromPanel()->deleteJson("/api/v1/admin/messages/{$john->id}")->assertNoContent();
        $this->fromPanel()->patchJson('/api/v1/admin/messages/bulk', ['ids' => [$maria->id], 'action' => 'delete'])->assertOk();
        $this->assertSame(0, ContactMessage::count());
    }

    public function test_caixa_de_entrada_exige_login(): void
    {
        $this->fromPanel()->getJson('/api/v1/admin/messages')->assertUnauthorized();
    }

    public function test_configuracoes_de_contato_normalizam_e_validam(): void
    {
        $this->actingAs($this->makeAdmin(), 'web');

        $this->fromPanel()->putJson('/api/v1/admin/settings/contact', [
            'recipient_email' => 'ateliê-invalido',
            'whatsapp_number' => '123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['recipient_email', 'whatsapp_number']);

        $this->fromPanel()->putJson('/api/v1/admin/settings/contact', [
            'recipient_email' => 'contato@taigomeireles.com',
            'whatsapp_number' => '+55 (11) 98888-7777',
            'instagram_username' => '@taigomeireles',
            'messages' => ['en' => ['whatsapp_artwork_message' => 'About "{titulo}" ({ano}): {url}', 'instagram_copy_text' => '']],
        ])->assertOk()
            ->assertJsonPath('data.whatsapp_number', '5511988887777')
            ->assertJsonPath('data.instagram_username', 'taigomeireles')
            ->assertJsonPath('data.messages.en.whatsapp_artwork_message', 'About "{titulo}" ({ano}): {url}')
            ->assertJsonPath('data.messages.en.instagram_copy_text', null);

        // O site público recebe os canais novos, mas nunca o destinatário
        $site = $this->getJson('/api/v1/public/site')->assertJsonPath('data.contact.whatsapp_number', '5511988887777');
        $this->assertStringNotContainsString('recipient_email', $site->getContent());
    }

    public function test_respostas_automaticas_editar_e_testar(): void
    {
        $admin = $this->makeAdmin(['email' => 'eu@teste.test', 'name' => 'Gabriel']);
        $this->actingAs($admin, 'web');

        $this->fromPanel()->getJson('/api/v1/admin/settings/auto-replies')->assertOk()
            ->assertJsonPath('data.templates.es.subject', 'Recibimos tu mensaje');

        $this->fromPanel()->putJson('/api/v1/admin/settings/auto-replies/en', [
            'is_enabled' => true, 'subject' => 'Thanks, {nome}', 'body' => "Hi {nome}!\n\nYou wrote: {mensagem}\n{site}",
        ])->assertOk()->assertJsonPath('data.templates.en.subject', 'Thanks, {nome}');

        $this->fromPanel()->postJson('/api/v1/admin/settings/auto-replies/en/test')->assertOk()
            ->assertJsonPath('data.sent_to', 'eu@teste.test');
        Mail::assertSent(ContactAutoReplyMail::class, fn ($mail) => $mail->hasTo('eu@teste.test')
            && $mail->subjectLine === '[Teste] Thanks, Gabriel'
            && str_contains($mail->bodyText, 'http://localhost:4200'));

        $this->fromPanel()->postJson('/api/v1/admin/settings/contact/test-email')->assertOk()
            ->assertJsonPath('data.sent_to', 'contato@taigomeireles.com');
    }

    public function test_tarefa_diaria_apaga_mensagens_mais_antigas_que_a_retencao(): void
    {
        $old = ContactMessage::create(['name' => 'Antiga', 'email' => 'a@a.test', 'message' => 'mensagem antiga', 'locale_code' => 'pt-BR']);
        $old->forceFill(['created_at' => now()->subDays(731)])->save();
        ContactMessage::create(['name' => 'Recente', 'email' => 'b@b.test', 'message' => 'mensagem recente', 'locale_code' => 'pt-BR']);

        $this->artisan('contact:prune')->expectsOutputToContain('1 mensagem(ns) excluída(s).')->assertSuccessful();
        $this->assertSame(['Recente'], ContactMessage::pluck('name')->all());

        // Sem retenção configurada: mantém tudo
        DB::table('site_settings')->update(['message_retention_days' => null]);
        $old = ContactMessage::create(['name' => 'Antiga', 'email' => 'a@a.test', 'message' => 'mensagem antiga', 'locale_code' => 'pt-BR']);
        $old->forceFill(['created_at' => now()->subYears(5)])->save();
        $this->artisan('contact:prune')->assertSuccessful();
        $this->assertSame(2, ContactMessage::count());
    }
}
