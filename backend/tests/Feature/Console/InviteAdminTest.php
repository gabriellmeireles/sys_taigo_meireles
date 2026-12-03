<?php

namespace Tests\Feature\Console;

use App\Models\Admin;
use App\Notifications\AdminInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Primeiro administrador num servidor novo (etapa 10). */
class InviteAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_cria_e_envia_o_convite(): void
    {
        Notification::fake();

        $this->artisan('admin:invite', ['email' => 'Taigo@Exemplo.com', 'name' => 'Taigo'])
            ->expectsOutputToContain('Convite enviado para taigo@exemplo.com.')
            ->assertSuccessful();

        $admin = Admin::sole();
        $this->assertTrue($admin->isInvited());
        Notification::assertSentTo($admin, AdminInvitationNotification::class);
    }

    public function test_com_link_mostra_o_endereco_de_definir_senha(): void
    {
        Notification::fake();

        $this->artisan('admin:invite', ['email' => 'a@exemplo.com', 'name' => 'Ana', '--link' => true])
            ->expectsOutputToContain('http://localhost:4201/definir-senha?token=')
            ->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_recusa_email_repetido_ou_invalido(): void
    {
        Notification::fake();
        $this->artisan('admin:invite', ['email' => 'a@exemplo.com', 'name' => 'Ana'])->assertSuccessful();

        $this->artisan('admin:invite', ['email' => 'a@exemplo.com', 'name' => 'Outra'])
            ->expectsOutputToContain('Já existe um administrador com este e-mail.')
            ->assertFailed();
        $this->artisan('admin:invite', ['email' => 'nao-e-email', 'name' => 'X'])->assertFailed();
        $this->assertSame(1, Admin::count());
    }
}
