import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput } from '@tm/ui';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { AuthService } from '../../core/auth/auth.service';
import { HasUnsavedChanges } from '../../core/auth/guards';
import { SessionState } from '../../core/auth/session-state';
import { MIN_PASSWORD } from '../auth/set-password-page';

/** Tela 4.21 — Minha conta: nome, e-mail e troca de senha. */
@Component({
  selector: 'adm-account-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiFormField, UiInput],
  templateUrl: './account-page.html',
})
export class AccountPage implements HasUnsavedChanges {
  private readonly auth = inject(AuthService);
  private readonly session = inject(SessionState);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly min = MIN_PASSWORD;

  protected readonly profile = this.fb.group({
    name: [this.session.admin()?.name ?? ''],
    email: [this.session.admin()?.email ?? ''],
  });
  protected readonly savingProfile = signal(false);
  protected readonly profileErrors = signal<Record<string, string>>({});

  protected readonly password = this.fb.group({ current_password: [''], password: [''], password_confirmation: [''] });
  protected readonly savingPassword = signal(false);
  protected readonly passwordErrors = signal<Record<string, string>>({});

  hasUnsavedChanges(): boolean {
    return (this.profile.dirty && !this.savingProfile()) || this.password.dirty;
  }

  protected saveProfile(): void {
    const v = this.profile.getRawValue();
    const local: Record<string, string> = {};
    if (v.name.trim().length < 2) local['name'] = 'O nome precisa de pelo menos 2 letras.';
    if (!/^\S+@\S+\.\S+$/.test(v.email.trim())) local['email'] = 'E-mail inválido.';
    this.profileErrors.set(local);
    if (Object.keys(local).length) return;

    const emailChanged = v.email.trim().toLowerCase() !== this.session.admin()?.email;
    this.savingProfile.set(true);
    this.auth.updateProfile({ name: v.name.trim(), email: v.email.trim() }).subscribe({
      next: (admin) => {
        this.savingProfile.set(false);
        this.profile.reset({ name: admin.name, email: admin.email });
        this.toasts.show(emailChanged
          ? `Dados salvos. Use ${admin.email} para entrar e recuperar a senha a partir de agora.`
          : 'Dados salvos.');
      },
      error: (e) => {
        this.savingProfile.set(false);
        const fe = fieldErrors(e);
        this.profileErrors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
        if (!Object.keys(fe).length) this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected savePassword(): void {
    const v = this.password.getRawValue();
    const local: Record<string, string> = {};
    if (!v.current_password) local['current_password'] = 'Informe a senha atual.';
    if (v.password.length < MIN_PASSWORD) local['password'] = `A nova senha precisa ter pelo menos ${MIN_PASSWORD} caracteres.`;
    if (v.password !== v.password_confirmation) local['password_confirmation'] = 'As senhas não são iguais.';
    this.passwordErrors.set(local);
    if (Object.keys(local).length) return;

    this.savingPassword.set(true);
    this.auth.changePassword(v).subscribe({
      next: () => {
        this.savingPassword.set(false);
        this.password.reset({ current_password: '', password: '', password_confirmation: '' });
        this.toasts.show('Senha alterada. Outros navegadores onde você estava logado foram desconectados.');
      },
      error: (e) => {
        this.savingPassword.set(false);
        const fe = fieldErrors(e);
        this.passwordErrors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
        if (!Object.keys(fe).length) this.toasts.show(errorMessage(e, 'Não foi possível alterar a senha.'), 'error');
      },
    });
  }
}
