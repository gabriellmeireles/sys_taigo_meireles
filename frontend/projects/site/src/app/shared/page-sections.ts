import { ChangeDetectionStrategy, Component, computed, inject, input, viewChild } from '@angular/core';
import type { HomeSection, PublicImage } from '../core/api/models';
import { I18n } from '../core/i18n';
import { ArtworkViewer } from '../features/artwork/artwork-viewer';
import { UiRichText, UiInlineText } from '@tm/ui';

/**
 * Seções configuráveis do Sobre (docs/02 §3.2): texto, imagem + texto (esq./dir.), citação,
 * imagem larga, par de imagens e linha do tempo. Fotos abrem em tela cheia (sem bloqueio de download).
 */
@Component({
  selector: 'tm-page-sections',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ArtworkViewer, UiRichText, UiInlineText],
  templateUrl: './page-sections.html',
  styleUrl: './page-sections.scss',
})
export class PageSections {
  protected readonly i18n = inject(I18n);
  readonly sections = input.required<HomeSection[]>();

  /** Todas as imagens das seções, na ordem, para o visualizador navegar entre elas. */
  protected readonly images = computed(() =>
    this.sections().flatMap((s) => [s.image, s.image_2]).filter((i): i is PublicImage => !!i?.src));
  private readonly viewer = viewChild(ArtworkViewer);

  protected open(image: PublicImage | null | undefined): void {
    const index = this.images().findIndex((i) => i.id === image?.id);
    if (index >= 0) this.viewer()?.open(index);
  }
}
