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
  /**
   * Destaque, manifesto, apresentação e banners na ordem do painel (seções vazias ficam de fora). Sem a seção
   * "Obra em destaque" no painel, o destaque (primeira obra da galeria) vem primeiro, como antes.
   */
  protected readonly blocks = computed<HomeBlock[]>(() => {
    const d = this.data();
    if (!d) return [];
    const blocks: HomeBlock[] = [];
    for (const s of d.sections) {
      if (s.type === 'hero_artwork') {
        if (d.hero && !blocks.some((b) => b.kind === 'hero')) blocks.push({ kind: 'hero' });
      } else if ((s.type === 'manifesto' || s.type === 'intro') && (s.heading || s.body)
        && !blocks.some((b) => b.kind === s.type)) {
        blocks.push({ kind: s.type, section: s });
      } else if (s.type === 'banner' && s.image?.src) {
        blocks.push({ kind: 'banner', section: s });
      }
    }
    if (d.hero && !blocks.some((b) => b.kind === 'hero')) blocks.unshift({ kind: 'hero' });
    return blocks;
  });
  /** Botão do banner: página do site (no idioma atual) ou endereço externo. Sem destino ou sem texto, sem botão. */
  protected bannerLink(s: HomeSection): { path?: string; url?: string } | null {
    if (!s.cta_label) return null;
    if (s.settings.link_url) return { url: s.settings.link_url };
    const page = s.settings.link_page as Parameters<SiteConfig['pagePath']>[0] | undefined;
    return page ? { path: this.path(page) } : null;
  }

  /** Margem do banner escolhida no painel; null = a normal das seções (--section-gap). */
  protected margin(value: string | undefined): string | null {
    return ({ none: '0', small: 'calc(var(--section-gap) / 2)', large: 'calc(var(--section-gap) * 1.5)' } as Record<string, string>)[value ?? ''] ?? null;
  }

  protected blockKey(b: HomeBlock): string {
    return b.kind === 'hero' ? 'hero' : `${b.kind}-${b.section.id}`;
  }

  /** O cabeçalho só fica sobre a imagem quando o destaque é a primeira coisa da página. */
  protected readonly heroFirst = computed(() => this.blocks()[0]?.kind === 'hero');
  protected readonly path = (key: Parameters<SiteConfig['pagePath']>[0]) => this.config.pagePath(key, this.i18n.locale());

  constructor() {
    // Recarrega ao trocar de idioma (mesmo componente, outra rota)
    effect(() => this.load(this.i18n.locale()));
    effect(() => this.layout.headerOverlay.set(this.heroFirst() && this.hero()?.tone === 'dark'));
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

}

type HomeBlock = { kind: 'hero' } | { kind: 'manifesto' | 'intro' | 'banner'; section: HomeSection };
