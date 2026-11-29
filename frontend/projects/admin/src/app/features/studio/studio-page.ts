import { ChangeDetectionStrategy, Component, computed, inject, signal, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState } from '@tm/ui';
import { ContentApi, StudioField, StudioItemData, StudioTheme, THEME_LABELS } from '../../core/api/content.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { Locale, Media } from '../../core/api/models';
import { ImageField } from '../../shared/image-field';
import { LocaleBar, LocalizedForm } from '../../shared/localized-form';

/**
 * Tela 4.10 — Ateliê: fotos e vídeos com tema e legenda traduzível, em ordem manual.
 * O texto de abertura da página fica em Páginas → Ateliê.
 */
@Component({
  selector: 'adm-studio-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, UiButton, UiConfirmDialog, UiFormField, UiInput, UiSkeleton, UiState, ImageField, LocaleBar],
  templateUrl: './studio-page.html',
})
export class StudioPage {
  private readonly api = inject(ContentApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder);

  protected readonly themeLabels = THEME_LABELS;
  protected readonly themes: StudioTheme[] = ['space', 'process', 'backstage'];
  protected readonly items = signal<StudioItemData[] | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly theme = signal<StudioTheme | ''>('');
  protected readonly visible = computed(() => (this.items() ?? []).filter((i) => !this.theme() || i.theme === this.theme()));

  /** Item aberto: id, 'new' ou null. */
  protected readonly editing = signal<number | 'new' | null>(null);
  protected readonly current = computed(() => {
    const id = this.editing();
    return typeof id === 'number' ? (this.items()?.find((i) => i.id === id) ?? null) : null;
  });
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly saving = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly toDelete = signal<StudioItemData | null>(null);
  protected readonly deleting = signal(false);
  protected readonly initialImage = signal<(Media | null)[] | null>(null);

  protected readonly form = this.fb.nonNullable.group({
    item_type: ['photo' as 'photo' | 'video'],
    theme: ['space' as StudioTheme],
    layout_hint: ['normal' as 'normal' | 'wide' | 'tall'],
    video_url: [''],
  });
  protected readonly texts = new LocalizedForm<StudioField>(this.fb, ['title', 'caption']);
  private readonly image = viewChild<ImageField>('image');

  constructor() {
    this.load();
  }

  protected load(): void {
    this.error.set(null);
    this.api.studioItems().subscribe({
      next: (i) => this.items.set(i),
      error: (e) => this.error.set(errorMessage(e, 'Não foi possível carregar o ateliê.')),
    });
  }

  protected open(item: StudioItemData | null): void {
    this.form.reset({
      item_type: item?.item_type ?? 'photo',
      theme: item?.theme ?? ((this.theme() || 'space') as StudioTheme),
      layout_hint: item?.layout_hint ?? 'normal',
      video_url: item?.video_url ?? '',
    });
    this.texts.patch(item?.translations);
    this.errors.set({});
    this.tab.set('pt-BR');
    this.initialImage.set([item?.media ?? null]);
    this.editing.set(item?.id ?? 'new');
  }

  protected save(): void {
    if (this.image()?.busy()) {
      this.toasts.show('Aguarde o envio da foto terminar.', 'error');
      return;
    }
    const v = this.form.getRawValue();
    const id = this.editing();
    this.saving.set(true);
    this.errors.set({});
    this.api.saveStudioItem(typeof id === 'number' ? id : null, {
      item_type: v.item_type,
      theme: v.theme,
      layout_hint: v.layout_hint,
      media_file_id: v.item_type === 'photo' ? (this.image()?.id() ?? null) : null,
      video_url: v.item_type === 'video' ? v.video_url.trim() || null : null,
      translations: this.texts.payload(),
    }).subscribe({
      next: (saved) => {
        this.saving.set(false);
        this.items.update((list) => {
          const l = list ?? [];
          return l.some((i) => i.id === saved.id) ? l.map((i) => (i.id === saved.id ? saved : i)) : [...l, saved];
        });
        this.editing.set(null);
        this.toasts.show('Item salvo e publicado.');
      },
      error: (e) => {
        this.saving.set(false);
        this.errors.set(Object.fromEntries(Object.entries(fieldErrors(e)).map(([k, m]) => [k, m[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  /** Reordena dentro da lista completa (o filtro por tema só esconde). */
  protected move(item: StudioItemData, delta: -1 | 1): void {
    const all = [...(this.items() ?? [])];
    const visible = this.visible();
    const target = visible[visible.indexOf(item) + delta];
    if (!target) return;
    const a = all.indexOf(item);
    const b = all.indexOf(target);
    [all[a], all[b]] = [all[b], all[a]];
    this.items.set(all);
    this.api.orderStudio(all.map((i) => i.id)).subscribe({
      error: (e) => {
        this.toasts.show(errorMessage(e, 'Não foi possível reordenar.'), 'error');
        this.load();
      },
    });
  }

  protected confirmDelete(): void {
    const item = this.toDelete();
    if (!item) return;
    this.deleting.set(true);
    this.api.deleteStudioItem(item.id).subscribe({
      next: () => {
        this.deleting.set(false);
        this.toDelete.set(null);
        this.items.update((l) => l?.filter((i) => i.id !== item.id) ?? l);
        if (this.editing() === item.id) this.editing.set(null);
        this.toasts.show('Item excluído.');
      },
      error: (e) => {
        this.deleting.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected err(key: string): string | null {
    return this.errors()[key] ?? null;
  }
}
