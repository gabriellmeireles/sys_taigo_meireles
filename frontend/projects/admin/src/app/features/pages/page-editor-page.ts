import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState, plainText } from '@tm/ui';
import { SITE_URL } from '../../core/api/api-config';
import { ContentApi, PageData, PageField, PageSectionData, SECTION_LABELS } from '../../core/api/content.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALES, Locale } from '../../core/api/models';
import { HasUnsavedChanges } from '../../core/auth/guards';
import { LocaleBar, LocalizedForm } from '../../shared/localized-form';
import { TextEditor } from '../../shared/text-editor/text-editor';
import { SectionEditor } from './section-editor';

/** Páginas cujo corpo é texto longo (com títulos ##). */
const LONG_BODY = ['privacy', 'terms'];

/** Tela 4.8 — Editor de página: textos e SEO por idioma; seções no Início e no Sobre. */
@Component({
  selector: 'adm-page-editor-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [TextEditor, ReactiveFormsModule, RouterLink, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState, LocaleBar, SectionEditor],
  templateUrl: './page-editor-page.html',
})
export class PageEditorPage implements HasUnsavedChanges {
  private readonly api = inject(ContentApi);
  private readonly toasts = inject(ToastService);
  protected readonly siteUrl = inject(SITE_URL);

  readonly key = input.required<string>();
  readonly idioma = input<string | undefined>();

  protected readonly page = signal<PageData | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly tab = signal<Locale>('pt-BR');
  /** Seção aberta no editor: id, 'new' ou null. */
  protected readonly editing = signal<number | 'new' | null>(null);
  protected readonly toDelete = signal<PageSectionData | null>(null);
  protected readonly working = signal(false);
  protected readonly sectionLabels = SECTION_LABELS;

  protected readonly texts = new LocalizedForm<PageField>(inject(FormBuilder), ['title', 'intro', 'body', 'seo_title', 'seo_description']);
  protected readonly longBody = computed(() => LONG_BODY.includes(this.key()));
  protected readonly editingSection = computed(() => {
    const id = this.editing();
    return typeof id === 'number' ? (this.page()?.sections.find((s) => s.id === id) ?? null) : null;
  });

  constructor() {
    effect(() => {
      const key = this.key();
      untracked(() => this.load(key));
    });
    effect(() => {
      const l = this.idioma();
      if (l && (LOCALES as string[]).includes(l)) this.tab.set(l as Locale);
    });
  }

  hasUnsavedChanges(): boolean {
    return this.texts.group.dirty;
  }

  protected load(key = this.key()): void {
    this.error.set(null);
    this.api.page(key).subscribe({
      next: (p) => {
        this.page.set(p);
        this.texts.patch(p.translations);
      },
      error: (e) => this.error.set(errorMessage(e, 'Página não encontrada.')),
    });
  }

  protected save(): void {
    this.saving.set(true);
    this.errors.set({});
    this.api.savePage(this.key(), this.texts.payload()).subscribe({
      next: (p) => {
        this.saving.set(false);
        this.page.set(p);
        this.texts.patch(p.translations);
        this.toasts.show('Página salva e publicada.');
      },
      error: (e) => {
        this.saving.set(false);
        this.errors.set(Object.fromEntries(Object.entries(fieldErrors(e)).map(([k, m]) => [k, m[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected err(field: string): string | null {
    return this.errors()[`translations.${this.tab()}.${field}`] ?? null;
  }

  protected sectionSaved(s: PageSectionData): void {
    this.page.update((p) => {
      if (!p) return p;
      const exists = p.sections.some((x) => x.id === s.id);
      return { ...p, sections: exists ? p.sections.map((x) => (x.id === s.id ? s : x)) : [...p.sections, s] };
    });
    this.editing.set(null);
  }

  protected move(index: number, delta: -1 | 1): void {
    const list = [...(this.page()?.sections ?? [])];
    const target = index + delta;
    if (target < 0 || target >= list.length) return;
    [list[index], list[target]] = [list[target], list[index]];
    this.page.update((p) => (p ? { ...p, sections: list } : p));
    this.api.orderSections(this.key(), list.map((s) => s.id)).subscribe({
      error: (e) => {
        this.toasts.show(errorMessage(e, 'Não foi possível reordenar.'), 'error');
        this.load();
      },
    });
  }

  protected toggleVisible(s: PageSectionData): void {
    this.api.updateSection(this.key(), s.id, {
      section_type: s.section_type,
      is_visible: !s.is_visible,
      artwork_id: s.artwork?.id ?? null,
      media_file_id: s.media?.id ?? null,
      media_file_id_2: s.media_2?.id ?? null,
      settings: s.settings,
      translations: {},
    }).subscribe({
      next: (saved) => {
        this.sectionSaved(saved);
        this.toasts.show(saved.is_visible ? 'Seção visível no site.' : 'Seção oculta no site.');
      },
      error: (e) => this.toasts.show(errorMessage(e), 'error'),
    });
  }

  protected confirmDelete(): void {
    const s = this.toDelete();
    if (!s) return;
    this.working.set(true);
    this.api.deleteSection(this.key(), s.id).subscribe({
      next: () => {
        this.working.set(false);
        this.toDelete.set(null);
        this.page.update((p) => (p ? { ...p, sections: p.sections.filter((x) => x.id !== s.id) } : p));
        this.toasts.show('Seção excluída.');
      },
      error: (e) => {
        this.working.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  /** Resumo do bloco na lista. */
  protected preview(s: PageSectionData): string {
    const t = s.translations['pt-BR'];
    if (s.section_type === 'hero_artwork') return s.artwork ? `${s.artwork.title} (${s.artwork.year})` : 'Sem obra';
    const text = plainText(t?.heading || t?.body || (t?.items?.length ? `${t.items.length} marco(s)` : ''))
      .replace(/^\s*(#{2,3}|[-•])\s+/gm, '').replace(/\s+/g, ' ').trim();
    return text ? (text.length > 90 ? text.slice(0, 90) + '…' : text) : s.section_type === 'banner' ? '(só a imagem)' : '(sem texto)';
  }
}
