import { ChangeDetectionStrategy, Component, computed, inject, signal, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALE_LABELS, Locale, Media } from '../../core/api/models';
import { SeoApi, SeoIssue, SeoItem, SeoOverview } from '../../core/api/seo.api';
import { SettingsApi, SeoSettings, SeoTextField } from '../../core/api/settings.api';
import { ImageField } from '../../shared/image-field';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];

const ISSUES: Record<SeoIssue, string> = {
  untranslated: 'Sem tradução (usa o português)',
  title_long: 'Título longo',
  title_duplicate: 'Título repetido',
  description_missing: 'Sem descrição',
  description_long: 'Descrição longa',
  description_short: 'Descrição curta',
  description_duplicate: 'Descrição repetida',
};

const TYPES: Record<SeoItem['type'], string> = { page: 'Página', artwork: 'Obra', exhibition: 'Exposição' };

/**
 * Tela 4.15 — SEO: configurações gerais (sufixo do título, descrição padrão, imagem social,
 * indexação) e a visão geral por idioma de todas as páginas públicas, com edição rápida.
 */
@Component({
  selector: 'adm-seo-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiFormField, UiInput, UiSkeleton, UiState, ImageField],
  templateUrl: './seo-page.html',
  styleUrl: './seo-page.scss',
})
export class SeoPage {
  private readonly seoApi = inject(SeoApi);
  private readonly settingsApi = inject(SettingsApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly issueLabels = ISSUES;
  protected readonly typeLabels = TYPES;

  // ---------- Configurações gerais ----------
  protected readonly settings = signal<SeoSettings | null>(null);
  protected readonly settingsError = signal<string | null>(null);
  protected readonly settingsTab = signal<Locale>('pt-BR');
  protected readonly savingSettings = signal(false);
  protected readonly settingsErrors = signal<Record<string, string>>({});
  protected readonly ogInitial = signal<(Media | null)[] | null>(null);
  private readonly ogField = viewChild<ImageField>('og');
  protected readonly settingsForm = this.fb.group({
    'pt-BR': this.textGroup(),
    en: this.textGroup(),
    es: this.textGroup(),
  });

  // ---------- Visão geral ----------
  protected readonly locale = signal<Locale>('pt-BR');
  protected readonly onlyIssues = signal(false);
  protected readonly overview = signal<SeoOverview | null>(null);
  protected readonly overviewError = signal<string | null>(null);
  protected readonly loadingOverview = signal(false);
  protected readonly editing = signal<string | null>(null);
  protected readonly savingItem = signal(false);
  protected readonly itemErrors = signal<Record<string, string>>({});
  protected readonly itemForm = this.fb.group({ seo_title: [''], seo_description: [''] });
  protected readonly titleLength = signal(0);
  protected readonly descriptionLength = signal(0);

  protected readonly visible = computed(() => {
    const items = this.overview()?.items ?? [];
    return this.onlyIssues() ? items.filter((i) => i.issues.length) : items;
  });

  constructor() {
    this.loadSettings();
    this.loadOverview();
    this.itemForm.controls.seo_title.valueChanges.subscribe((v) => this.titleLength.set(v.length));
    this.itemForm.controls.seo_description.valueChanges.subscribe((v) => this.descriptionLength.set(v.length));
  }

  private textGroup() {
    return this.fb.group({ seo_title_suffix: [''], default_seo_description: [''] } as Record<SeoTextField, [string]>);
  }

  protected key(i: SeoItem): string {
    return `${i.type}:${i.id}`;
  }

  // ---------- Configurações gerais ----------
  protected loadSettings(): void {
    this.settingsError.set(null);
    this.settingsApi.seo().subscribe({
      next: (s) => this.patchSettings(s),
      error: (e) => this.settingsError.set(errorMessage(e, 'Não foi possível carregar as configurações de SEO.')),
    });
  }

  protected saveSettings(): void {
    if (this.ogField()?.busy()) {
      this.toasts.show('Aguarde a imagem terminar de enviar.', 'info');
      return;
    }
    this.savingSettings.set(true);
    this.settingsErrors.set({});
    this.settingsApi
      .saveSeo({
        translations: this.settingsForm.getRawValue() as SeoSettings['translations'],
        default_og_media_id: this.ogField()?.id() ?? null,
      })
      .subscribe({
        next: (s) => {
          this.savingSettings.set(false);
          this.patchSettings(s, false);
          this.toasts.show('Configurações de SEO salvas.');
          this.loadOverview(); // sufixo e descrição padrão mudam o que aparece na lista
        },
        error: (e) => {
          this.savingSettings.set(false);
          const fe = fieldErrors(e);
          this.settingsErrors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
          const l = Object.keys(fe).find((k) => k.startsWith('translations.'))?.split('.')[1] as Locale | undefined;
          if (l) this.settingsTab.set(l);
          this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
        },
      });
  }

  protected settingsErr(key: string): string | null {
    return this.settingsErrors()[key] ?? null;
  }

  private patchSettings(s: SeoSettings, resetImage = true): void {
    this.settings.set(s);
    const text = (l: Locale) => ({
      seo_title_suffix: (s.translations?.[l]?.seo_title_suffix ?? '').trim(),
      default_seo_description: s.translations?.[l]?.default_seo_description ?? '',
    });
    this.settingsForm.reset({ 'pt-BR': text('pt-BR'), en: text('en'), es: text('es') });
    if (resetImage) this.ogInitial.set(s.default_og_media ? [s.default_og_media] : []);
  }

  // ---------- Visão geral ----------
  protected setLocale(l: Locale): void {
    this.locale.set(l);
    this.editing.set(null);
    this.loadOverview();
  }

  protected loadOverview(): void {
    this.loadingOverview.set(true);
    this.overviewError.set(null);
    this.seoApi.overview(this.locale()).subscribe({
      next: (o) => {
        this.overview.set(o);
        this.loadingOverview.set(false);
      },
      error: (e) => {
        this.loadingOverview.set(false);
        this.overviewError.set(errorMessage(e, 'Não foi possível carregar a visão geral.'));
      },
    });
  }

  protected edit(i: SeoItem): void {
    this.itemErrors.set({});
    this.itemForm.reset({ seo_title: i.seo_title ?? '', seo_description: i.seo_description ?? '' });
    this.titleLength.set((i.seo_title ?? '').length);
    this.descriptionLength.set((i.seo_description ?? '').length);
    this.editing.set(this.key(i));
  }

  protected saveItem(i: SeoItem): void {
    const v = this.itemForm.getRawValue();
    this.savingItem.set(true);
    this.itemErrors.set({});
    this.seoApi
      .save(i, this.locale(), { seo_title: v.seo_title.trim() || null, seo_description: v.seo_description.trim() || null })
      .subscribe({
        next: () => {
          this.savingItem.set(false);
          this.editing.set(null);
          this.toasts.show(this.locale() === 'pt-BR'
            ? `SEO de “${i.label}” salvo. As traduções automáticas são refeitas em seguida.`
            : `SEO de “${i.label}” salvo e marcado como revisado.`);
          this.loadOverview();
        },
        error: (e) => {
          this.savingItem.set(false);
          const fe = fieldErrors(e);
          this.itemErrors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
          if (!Object.keys(fe).length) this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
        },
      });
  }

  protected count(text: string | null): number {
    return text?.length ?? 0;
  }
}
