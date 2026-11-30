import {
  ChangeDetectionStrategy, Component, DestroyRef, ElementRef, afterNextRender, computed, inject, input, signal,
} from '@angular/core';

export interface LineSeries {
  key: string;
  label: string;
  color: string;
}

export interface LinePoint {
  /** Rótulo curto do eixo (ex.: "28/11", "14h") */
  label: string;
  /** Rótulo completo no tooltip (ex.: "sex., 28 de nov.") */
  title: string;
  values: Record<string, number>;
}

const PAD = { top: 16, right: 16, bottom: 28, left: 44 };
const HEIGHT = 260;

/**
 * Gráfico de linhas em SVG (docs/07 §8.7): linhas de 2px, um único eixo, grade discreta,
 * legenda sempre visível, rótulo do último valor, cruz que acompanha o ponteiro e o teclado
 * (setas) com tooltip de todas as séries. Os números também ficam na tabela do painel.
 */
@Component({
  selector: 'adm-line-chart',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ul class="lc-legend" aria-hidden="true">
      @for (s of series(); track s.key) {
        <li><span class="lc-key" [style.background]="s.color"></span>{{ s.label }}</li>
      }
    </ul>
    <div class="lc-frame">
      <svg [attr.width]="width()" [attr.height]="height" role="img" [attr.aria-label]="ariaLabel()"
           tabindex="0" (pointermove)="onPointer($event)" (pointerleave)="active.set(null)"
           (keydown)="onKey($event)" (blur)="active.set(null)">
        @for (t of ticks(); track t.value) {
          <line class="lc-grid" [attr.x1]="pad.left" [attr.x2]="width() - pad.right" [attr.y1]="t.y" [attr.y2]="t.y" />
          <text class="lc-tick" [attr.x]="pad.left - 8" [attr.y]="t.y" dy="0.32em" text-anchor="end">{{ t.text }}</text>
        }
        <line class="lc-base" [attr.x1]="pad.left" [attr.x2]="width() - pad.right" [attr.y1]="y(0)" [attr.y2]="y(0)" />
        @for (l of xLabels(); track l.i) {
          <text class="lc-tick" [attr.x]="x(l.i)" [attr.y]="height - 8" text-anchor="middle">{{ l.text }}</text>
        }
        @for (s of series(); track s.key) {
          <path class="lc-area" [attr.d]="area(s.key)" [attr.fill]="s.color" />
        }
        @for (s of series(); track s.key) {
          <path class="lc-line" [attr.d]="line(s.key)" [attr.stroke]="s.color" />
        }
        @if (active() !== null) {
          <line class="lc-cross" [attr.x1]="x(active()!)" [attr.x2]="x(active()!)" [attr.y1]="pad.top" [attr.y2]="y(0)" />
          @for (s of series(); track s.key) {
            <circle class="lc-dot" [attr.cx]="x(active()!)" [attr.cy]="y(points()[active()!].values[s.key])" r="4" [attr.fill]="s.color" />
          }
        } @else if (points().length) {
          @for (s of series(); track s.key) {
            <circle class="lc-dot" [attr.cx]="x(last())" [attr.cy]="y(points()[last()].values[s.key])" r="4" [attr.fill]="s.color" />
          }
        }
      </svg>
      @if (active() !== null) {
        <div class="lc-tip" [style.left.px]="tipLeft()" role="status">
          <strong class="lc-tip__title">{{ points()[active()!].title }}</strong>
          @for (s of series(); track s.key) {
            <span class="lc-tip__row">
              <span class="lc-tip__key" [style.background]="s.color"></span>
              <b>{{ fmt(points()[active()!].values[s.key]) }}</b> {{ s.label }}
            </span>
          }
        </div>
      }
    </div>
  `,
  styles: `
    :host { display: block; }
    .lc-legend { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0 0 var(--space-3); padding: 0;
      list-style: none; font-size: var(--fs-body-sm); color: var(--text); }
    .lc-legend li { display: inline-flex; align-items: center; gap: var(--space-2); }
    .lc-key { display: inline-block; width: 16px; height: 2px; border-radius: 1px; }
    .lc-frame { position: relative; }
    svg { display: block; max-width: 100%; overflow: visible; touch-action: pan-y; }
    svg:focus-visible { outline: 2px solid var(--focus); outline-offset: 4px; }
    .lc-grid { stroke: #ebe8e6; stroke-width: 1; }
    .lc-base { stroke: var(--border-decor); stroke-width: 1; }
    .lc-tick { fill: var(--text-muted); font-size: 11px; font-variant-numeric: tabular-nums; }
    .lc-line { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
    .lc-area { opacity: 0.08; }
    .lc-cross { stroke: var(--color-graphite); stroke-width: 1; }
    .lc-dot { stroke: var(--color-paper); stroke-width: 2; }
    .lc-tip { position: absolute; top: 0; z-index: 2; min-width: 150px; padding: var(--space-2) var(--space-3);
      background: var(--color-paper); border: 1px solid var(--border-decor); box-shadow: 0 4px 16px rgb(0 0 0 / 0.08);
      font-size: var(--fs-caption); pointer-events: none; display: grid; gap: 2px; }
    .lc-tip__title { font-weight: 600; color: var(--text); margin-bottom: 2px; }
    .lc-tip__row { display: flex; align-items: center; gap: var(--space-2); color: var(--text-muted); }
    .lc-tip__row b { color: var(--text); font-variant-numeric: tabular-nums; }
    .lc-tip__key { display: inline-block; width: 12px; height: 2px; }
  `,
})
export class LineChart {
  readonly series = input.required<LineSeries[]>();
  readonly points = input.required<LinePoint[]>();
  readonly ariaLabel = input('Gráfico de linhas');

  protected readonly pad = PAD;
  protected readonly height = HEIGHT;
  protected readonly width = signal(640);
  protected readonly active = signal<number | null>(null);
  protected readonly last = computed(() => this.points().length - 1);

  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly nf = new Intl.NumberFormat('pt-BR');

  /** Topo do eixo arredondado para um número "limpo". */
  private readonly max = computed(() => {
    let m = 0;
    for (const p of this.points()) for (const s of this.series()) m = Math.max(m, p.values[s.key] ?? 0);
    return niceMax(m);
  });

  protected readonly ticks = computed(() => {
    const max = this.max();
    const step = max / 4;
    return [1, 2, 3, 4].map((i) => ({ value: step * i, y: this.y(step * i), text: this.compact(step * i) }));
  });

  /** No máximo ~8 rótulos no eixo X, sempre incluindo o último. */
  protected readonly xLabels = computed(() => {
    const pts = this.points();
    const every = Math.max(1, Math.ceil(pts.length / Math.max(2, Math.floor((this.width() - PAD.left - PAD.right) / 72))));
    return pts.map((p, i) => ({ i, text: p.label })).filter((l) => l.i % every === 0 || l.i === pts.length - 1)
      .filter((l, idx, arr) => !(idx === arr.length - 2 && arr[arr.length - 1].i - l.i < every / 2));
  });

  protected readonly tipLeft = computed(() => {
    const i = this.active();
    if (i === null) return 0;
    const px = this.x(i);
    return px > this.width() - 180 ? px - 166 : px + 12;
  });

  constructor() {
    const destroy = inject(DestroyRef);
    afterNextRender(() => {
      const ro = new ResizeObserver(([e]) => this.width.set(Math.max(280, Math.floor(e.contentRect.width))));
      ro.observe(this.host.nativeElement);
      destroy.onDestroy(() => ro.disconnect());
    });
  }

  protected x(i: number): number {
    const n = this.points().length;
    const w = this.width() - PAD.left - PAD.right;
    return PAD.left + (n <= 1 ? w / 2 : (w * i) / (n - 1));
  }

  protected y(v: number): number {
    const h = HEIGHT - PAD.top - PAD.bottom;
    return PAD.top + h - (h * (v || 0)) / this.max();
  }

  protected line(key: string): string {
    return this.points().map((p, i) => `${i ? 'L' : 'M'}${this.x(i)},${this.y(p.values[key])}`).join(' ');
  }

  protected area(key: string): string {
    const pts = this.points();
    if (!pts.length) return '';
    return `${this.line(key)} L${this.x(pts.length - 1)},${this.y(0)} L${this.x(0)},${this.y(0)} Z`;
  }

  protected onPointer(e: PointerEvent): void {
    const svg = e.currentTarget as SVGElement;
    const px = e.clientX - svg.getBoundingClientRect().left;
    const n = this.points().length;
    if (!n) return;
    const w = this.width() - PAD.left - PAD.right;
    const i = n <= 1 ? 0 : Math.round(((px - PAD.left) / w) * (n - 1));
    this.active.set(Math.min(n - 1, Math.max(0, i)));
  }

  protected onKey(e: KeyboardEvent): void {
    const n = this.points().length;
    if (!n) return;
    const cur = this.active() ?? n - 1;
    const next = e.key === 'ArrowLeft' ? cur - 1 : e.key === 'ArrowRight' ? cur + 1
      : e.key === 'Home' ? 0 : e.key === 'End' ? n - 1 : null;
    if (next === null) {
      if (e.key === 'Escape') this.active.set(null);
      return;
    }
    e.preventDefault();
    this.active.set(Math.min(n - 1, Math.max(0, next)));
  }

  protected fmt(v: number | undefined): string {
    return this.nf.format(v ?? 0);
  }

  private compact(v: number): string {
    return v >= 10000 ? `${this.nf.format(Math.round(v / 1000))} mil` : this.nf.format(Math.round(v));
  }
}

/** 0–4 → 4; 7 → 8; 23 → 40; 130 → 200 … (sempre divisível em 4 passos inteiros). */
export function niceMax(v: number): number {
  if (v <= 4) return 4;
  const raw = v / 4;
  const mag = 10 ** Math.floor(Math.log10(raw));
  const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw && Number.isInteger(s)) ?? Math.ceil(raw);
  return step * 4;
}
