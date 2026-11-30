import {
  ChangeDetectionStrategy, Component, DestroyRef, ElementRef, computed, effect, inject, input, signal, untracked, viewChild,
} from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { type SiteLocale, UiButton, UiSkeleton, UiState, UiStatusBadge } from '@tm/ui';
import { Subscription, forkJoin, of, catchError } from 'rxjs';
import type { ArtworkCardData, ArtworkDetail } from '../../core/api/models';
import { Analytics } from '../../core/analytics';
import { PublicApi } from '../../core/api/public-api';
import { I18n, TextKey } from '../../core/i18n';
import { Seo } from '../../core/seo';
import { SiteConfig } from '../../core/site-config';
import { ArtworkTile, priceLabel } from '../../shared/artwork-tile';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';
import { TextBlocks } from '../../shared/text-blocks';
import { YoutubeFacade } from '../../shared/youtube-facade';
import { ArtworkViewer } from './artwork-viewer';

/** "120 × 90 cm" no formato numérico do idioma. */
export function formatDimensions(d: ArtworkDetail['dimensions'], locale: SiteLocale): string | null {
  const values = [d.height_cm, d.width_cm, d.depth_cm].filter((v): v is number => v !== null && v > 0);
  if (values.length < 2) return null;
  const fmt = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 });
  return `${values.map((v) => fmt.format(v)).join(' × ')} cm`;
}

/**
 * Página da obra (docs/02 §3.5). Sem carrossel: imagem principal e miniaturas; cada imagem
 * abre o visualizador em tela cheia. Ficha técnica, status, preço (regra §7.5) e contato.
 */
@Component({
  selector: 'tm-artwork-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, UiStatusBadge, ArtworkTile, DirectChannels, Icon, YoutubeFacade, ArtworkViewer, TextBlocks],
  host: { '(window:scroll)': 'onScroll()' },
  templateUrl: './artwork-page.html',
  styleUrl: './artwork-page.scss',
})
export class ArtworkPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);
  private readonly seo = inject(Seo);
  private readonly analytics = inject(Analytics);
  /** Trocar o idioma recarrega a mesma obra: não conta outra visualização. */
  private viewedId: number | null = null;

  readonly slug = input.required<string>();

  protected readonly artwork = signal<ArtworkDetail | null>(null);
  protected readonly related = signal<ArtworkCardData[]>([]);
  protected readonly state = signal<'loading' | 'ready' | 'not-found' | 'error'>('loading');
  protected readonly failed = signal<Set<number>>(new Set());
  protected readonly showFloatingBar = signal(false);

  private readonly viewer = viewChild(ArtworkViewer);
  private readonly actions = viewChild<ElementRef<HTMLElement>>('actions');
  private request?: Subscription;

  protected readonly path = (key: Parameters<SiteConfig['pagePath']>[0]) => this.config.pagePath(key, this.i18n.locale());
  protected readonly statusLabel = computed(() => {
    const a = this.artwork();
    return a ? this.i18n.t(`status.${a.status}` as TextKey) : '';
  });
  protected readonly price = computed(() => {
    const a = this.artwork();
    return a ? priceLabel(a, this.i18n, this.config) : null;
  });
  protected readonly dimensions = computed(() => {
    const a = this.artwork();
    return a ? formatDimensions(a.dimensions, this.i18n.locale()) : null;
  });
  protected readonly texts = computed(() => this.config.texts(this.i18n.locale()));
  protected readonly seriesLink = computed(() => {
    const s = this.artwork()?.series;
    return s ? { path: this.path('gallery'), query: { series: s.slug } } : null;
  });
  protected readonly relatedTitle = computed(() => {
    // Só "da série" quando todas as relacionadas são da mesma série (a lista é completada pela técnica)
    const a = this.artwork();
    const sameSeries = !!a?.series && this.related().every((r) => r.series_id === a.series!.id);
    return sameSeries ? this.i18n.t('artwork.moreFromSeries') : this.i18n.t('artwork.related');
  });
  /** Proporção da imagem principal para o skeleton e a moldura (evita "pulos" no layout). */
  protected readonly ratio = computed(() => {
    const img = this.artwork()?.images[0];
    return img?.width && img?.height ? `${img.width} / ${img.height}` : '4 / 5';
  });

  constructor() {
    effect(() => {
      const slug = this.slug();
      const locale = this.i18n.locale();
      untracked(() => this.load(slug, locale));
    });

    inject(DestroyRef).onDestroy(() => this.request?.unsubscribe());
  }

  protected load(slug = this.slug(), locale = this.i18n.locale()): void {
    this.request?.unsubscribe();
    this.state.set('loading');
    this.request = forkJoin({
      artwork: this.api.artwork(slug, locale),
      related: this.api.related(slug, locale).pipe(catchError(() => of([]))),
    }).subscribe({
      next: ({ artwork, related }) => {
        this.artwork.set(artwork);
        this.related.set(related);
        this.failed.set(new Set());
        this.state.set('ready');
        this.seo.setAlternates(artwork.alternates);
        if (artwork.id !== this.viewedId) {
          this.viewedId = artwork.id;
          this.analytics.artworkView(artwork.slug);
        }
      },
      error: (e: HttpErrorResponse) => this.state.set(e.status === 404 ? 'not-found' : 'error'),
    });
  }

  /** Celular: a barra fixa de contato aparece depois que as ações da ficha saem da tela, para cima. */
  protected onScroll(): void {
    const el = this.actions()?.nativeElement;
    this.showFloatingBar.set(!!el && el.getBoundingClientRect().bottom < 0);
  }

  protected openViewer(index: number): void {
    this.viewer()?.open(index);
  }

  protected imageFailed(id: number): void {
    this.failed.update((s) => new Set(s).add(id));
  }
}
