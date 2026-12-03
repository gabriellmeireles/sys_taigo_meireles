import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ToastService, UiButton, UiConfirmDialog, UiFormField, UiInput, UiProgress, UiSkeleton, UiState } from '@tm/ui';
import { Subject, Subscription, debounceTime } from 'rxjs';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LibraryDetail, LibraryFilters, LibraryItem, MediaLibraryApi } from '../../core/api/media-library.api';
import { LOCALE_LABELS, Locale } from '../../core/api/models';
import { ACCEPTED_TYPES, MAX_UPLOAD_MB } from '../artworks/image-uploads';
import { HttpEventType } from '@angular/common/http';

const LOCALES: Locale[] = ['pt-BR', 'en', 'es'];

interface UploadItem {
  key: string;
  name: string;
  progress: number;
  state: 'waiting' | 'uploading' | 'done' | 'failed';
  error: string | null;
  file: File;
}

const STATUS: Record<LibraryItem['status'], string> = {
  pending: 'Na fila',
  processing: 'Processando',
  ready: 'Pronto',
  failed: 'Falhou',
};

/**
 * Tela 4.12 — Biblioteca de mídia: todas as imagens e PDFs, com busca e filtros (tipo, sem uso,
 * sem texto alternativo, com falha). O detalhe mostra onde o arquivo é usado, edita o texto
 * alternativo e a legenda por idioma, baixa o original, reprocessa e exclui (só sem uso).
 */
@Component({
  selector: 'adm-media-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiConfirmDialog, UiFormField, UiInput, UiProgress, UiSkeleton, UiState],
  templateUrl: './media-page.html',
  styleUrl: './media-page.scss',
})
export class MediaPage {
  private readonly api = inject(MediaLibraryApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder).nonNullable;
  private listRequest?: Subscription;
  private readonly search$ = new Subject<string>();

  protected readonly locales = LOCALES;
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly statusLabels = STATUS;
  protected readonly kinds = [
    { value: '', label: 'Tudo' },
    { value: 'image', label: 'Imagens' },
    { value: 'document', label: 'PDFs' },
  ] as const;
  protected readonly filterOptions = [
    { value: '', label: 'Todos' },
    { value: 'unused', label: 'Sem uso' },
    { value: 'no_alt', label: 'Sem texto alternativo' },
    { value: 'failed', label: 'Com falha' },
  ] as const;
  protected readonly placeOptions = [
    { value: '', label: 'Usado ou não' },
    { value: 'any', label: 'Em uso (qualquer lugar)' },
    { value: 'artwork', label: 'Em obras' },
    { value: 'exhibition', label: 'Em exposições' },
    { value: 'studio', label: 'No ateliê' },
    { value: 'press', label: 'Na imprensa' },
    { value: 'page', label: 'Em páginas' },
    { value: 'series', label: 'Em séries' },
    { value: 'seo', label: 'No SEO (imagem padrão)' },
  ] as const;

  protected readonly filters = signal<LibraryFilters>({ kind: '', filter: '', used_in: '', q: '', page: 1 });
  protected readonly items = signal<LibraryItem[] | null>(null);
  protected readonly meta = signal<{ current_page: number; last_page: number; total: number } | null>(null);
  protected readonly listError = signal<string | null>(null);
  protected readonly loading = signal(false);

  protected readonly selected = signal<LibraryDetail | null>(null);
  protected readonly detailError = signal<string | null>(null);
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly saving = signal(false);
  protected readonly working = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly confirmDelete = signal(false);
  /** Substituir arquivo: progresso do envio (0–100) e depois "processando" até a resposta. */
  protected readonly replacing = signal<{ progress: number; processing: boolean } | null>(null);
  protected readonly replaceError = signal<string | null>(null);
  protected readonly replacedNote = signal(false);
  private replaceRequest?: Subscription;

  protected readonly uploads = signal<UploadItem[]>([]);
  protected readonly dragging = signal(false);
  protected readonly maxMb = MAX_UPLOAD_MB;
  protected readonly accept = [...ACCEPTED_TYPES, 'application/pdf'].join(',');
  private pollTimer?: ReturnType<typeof setTimeout>;

  protected readonly form = this.fb.group({
    'pt-BR': this.fb.group({ alt_text: [''], caption: [''] }),
    en: this.fb.group({ alt_text: [''], caption: [''] }),
    es: this.fb.group({ alt_text: [''], caption: [''] }),
  });

  constructor() {
    this.load();
    const sub = this.search$.pipe(debounceTime(300)).subscribe((q) => this.setFilter({ q }));
    inject(DestroyRef).onDestroy(() => {
      sub.unsubscribe();
      this.listRequest?.unsubscribe();
      this.replaceRequest?.unsubscribe();
      clearTimeout(this.pollTimer);
    });
  }

