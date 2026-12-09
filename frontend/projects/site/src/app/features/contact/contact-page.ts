import {
  ChangeDetectionStrategy, Component, ElementRef, computed, effect, inject, input, signal, untracked, viewChild,
} from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { UiButton, UiFormField, UiInput, UiInlineText } from '@tm/ui';
import { catchError, of, timeout } from 'rxjs';
import type { ArtworkDetail, PageData } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { ContactLinks } from '../../core/contact-links';
import { I18n, TextKey } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';

type Field = 'name' | 'email' | 'phone' | 'message';
const FIELDS: Field[] = ['name', 'email', 'phone', 'message'];

/**
 * Contato (docs/02 §3.9): canais diretos + formulário.
 * Validação ao sair do campo e no envio, com resumo para leitores de tela; envio único com
 * tempo limite de 15 s; em erro, nada do que foi digitado se perde. Anti-spam: campo
 * armadilha invisível e tempo de preenchimento (o resto fica na API).
 * ?obra={slug} liga a mensagem a uma obra (vindo do botão "Consultar por e-mail").
 */
@Component({
  selector: 'tm-contact-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiFormField, UiInput, DirectChannels, Icon, UiInlineText],
  templateUrl: './contact-page.html',
  styleUrl: './contact-page.scss',
})
export class ContactPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  protected readonly contact = inject(ContactLinks);
  private readonly api = inject(PublicApi);
  private readonly router = inject(Router);

  /** Query string ?obra= (withComponentInputBinding). */
  readonly obra = input<string | undefined>();

  protected readonly page = signal<PageData | null>(null);
  protected readonly artwork = signal<ArtworkDetail | null>(null);
  protected readonly sending = signal(false);
  protected readonly sendError = signal<string | null>(null);
  protected readonly sent = signal<{ name: string; email: string } | null>(null);
  protected readonly showSummary = signal(false);
  /** Força a releitura dos erros quando o formulário muda (o form não é um sinal). */
  private readonly tick = signal(0);
  private openedAt = Date.now();

  private readonly summary = viewChild<ElementRef<HTMLElement>>('summary');
  private readonly successTitle = viewChild<ElementRef<HTMLElement>>('successTitle');

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(120)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(191)]],
    phone: ['', [Validators.minLength(6), Validators.maxLength(30)]],
    message: ['', [Validators.required, Validators.minLength(10), Validators.maxLength(5000)]],
    website: [''], // armadilha: invisível para pessoas
  });

  protected readonly errors = computed(() => {
    this.tick();
    this.i18n.locale();
    const out: Partial<Record<Field, string>> = {};
    for (const f of FIELDS) {
      const c = this.form.controls[f];
      if (c.invalid && (c.touched || this.showSummary())) out[f] = this.errorText(f);
    }
    return out;
  });
  protected readonly errorList = computed(() =>
    FIELDS.filter((f) => this.errors()[f]).map((f) => ({ field: f, text: this.errors()[f]!, label: this.label(f) })));

  /** "Ao enviar, você concorda com a {link}." → texto antes e depois do link. */
  protected readonly privacyText = computed(() => {
    const [before, after = ''] = this.i18n.t('contact.privacy').split('{link}');
    return [before, after];
  });

  constructor() {
    this.form.valueChanges.subscribe(() => this.tick.update((n) => n + 1));
    this.form.statusChanges.subscribe(() => this.tick.update((n) => n + 1));

    effect(() => {
      const locale = this.i18n.locale();
      untracked(() => this.api.page('contact', locale).pipe(catchError(() => of(null))).subscribe((p) => this.page.set(p)));
    });

    effect(() => {
      const slug = this.obra();
      const locale = this.i18n.locale();
      untracked(() => {
        if (!slug) return this.artwork.set(null);
        this.api.artwork(slug, locale).pipe(catchError(() => of(null))).subscribe((a) => this.artwork.set(a));
      });
    });
  }

  protected label(f: Field): string {
    return this.i18n.t(`contact.${f}` as TextKey);
  }

  protected blur(): void {
    this.tick.update((n) => n + 1);
  }

  protected removeArtwork(): void {
    void this.router.navigate([], { queryParams: { obra: null }, queryParamsHandling: 'merge', replaceUrl: true });
  }

  protected submit(): void {
    if (this.sending()) return;
    this.sendError.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.showSummary.set(true);
      this.tick.update((n) => n + 1);
      setTimeout(() => this.summary()?.nativeElement.focus());
      return;
    }

    const v = this.form.getRawValue();
    this.sending.set(true);
    this.api.sendContact({
      name: v.name.trim(),
      email: v.email.trim(),
      phone: v.phone.trim() || null,
      message: v.message.trim(),
      locale: this.i18n.locale(),
      artwork: this.artwork()?.slug ?? null,
      source_path: this.router.url.split('#')[0].slice(0, 300),
      website: v.website,
      elapsed_ms: Date.now() - this.openedAt,
    }).pipe(timeout(15000)).subscribe({
      next: () => {
        this.sending.set(false);
        this.sent.set({ name: v.name.trim(), email: v.email.trim() });
        setTimeout(() => this.successTitle()?.nativeElement.focus());
      },
      error: (e: unknown) => {
        this.sending.set(false);
        const status = e instanceof HttpErrorResponse ? e.status : 0;
        this.sendError.set(this.i18n.t(status === 429 ? 'contact.tooMany' : 'contact.sendError'));
      },
    });
  }

  protected sendAnother(): void {
    this.form.reset();
    this.showSummary.set(false);
    this.sent.set(null);
    this.openedAt = Date.now();
  }

  protected successText(): string {
    const s = this.sent();
    return s ? this.i18n.t('contact.successText', { nome: s.name, email: s.email }) : '';
  }

  private errorText(f: Field): string {
    const e = this.form.controls[f].errors ?? {};
    switch (f) {
      case 'name': return this.i18n.t(e['required'] ? 'contact.err.nameRequired' : 'contact.err.nameLength');
      case 'email': return this.i18n.t(e['required'] ? 'contact.err.emailRequired' : 'contact.err.email');
      case 'phone': return this.i18n.t('contact.err.phone');
      case 'message': return this.i18n.t(e['required'] ? 'contact.err.messageRequired' : 'contact.err.messageLength');
    }
  }
}
