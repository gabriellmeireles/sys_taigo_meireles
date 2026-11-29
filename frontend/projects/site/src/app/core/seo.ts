import { DOCUMENT } from '@angular/common';
import { Injectable, inject, signal } from '@angular/core';
import { Meta, Title } from '@angular/platform-browser';
import { Params } from '@angular/router';
import type { SiteLocale } from '@tm/ui';
import { catchError, of } from 'rxjs';
import { PublicApi } from './api/public-api';
import type { RouteMeta } from './api/models';

/**
 * Meta da página no navegador. O HTML inicial já chega com ela (meta dinâmica do Laravel);
 * aqui ela é atualizada a cada navegação com o mesmo cálculo da API (routes/resolve),
 * e as alternativas de idioma alimentam o seletor PT | EN | ES.
 */
@Injectable({ providedIn: 'root' })
export class Seo {
  private readonly api = inject(PublicApi);
  private readonly title = inject(Title);
  private readonly meta = inject(Meta);
  private readonly doc = inject(DOCUMENT);

  /** Caminho equivalente em cada idioma para a página atual. */
  readonly alternates = signal<Partial<Record<SiteLocale, string>>>({});
  /** Filtros da galeria já traduzidos para cada idioma (slugs mudam com o idioma). */
  readonly alternateQuery = signal<Partial<Record<SiteLocale, Params>>>({});

  private lastPath: string | null = null;

  update(path: string, locale: SiteLocale): void {
    this.doc.documentElement.lang = locale;
    if (path === this.lastPath) return;
    this.lastPath = path;
    this.alternateQuery.set({});
    this.api.resolve(path).pipe(catchError(() => of(null))).subscribe((m) => {
      if (m && path === this.lastPath) this.apply(m);
    });
  }

  /** Página com dados próprios (ex.: obra) pode corrigir as alternativas na hora. */
  setAlternates(alternates: Partial<Record<SiteLocale, string>>): void {
    this.alternates.set(alternates);
  }

  apply(m: RouteMeta): void {
    this.title.setTitle(m.title);
    this.setMeta('name', 'description', m.description);
    this.setMeta('name', 'robots', m.robots);
    for (const key of ['type', 'title', 'description', 'image', 'url', 'site_name', 'locale'] as const) {
      this.setMeta('property', `og:${key}`, m.og[key]);
    }
    this.setLink('canonical', m.canonical);
    this.doc.head.querySelectorAll('link[rel="alternate"][hreflang]').forEach((el) => el.remove());
    for (const [code, href] of Object.entries(m.hreflang ?? {})) {
      const link = this.doc.createElement('link');
      link.rel = 'alternate';
      link.hreflang = code;
      link.href = href;
      this.doc.head.appendChild(link);
    }
    this.doc.head.querySelectorAll('script[type="application/ld+json"]').forEach((el) => el.remove());
    for (const ld of m.json_ld ?? []) {
      const script = this.doc.createElement('script');
      script.type = 'application/ld+json';
      script.textContent = JSON.stringify(ld);
      this.doc.head.appendChild(script);
    }
    if (m.alternates && Object.keys(m.alternates).length) this.alternates.set(m.alternates);
  }

  private setMeta(attr: 'name' | 'property', key: string, content: string | null | undefined): void {
    const selector = `${attr}="${key}"`;
    if (content) {
      this.meta.updateTag({ [attr]: key, content }, selector);
    } else {
      this.meta.removeTag(selector);
    }
  }

  private setLink(rel: string, href: string | null): void {
    let link = this.doc.head.querySelector<HTMLLinkElement>(`link[rel="${rel}"]`);
    if (!href) {
      link?.remove();
      return;
    }
    if (!link) {
      link = this.doc.createElement('link');
      link.rel = rel;
      this.doc.head.appendChild(link);
    }
    link.href = href;
  }
}
