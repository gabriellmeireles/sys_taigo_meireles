import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState } from '@tm/ui';
import type { ExhibitionDetail } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n } from '../../core/i18n';
import { Seo } from '../../core/seo';
import { SiteConfig } from '../../core/site-config';
import { ArtworkTile } from '../../shared/artwork-tile';
import { formatRange } from '../../shared/dates';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';
import { TextBlocks } from '../../shared/text-blocks';
import { YoutubeFacade } from '../../shared/youtube-facade';
import { ArtworkViewer } from '../artwork/artwork-viewer';

/** Página da exposição (docs/02 §3.6): local, datas, texto, imagens, vídeo e obras exibidas. */
@Component({
  selector: 'tm-exhibition-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, ArtworkTile, DirectChannels, Icon, TextBlocks, YoutubeFacade, ArtworkViewer],
  templateUrl: './exhibition-page.html',
  styleUrl: './exhibition-page.scss',
})
export class ExhibitionPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);
  private readonly seo = inject(Seo);

  readonly slug = input.required<string>();
  protected readonly data = signal<ExhibitionDetail | null>(null);
  protected readonly state = signal<'loading' | 'ready' | 'not-found' | 'error'>('loading');
  private readonly viewer = viewChild(ArtworkViewer);

  protected readonly listPath = computed(() => this.config.pagePath('exhibitions', this.i18n.locale()));
  protected readonly dates = computed(() => {
    const e = this.data();
    return e ? formatRange(e.start_date, e.end_date, this.i18n.locale()) : '';
  });
  protected readonly place = computed(() => {
    const e = this.data();
    return e ? [e.venue_name, e.city].filter(Boolean).join(', ') : '';
  });

  constructor() {
    effect(() => {
      const slug = this.slug();
      const locale = this.i18n.locale();
      untracked(() => this.load(slug, locale));
    });
  }

  protected load(slug = this.slug(), locale = this.i18n.locale()): void {
    this.state.set('loading');
    this.api.exhibition(slug, locale).subscribe({
      next: (e) => {
        this.data.set(e);
        this.state.set('ready');
        this.seo.setAlternates(e.alternates);
      },
      error: (err: HttpErrorResponse) => this.state.set(err.status === 404 ? 'not-found' : 'error'),
    });
  }

  protected open(index: number): void {
    this.viewer()?.open(index);
  }
}
