import {
  ChangeDetectionStrategy, Component, ElementRef, computed, effect, inject, input, signal, viewChild,
} from '@angular/core';
import { NavigationStart, Router, RouterLink, RouterLinkActive } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { filter } from 'rxjs';
import type { PageKey } from '../core/api/models';
import { Analytics } from '../core/analytics';
import { ContactLinks } from '../core/contact-links';
import { I18n, TextKey } from '../core/i18n';
import { SiteConfig } from '../core/site-config';
import { Icon } from '../shared/icon';
import { UiLogo } from '@tm/ui';
import { LanguageSwitcher } from './language-switcher';

export const NAV_PAGES: PageKey[] = ['about', 'gallery', 'available', 'exhibitions', 'studio', 'press', 'contact'];

/**
 * Cabeçalho do site (docs/02 §3.0): assinatura à esquerda, navegação e idioma à direita.
 * Encolhe ao rolar. Abaixo de 1024px vira "Menu" com sobreposição em tela cheia.
 * Sobre obra escura no Início, fica transparente com texto branco até rolar.
 */
@Component({
  selector: 'tm-site-header',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, RouterLinkActive, LanguageSwitcher, Icon, UiLogo],
  host: {
    class: 'tm-header',
    role: 'banner',
    '[class.tm-header--compact]': 'scrolled()',
    '[class.tm-header--overlay]': 'overlay() && !scrolled() && !menuOpen()',
    '(window:scroll)': 'onScroll()',
  },
  template: `
    <div class="tm-header__bar ui-container">
      <a class="tm-header__brand" [routerLink]="homePath()"><ui-logo variant="horizontal" /></a>

      <nav class="tm-header__nav" [attr.aria-label]="i18n.t('nav.label')">
        <ul>
          @for (item of nav(); track item.key) {
            <li>
              <a [routerLink]="item.path" routerLinkActive="is-active" ariaCurrentWhenActive="page">{{ item.label }}</a>
            </li>
          }
        </ul>
        <span class="tm-header__divider" aria-hidden="true"></span>
        <tm-language-switcher />
      </nav>

      <button type="button" class="tm-header__menu-btn" aria-haspopup="dialog" (click)="openMenu()">
        {{ i18n.t('menu.open') }}
      </button>
    </div>

    <dialog #menu class="tm-menu" [attr.aria-label]="i18n.t('nav.label')" (close)="menuOpen.set(false)">
      <div class="tm-menu__top ui-container">
        <a class="tm-header__brand" [routerLink]="homePath()"><ui-logo variant="horizontal" /></a>
        <button type="button" class="tm-header__menu-btn tm-menu__close" (click)="closeMenu()">
          {{ i18n.t('menu.close') }}
        </button>
      </div>
      <nav class="tm-menu__nav ui-container">
        <ul>
          @for (item of nav(); track item.key) {
            <li><a [routerLink]="item.path" routerLinkActive="is-active" ariaCurrentWhenActive="page">{{ item.label }}</a></li>
          }
        </ul>
      </nav>
      <div class="tm-menu__foot ui-container">
        <tm-language-switcher />
        <div class="ui-cluster">
          @if (contact.whatsapp(); as wa) {
            <a class="tm-menu__channel" [href]="wa" target="_blank" rel="noopener" (click)="analytics.click('whatsapp_click')" aria-label="WhatsApp">
              <tm-icon name="whatsapp" />
            </a>
          }
          @if (contact.instagramProfile(); as ig) {
            <a class="tm-menu__channel" [href]="ig" target="_blank" rel="noopener" (click)="analytics.click('instagram_click')" aria-label="Instagram">
              <tm-icon name="instagram" />
            </a>
          }
        </div>
      </div>
    </dialog>
  `,
  styleUrl: './site-header.scss',
})
export class SiteHeader {
  protected readonly i18n = inject(I18n);
  protected readonly contact = inject(ContactLinks);
  protected readonly analytics = inject(Analytics);
  private readonly config = inject(SiteConfig);

  /** Transparente sobre a imagem do topo (Início com obra escura). */
  readonly overlay = input(false);

  protected readonly scrolled = signal(false);
  protected readonly menuOpen = signal(false);
  private readonly menu = viewChild.required<ElementRef<HTMLDialogElement>>('menu');

  protected readonly homePath = computed(() => this.config.pagePath('home', this.i18n.locale()));
  protected readonly nav = computed(() => {
    const locale = this.i18n.locale();
    this.config.data();
    return NAV_PAGES.map((key) => ({
      key,
      path: this.config.pagePath(key, locale),
      label: this.i18n.t(`nav.${key}` as TextKey),
    }));
  });

  constructor() {
    // Fecha o menu ao navegar
    inject(Router).events.pipe(filter((e) => e instanceof NavigationStart), takeUntilDestroyed())
      .subscribe(() => this.closeMenu());
    effect(() => document.body.classList.toggle('tm-no-scroll', this.menuOpen()));
  }

  protected onScroll(): void {
    this.scrolled.set(window.scrollY > 24);
  }

  protected openMenu(): void {
    this.menu().nativeElement.showModal();
    this.menuOpen.set(true);
  }

  protected closeMenu(): void {
    const dialog = this.menu().nativeElement;
    if (dialog.open) dialog.close(); // Esc também fecha (comportamento nativo do <dialog>)
    this.menuOpen.set(false);
  }
}
