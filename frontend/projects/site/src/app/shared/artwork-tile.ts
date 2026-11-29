import { ChangeDetectionStrategy, Component, computed, inject, input } from '@angular/core';
import { UiArtworkCard, displayPrice } from '@tm/ui';
import type { ArtworkCardData } from '../core/api/models';
import { I18n, TextKey } from '../core/i18n';
import { SiteConfig } from '../core/site-config';

/** Preço formatado conforme §7.5 (a API já omite os valores quando a regra não permite). */
export function priceLabel(a: ArtworkCardData, i18n: I18n, config: SiteConfig): string | null {
  const locale = i18n.locale();
  const price = displayPrice(
    { status: a.status, showPrice: a.show_price, priceBrl: a.price_brl, priceUsd: a.price_usd },
    locale,
    config.data().hide_price_unless_available,
  );
  if (price) return price;
  if (a.status !== 'available') return null;
  return config.texts(locale).price_on_request_label ?? i18n.t('price.onRequest');
}

/** Card de obra do site, com textos no idioma atual. Preço só em "Disponíveis" (S-07). */
@Component({
  selector: 'tm-artwork-tile',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiArtworkCard],
  template: `
    <ui-artwork-card
      [link]="artwork().path"
      [title]="artwork().title"
      [meta]="meta()"
      [imageSrc]="artwork().image?.src ?? ''"
      [imageSrcset]="artwork().image?.srcset ?? null"
      [imageAlt]="artwork().image?.alt ?? artwork().title"
      [imageWidth]="artwork().image?.width ?? null"
      [imageHeight]="artwork().image?.height ?? null"
      [placeholderColor]="null"
      [frame]="config.data().artwork_frame_bg"
      [status]="artwork().status"
      [statusLabel]="statusLabel()"
      [price]="withPrice() ? price() : null"
      [eager]="eager()"
      [sizes]="sizes()"
    />
  `,
})
export class ArtworkTile {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);

  readonly artwork = input.required<ArtworkCardData>();
  readonly withPrice = input(false);
  readonly eager = input(false);
  readonly sizes = input('(min-width: 1024px) 25vw, (min-width: 768px) 33vw, 50vw');

  protected readonly meta = computed(() => [this.artwork().year, this.artwork().technique].filter(Boolean).join(' · '));
  protected readonly statusLabel = computed(() => this.i18n.t(`status.${this.artwork().status}` as TextKey));
  protected readonly price = computed(() => priceLabel(this.artwork(), this.i18n, this.config));
}
