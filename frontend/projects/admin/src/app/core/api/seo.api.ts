import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';
import { Locale } from './models';

export type SeoItemType = 'page' | 'artwork' | 'exhibition';
export type SeoIssue =
  | 'untranslated' | 'title_long' | 'title_duplicate'
  | 'description_missing' | 'description_long' | 'description_short' | 'description_duplicate';

export interface SeoItem {
  type: SeoItemType;
  id: string;
  label: string;
  path: string;
  url: string;
  /** O que os buscadores recebem (com os padrões aplicados) */
  title: string;
  description: string | null;
  /** O que foi escrito à mão (null = usa o padrão) */
  seo_title: string | null;
  seo_description: string | null;
  translated: boolean;
  issues: SeoIssue[];
}

export interface SeoOverview {
  items: SeoItem[];
  summary: { total: number; with_issues: number };
  limits: { title_max: number; description_min: number; description_max: number };
}

/** SEO (tela 4.15): visão geral por idioma e edição rápida. */
@Injectable({ providedIn: 'root' })
export class SeoApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  overview(locale: Locale): Observable<SeoOverview> {
    return this.http
      .get<{ data: SeoOverview }>(`${this.base}/api/v1/admin/seo`, { params: { locale } })
      .pipe(map((r) => r.data));
  }

  save(item: Pick<SeoItem, 'type' | 'id'>, locale: Locale, values: { seo_title: string | null; seo_description: string | null }): Observable<void> {
    return this.http.put<void>(`${this.base}/api/v1/admin/seo/${item.type}/${item.id}/${locale}`, values);
  }
}
