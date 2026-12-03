<?php

namespace App\Console\Commands;

use App\Domain\Admins\AdminAccounts;
use App\Models\Admin;
use App\Notifications\AdminInvitationNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

/**
 * Primeiro administrador num servidor novo (produção não usa o DevAdminSeeder).
 * Cria a conta e envia o convite por e-mail, como a tela Administradores.
 * Com --link, mostra o link de definir senha na tela (quando o e-mail ainda não está configurado).
 */
class InviteAdmin extends Command
{
    protected $signature = 'admin:invite {email} {name} {--link : mostra o link de convite em vez de só enviar o e-mail}';

    protected $description = 'Cria um administrador e envia o convite para definir a senha';

    public function handle(AdminAccounts $accounts): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));

        $v = Validator::make(compact('email', 'name'), [
            'email' => ['required', 'email', 'max:191', 'unique:admins,email'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ], ['email.unique' => 'Já existe um administrador com este e-mail.']);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($this->option('link')) {
            $admin = Admin::create(['name' => $name, 'email' => $email, 'is_active' => true]);
            $token = Password::broker('invites')->createToken($admin);
            $this->info('Administrador criado. Link para definir a senha (vale por '.intdiv((int) config('auth.passwords.invites.expire'), 60).' h):');
            $this->line((new AdminInvitationNotification($token))->url($admin));

            return self::SUCCESS;
        }

        $accounts->invite($name, $email);
        $this->info("Convite enviado para {$email}.");

        return self::SUCCESS;
    }
}
