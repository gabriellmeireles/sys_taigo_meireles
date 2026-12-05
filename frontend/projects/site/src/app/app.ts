import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { ViewportScroller } from '@angular/common';
import {
  NavigationCancel, NavigationEnd, NavigationError, NavigationStart, Router, RouterOutlet, Scroll,
} from '@angular/router';
import { UiProgress, UiToastOutlet } from '@tm/ui';
import { Analytics } from './core/analytics';
import { I18n } from './core/i18n';
import { LayoutState } from './core/layout-state';
import { Maintenance } from './core/maintenance';
import { Seo } from './core/seo';
import { SiteFooter } from './layout/site-footer';
import { MaintenancePage } from './layout/maintenance-page';
import { SiteHeader } from './layout/site-header';

@Component({
  selector: 'tm-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterOutlet, UiToastOutlet, UiProgress, SiteHeader, SiteFooter, MaintenancePage],
  template: `
    @if (maintenance.active()) {
      <tm-maintenance-page />
    } @else {
    @if (navigating()) {
      <ui-progress class="tm-page-loader" [label]="i18n.t('common.loading')" />
    }
    <a class="ui-skip-link" href="#conteudo">{{ i18n.t('skip') }}</a>
    <tm-site-header [overlay]="layout.headerOverlay()" />
    <main id="conteudo" tabindex="-1">
      <router-outlet />
    </main>
    <tm-site-footer />
    @if (offline()) {
      <p class="tm-offline" role="status">{{ i18n.t('offline') }}</p>
    }
    <ui-toast-outlet />
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; min-height: 100vh; }
    main { flex: 1; outline: none; }
    .tm-page-loader { position: fixed; inset: 0 0 auto; z-index: 100; }
    .tm-offline {
      position: fixed; left: 50%; bottom: var(--space-4); transform: translateX(-50%); z-index: 90;
      padding: var(--space-2) var(--space-4); background: var(--color-charcoal); color: var(--color-paper);
      font-size: var(--fs-caption);
    }
  `,
})
export class App {
  protected readonly i18n = inject(I18n);
  protected readonly layout = inject(LayoutState);
  protected readonly maintenance = inject(Maintenance);
  protected readonly navigating = signal(false);
  protected readonly offline = signal(typeof navigator !== 'undefined' && navigator.onLine === false);

  constructor() {
    const router = inject(Router);
    const seo = inject(Seo);
    const analytics = inject(Analytics);
    const scroller = inject(ViewportScroller);
    let lastPath: string | null = null;
    let scrolledPath: string | null = null;

    const sub = router.events.subscribe((e) => {
      if (e instanceof NavigationStart) {
        this.navigating.set(true);
      } else if (e instanceof NavigationEnd) {
        this.navigating.set(false);
        const path = e.urlAfterRedirects.split(/[?#]/)[0];
        // Em manutenção não há página a descrever nem visita a contar
        if (this.maintenance.active()) return;
        seo.update(path, this.i18n.locale());
        // "/" só escolhe o idioma e redireciona: não conta como acesso
        if (path !== '/') analytics.pageView(path);
        // Acessibilidade em SPA: leva o foco ao título quando a página muda — não na primeira
        // carga nem quando só a query muda (filtros da galeria), para não tirar o foco do controle
        if (lastPath !== null && path !== lastPath) {
          setTimeout(() => this.focusHeading(), 0);
        }
        lastPath = path;
      } else if (e instanceof Scroll) {
        const ev = e.routerEvent;
        const path = (ev instanceof NavigationEnd ? ev.urlAfterRedirects : ev.url).split(/[?#]/)[0];
        if (e.position) {
          // Voltar/avançar: espera o conteúdo (a galeria vem do cache) e restaura
          const position = e.position;
          setTimeout(() => scroller.scrollToPosition(position), 50);
        } else if (!e.anchor && path !== scrolledPath) {
          scroller.scrollToPosition([0, 0]);
        }
        scrolledPath = path;
      } else if (e instanceof NavigationCancel || e instanceof NavigationError) {
        this.navigating.set(false);
      }
    });

    const online = () => this.offline.set(false);
    const offline = () => this.offline.set(true);
    window.addEventListener('online', online);
    window.addEventListener('offline', offline);
    inject(DestroyRef).onDestroy(() => {
      sub.unsubscribe();
      window.removeEventListener('online', online);
      window.removeEventListener('offline', offline);
    });
  }

  private focusHeading(): void {
    const main = document.getElementById('conteudo');
    const h1 = main?.querySelector<HTMLElement>('h1');
    const target = h1 ?? main;
    if (!target) return;
    if (h1 && !h1.hasAttribute('tabindex')) h1.setAttribute('tabindex', '-1');
    target.focus({ preventScroll: true });
  }
}
