import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { AutoReplies, ContactApi } from '../../core/api/contact.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALE_LABELS, Locale } from '../../core/api/models';
import { SessionState } from '../../core/auth/session-state';
import { SITE_URL } from '../../core/api/api-config';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];

/**
 * Tela 4.17 — Respostas automáticas: confirmação enviada ao visitante, por idioma.
 * Texto editado à mão (sem tradução automática). Variáveis {nome}, {mensagem}, {site}.
 */
@Component({
  selector: 'adm-auto-replies-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiFormField, UiInput, UiSkeleton, UiState],
  templateUrl: './auto-replies-page.html',
})
export class AutoRepliesPage {
  private readonly api = inject(ContactApi);
  private readonly toasts = inject(ToastService);
  private readonly session = inject(SessionState);
  private readonly siteUrl = inject(SITE_URL);

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly data = signal<AutoReplies | null>(null);
  protected readonly loadError = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly testing = signal(false);
  protected readonly errors = signal<Record<string, string>>({});

  protected readonly form = inject(FormBuilder).nonNullable.group({
    is_enabled: [true],
    subject: [''],
    body: [''],
  });
  private readonly value = toSignal(this.form.valueChanges, { initialValue: this.form.getRawValue() });

  /** Pré-visualização com um visitante de exemplo. */
  protected readonly preview = computed(() => {
    const v = { ...this.form.getRawValue(), ...this.value() };
    const name = this.session.admin()?.name ?? 'Maria';
    const fill = (t: string) => t
      .replaceAll('{nome}', name)
      .replaceAll('{mensagem}', 'Olá! Gostaria de saber mais sobre a obra.')
      .replaceAll('{site}', this.siteUrl);
    return { subject: fill(v.subject ?? ''), body: fill(v.body ?? '') };
  });

  constructor() {
    this.load();
  }

  protected load(): void {
    this.loadError.set(null);
    this.api.autoReplies().subscribe({
      next: (d) => {
        this.data.set(d);
        this.select(this.tab());
      },
      error: (e) => this.loadError.set(errorMessage(e, 'Não foi possível carregar as respostas automáticas.')),
    });
  }

  protected select(locale: Locale): void {
    if (this.form.dirty && locale !== this.tab() && !confirm('Há alterações não salvas neste idioma. Trocar mesmo assim?')) return;
    this.tab.set(locale);
    this.errors.set({});
    const t = this.data()?.templates[locale];
    this.form.reset({ is_enabled: t?.is_enabled ?? true, subject: t?.subject ?? '', body: t?.body ?? '' });
  }

  protected save(): void {
    this.saving.set(true);
    this.errors.set({});
    this.api.saveAutoReply(this.tab(), this.form.getRawValue()).subscribe({
      next: (d) => {
        this.saving.set(false);
        this.data.set(d);
        this.form.markAsPristine();
        this.toasts.show(`Confirmação em ${this.localeLabels[this.tab()]} salva.`);
      },
      error: (e) => {
        this.saving.set(false);
        this.errors.set(Object.fromEntries(Object.entries(fieldErrors(e)).map(([k, m]) => [k, m[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected sendTest(): void {
    this.testing.set(true);
    this.api.testAutoReply(this.tab()).subscribe({
      next: (to) => {
        this.testing.set(false);
        this.toasts.show(`Teste enviado para ${to}. Ele usa o texto salvo.`);
      },
      error: (e) => {
        this.testing.set(false);
        this.toasts.show(errorMessage(e, 'Não foi possível enviar o teste.'), 'error');
      },
    });
  }
}
