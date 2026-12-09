import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { CatalogApi } from '../../core/api/catalog.api';
import { ContentApi, ExhibitionData, ExhibitionField, WHEN_LABELS } from '../../core/api/content.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { ArtworkListItem, LOCALES, Locale, Media } from '../../core/api/models';
import { HasUnsavedChanges } from '../../core/auth/guards';
import { ImageField } from '../../shared/image-field';
import { TextEditor } from '../../shared/text-editor/text-editor';
import { LocaleBar, LocalizedForm } from '../../shared/localized-form';

/** Tela 4.9 — Editor de exposição. */
@Component({
  selector: 'adm-exhibition-editor-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [TextEditor, ReactiveFormsModule, RouterLink, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState, ImageField, LocaleBar],
  templateUrl: './exhibition-editor-page.html',
})
export class ExhibitionEditorPage implements HasUnsavedChanges {
  private readonly api = inject(ContentApi);
  private readonly catalog = inject(CatalogApi);
  private readonly toasts = inject(ToastService);
  private readonly router = inject(Router);
  private readonly fb = inject(FormBuilder);

  readonly id = input<string | undefined>();
  readonly idioma = input<string | undefined>();
  protected readonly exhibitionId = computed(() => (this.id() ? Number(this.id()) : null));

  protected readonly data = signal<ExhibitionData | null>(null);
  protected readonly loadError = signal<string | null>(null);
  protected readonly ready = signal(false);
  protected readonly saving = signal(false);
  protected readonly deleting = signal(false);
  protected readonly confirmDelete = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly whenLabels = WHEN_LABELS;
  protected readonly imagesChanged = signal(false);

  protected readonly allArtworks = signal<ArtworkListItem[]>([]);
  protected readonly selectedArtworks = signal<number[]>([]);
  protected readonly artworkQuery = signal('');
  protected readonly filteredArtworks = computed(() => {
    const q = this.artworkQuery().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
    return this.allArtworks().filter((a) => !q || a.title.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').includes(q));
  });
  protected readonly initialCover = signal<(Media | null)[] | null>(null);
  protected readonly initialImages = signal<(Media | null)[] | null>(null);

  protected readonly form = this.fb.nonNullable.group({
    start_date: [''],
    end_date: [''],
    venue_name: [''],
    city: [''],
    country_code: [''],
    venue_url: [''],
    video_url: [''],
  });
  protected readonly texts = new LocalizedForm<ExhibitionField>(this.fb, ['title', 'summary', 'description', 'location_note', 'seo_title', 'seo_description']);

  private readonly cover = viewChild<ImageField>('cover');
  private readonly gallery = viewChild<ImageField>('gallery');
  private artworksDirty = false;

  constructor() {
    this.catalog.artworks({ per_page: 100 }).subscribe((r) => this.allArtworks.set(r.data));
    effect(() => {
      const id = this.exhibitionId();
      untracked(() => this.load(id));
    });
    effect(() => {
      const l = this.idioma();
      if (l && (LOCALES as string[]).includes(l)) this.tab.set(l as Locale);
    });
  }

  hasUnsavedChanges(): boolean {
    return !this.saving() && (this.form.dirty || this.texts.group.dirty || this.imagesChanged() || this.artworksDirty);
  }

  private load(id: number | null): void {
    if (!id) {
      this.initialCover.set([]);
      this.initialImages.set([]);
      this.ready.set(true);
      return;
    }
    this.api.exhibition(id).subscribe({
      next: (e) => this.apply(e),
      error: (err) => this.loadError.set(errorMessage(err, 'Exposição não encontrada.')),
    });
  }

  private apply(e: ExhibitionData): void {
    this.data.set(e);
    this.form.reset({
      start_date: e.start_date, end_date: e.end_date ?? '', venue_name: e.venue_name, city: e.city ?? '',
      country_code: e.country_code ?? '', venue_url: e.venue_url ?? '', video_url: e.video_url ?? '',
    });
    this.texts.patch(e.translations);
    this.selectedArtworks.set(e.artworks.map((a) => a.id));
    this.artworksDirty = false;
    this.initialCover.set([e.cover]);
    this.initialImages.set(e.images);
    this.imagesChanged.set(false);
    this.ready.set(true);
  }

  protected toggleArtwork(id: number): void {
    this.artworksDirty = true;
    this.selectedArtworks.update((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }

  protected terr(field: string): string | null {
    return this.errors()[`translations.${this.tab()}.${field}`] ?? null;
  }

  protected save(): void {
    if (this.cover()?.busy() || this.gallery()?.busy()) {
      this.toasts.show('Aguarde o envio das imagens terminar.', 'error');
      return;
    }
    const v = this.form.getRawValue();
    const n = (s: string) => (s.trim() ? s.trim() : null);
    this.saving.set(true);
    this.errors.set({});
    this.api.saveExhibition(this.exhibitionId(), {
      start_date: v.start_date, end_date: n(v.end_date), venue_name: v.venue_name.trim(), city: n(v.city),
      country_code: n(v.country_code), venue_url: n(v.venue_url), video_url: n(v.video_url),
      cover_media_id: this.cover()?.id() ?? null,
      images: this.gallery()?.ids() ?? [],
      artwork_ids: this.selectedArtworks(),
      translations: this.texts.payload(),
    }).subscribe({
      next: (e) => {
        this.saving.set(false);
        this.toasts.show('Exposição salva e publicada.');
        if (!this.exhibitionId()) {
          this.form.markAsPristine();
          this.texts.group.markAsPristine();
          this.imagesChanged.set(false);
          this.artworksDirty = false;
          void this.router.navigate(['/exposicoes', e.id], { replaceUrl: true });
          return;
        }
        this.apply(e);
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
        const locale = Object.keys(fe).find((k) => k.startsWith('translations.'))?.split('.')[1] as Locale | undefined;
        if (locale) this.tab.set(locale);
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  protected remove(): void {
    const id = this.exhibitionId();
    if (!id) return;
    this.deleting.set(true);
    this.api.deleteExhibition(id).subscribe({
      next: () => {
        this.toasts.show('Exposição excluída.');
        this.form.markAsPristine();
        this.texts.group.markAsPristine();
        this.imagesChanged.set(false);
        this.artworksDirty = false;
        void this.router.navigate(['/exposicoes']);
      },
      error: (e) => {
        this.deleting.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }
}
