import {
  ChangeDetectionStrategy, Component, ElementRef, computed, inject, input, signal, viewChild,
} from '@angular/core';
import type { PublicImage } from '../../core/api/models';
import { I18n } from '../../core/i18n';
import { Icon } from '../../shared/icon';

const MAX_ZOOM = 4;

/**
 * Visualizador em tela cheia (docs/06 §7.3): fundo preto, zoom de 1× a 4× (roda, pinça,
 * duplo clique, + / −), arrastar para mover, ← → para trocar de imagem, Esc fecha e devolve
 * o foco. Começa na versão "large" e troca para a "zoom" ao ampliar. Sem bloqueio de download.
 */
@Component({
  selector: 'tm-artwork-viewer',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [Icon],
  templateUrl: './artwork-viewer.html',
  styleUrl: './artwork-viewer.scss',
})
export class ArtworkViewer {
  protected readonly i18n = inject(I18n);
  readonly images = input.required<PublicImage[]>();
  readonly title = input('');

  protected readonly index = signal(0);
  protected readonly scale = signal(1);
  protected readonly x = signal(0);
  protected readonly y = signal(0);
  protected readonly dragging = signal(false);

  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dialog');
  private readonly stage = viewChild.required<ElementRef<HTMLElement>>('stage');
  private returnFocus: HTMLElement | null = null;
  private pointers = new Map<number, { x: number; y: number }>();
  private pinchStart: { distance: number; scale: number } | null = null;
  private dragStart: { x: number; y: number; ox: number; oy: number } | null = null;
  private swipeStart: { x: number; y: number } | null = null;

  protected readonly current = computed(() => this.images()[this.index()] ?? null);
  /** Maior versão só depois de ampliar (economiza dados no celular). */
  protected readonly src = computed(() => {
    const img = this.current();
    if (!img) return null;
    return this.scale() > 1 && img.zoom ? img.zoom.src : img.src;
  });
  /** Limite de zoom: não passa de 4× nem da resolução real da maior versão. */
  protected readonly maxScale = computed(() => {
    const img = this.current();
    const stage = this.stage()?.nativeElement;
    if (!img?.zoom || !stage) return MAX_ZOOM;
    const fit = Math.min(stage.clientWidth / img.zoom.width, stage.clientHeight / img.zoom.height);
    return Math.max(1, Math.min(MAX_ZOOM, 1 / fit));
  });
  protected readonly transform = computed(() => `translate(${this.x()}px, ${this.y()}px) scale(${this.scale()})`);

  open(index: number): void {
    this.returnFocus = document.activeElement as HTMLElement | null;
    this.index.set(index);
    this.reset();
    this.dialog().nativeElement.showModal();
  }

  close(): void {
    const d = this.dialog().nativeElement;
    if (d.open) d.close();
  }

  protected onClosed(): void {
    this.returnFocus?.focus();
    this.returnFocus = null;
  }

  protected prev(): void {
    if (this.images().length < 2) return;
    this.index.update((i) => (i - 1 + this.images().length) % this.images().length);
    this.reset();
  }

  protected next(): void {
    if (this.images().length < 2) return;
    this.index.update((i) => (i + 1) % this.images().length);
    this.reset();
  }

  protected zoomBy(factor: number): void {
    this.setScale(this.scale() * factor);
  }

  protected reset(): void {
    this.scale.set(1);
    this.x.set(0);
    this.y.set(0);
  }

  protected onKey(event: KeyboardEvent): void {
    switch (event.key) {
      case 'ArrowLeft': this.prev(); break;
      case 'ArrowRight': this.next(); break;
      case '+': case '=': this.zoomBy(1.5); break;
      case '-': this.zoomBy(1 / 1.5); break;
      case '0': this.reset(); break;
      default: return;
    }
    event.preventDefault();
  }

  protected onWheel(event: WheelEvent): void {
    event.preventDefault();
    this.setScale(this.scale() * (event.deltaY < 0 ? 1.2 : 1 / 1.2));
  }

  protected onDoubleClick(): void {
    if (this.scale() > 1) this.reset();
    else this.setScale(Math.min(2.5, this.maxScale()));
  }

  protected onPointerDown(event: PointerEvent): void {
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (this.pointers.size === 2) {
      this.pinchStart = { distance: this.distance(), scale: this.scale() };
      this.dragStart = null;
      this.swipeStart = null;
    } else if (this.scale() > 1) {
      this.dragStart = { x: event.clientX, y: event.clientY, ox: this.x(), oy: this.y() };
      this.dragging.set(true);
    } else {
      this.swipeStart = { x: event.clientX, y: event.clientY };
    }
  }

  protected onPointerMove(event: PointerEvent): void {
    if (!this.pointers.has(event.pointerId)) return;
    this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (this.pinchStart && this.pointers.size === 2) {
      this.setScale(this.pinchStart.scale * (this.distance() / this.pinchStart.distance));
    } else if (this.dragStart) {
      this.x.set(this.dragStart.ox + event.clientX - this.dragStart.x);
      this.y.set(this.dragStart.oy + event.clientY - this.dragStart.y);
    }
  }

  protected onPointerUp(event: PointerEvent): void {
    // Sem zoom: deslizar para os lados troca a imagem; para baixo fecha (celular)
    if (this.swipeStart && this.pointers.size === 1) {
      const dx = event.clientX - this.swipeStart.x;
      const dy = event.clientY - this.swipeStart.y;
      if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy)) {
        if (dx < 0) this.next(); else this.prev();
      } else if (dy > 100 && Math.abs(dy) > Math.abs(dx) && event.pointerType !== 'mouse') {
        this.close();
      }
    }
    this.pointers.delete(event.pointerId);
    if (this.pointers.size < 2) this.pinchStart = null;
    if (this.pointers.size === 0) {
      this.dragStart = null;
      this.swipeStart = null;
      this.dragging.set(false);
    }
  }

  private setScale(value: number): void {
    const next = Math.min(this.maxScale(), Math.max(1, value));
    if (next === 1) {
      this.x.set(0);
      this.y.set(0);
    } else {
      // Mantém o deslocamento proporcional ao novo zoom
      const ratio = next / this.scale();
      this.x.update((v) => v * ratio);
      this.y.update((v) => v * ratio);
    }
    this.scale.set(next);
  }

  private distance(): number {
    const [a, b] = [...this.pointers.values()];
    return Math.hypot(a.x - b.x, a.y - b.y);
  }
}
