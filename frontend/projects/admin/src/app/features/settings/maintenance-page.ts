import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALE_LABELS, Locale } from '../../core/api/models';
import { MaintenanceSettings, SettingsApi } from '../../core/api/settings.api';
import { HasUnsavedChanges } from '../../core/auth/guards';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];

/**
 * Ajustes → Manutenção. Ligada, o site mostra só o logo e a mensagem; o painel continua
 * funcionando. Vale na hora (sem cache) para quem abrir ou recarregar o site.
 */
@Component({
  selector: 'adm-maintenance-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiFormField, UiInput, UiSkeleton, UiState],
  templateUrl: './maintenance-page.html',
})
export class MaintenancePage implements HasUnsavedChanges {
  private readonly api = inject(SettingsApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly loaded = signal(false);
  protected readonly loadError = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly renewing = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  /** Estado salvo (o aviso do topo reflete o que está no ar, não o formulário). */
  protected readonly saved = signal<MaintenanceSettings | null>(null);

  protected readonly form = this.fb.group({
    enabled: [false],
    messages: this.fb.group({ 'pt-BR': [''], en: [''], es: [''] }),
  });

  constructor() {
    this.load();
  }

  hasUnsavedChanges(): boolean {
    return this.form.dirty && !this.saving();
  }

  protected load(): void {
    this.loadError.set(null);
    this.api.maintenance().subscribe({
      next: (m) => {
        this.patch(m);
        this.loaded.set(true);
      },
      error: (e) => this.loadError.set(errorMessage(e, 'Não foi possível carregar a manutenção.')),
    });
  }

  protected save(): void {
    const v = this.form.getRawValue();
    if (v.enabled && !this.saved()?.enabled
      && !confirm('Ligar a manutenção? O site deixa de mostrar o conteúdo para os visitantes até você desligar.')) {
      return;
    }
    this.saving.set(true);
    this.errors.set({});
    this.api.saveMaintenance({ enabled: v.enabled, messages: v.messages as Record<Locale, string> }).subscribe({
      next: (m) => {
        this.saving.set(false);
        this.patch(m);
        this.toasts.show(m.enabled ? 'Manutenção ligada. O site mostra a mensagem agora.' : 'Manutenção desligada. O site voltou ao normal.');
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, msgs]) => [k, msgs[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected renew(): void {
    if (!confirm('Gerar um novo endereço de pré-visualização? O endereço atual deixa de funcionar.')) return;
    this.renewing.set(true);
    this.api.renewMaintenanceToken().subscribe({
      next: (m) => {
        this.renewing.set(false);
        this.saved.set(m);
        this.toasts.show('Novo endereço de pré-visualização gerado.');
      },
      error: (e) => {
        this.renewing.set(false);
        this.toasts.show(errorMessage(e, 'Não foi possível gerar o endereço.'), 'error');
      },
    });
  }

  protected async copy(url: string): Promise<void> {
    try {
      await navigator.clipboard.writeText(url);
      this.toasts.show('Endereço copiado.');
    } catch {
      this.toasts.show('Não foi possível copiar. Selecione o endereço e copie à mão.', 'error');
    }
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }

  private patch(m: MaintenanceSettings): void {
    this.saved.set(m);
    this.form.reset({
      enabled: m.enabled,
      messages: { 'pt-BR': m.messages['pt-BR'] ?? '', en: m.messages.en ?? '', es: m.messages.es ?? '' },
    });
  }
}
