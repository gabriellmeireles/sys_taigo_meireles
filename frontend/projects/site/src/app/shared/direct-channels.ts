import { ChangeDetectionStrategy, Component, computed, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton } from '@tm/ui';
import type { ArtworkCardData } from '../core/api/models';
import { Analytics } from '../core/analytics';
import { ContactLinks } from '../core/contact-links';
import { I18n } from '../core/i18n';
import { SiteConfig } from '../core/site-config';
import { Icon } from './icon';

/**
 * Botões WhatsApp / Instagram (e e-mail opcional). Com obra, a mensagem já cita a obra
 * e o Instagram copia a referência (P-10). Não dependem da API além da configuração inicial.
 */
@Component({
  selector: 'tm-direct-channels',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiButton, Icon, RouterLink],
  host: { class: 'tm-channels', '[class.tm-channels--stacked]': 'stacked()' },
  template: `
    @if (contact.whatsapp(artwork()); as wa) {
      <a [uiButton]="primary() ? 'primary' : 'channel'" [block]="stacked()" [href]="wa" target="_blank" rel="noopener"
         [attr.aria-label]="compact() ? 'WhatsApp' : null" (click)="track('whatsapp_click')">
        <tm-icon name="whatsapp" />
        @if (!compact()) { <span>{{ artwork() && !short() ? i18n.t('artwork.askWhatsapp') : 'WhatsApp' }}</span> }
      </a>
    }
    @if (contact.instagram(); as ig) {
      <a uiButton="channel" [block]="stacked()" [href]="ig" target="_blank" rel="noopener"
         [attr.aria-label]="compact() ? 'Instagram' : null" (click)="onInstagram()">
        <tm-icon name="instagram" />
        @if (!compact()) { <span>{{ artwork() && !short() ? i18n.t('artwork.askInstagram') : 'Instagram' }}</span> }
      </a>
    }
    @if (showEmail()) {
      <!-- Formulário de contato já ligado à obra (a mensagem chega no painel com a obra) -->
      <a uiButton="link" [routerLink]="contactPath()" [queryParams]="artwork() ? { obra: artwork()!.slug } : null"
         (click)="track('email_cta_click')">
        {{ i18n.t('artwork.askEmail') }} →
      </a>
    }
  `,
  styles: `
    :host { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; }
    :host(.tm-channels--stacked) { flex-direction: column; align-items: stretch; }
    a { gap: var(--space-2); }
  `,
})
export class DirectChannels {
  protected readonly contact = inject(ContactLinks);
  protected readonly i18n = inject(I18n);
  private readonly config = inject(SiteConfig);
  private readonly analytics = inject(Analytics);
  protected readonly contactPath = computed(() => this.config.pagePath('contact', this.i18n.locale()));

  readonly artwork = input<ArtworkCardData | null>(null);
  readonly stacked = input(false);
  readonly compact = input(false);
  /** Só o nome do canal (barra fixa do celular), mesmo com obra. */
  readonly short = input(false);
  readonly primary = input(false);
  readonly showEmail = input(false);

  protected onInstagram(): void {
    this.track('instagram_click');
    const a = this.artwork();
    if (a) this.contact.copyInstagramReference(a);
  }

  protected track(type: 'whatsapp_click' | 'instagram_click' | 'email_cta_click'): void {
    this.analytics.click(type, this.artwork()?.slug);
  }
}
