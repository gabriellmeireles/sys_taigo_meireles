import { ChangeDetectionStrategy, Component, DestroyRef, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiInlineText, UiRichText } from '@tm/ui';
import type { HomeData, HomeSection } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n } from '../../core/i18n';
import { LayoutState } from '../../core/layout-state';
import { SiteConfig } from '../../core/site-config';
import { ArtworkTile } from '../../shared/artwork-tile';
import { DirectChannels } from '../../shared/direct-channels';
import { formatRange } from '../../shared/dates';
import { Icon } from '../../shared/icon';

/**
 * Início (docs/02 §3.1): obra em destaque, manifesto e apresentação (se cadastrados),
 * obras recentes, chamada para disponíveis e contato. Seções vazias ficam ocultas.
 * Instagram depende da integração (P-22).
 */
@Component({
  selector: 'tm-home-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, ArtworkTile, DirectChannels, Icon, UiInlineText, UiRichText],
  templateUrl: './home-page.html',
  styleUrl: './home-page.scss',
})
export class HomePage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);
  private readonly layout = inject(LayoutState);

  protected readonly data = signal<HomeData | null>(null);
  protected readonly error = signal(false);

  protected readonly hero = computed(() => this.data()?.hero ?? null);
  protected readonly manifesto = computed(() => this.section('manifesto'));
  protected readonly intro = computed(() => this.section('intro'));
  protected readonly path = (key: Parameters<SiteConfig['pagePath']>[0]) => this.config.pagePath(key, this.i18n.locale());

  constructor() {
    // Recarrega ao trocar de idioma (mesmo componente, outra rota)
    effect(() => this.load(this.i18n.locale()));
    effect(() => this.layout.headerOverlay.set(this.hero()?.tone === 'dark'));
    inject(DestroyRef).onDestroy(() => this.layout.headerOverlay.set(false));
  }

  protected load(locale = this.i18n.locale()): void {
    this.error.set(false);
    this.api.home(locale).subscribe({
      next: (d) => this.data.set(d),
      error: () => this.error.set(true),
    });
  }

  protected place(e: { venue_name: string; city: string | null }): string {
    return [e.venue_name, e.city].filter(Boolean).join(', ');
  }

  protected range(start: string, end: string | null): string {
    return formatRange(start, end, this.i18n.locale());
  }

  private section(type: string): HomeSection | null {
    return this.data()?.sections.find((s) => s.type === type && (s.heading || s.body)) ?? null;
  }
}
