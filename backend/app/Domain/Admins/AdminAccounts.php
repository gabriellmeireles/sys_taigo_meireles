<?php

namespace App\Domain\Admins;

use App\Models\Admin;
use App\Notifications\AdminInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Regras de gestão de administradores (todos com as mesmas permissões):
 *  - ninguém desativa ou exclui a própria conta;
 *  - sempre resta pelo menos um administrador que consegue entrar;
 *  - novo administrador recebe convite por e-mail para definir a senha.
 */
class AdminAccounts
{
    public function invite(string $name, string $email, ?Admin $invitedBy = null): Admin
    {
        $admin = Admin::create([
            'name' => $name,
            'email' => mb_strtolower($email),
            'is_active' => true,
        ]);

        $this->sendInvitation($admin, $invitedBy);

        return $admin;
    }

    /**
     * Nome e e-mail (da própria conta ou de outro administrador). Ao trocar o e-mail, links
     * de senha/convite enviados ao endereço antigo deixam de valer; quem ainda não aceitou
     * o convite recebe um novo no endereço novo.
     */
    /** Validação de nome/e-mail usada em "Minha conta" e na edição de outro administrador. */
    public static function profileRules(Admin $admin): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:191', \Illuminate\Validation\Rule::unique('admins', 'email')->ignore($admin->id)],
        ];
    }

    public static function profileMessages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'name.min' => 'O nome precisa de pelo menos 2 letras.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.unique' => 'Já existe um administrador com este e-mail.',
        ];
    }

    public function updateProfile(Admin $admin, array $data, ?Admin $actor = null): Admin
    {
        $oldEmail = $admin->email;
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower(trim($data['email']));
        }
        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        $admin->fill(array_intersect_key($data, array_flip(['name', 'email'])))->save();

        if ($admin->email !== $oldEmail) {
            DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            DB::table('admin_invite_tokens')->where('email', $oldEmail)->delete();
            if ($admin->isInvited()) {
                $this->sendInvitation($admin, $actor);
            }
        }

        return $admin;
    }

    public function sendInvitation(Admin $admin, ?Admin $invitedBy = null): void
    {
        if (! $admin->isInvited()) {
            throw ValidationException::withMessages([
                'admin' => 'Este administrador já definiu a senha.',
            ]);
        }

        $token = Password::broker('invites')->createToken($admin);
        $admin->notify(new AdminInvitationNotification($token, $invitedBy?->name));
    }

    public function setActive(Admin $admin, bool $active, Admin $actor): Admin
    {
        if (! $active) {
            $this->guardRemoval($admin, $actor, 'desativar');
        }

        $admin->forceFill(['is_active' => $active])->save();

        if (! $active) {
            $admin->endSessions();
        }

        return $admin;
    }

    public function delete(Admin $admin, Admin $actor): void
    {
        $this->guardRemoval($admin, $actor, 'excluir');

        DB::transaction(function () use ($admin) {
            $admin->endSessions();
            DB::table('password_reset_tokens')->where('email', $admin->email)->delete();
            DB::table('admin_invite_tokens')->where('email', $admin->email)->delete();
            $admin->delete();
        });
    }

    private function guardRemoval(Admin $admin, Admin $actor, string $verb): void
    {
        if ($admin->is($actor)) {
            throw ValidationException::withMessages([
                'admin' => "Você não pode {$verb} a sua própria conta.",
            ]);
        }

        $othersUsable = Admin::usable()->whereKeyNot($admin->getKey())->count();

        if ($othersUsable === 0) {
            throw ValidationException::withMessages([
                'admin' => "Não é possível {$verb} o último administrador ativo.",
            ]);
        }
    }
}
