import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { ContentApi, PRESS_LABELS, PressField, PressItemData, PressType } from '../../core/api/content.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALES, LOCALE_LABELS, Locale, Media } from '../../core/api/models';
import { HasUnsavedChanges } from '../../core/auth/guards';
import { ImageField } from '../../shared/image-field';
import { TextEditor } from '../../shared/text-editor/text-editor';
import { LocaleBar, LocalizedForm } from '../../shared/localized-form';

const MAX_MB = 30;

/** Tela 4.11 — Editor de item de imprensa. */
@Component({
  selector: 'adm-press-editor-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [TextEditor, ReactiveFormsModule, RouterLink, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState, ImageField, LocaleBar],
  templateUrl: './press-editor-page.html',
})
export class PressEditorPage implements HasUnsavedChanges {
  private readonly api = inject(ContentApi);
  private readonly toasts = inject(ToastService);
  private readonly router = inject(Router);
  private readonly fb = inject(FormBuilder);

  readonly id = input<string | undefined>();
  readonly idioma = input<string | undefined>();
  protected readonly itemId = computed(() => (this.id() ? Number(this.id()) : null));

  protected readonly types = Object.entries(PRESS_LABELS) as [PressType, string][];
  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly data = signal<PressItemData | null>(null);
  protected readonly loadError = signal<string | null>(null);
  protected readonly ready = signal(false);
  protected readonly saving = signal(false);
  protected readonly deleting = signal(false);
  protected readonly confirmDelete = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly initialCover = signal<(Media | null)[] | null>(null);
  protected readonly document = signal<{ id: number; name: string; size: number } | null>(null);
  protected readonly uploadingDoc = signal(false);
  private docChanged = false;
  private coverChanged = false;

  protected readonly form = this.fb.nonNullable.group({
    item_type: ['article' as PressType],
    outlet_name: [''],
    published_on: [''],
    external_url: [''],
    video_url: [''],
    document_locale: ['pt-BR' as Locale],
    is_press_kit: [false],
  });
  protected readonly texts = new LocalizedForm<PressField>(this.fb, ['title', 'summary']);
  private readonly cover = viewChild<ImageField>('cover');

  constructor() {
    effect(() => {
      const id = this.itemId();
      untracked(() => this.load(id));
    });
    effect(() => {
      const l = this.idioma();
      if (l && (LOCALES as string[]).includes(l)) this.tab.set(l as Locale);
    });
  }

  hasUnsavedChanges(): boolean {
    return !this.saving() && (this.form.dirty || this.texts.group.dirty || this.docChanged || this.coverChanged);
  }

  private load(id: number | null): void {
    if (!id) {
      this.initialCover.set([]);
      this.ready.set(true);
      return;
    }
    this.api.pressItem(id).subscribe({
      next: (i) => this.apply(i),
      error: (e) => this.loadError.set(errorMessage(e, 'Item não encontrado.')),
    });
  }

  private apply(i: PressItemData): void {
    this.data.set(i);
    this.form.reset({
      item_type: i.item_type, outlet_name: i.outlet_name ?? '', published_on: i.published_on ?? '',
      external_url: i.external_url ?? '', video_url: i.video_url ?? '', document_locale: i.document_locale ?? 'pt-BR',
      is_press_kit: i.is_press_kit,
    });
    this.texts.patch(i.translations);
    this.document.set(i.document ? { id: i.document.id, name: i.document.original_filename, size: i.document.size_bytes } : null);
    this.initialCover.set([i.cover]);
    this.docChanged = false;
    this.coverChanged = false;
    this.ready.set(true);
  }

  protected onPdf(files: FileList | null): void {
    const file = files?.[0];
    if (!file) return;
    if (file.type !== 'application/pdf') {
      this.toasts.show('Envie um arquivo PDF.', 'error');
      return;
    }
    if (file.size > MAX_MB * 1024 * 1024) {
      this.toasts.show(`O PDF passa do limite de ${MAX_MB} MB.`, 'error');
      return;
    }
    this.uploadingDoc.set(true);
    this.api.uploadDocument(file).subscribe({
      next: (m) => {
        this.uploadingDoc.set(false);
        this.document.set({ id: m.id, name: m.original_filename, size: m.size_bytes });
        this.docChanged = true;
      },
      error: (e) => {
        this.uploadingDoc.set(false);
        this.toasts.show(errorMessage(e, 'Não foi possível enviar o PDF.'), 'error');
      },
    });
  }

  protected removePdf(): void {
    this.document.set(null);
    this.docChanged = true;
  }

  protected coverEdited(): void {
    this.coverChanged = true;
  }

  protected size(bytes: number): string {
    return bytes > 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }

  protected terr(field: string): string | null {
    return this.errors()[`translations.${this.tab()}.${field}`] ?? null;
  }

  protected save(): void {
    if (this.cover()?.busy() || this.uploadingDoc()) {
      this.toasts.show('Aguarde o envio dos arquivos terminar.', 'error');
      return;
    }
    const v = this.form.getRawValue();
    const n = (s: string) => (s.trim() ? s.trim() : null);
    this.saving.set(true);
    this.errors.set({});
    this.api.savePressItem(this.itemId(), {
      item_type: v.item_type, outlet_name: n(v.outlet_name), published_on: n(v.published_on),
      external_url: n(v.external_url), video_url: n(v.video_url),
      document_media_id: this.document()?.id ?? null,
      document_locale: this.document() ? v.document_locale : null,
      cover_media_id: this.cover()?.id() ?? null,
      is_press_kit: v.is_press_kit,
      translations: this.texts.payload(),
    }).subscribe({
      next: (i) => {
        this.saving.set(false);
        this.toasts.show('Item salvo e publicado.');
        if (!this.itemId()) {
          this.form.markAsPristine();
          this.texts.group.markAsPristine();
          this.docChanged = this.coverChanged = false;
          void this.router.navigate(['/imprensa', i.id], { replaceUrl: true });
          return;
        }
        this.apply(i);
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected remove(): void {
    const id = this.itemId();
    if (!id) return;
    this.deleting.set(true);
    this.api.deletePressItem(id).subscribe({
      next: () => {
        this.toasts.show('Item excluído.');
        this.form.markAsPristine();
        this.texts.group.markAsPristine();
        this.docChanged = this.coverChanged = false;
        void this.router.navigate(['/imprensa']);
      },
      error: (e) => {
        this.deleting.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }
}
