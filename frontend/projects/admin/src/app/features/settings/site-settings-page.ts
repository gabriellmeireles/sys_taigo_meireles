import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormArray, FormBuilder, FormControl, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ToastService, UiButton, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALE_LABELS, Locale } from '../../core/api/models';
import { SettingsApi, SiteSettings, SiteTextField } from '../../core/api/settings.api';
import { HasUnsavedChanges } from '../../core/auth/guards';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];
const TEXT_FIELDS: SiteTextField[] = ['site_name', 'footer_tagline', 'sold_notice', 'reserved_notice', 'price_on_request_label'];

/** Tela 4.18 — Configurações → Site. Salvar publica no site (em até 5 minutos, pelo cache do navegador). */
@Component({
  selector: 'adm-site-settings-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiFormField, UiInput, UiSkeleton, UiState],
  templateUrl: './site-settings-page.html',
})
export class SiteSettingsPage implements HasUnsavedChanges {
  private readonly api = inject(SettingsApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly textFields = TEXT_FIELDS;
  protected readonly fieldInfo: Record<SiteTextField, { label: string; hint: string; max: number; multiline?: boolean }> = {
    site_name: { label: 'Nome do site', hint: 'Aparece no topo, no rodapé e nas abas do navegador.', max: 120 },
    footer_tagline: { label: 'Frase do rodapé', hint: 'Uma linha sob o nome, no rodapé.', max: 200 },
    sold_notice: { label: 'Aviso de obra vendida', hint: 'Mostrado na página da obra vendida.', max: 250, multiline: true },
    reserved_notice: { label: 'Aviso de obra reservada', hint: 'Mostrado na página da obra reservada.', max: 250, multiline: true },
    price_on_request_label: { label: 'Texto de preço sob consulta', hint: 'Quando a obra está disponível mas o preço não é exibido.', max: 60 },
  };
  protected readonly retentionOptions = [
    { value: 365, label: '12 meses' },
    { value: 730, label: '24 meses' },
    { value: 1095, label: '36 meses' },
    { value: 0, label: 'Até eu excluir' },
  ];

  protected readonly loaded = signal(false);
  protected readonly loadError = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly readOnly = signal<Pick<SiteSettings, 'timezone' | 'source_locale' | 'fallback_locale'>>({});

  protected readonly form = this.fb.group({
    translations: this.fb.group({ 'pt-BR': this.textGroup(), en: this.textGroup(), es: this.textGroup() }),
    hide_price_unless_available: [true],
    artwork_frame_bg: ['white' as 'white' | 'mist'],
    message_retention: [730],
    analytics_raw_retention_days: [90],
    social_links: this.fb.array<FormControl<string>>([]),
  });

  constructor() {
    this.load();
  }

  hasUnsavedChanges(): boolean {
    return this.form.dirty && !this.saving();
  }

  protected get links(): FormArray<FormControl<string>> {
    return this.form.controls.social_links;
  }

  protected addLink(): void {
    this.links.push(this.fb.control(''));
    this.form.markAsDirty();
  }

  protected removeLink(i: number): void {
    this.links.removeAt(i);
    this.form.markAsDirty();
  }

  private textGroup() {
    return this.fb.group(Object.fromEntries(TEXT_FIELDS.map((f) => [f, ['']])) as Record<SiteTextField, [string]>);
  }

  protected load(): void {
    this.loadError.set(null);
    this.api.site().subscribe({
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
    const payload: SiteSettings = {
      translations: v.translations as SiteSettings['translations'],
      hide_price_unless_available: v.hide_price_unless_available,
      artwork_frame_bg: v.artwork_frame_bg,
      message_retention_days: v.message_retention === 0 ? null : v.message_retention,
      analytics_raw_retention_days: Number(v.analytics_raw_retention_days),
      social_links: v.social_links.map((l) => l.trim()).filter(Boolean),
    };
    this.api.saveSite(payload).subscribe({
      next: (s) => {
        this.saving.set(false);
        this.patch(s);
        this.toasts.show('Configurações do site salvas. O site mostra as mudanças em até 5 minutos.');
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, msgs]) => [k, msgs[0]])));
        const locale = Object.keys(fe).find((k) => k.startsWith('translations.'))?.split('.')[1] as Locale | undefined;
        if (locale) this.tab.set(locale);
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }

  /** Aba com erro ganha um aviso no rótulo. */
  protected tabHasError(l: Locale): boolean {
    return Object.keys(this.errors()).some((k) => k.startsWith(`translations.${l}.`));
  }

  private patch(s: SiteSettings): void {
    const text = (l: Locale) => Object.fromEntries(TEXT_FIELDS.map((f) => [f, s.translations?.[l]?.[f] ?? '']));
    this.links.clear();
    for (const l of s.social_links) this.links.push(this.fb.control(l));
    this.form.reset({
      translations: { 'pt-BR': text('pt-BR'), en: text('en'), es: text('es') } as never,
      hide_price_unless_available: s.hide_price_unless_available,
      artwork_frame_bg: s.artwork_frame_bg,
      message_retention: s.message_retention_days ?? 0,
      analytics_raw_retention_days: s.analytics_raw_retention_days,
    });
    this.readOnly.set({ timezone: s.timezone, source_locale: s.source_locale, fallback_locale: s.fallback_locale });
  }
}
