import { inject } from '@angular/core';
import { ResolveFn, Route, UrlMatchResult, UrlSegment } from '@angular/router';
import type { SiteLocale } from '@tm/ui';
import type { PageKey } from './api/models';
import { I18n } from './i18n';
import { activeConfig } from './site-config';

/**
 * Rotas com prefixo de idioma e segmentos traduzidos (S-01):
 *   /pt · /pt/galeria · /en/gallery · /pt/obras/{slug} · /en/artworks/{slug}
 * Os segmentos vêm da API (page_translations), por isso os matchers leem a configuração
 * carregada na inicialização em vez de caminhos fixos.
 */

function localeOf(segments: UrlSegment[]): SiteLocale | null {
  const prefix = segments[0]?.path;
  return activeConfig.locales.find((l) => l.prefix === prefix)?.code ?? null;
}

export function homeMatcher(segments: UrlSegment[]): UrlMatchResult | null {
  return segments.length === 1 && localeOf(segments) ? { consumed: segments } : null;
}

export function pageMatcher(key: PageKey) {
  return (segments: UrlSegment[]): UrlMatchResult | null => {
    const locale = localeOf(segments);
    if (!locale || segments.length !== 2) return null;
    return activeConfig.pages[key]?.[locale]?.slug === segments[1].path ? { consumed: segments } : null;
  };
}

export function artworkMatcher(segments: UrlSegment[]): UrlMatchResult | null {
  const locale = localeOf(segments);
  if (!locale || segments.length !== 3) return null;
  const segment = activeConfig.locales.find((l) => l.code === locale)?.artwork_segment;
  return segments[1].path === segment ? { consumed: segments, posParams: { slug: segments[2] } } : null;
}

/** /pt/exposicoes/{slug} — dentro do segmento traduzido da página Exposições. */
export function exhibitionMatcher(segments: UrlSegment[]): UrlMatchResult | null {
  const locale = localeOf(segments);
  if (!locale || segments.length !== 3) return null;
  return activeConfig.pages.exhibitions?.[locale]?.slug === segments[1].path
    ? { consumed: segments, posParams: { slug: segments[2] } }
    : null;
}

/** /pt/galeria/{slug} — série dentro do segmento traduzido da página Galeria. */
export function seriesMatcher(segments: UrlSegment[]): UrlMatchResult | null {
  const locale = localeOf(segments);
  if (!locale || segments.length !== 3) return null;
  return activeConfig.pages.gallery?.[locale]?.slug === segments[1].path
    ? { consumed: segments, posParams: { slug: segments[2] } }
    : null;
}

/** Qualquer outro endereço com prefixo de idioma válido → 404 naquele idioma. */
export function localizedNotFoundMatcher(segments: UrlSegment[]): UrlMatchResult | null {
  return segments.length > 0 && localeOf(segments) ? { consumed: segments } : null;
}

/** Define o idioma do site a partir do prefixo antes de a página abrir. */
export const localeResolver: ResolveFn<SiteLocale> = (route) => {
  const locale = localeOf(route.url) ?? activeConfig.fallback_locale;
  const i18n = inject(I18n);
  i18n.locale.set(locale);
  return locale;
};

export function localized(route: Route): Route {
  return { ...route, resolve: { ...(route.resolve ?? {}), locale: localeResolver }, runGuardsAndResolvers: 'always' };
}
