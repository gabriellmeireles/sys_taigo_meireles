<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Notifications\AdminInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAdmins;
use Tests\TestCase;

/** Edição de nome e e-mail: na própria conta (Minha conta) e de outro administrador. */
class AdminProfileTest extends TestCase
{
    use InteractsWithAdmins, RefreshDatabase;

    public function test_edita_nome_e_email_de_outro_administrador(): void
    {
        $eu = $this->makeAdmin(['name' => 'Ana']);
        $outro = $this->makeAdmin(['name' => 'Bruno', 'email' => 'bruno@teste.test']);
        $this->actingAs($eu, 'web');

        $this->fromPanel()->patchJson("/api/v1/admin/admins/{$outro->id}", ['name' => '  Bruno Lima ', 'email' => 'Bruno.Lima@Teste.test'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Bruno Lima')
            ->assertJsonPath('data.email', 'bruno.lima@teste.test');

        $this->fromPanel()->patchJson("/api/v1/admin/admins/{$outro->id}", ['email' => $eu->email])
            ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'Já existe um administrador com este e-mail.']);
        $this->fromPanel()->patchJson("/api/v1/admin/admins/{$outro->id}", ['name' => 'B'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }

    public function test_convidado_com_email_trocado_recebe_novo_convite_e_o_antigo_deixa_de_valer(): void
    {
        Notification::fake();
        $this->actingAs($this->makeAdmin(), 'web');
        $resp = $this->fromPanel()->postJson('/api/v1/admin/admins', ['name' => 'Carla', 'email' => 'errado@teste.test'])->assertCreated();
        $carla = Admin::find($resp->json('data.id'));
        $this->assertDatabaseHas('admin_invite_tokens', ['email' => 'errado@teste.test']);

        $this->fromPanel()->patchJson("/api/v1/admin/admins/{$carla->id}", ['email' => 'certo@teste.test'])->assertOk()
            ->assertJsonPath('data.status', 'invited');

        $this->assertDatabaseMissing('admin_invite_tokens', ['email' => 'errado@teste.test']);
        $this->assertDatabaseHas('admin_invite_tokens', ['email' => 'certo@teste.test']);
        Notification::assertSentToTimes($carla->refresh(), AdminInvitationNotification::class, 2);
    }

    public function test_minha_conta_edita_nome_e_email(): void
    {
        $eu = $this->makeAdmin(['name' => 'Ana', 'email' => 'ana@teste.test']);
        $this->makeAdmin(['email' => 'ocupado@teste.test']);
        DB::table('password_reset_tokens')->insert(['email' => 'ana@teste.test', 'token' => 'x', 'created_at' => now()]);
        $this->actingAs($eu, 'web');

        $this->fromPanel()->patchJson('/api/v1/admin/auth/me', ['name' => 'Ana Souza', 'email' => 'ANA.SOUZA@teste.test'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana Souza')
            ->assertJsonPath('data.email', 'ana.souza@teste.test')
            ->assertJsonPath('data.is_current', true);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ana@teste.test']);

        $this->fromPanel()->patchJson('/api/v1/admin/auth/me', ['email' => 'ocupado@teste.test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }
}
