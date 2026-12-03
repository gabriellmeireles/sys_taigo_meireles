import {
  ChangeDetectionStrategy, Component, DestroyRef, ElementRef, inject, input, output, signal, viewChild,
} from '@angular/core';
import { UiButton, UiSkeleton, UiState } from '@tm/ui';
import { Subject, Subscription, debounceTime } from 'rxjs';
import { errorMessage } from '../core/api/errors';
import { LibraryItem, MediaLibraryApi } from '../core/api/media-library.api';
import { Media } from '../core/api/models';

/**
 * Janela para escolher imagens já cadastradas na Mídia (alternativa ao upload).
 * Abre com open(); devolve as escolhidas em (picked). Em campos de uma imagem só, um clique escolhe;
 * em campos de várias, marca-se quantas quiser e confirma.
 */
@Component({
  selector: 'adm-media-picker',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiButton, UiSkeleton, UiState],
  template: `
    <dialog #dlg class="ui-dialog adm-picker" [attr.aria-labelledby]="titleId" (close)="onClose()">
      <div class="adm-picker__body">
        <div class="adm-picker__head">
          <h2 class="ui-dialog__title" [id]="titleId">Escolher da Mídia</h2>
          <button uiButton="link" type="button" (click)="dlg.close()">Fechar</button>
        </div>
        <label class="adm-picker__search">
          <span class="ui-visually-hidden">Buscar pelo nome do arquivo</span>
          <input class="ui-input" type="search" placeholder="Buscar pelo nome do arquivo…" (input)="search$.next($any($event.target).value)" />
        </label>

        <div class="adm-picker__list">
          @if (error()) {
            <ui-state kind="error" [title]="error()!">
              <button uiButton="secondary" type="button" (click)="load()">Tentar novamente</button>
            </ui-state>
          } @else if (items() === null) {
            <ui-skeleton shape="text" [lines]="6" />
          } @else if (items()!.length === 0) {
            <ui-state title="Nenhuma imagem encontrada na Mídia." />
          } @else {
            <ul class="adm-picker__grid" role="list">
              @for (m of items(); track m.id) {
                <li>
                  <button type="button" class="adm-picker__item" [class.is-checked]="chosen().has(m.id)"
                          [disabled]="m.status !== 'ready' || excluded().includes(m.id)"
                          [attr.aria-pressed]="multiple() ? chosen().has(m.id) : null"
                          (click)="toggle(m)">
                    <span class="adm-picker__thumb" [style.background-color]="m.dominant_color">
                      @if (m.preview_url) { <img [src]="m.preview_url" alt="" loading="lazy" /> }
                      @if (chosen().has(m.id)) { <span class="adm-picker__check" aria-hidden="true">✓</span> }
                    </span>
                    <span class="adm-picker__name">{{ m.original_filename }}</span>
                    @if (excluded().includes(m.id)) { <span class="adm-picker__note">Já está neste campo</span> }
                    @else if (m.status !== 'ready') { <span class="adm-picker__note">Ainda processando</span> }
                  </button>
                </li>
              }
            </ul>
            @if (lastPage() > page()) {
              <button uiButton="secondary" type="button" class="adm-picker__more" [loading]="loading()" (click)="more()">Carregar mais</button>
            }
          }
        </div>

        @if (multiple()) {
          <div class="ui-dialog__actions">
            <span class="adm-picker__count">{{ chosen().size }} selecionada(s)</span>
            <button uiButton="secondary" type="button" (click)="dlg.close()">Cancelar</button>
            <button uiButton="primary" type="button" [disabled]="chosen().size === 0" (click)="confirm()">Usar selecionadas</button>
          </div>
        }
      </div>
    </dialog>
  `,
})
export class MediaPicker {
  private static counter = 0;
  private readonly api = inject(MediaLibraryApi);
  protected readonly titleId = `adm-picker-${MediaPicker.counter++}`;

  readonly multiple = input(false);
  /** Imagens que já estão no campo (não podem ser escolhidas de novo). */
  readonly excluded = input<number[]>([]);
  readonly picked = output<Media[]>();

  protected readonly items = signal<LibraryItem[] | null>(null);
  protected readonly error = signal<string | null>(null);
  protected readonly loading = signal(false);
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected readonly chosen = signal<Map<number, LibraryItem>>(new Map());
  protected readonly search$ = new Subject<string>();
  private q = '';
  private request?: Subscription;
  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dlg');

  constructor() {
    const sub = this.search$.pipe(debounceTime(300)).subscribe((q) => {
      this.q = q;
      this.load();
    });
    inject(DestroyRef).onDestroy(() => {
      sub.unsubscribe();
      this.request?.unsubscribe();
    });
  }

  open(): void {
    this.chosen.set(new Map());
    this.dialog().nativeElement.showModal();
    this.load();
  }

  protected load(page = 1): void {
    this.request?.unsubscribe();
    this.loading.set(true);
    this.error.set(null);
    if (page === 1) this.items.set(null);
    this.request = this.api.list({ kind: 'image', filter: '', used_in: '', q: this.q, page }).subscribe({
      next: (r) => {
        this.loading.set(false);
        this.page.set(r.meta.current_page);
        this.lastPage.set(r.meta.last_page);
        this.items.update((list) => (page === 1 ? r.data : [...(list ?? []), ...r.data]));
      },
      error: (e) => {
        this.loading.set(false);
        this.error.set(errorMessage(e, 'Não foi possível carregar a Mídia.'));
      },
    });
  }

  protected more(): void {
    this.load(this.page() + 1);
  }

  protected toggle(m: LibraryItem): void {
    if (!this.multiple()) {
      this.picked.emit([m]);
      this.dialog().nativeElement.close();
      return;
    }
    this.chosen.update((map) => {
      const next = new Map(map);
      if (next.has(m.id)) next.delete(m.id);
      else next.set(m.id, m);
      return next;
    });
  }

  protected confirm(): void {
    this.picked.emit([...this.chosen().values()]);
    this.dialog().nativeElement.close();
  }

  protected onClose(): void {
    this.request?.unsubscribe();
  }
}
