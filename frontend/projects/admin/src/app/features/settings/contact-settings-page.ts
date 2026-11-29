import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { ContactApi, ContactMessageField, ContactSettings } from '../../core/api/contact.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALE_LABELS, Locale } from '../../core/api/models';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];
const FIELDS: ContactMessageField[] = ['whatsapp_artwork_message', 'whatsapp_general_message', 'instagram_copy_text'];

/** Tela 4.16 — Configurações → Contato. Mudanças valem no site na hora (salvar publica). */
@Component({
  selector: 'adm-contact-settings-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiFormField, UiInput, UiSkeleton, UiState],
  templateUrl: './contact-settings-page.html',
})
export class ContactSettingsPage {
  private readonly api = inject(ContactApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly messageFields = FIELDS;
  protected readonly fieldLabels: Record<ContactMessageField, { label: string; hint: string }> = {
    whatsapp_artwork_message: { label: 'WhatsApp — mensagem sobre uma obra', hint: 'Variáveis: {titulo}, {ano}, {url}.' },
    whatsapp_general_message: { label: 'WhatsApp — mensagem geral', hint: 'Usada fora da página de obra.' },
    instagram_copy_text: { label: 'Instagram — referência copiada', hint: 'O Instagram não aceita texto pronto: este texto é copiado para o visitante colar. Variáveis: {titulo}, {ano}, {url}.' },
  };

  protected readonly loaded = signal(false);
  protected readonly loadError = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly testing = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly tab = signal<Locale>('pt-BR');

  protected readonly form = this.fb.group({
    recipient_email: [''],
    whatsapp_number: [''],
    instagram_username: [''],
    instagram_url: [''],
    public_email: [''],
    public_phone: [''],
    studio_city: [''],
    messages: this.fb.group({ 'pt-BR': this.messageGroup(), en: this.messageGroup(), es: this.messageGroup() }),
  });

  constructor() {
    this.load();
  }

  private messageGroup() {
    return this.fb.group({ whatsapp_artwork_message: [''], whatsapp_general_message: [''], instagram_copy_text: [''] });
  }

  protected load(): void {
    this.loadError.set(null);
    this.api.contactSettings().subscribe({
      next: (s) => {
        this.patch(s);
        this.loaded.set(true);
      },
      error: (e) => this.loadError.set(errorMessage(e, 'Não foi possível carregar as configurações.')),
    });
  }

  protected save(): void {
    this.saving.set(true);
    this.errors.set({});
    const v = this.form.getRawValue();
    const nullable = (s: string) => (s.trim() === '' ? null : s.trim());
    const payload: ContactSettings = {
      recipient_email: v.recipient_email.trim(),
      whatsapp_number: nullable(v.whatsapp_number),
      instagram_username: nullable(v.instagram_username),
      instagram_url: nullable(v.instagram_url),
      public_email: nullable(v.public_email),
      public_phone: nullable(v.public_phone),
      studio_city: nullable(v.studio_city),
      messages: v.messages as ContactSettings['messages'],
    };
    this.api.saveContactSettings(payload).subscribe({
      next: (s) => {
        this.saving.set(false);
        this.patch(s);
        this.toasts.show('Configurações salvas e publicadas.');
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, msgs]) => [k, msgs[0]])));
        // Erro numa mensagem de outro idioma: mostra a aba dele
        const locale = Object.keys(fe).find((k) => k.startsWith('messages.'))?.split('.')[1] as Locale | undefined;
        if (locale) this.tab.set(locale);
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected sendTest(): void {
    this.testing.set(true);
    this.api.testContactEmail().subscribe({
      next: (to) => {
        this.testing.set(false);
        this.toasts.show(`E-mail de teste enviado para ${to}.`);
      },
      error: (e) => {
        this.testing.set(false);
        this.toasts.show(errorMessage(e, 'Não foi possível enviar o teste.'), 'error');
      },
    });
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }

  private messagesOf(s: ContactSettings, l: Locale): Record<ContactMessageField, string> {
    const m = s.messages?.[l];
    return {
      whatsapp_artwork_message: m?.whatsapp_artwork_message ?? '',
      whatsapp_general_message: m?.whatsapp_general_message ?? '',
      instagram_copy_text: m?.instagram_copy_text ?? '',
    };
  }

  private patch(s: ContactSettings): void {
    this.form.reset({
      recipient_email: s.recipient_email ?? '',
      whatsapp_number: s.whatsapp_number ? `+${s.whatsapp_number}` : '',
      instagram_username: s.instagram_username ?? '',
      instagram_url: s.instagram_url ?? '',
      public_email: s.public_email ?? '',
      public_phone: s.public_phone ?? '',
      studio_city: s.studio_city ?? '',
      messages: {
        'pt-BR': this.messagesOf(s, 'pt-BR'),
        en: this.messagesOf(s, 'en'),
        es: this.messagesOf(s, 'es'),
      },
    });
  }
}
