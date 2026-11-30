import { DOCUMENT } from '@angular/common';
import { Injectable, inject } from '@angular/core';
import { environment } from '../../environments/environment';
import { I18n } from './i18n';

export type AnalyticsEventType = 'page_view' | 'artwork_view' | 'whatsapp_click' | 'instagram_click' | 'email_cta_click';

interface AnalyticsEvent {
  type: AnalyticsEventType;
  locale: string;
  path: string;
  artwork?: string;
  referrer?: string;
  utm_source?: string;
  utm_medium?: string;
  utm_campaign?: string;
  language?: string;
}

/**
 * Métricas próprias do site (docs/05 §6.10), sem cookies e sem armazenamento no navegador:
 * os eventos vão em lotes por navigator.sendBeacon (text/plain, sem preflight de CORS).
 * Quem pede "não rastrear" (Do Not Track / Global Privacy Control) não é contado.
 *
 * A origem (referência e UTM) só segue no primeiro acesso da visita; as páginas seguintes
 * são marcadas como navegação interna para não inflar as fontes.
 */
@Injectable({ providedIn: 'root' })
export class Analytics {
  private readonly document = inject(DOCUMENT);
  private readonly i18n = inject(I18n);
  private readonly url = `${environment.apiBaseUrl}/api/v1/public/analytics/events`;
  private readonly enabled = this.allowed();
  private queue: AnalyticsEvent[] = [];
  private timer: ReturnType<typeof setTimeout> | null = null;
  private landed = false;
  private lastPage: string | null = null;

  constructor() {
    if (!this.enabled) return;
    // Ao sair ou esconder a aba, envia o que estiver na fila
    const flush = () => this.flush();
    this.document.defaultView?.addEventListener('pagehide', flush);
    this.document.addEventListener('visibilitychange', () => {
      if (this.document.visibilityState === 'hidden') flush();
    });
  }

  /** Acesso a uma página. Mudar só a query (filtros da galeria) não conta de novo. */
  pageView(path: string): void {
    if (path === this.lastPage) return;
    this.lastPage = path;

    const event = this.base('page_view', path);
    if (!this.landed) {
      this.landed = true;
      const params = new URLSearchParams(this.document.defaultView?.location.search ?? '');
      event.referrer = this.document.referrer || undefined;
      event.utm_source = params.get('utm_source') ?? undefined;
      event.utm_medium = params.get('utm_medium') ?? undefined;
      event.utm_campaign = params.get('utm_campaign') ?? undefined;
    } else {
      event.referrer = this.document.defaultView?.location.origin;
    }
    this.push(event);
  }

  artworkView(slug: string): void {
    this.push({ ...this.base('artwork_view'), artwork: slug });
  }

  /** Clique num canal de contato. Envia na hora: o clique costuma abrir outro app ou aba. */
  click(type: 'whatsapp_click' | 'instagram_click' | 'email_cta_click', artworkSlug?: string | null): void {
    this.push({ ...this.base(type), ...(artworkSlug ? { artwork: artworkSlug } : {}) }, true);
  }

  private base(type: AnalyticsEventType, path = this.currentPath()): AnalyticsEvent {
    return {
      type,
      locale: this.i18n.locale(),
      path,
      language: this.document.defaultView?.navigator.language,
    };
  }

  private push(event: AnalyticsEvent, now = false): void {
    if (!this.enabled) return;
    this.queue.push(event);
    if (now || this.queue.length >= 10) {
      this.flush();
    } else if (!this.timer) {
      this.timer = setTimeout(() => this.flush(), 2000);
    }
  }

  private flush(): void {
    if (this.timer) {
      clearTimeout(this.timer);
      this.timer = null;
    }
    if (!this.queue.length) return;
    const body = JSON.stringify({ events: this.queue.splice(0, 20) });
    const nav = this.document.defaultView?.navigator;
    try {
      if (nav?.sendBeacon?.(this.url, new Blob([body], { type: 'text/plain' }))) return;
    } catch {
      /* cai no fetch abaixo */
    }
    fetch(this.url, { method: 'POST', body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } })
      .catch(() => undefined);
  }

  private currentPath(): string {
    return this.document.defaultView?.location.pathname ?? '/';
  }

  private allowed(): boolean {
    const w = this.document.defaultView as (Window & { doNotTrack?: string }) | null;
    const nav = w?.navigator as (Navigator & { globalPrivacyControl?: boolean; webdriver?: boolean }) | undefined;
    if (!w || !nav) return false;
    if (nav.webdriver) return false;
    if (nav.doNotTrack === '1' || w.doNotTrack === '1' || nav.globalPrivacyControl === true) return false;
    return true;
  }
}
