import { ChangeDetectionStrategy, Component, DestroyRef, effect, inject, input, output, signal, untracked } from '@angular/core';
import { UiButton, UiProgress } from '@tm/ui';
import { Media } from '../core/api/models';
import { ACCEPTED_TYPES, ImageUploads, MAX_UPLOAD_MB } from '../features/artworks/image-uploads';
import { MediaPicker } from './media-picker';

/**
 * Campo de imagem (uma ou várias) com envio, progresso, processamento e ordem.
 * O editor lê o resultado com ids() / id() ao salvar; busy() indica envio em andamento.
 */
@Component({
  selector: 'adm-image-field',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiButton, UiProgress, MediaPicker],
  providers: [ImageUploads],
  template: `
    <p class="ui-field__label">{{ label() }} @if (required()) { <span class="ui-field__required" aria-hidden="true">*</span> }</p>
    @if (multiple() || images.items().length === 0) {
      <!-- Duas origens lado a lado: enviar do computador ou escolher na Mídia -->
      <div class="adm-source">
        <label class="adm-dropzone adm-dropzone--compact adm-source__option" [class.is-dragging]="dragging()"
               (dragover)="$event.preventDefault(); dragging.set(true)" (dragleave)="dragging.set(false)" (drop)="onDrop($event)">
          <input type="file" [multiple]="multiple()" [accept]="accept" class="ui-visually-hidden"
                 (change)="onFiles($any($event.target).files); $any($event.target).value = ''" />
          <svg class="adm-source__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V4m0 0-4 4m4-4 4 4M5 15v4h14v-4" /></svg>
          <span>Arraste {{ multiple() ? 'imagens' : 'a imagem' }} aqui ou <span class="ui-btn ui-btn--link">selecione</span></span>
          <span class="ui-caption">{{ hint() || ('JPG, PNG, TIFF ou WebP, até ' + maxMb + ' MB.') }}</span>
        </label>
        <span class="adm-source__or" aria-hidden="true">ou</span>
        <button type="button" class="adm-source__option adm-source__media" (click)="picker.open()">
          <svg class="adm-source__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z" /></svg>
          <span>Escolher da <span class="adm-source__strong">Mídia</span></span>
          <span class="ui-caption">{{ multiple() ? 'Imagens' : 'Uma imagem' }} que já {{ multiple() ? 'estão' : 'está' }} na biblioteca.</span>
        </button>
      </div>
    }
    <adm-media-picker #picker [multiple]="multiple()" [excluded]="images.mediaIds()" (picked)="onPicked($event)" />
    @if (error()) { <p class="ui-field__error">{{ error() }}</p> }
    @for (p of problems(); track p) { <p class="ui-field__error">{{ p }}</p> }

    @if (images.items().length) {
      <ol class="adm-images">
        @for (img of images.items(); track img.key; let i = $index, first = $first, last = $last) {
          <li class="adm-image">
            <div class="adm-image__preview" [style.background-color]="img.media?.dominant_color">
              @if (img.media?.preview_url) { <img [src]="img.media!.preview_url" [alt]="'Imagem ' + (i + 1)" /> }
            </div>
            <div class="adm-image__info">
              <span class="ui-body-sm">{{ img.fileName }}</span>
              @switch (img.state) {
                @case ('uploading') { <ui-progress [value]="img.progress" [label]="'Enviando ' + img.fileName" /> }
                @case ('processing') { <ui-progress [label]="'Gerando versões de ' + img.fileName" /><span class="ui-caption">Gerando versão otimizada…</span> }
                @case ('failed') { <span class="ui-field__error">{{ img.error }}</span> }
                @case ('ready') { <span class="ui-caption">{{ img.media?.width }} × {{ img.media?.height }} px</span> }
              }
            </div>
            <div class="adm-image__actions">
              @if (multiple()) {
                <button uiButton="secondary" type="button" class="adm-icon-btn" [disabled]="first" (click)="images.move(i, -1)" [attr.aria-label]="'Mover imagem ' + (i + 1) + ' para cima'">↑</button>
                <button uiButton="secondary" type="button" class="adm-icon-btn" [disabled]="last" (click)="images.move(i, 1)" [attr.aria-label]="'Mover imagem ' + (i + 1) + ' para baixo'">↓</button>
              }
              <button uiButton="link" type="button" (click)="images.remove(img.key)">{{ multiple() || !required() ? 'Remover' : 'Trocar' }}</button>
            </div>
          </li>
        }
      </ol>
    }
  `,
})
export class ImageField {
  protected readonly images = inject(ImageUploads);
  protected readonly accept = ACCEPTED_TYPES.join(',');
  protected readonly maxMb = MAX_UPLOAD_MB;

  readonly label = input.required<string>();
  readonly hint = input<string | null>(null);
  readonly multiple = input(false);
  readonly required = input(false);
  readonly error = input<string | null>(null);
  /** Imagens já salvas (carregadas uma vez, quando chegam). */
  readonly initial = input<(Media | null)[] | null>(null);
  readonly changed = output<void>();

  protected readonly dragging = signal(false);
  protected readonly problems = signal<string[]>([]);
  private loaded = false;

  constructor() {
    effect(() => {
      const initial = this.initial();
      if (initial === null || this.loaded) return;
      this.loaded = true;
      untracked(() => this.images.load(initial.filter((m): m is Media => !!m).map((media) => ({ media, is_primary: false }))));
    });
    effect(() => {
      if (this.images.changed()) this.changed.emit();
    });
    inject(DestroyRef).onDestroy(() => this.images.destroy());
  }

  /** Ids prontos, na ordem. */
  ids(): number[] {
    return this.images.payload().map((p) => p.media_file_id);
  }

  id(): number | null {
    return this.ids()[0] ?? null;
  }

  busy(): boolean {
    return this.images.busy();
  }

  /** Reinicia com outras imagens (ex.: abrir outro item no mesmo editor). */
  reset(media: (Media | null)[]): void {
    this.loaded = true;
    this.problems.set([]);
    this.images.load(media.filter((m): m is Media => !!m).map((m) => ({ media: m, is_primary: false })));
  }

  protected onFiles(files: FileList | null): void {
    if (!files?.length) return;
    const list = this.multiple() ? Array.from(files) : [files[0]];
    if (!this.multiple()) this.images.items().forEach((i) => this.images.remove(i.key));
    this.problems.set(this.images.add(list));
  }

  /** Escolhidas na Mídia: entram sem novo envio (campo de uma imagem: substitui). */
  protected onPicked(media: Media[]): void {
    this.problems.set([]);
    this.images.addExisting(media, !this.multiple());
  }

  protected onDrop(event: DragEvent): void {
    event.preventDefault();
    this.dragging.set(false);
    this.onFiles(event.dataTransfer?.files ?? null);
  }
}
