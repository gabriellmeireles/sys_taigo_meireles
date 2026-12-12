import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import type { SiteLocale } from '@tm/ui';
import { environment } from '../../../environments/environment';
import type {
  ArtworkCardData, ArtworkDetail, ExhibitionCard, ExhibitionDetail, FilterOptions, HomeData, PageData, PageKey, Paginated,
  PressData, RouteMeta, SeriesCard, SiteConfigData, StudioItem, StudioTheme, When,
} from './models';

export interface ArtworkQuery {
  q?: string;
  category?: string[];
  technique?: string[];
  series?: string[];
  year?: number[];
  status?: string[];
  page?: number;
}

export interface ContactPayload {
  name: string;
  email: string;
  phone: string | null;
  message: string;
  locale: SiteLocale;
  artwork: string | null;
  source_path: string;
  website: string;
  elapsed_ms: number;
}

/** Cliente HTTP da API pública (somente leitura, sem cookies). */
@Injectable({ providedIn: 'root' })
export class PublicApi {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/api/v1/public`;

  /** Estado da manutenção (sem cache). Com o código de pré-visualização, volta desligada. */
  maintenance(preview: string | null): Observable<{ enabled: boolean; messages: Record<SiteLocale, string> | null }> {
    const params = preview ? new HttpParams().set('preview', preview) : undefined;
    return this.http.get<{ data: { enabled: boolean; messages: Record<SiteLocale, string> | null } }>(
      `${this.base}/maintenance`, { params }).pipe(map((r) => r.data));
  }

  site(): Observable<SiteConfigData> {
    return this.http.get<{ data: SiteConfigData }>(`${this.base}/site`).pipe(map((r) => r.data));
  }

  page(key: PageKey, locale: SiteLocale): Observable<PageData> {
    return this.get<PageData>(`pages/${key}`, locale);
  }

  home(locale: SiteLocale): Observable<HomeData> {
    return this.get<HomeData>('home', locale);
  }

  /** Opções de filtro; dentro de uma série da Galeria, só as das obras dela. */
  filters(locale: SiteLocale, onlyAvailable = false, series?: string): Observable<FilterOptions> {
    const extra: Record<string, string> = {};
    if (onlyAvailable) extra['available'] = '1';
    if (series) extra['series'] = series;
    return this.get<FilterOptions>('filters', locale, extra);
  }

  /** Página Galeria: séries com capa e quantidade de obras. */
  series(locale: SiteLocale): Observable<SeriesCard[]> {
    return this.get<SeriesCard[]>('series', locale);
  }

  artworks(locale: SiteLocale, query: ArtworkQuery, onlyAvailable = false): Observable<Paginated<ArtworkCardData>> {
    const params: Record<string, string> = { locale };
    if (query.q) params['q'] = query.q;
    for (const key of ['category', 'technique', 'series', 'year', 'status'] as const) {
      const values = query[key];
      if (values?.length) params[key] = values.join(',');
    }
    if (query.page && query.page > 1) params['page'] = String(query.page);
    const url = `${this.base}/artworks${onlyAvailable ? '/available' : ''}`;
    return this.http.get<Paginated<ArtworkCardData>>(url, { params: new HttpParams({ fromObject: params }) });
  }

  artwork(slug: string, locale: SiteLocale): Observable<ArtworkDetail> {
    return this.get<ArtworkDetail>(`artworks/${encodeURIComponent(slug)}`, locale);
  }

  related(slug: string, locale: SiteLocale): Observable<ArtworkCardData[]> {
    return this.get<ArtworkCardData[]>(`artworks/${encodeURIComponent(slug)}/related`, locale);
  }

  exhibitions(locale: SiteLocale): Observable<Record<When, ExhibitionCard[]>> {
    return this.get<Record<When, ExhibitionCard[]>>('exhibitions', locale);
  }

  exhibition(slug: string, locale: SiteLocale): Observable<ExhibitionDetail> {
    return this.get<ExhibitionDetail>(`exhibitions/${encodeURIComponent(slug)}`, locale);
  }

  studio(locale: SiteLocale, theme: StudioTheme | null, page: number): Observable<Paginated<StudioItem>> {
    const params: Record<string, string> = { locale, page: String(page) };
    if (theme) params['theme'] = theme;
    return this.http.get<Paginated<StudioItem>>(`${this.base}/studio-items`, { params });
  }

  press(locale: SiteLocale): Observable<PressData> {
    return this.get<PressData>('press-items', locale);
  }

  /** Formulário de contato (anti-spam: campo armadilha "website" e tempo de preenchimento). */
  sendContact(payload: ContactPayload): Observable<unknown> {
    return this.http.post(`${this.base}/contact-messages`, payload);
  }

  resolve(path: string): Observable<RouteMeta> {
    return this.http
      .get<{ data: RouteMeta }>(`${this.base}/routes/resolve`, { params: { path } })
      .pipe(map((r) => r.data));
  }

  private get<T>(path: string, locale: SiteLocale, extra: Record<string, string> = {}): Observable<T> {
    return this.http
      .get<{ data: T }>(`${this.base}/${path}`, { params: { locale, ...extra } })
      .pipe(map((r) => r.data));
  }
}
