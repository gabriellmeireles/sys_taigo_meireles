import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Analytics } from '../core/analytics';
import { ContactLinks } from '../core/contact-links';
import { I18n, TextKey } from '../core/i18n';
import { SiteConfig } from '../core/site-config';
import { Icon } from '../shared/icon';
import { LanguageSwitcher } from './language-switcher';
import { NAV_PAGES } from './site-header';

/** Rodapé (docs/02 §3.0): assinatura, mapa do site, contato, idioma e links legais. */
@Component({
  selector: 'tm-site-footer',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, LanguageSwitcher, Icon],
  // Elemento próprio não é landmark: o papel deixa rodapé reconhecível por leitores de tela
  host: { class: 'tm-footer ui-on-dark', role: 'contentinfo' },
  template: `
    <div class="ui-container tm-footer__grid">
      <div class="tm-footer__brand">
        <a [routerLink]="config.pagePath('home', i18n.locale())" class="tm-footer__name">TAIGO MEIRELES</a>
        @if (texts().footer_tagline) {
          <p class="ui-muted">{{ texts().footer_tagline }}</p>
        }
      </div>

      <nav [attr.aria-label]="i18n.t('footer.site')">
        <h2 class="ui-eyebrow">{{ i18n.t('footer.site') }}</h2>
        <ul>
          @for (item of nav(); track item.key) {
            <li><a [routerLink]="item.path">{{ item.label }}</a></li>
          }
        </ul>
      </nav>

      <div class="tm-footer__contact">
        <h2 class="ui-eyebrow">{{ i18n.t('footer.contact') }}</h2>
        <ul>
          @if (contact.whatsapp(); as wa) {
            <li><a [href]="wa" target="_blank" rel="noopener" (click)="analytics.click('whatsapp_click')">WhatsApp <tm-icon name="external" /></a></li>
          }
          @if (contact.instagramProfile(); as ig) {
            <li><a [href]="ig" target="_blank" rel="noopener" (click)="analytics.click('instagram_click')">Instagram <tm-icon name="external" /></a></li>
          }
          @if (contact.channels().public_email; as email) {
            <li><a [href]="'mailto:' + email">{{ email }}</a></li>
          }
        </ul>
        <h2 class="ui-eyebrow tm-footer__lang-title">{{ i18n.t('footer.language') }}</h2>
        <tm-language-switcher />
      </div>
    </div>
    <div class="ui-container tm-footer__legal">
      <span>© {{ year }} Taigo Meireles. {{ i18n.t('footer.rights') }}</span>
      <span>
        <a [routerLink]="config.pagePath('privacy', i18n.locale())">{{ i18n.t('footer.privacy') }}</a>
        ·
        <a [routerLink]="config.pagePath('terms', i18n.locale())">{{ i18n.t('footer.terms') }}</a>
        @if (config.data().geoip_attribution) {
          · <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>
        }
      </span>
    </div>
  `,
  styles: `
    :host { display: block; padding-block: var(--space-8) var(--space-6); }
    .tm-footer__grid { display: grid; gap: var(--space-7); }
    @media (min-width: 768px) { .tm-footer__grid { grid-template-columns: 2fr 1fr 1fr; gap: var(--grid-gutter); } }
    .tm-footer__name { font-family: var(--font-title); font-size: 1.25rem; letter-spacing: 0.2em; text-decoration: none; }
    .tm-footer__brand p { margin-top: var(--space-3); }
    h2.ui-eyebrow { font-family: var(--font-text); margin-bottom: var(--space-3); color: var(--color-stone); }
    ul { margin: 0; padding: 0; list-style: none; display: grid; gap: var(--space-2); }
    ul a { display: inline-flex; align-items: center; gap: var(--space-1); text-decoration: none; min-height: 32px; }
    ul a:hover { text-decoration: underline; }
    .tm-footer__lang-title { margin-top: var(--space-6); }
    .tm-footer__legal {
      display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-3);
      margin-top: var(--space-8); padding-top: var(--space-5); border-top: 1px solid rgb(255 255 255 / 15%);
      font-size: var(--fs-caption); color: var(--color-stone);
    }
    .tm-footer__legal a { color: inherit; }
  `,
})
export class SiteFooter {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  protected readonly contact = inject(ContactLinks);
  protected readonly analytics = inject(Analytics);
  protected readonly year = new Date().getFullYear();

  protected readonly texts = computed(() => this.config.texts(this.i18n.locale()));
  protected readonly nav = computed(() => {
    const locale = this.i18n.locale();
    return NAV_PAGES.map((key) => ({ key, path: this.config.pagePath(key, locale), label: this.i18n.t(`nav.${key}` as TextKey) }));
  });
}