  protected onSearch(q: string): void {
    this.search$.next(q);
  }

  protected setFilter(change: Partial<LibraryFilters>): void {
    // "Sem uso" e "Onde é usado" se contradizem: escolher um limpa o outro
    if (change.used_in && this.filters().filter === 'unused') change = { ...change, filter: '' };
    if (change.filter === 'unused' && this.filters().used_in) change = { ...change, used_in: '' };
    this.filters.update((f) => ({ ...f, ...change, page: change.page ?? 1 }));
    this.load();
  }

  protected load(): void {
    this.listRequest?.unsubscribe();
    this.loading.set(true);
    this.listError.set(null);
    this.listRequest = this.api.list(this.filters()).subscribe({
      next: (r) => {
        this.items.set(r.data);
        this.meta.set(r.meta);
        this.loading.set(false);
        this.watchProcessing(r.data);
      },
      error: (e) => {
        this.loading.set(false);
        this.listError.set(errorMessage(e, 'Não foi possível carregar a biblioteca.'));
      },
    });
  }

  // ---------- Envio de arquivos ----------
  protected onDrop(e: DragEvent): void {
    e.preventDefault();
    this.dragging.set(false);
    this.enqueue(e.dataTransfer?.files ?? null);
  }

  /** Valida tipo e tamanho e envia um arquivo por vez (cada um com sua barra). */
  protected enqueue(files: FileList | null): void {
    if (!files?.length) return;
    for (const file of Array.from(files)) {
      const key = `${Date.now()}-${Math.random()}`;
      let error: string | null = null;
      if (![...ACCEPTED_TYPES, 'application/pdf'].includes(file.type)) {
        error = 'Formato não aceito. Envie JPG, PNG, TIFF, WebP ou PDF.';
      } else if (file.size > MAX_UPLOAD_MB * 1024 * 1024) {
        error = `Passa do limite de ${MAX_UPLOAD_MB} MB.`;
      }
      this.uploads.update((list) => [...list, { key, name: file.name, progress: 0, state: error ? 'failed' : 'waiting', error, file }]);
    }
    this.next();
  }

  protected dismissUpload(key: string): void {
    this.uploads.update((list) => list.filter((u) => u.key !== key));
  }

  protected clearFinished(): void {
    this.uploads.update((list) => list.filter((u) => u.state === 'waiting' || u.state === 'uploading'));
  }

  protected readonly uploading = () => this.uploads().some((u) => u.state === 'waiting' || u.state === 'uploading');

  private next(): void {
    if (this.uploads().some((u) => u.state === 'uploading')) return;
    const item = this.uploads().find((u) => u.state === 'waiting');
    if (!item) {
      this.load(); // tudo enviado: mostra os arquivos novos na grade
      return;
    }
    this.patchUpload(item.key, { state: 'uploading' });
    this.api.upload(item.file).subscribe({
      next: (event) => {
        if (event.type === HttpEventType.UploadProgress && event.total) {
          this.patchUpload(item.key, { progress: Math.round((event.loaded / event.total) * 100) });
        } else if (event.type === HttpEventType.Response) {
          this.patchUpload(item.key, { state: 'done', progress: 100 });
          this.next();
        }
      },
      error: (e) => {
        this.patchUpload(item.key, { state: 'failed', error: errorMessage(e, 'Não foi possível enviar.') });
        this.next();
      },
    });
  }

  private patchUpload(key: string, change: Partial<UploadItem>): void {
    this.uploads.update((list) => list.map((u) => (u.key === key ? { ...u, ...change } : u)));
  }

  /** Imagens recém-enviadas ficam "Processando" por alguns segundos: atualiza a grade até ficarem prontas. */
  private watchProcessing(items: LibraryItem[]): void {
    clearTimeout(this.pollTimer);
    if (items.some((i) => i.status === 'pending' || i.status === 'processing')) {
      this.pollTimer = setTimeout(() => this.load(), 3000);
    }
  }

  protected open(item: LibraryItem): void {
    this.resetReplace();
    this.detailError.set(null);
    this.errors.set({});
    this.tab.set('pt-BR');
    this.api.details(item.id).subscribe({
      next: (d) => this.show(d),
      error: (e) => this.detailError.set(errorMessage(e, 'Não foi possível abrir o arquivo.')),
    });
  }

  protected close(): void {
    this.resetReplace();
    this.selected.set(null);
  }

