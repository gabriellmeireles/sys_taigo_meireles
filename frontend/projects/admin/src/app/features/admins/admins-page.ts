import { ChangeDetectionStrategy, Component, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { AdminAccount, AdminsApi } from '../../core/api/admins.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';

const STATUS: Record<AdminAccount['status'], { symbol: string; label: string }> = {
  active: { symbol: '●', label: 'Ativo' },
  invited: { symbol: '◌', label: 'Convite pendente' },
  inactive: { symbol: '○', label: 'Desativado' },
};

/**
 * Tela 4.20 — Administradores: convidar (nome + e-mail → link para definir a senha),
 * editar nome e e-mail, reenviar convite, desativar/reativar e excluir. Todos têm as mesmas
 * permissões. A própria conta é editada em "Minha conta".
 * A API bloqueia desativar/excluir a si mesmo e o último administrador ativo.
 */
@Component({
  selector: 'adm-admins-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState],
  templateUrl: './admins-page.html',
})
export class AdminsPage {
  private readonly api = inject(AdminsApi);
  private readonly toasts = inject(ToastService);

  protected readonly admins = signal<AdminAccount[] | null>(null);
  protected readonly loadError = signal<string | null>(null);
  /** Formulário aberto: convite ('new') ou edição de um administrador. */
  protected readonly editing = signal<AdminAccount | 'new' | null>(null);
  protected readonly sending = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly busyId = signal<number | null>(null);
  protected readonly toDelete = signal<AdminAccount | null>(null);
  protected readonly toDeactivate = signal<AdminAccount | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    email: ['', [Validators.required, Validators.email]],
  });
  private readonly formEl = viewChild<ElementRef<HTMLElement>>('inviteForm');

  constructor() {
    this.load();
  }

  protected status(a: AdminAccount) {
    return STATUS[a.status];
  }

  protected lastLogin(a: AdminAccount): string {
    if (!a.last_login_at) return a.status === 'invited' ? 'Ainda não entrou' : '—';
    return new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Sao_Paulo' })
      .format(new Date(a.last_login_at));
  }

  protected load(): void {
    this.loadError.set(null);
    this.api.list().subscribe({
      next: (list) => this.admins.set(list),
      error: (e) => this.loadError.set(errorMessage(e, 'Não foi possível carregar os administradores.')),
    });
  }

  protected startInvite(): void {
    this.openForm('new', { name: '', email: '' });
  }

  protected startEdit(a: AdminAccount): void {
    this.openForm(a, { name: a.name, email: a.email });
  }

  private openForm(target: AdminAccount | 'new', values: { name: string; email: string }): void {
    this.form.reset(values);
    this.errors.set({});
    this.editing.set(target);
    setTimeout(() => {
      const el = this.formEl()?.nativeElement;
      el?.scrollIntoView({ block: 'nearest' });
      el?.querySelector('input')?.focus();
    });
  }

  protected submit(): void {
    const target = this.editing();
    const { name, email } = this.form.getRawValue();
    const local: Record<string, string> = {};
    if (name.trim().length < 2) local['name'] = 'Informe o nome (mínimo 2 letras).';
    if (this.form.controls.email.invalid) local['email'] = 'Informe um e-mail válido.';
    this.errors.set(local);
    if (Object.keys(local).length || !target) return;

    this.sending.set(true);
    const request = target === 'new'
      ? this.api.invite(name.trim(), email.trim())
      : this.api.update(target.id, { name: name.trim(), email: email.trim() });
    request.subscribe({
      next: (admin) => {
        this.sending.set(false);
        this.editing.set(null);
        if (target === 'new') {
          this.admins.update((list) => [...(list ?? []), admin].sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')));
          this.toasts.show(`Convite enviado para ${admin.email}.`, 'success');
        } else {
          this.replace(admin);
          const emailChanged = admin.email !== target.email;
          this.toasts.show(emailChanged && admin.status === 'invited'
            ? `Dados salvos. Um convite novo foi enviado para ${admin.email}.`
            : `Dados de ${admin.name} salvos.`, 'success');
        }
      },
      error: (e) => {
        this.sending.set(false);
        const f = fieldErrors(e);
        this.errors.set({ name: f['name']?.[0] ?? '', email: f['email']?.[0] ?? '' });
        if (!f['name'] && !f['email']) this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected resend(a: AdminAccount): void {
    this.busyId.set(a.id);
    this.api.resendInvite(a.id).subscribe({
      next: () => {
        this.busyId.set(null);
        this.toasts.show(`Convite reenviado para ${a.email}.`, 'success');
      },
      error: (e) => {
        this.busyId.set(null);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected setActive(a: AdminAccount, active: boolean): void {
    this.busyId.set(a.id);
    this.api.update(a.id, { is_active: active }).subscribe({
      next: (updated) => {
        this.busyId.set(null);
        this.toDeactivate.set(null);
        this.replace(updated);
        this.toasts.show(active ? `${a.name} foi reativado.` : `${a.name} foi desativado e não consegue mais entrar.`, 'success');
      },
      error: (e) => {
        this.busyId.set(null);
        this.toDeactivate.set(null);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected confirmDelete(): void {
    const a = this.toDelete();
    if (!a) return;
    this.busyId.set(a.id);
    this.api.remove(a.id).subscribe({
      next: () => {
        this.busyId.set(null);
        this.toDelete.set(null);
        this.admins.update((list) => (list ?? []).filter((x) => x.id !== a.id));
        this.toasts.show(`${a.name} foi excluído.`, 'success');
      },
      error: (e) => {
        this.busyId.set(null);
        this.toDelete.set(null);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  private replace(updated: AdminAccount): void {
    this.admins.update((list) => (list ?? []).map((x) => (x.id === updated.id ? updated : x)));
  }
}
