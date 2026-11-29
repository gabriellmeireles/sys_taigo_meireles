import { Injectable, inject, signal } from '@angular/core';
import { firstValueFrom, timeout } from 'rxjs';
import type { SiteLocale } from '@tm/ui';
import { PublicApi } from './api/public-api';
import type { PageKey, SiteConfigData, SiteTexts } from './api/models';

export const LOCALES: SiteLocale[] = ['pt-BR', 'en', 'es'];

/**
 * Reserva usada se a API não responder na inicialização: as rotas continuam funcionando
 * e a tela de erro mostra os canais diretos (docs/02 §3.11). Mesmos valores da migração
 * 2026_11_29_000000 (os reais vêm da API e são editáveis no painel).
 */
const FALLBACK_PAGES: Record<PageKey, [string, string, string]> = {
  home: ['inicio', 'home', 'inicio'],
  about: ['sobre', 'about', 'sobre'],
  gallery: ['galeria', 'gallery', 'galeria'],
  available: ['disponiveis', 'available', 'disponibles'],
  exhibitions: ['exposicoes', 'exhibitions', 'exposiciones'],
  studio: ['atelie', 'studio', 'taller'],
  press: ['imprensa', 'press', 'prensa'],
  contact: ['contato', 'contact', 'contacto'],
  privacy: ['privacidade', 'privacy', 'privacidad'],
  terms: ['termos', 'terms', 'terminos'],
};

function fallbackConfig(): SiteConfigData {
  const pages = {} as SiteConfigData['pages'];
  for (const [key, slugs] of Object.entries(FALLBACK_PAGES) as [PageKey, string[]][]) {
    pages[key] = {
      'pt-BR': { slug: slugs[0], title: slugs[0] },
      en: { slug: slugs[1], title: slugs[1] },
      es: { slug: slugs[2], title: slugs[2] },
    };
  }
  const texts: SiteTexts = {
    site_name: 'Taigo Meireles', seo_title_suffix: ' — Taigo Meireles', default_seo_description: null,
    footer_tagline: null, sold_notice: null, reserved_notice: null, price_on_request_label: null,
  };
  return {
    locales: [
      { code: 'pt-BR', prefix: 'pt', artwork_segment: 'obras' },
      { code: 'en', prefix: 'en', artwork_segment: 'artworks' },
      { code: 'es', prefix: 'es', artwork_segment: 'obras' },
    ],
    fallback_locale: 'en',
    pages,
    texts: { 'pt-BR': texts, en: texts, es: texts },
    contact: {
      whatsapp_number: null, instagram_username: null, instagram_url: null, public_email: null,
      public_phone: null, studio_city: null,
      messages: {} as SiteConfigData['contact']['messages'],
    },
    hide_price_unless_available: true,
    artwork_frame_bg: 'white',
  };
}

/**
 * Configuração pública do site, carregada uma vez antes das rotas (provideAppInitializer):
 * idiomas, segmentos traduzidos, textos globais e canais de contato.
 */
@Injectable({ providedIn: 'root' })
export class SiteConfig {
  private readonly api = inject(PublicApi);
  private readonly state = signal<SiteConfigData>(fallbackConfig());
  readonly data = this.state.asReadonly();
  /** false quando a API não respondeu e a reserva está em uso. */
  readonly online = signal(true);

  async load(): Promise<void> {
    try {
      this.state.set(await firstValueFrom(this.api.site().pipe(timeout(8000))));
      this.online.set(true);
    } catch {
      this.online.set(false);
    }
    activeConfig = this.state();
  }

  prefix(locale: SiteLocale): string {
    return this.state().locales.find((l) => l.code === locale)?.prefix ?? 'en';
  }

  localeForPrefix(prefix: string): SiteLocale | null {
    return this.state().locales.find((l) => l.prefix === prefix)?.code ?? null;
  }

  /** Caminho de uma página fixa: /pt, /pt/galeria, /en/gallery… */
  pagePath(key: PageKey, locale: SiteLocale): string {
    return pagePathIn(this.state(), key, locale);
  }

  pageTitle(key: PageKey, locale: SiteLocale): string {
    return this.state().pages[key]?.[locale]?.title ?? key;
  }

  texts(locale: SiteLocale): SiteTexts {
    return this.state().texts[locale] ?? this.state().texts['pt-BR'];
  }
}

export function pagePathIn(config: SiteConfigData, key: PageKey, locale: SiteLocale): string {
  const prefix = config.locales.find((l) => l.code === locale)?.prefix ?? 'en';
  if (key === 'home') return `/${prefix}`;
  return `/${prefix}/${config.pages[key]?.[locale]?.slug ?? key}`;
}

/**
 * Cópia síncrona da configuração para os UrlMatchers do roteador (que não usam injeção).
 * Preenchida pelo SiteConfig.load() antes da primeira navegação.
 */
export let activeConfig: SiteConfigData = fallbackConfig();

/** Só para testes. */
export function setActiveConfig(config: SiteConfigData): void {
  activeConfig = config;
}

export { fallbackConfig };