  /** Trocar de arquivo (ou fechar) cancela uma substituição em andamento e limpa os avisos. */
  private resetReplace(): void {
    this.replaceRequest?.unsubscribe();
    this.replacing.set(null);
    this.replaceError.set(null);
    this.replacedNote.set(false);
  }

  protected save(): void {
    const d = this.selected();
    if (!d) return;
    this.saving.set(true);
    this.errors.set({});
    this.api.save(d.id, this.form.getRawValue() as LibraryDetail['translations']).subscribe({
      next: (updated) => {
        this.saving.set(false);
        this.show(updated);
        this.toasts.show('Texto alternativo e legenda salvos.');
        this.load();
      },
      error: (e) => {
        this.saving.set(false);
        const fe = fieldErrors(e);
        this.errors.set(Object.fromEntries(Object.entries(fe).map(([k, m]) => [k, m[0]])));
        const l = Object.keys(fe)[0]?.split('.')[1] as Locale | undefined;
        if (l) this.tab.set(l);
        this.toasts.show(errorMessage(e, 'Não foi possível salvar.'), 'error');
      },
    });
  }

  /** Tipos aceitos na substituição: imagem por imagem, PDF por PDF. */
  protected replaceAccept(d: LibraryDetail): string {
    return d.kind === 'document' ? 'application/pdf' : ACCEPTED_TYPES.join(',');
  }

  protected replaceFile(files: FileList | null): void {
    const d = this.selected();
    const file = files?.[0];
    if (!d || !file) return;
    this.replaceError.set(null);
    this.replacedNote.set(false);

    const accepted = d.kind === 'document' ? ['application/pdf'] : [...ACCEPTED_TYPES];
    if (!accepted.includes(file.type)) {
      this.replaceError.set(d.kind === 'document' ? 'Substitua por um arquivo PDF.' : 'Substitua por uma imagem JPG, PNG, TIFF ou WebP.');
      return;
    }
    if (file.size > MAX_UPLOAD_MB * 1024 * 1024) {
      this.replaceError.set(`O arquivo passa do limite de ${MAX_UPLOAD_MB} MB.`);
      return;
    }

    this.replacing.set({ progress: 0, processing: false });
    this.replaceRequest?.unsubscribe();
    this.replaceRequest = this.api.replace(d.id, file).subscribe({
      next: (event) => {
        if (event.type === HttpEventType.UploadProgress && event.total) {
          const progress = Math.round((event.loaded / event.total) * 100);
          this.replacing.set({ progress, processing: progress >= 100 && d.kind === 'image' });
        } else if (event.type === HttpEventType.Response && event.body) {
          this.replacing.set(null);
          this.show(event.body.data);
          this.replacedNote.set(d.kind === 'image' && !!event.body.data.translations['pt-BR'].alt_text);
          this.toasts.show(`Arquivo substituído. ${d.usage.length ? 'Os lugares que o usam já mostram o novo.' : ''}`.trim());
          this.load();
        }
      },
      error: (e) => {
        this.replacing.set(null);
        this.replaceError.set(errorMessage(e, 'Não foi possível substituir o arquivo.'));
      },
    });
  }

  protected reprocess(): void {
    const d = this.selected();
    if (!d) return;
    this.working.set(true);
    this.api.reprocess(d.id).subscribe({
      next: (updated) => {
        this.working.set(false);
        this.show(updated);
        this.toasts.show('Reprocessamento iniciado. As versões otimizadas são geradas em seguida.');
        this.load();
      },
      error: (e) => {
        this.working.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected remove(): void {
    const d = this.selected();
    if (!d) return;
    this.working.set(true);
    this.api.remove(d.id).subscribe({
      next: () => {
        this.working.set(false);
        this.confirmDelete.set(false);
        this.selected.set(null);
        this.toasts.show(`“${d.original_filename}” foi excluído.`);
        this.load();
      },
      error: (e) => {
        this.working.set(false);
        this.confirmDelete.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected size(bytes: number): string {
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB`;
  }

  protected date(iso: string | null): string {
    return iso ? new Intl.DateTimeFormat('pt-BR', { dateStyle: 'medium', timeZone: 'America/Sao_Paulo' }).format(new Date(iso)) : '—';
  }

  protected tabHasError(l: Locale): boolean {
    return Object.keys(this.errors()).some((k) => k.startsWith(`translations.${l}.`));
  }

  private show(d: LibraryDetail): void {
    this.selected.set(d);
    const t = (l: Locale) => ({ alt_text: d.translations[l]?.alt_text ?? '', caption: d.translations[l]?.caption ?? '' });
    this.form.reset({ 'pt-BR': t('pt-BR'), en: t('en'), es: t('es') });
    setTimeout(() => document.getElementById('media-detail')?.focus());
  }
}
