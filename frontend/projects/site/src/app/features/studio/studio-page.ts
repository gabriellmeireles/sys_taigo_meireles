import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked, viewChild } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiInlineText } from '@tm/ui';
import type { PageData, PublicImage, StudioItem, StudioTheme } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n, TextKey } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { DirectChannels } from '../../shared/direct-channels';
import { YoutubeFacade } from '../../shared/youtube-facade';
import { ArtworkViewer } from '../artwork/artwork-viewer';

const THEMES: StudioTheme[] = ['space', 'process', 'backstage'];

/** Ateliê (docs/02 §3.7): mosaico editorial de fotos e vídeos, filtro por tema, 18 por vez. */
@Component({
  selector: 'tm-studio-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, DirectChannels, YoutubeFacade, ArtworkViewer, UiInlineText],
  templateUrl: './studio-page.html',
  styleUrl: './studio-page.scss',
})
export class StudioPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);

  /** ?tema=process (query, para compartilhar o filtro). */
  readonly tema = input<string | undefined>();
  protected readonly theme = computed<StudioTheme | null>(() => (THEMES as string[]).includes(this.tema() ?? '') ? (this.tema() as StudioTheme) : null);
  protected readonly themes = THEMES;

  protected readonly page = signal<PageData | null>(null);
  protected readonly items = signal<StudioItem[] | null>(null);
  protected readonly meta = signal<{ current_page: number; last_page: number } | null>(null);
  protected readonly error = signal(false);
  protected readonly loadingMore = signal(false);
  protected readonly photos = computed(() => (this.items() ?? []).map((i) => i.image).filter((i): i is PublicImage => !!i));
  private readonly viewer = viewChild(ArtworkViewer);

  constructor() {
    effect(() => {
      const locale = this.i18n.locale();
      untracked(() => this.api.page('studio', locale).subscribe({ next: (p) => this.page.set(p), error: () => this.page.set(null) }));
    });
    effect(() => {
      const locale = this.i18n.locale();
      const theme = this.theme();
      untracked(() => this.load(locale, theme, 1));
    });
  }

  protected label(theme: StudioTheme): string {
    return this.i18n.t(`studio.${theme}` as TextKey);
  }

  protected load(locale = this.i18n.locale(), theme = this.theme(), page = 1): void {
    this.error.set(false);
    if (page === 1) this.items.set(null);
    else this.loadingMore.set(true);
    this.api.studio(locale, theme, page).subscribe({
      next: (r) => {
        this.items.update((list) => (page === 1 ? r.data : [...(list ?? []), ...r.data]));
        this.meta.set(r.meta);
        this.loadingMore.set(false);
      },
      error: () => {
        this.error.set(true);
        this.loadingMore.set(false);
      },
    });
  }

  protected more(): void {
    const m = this.meta();
    if (m && m.current_page < m.last_page) this.load(this.i18n.locale(), this.theme(), m.current_page + 1);
  }

  protected open(image: PublicImage): void {
    this.viewer()?.open(this.photos().findIndex((p) => p.id === image.id));
  }
}
