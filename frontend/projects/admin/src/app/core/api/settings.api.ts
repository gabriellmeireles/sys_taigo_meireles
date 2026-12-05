import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';
import { Locale, Media } from './models';

export type SiteTextField = 'site_name' | 'footer_tagline' | 'sold_notice' | 'reserved_notice' | 'price_on_request_label';
export type SeoTextField = 'seo_title_suffix' | 'default_seo_description';

export interface SiteSettings {
  translations: Record<Locale, Record<SiteTextField, string | null>>;
  hide_price_unless_available: boolean;
  artwork_frame_bg: 'white' | 'mist';
  /** null = manter até exclusão manual */
  message_retention_days: number | null;
  analytics_raw_retention_days: number;
  social_links: string[];
  /** Só leitura */
  timezone?: string;
  source_locale?: Locale;
  fallback_locale?: Locale;
}

export interface SeoSettings {
  translations: Record<Locale, Record<SeoTextField, string | null>>;
  default_og_media_id: number | null;
  /** Só leitura */
  default_og_thumb?: string | null;
  default_og_media?: Media | null;
  indexable?: boolean;
}

export interface MaintenanceSettings {
  enabled: boolean;
  messages: Record<Locale, string | null>;
  /** Só leitura */
  default_messages?: Record<Locale, string>;
  preview_url?: string;
}

/** Configurações → Site (4.18) e SEO geral (4.15). */
@Injectable({ providedIn: 'root' })
export class SettingsApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  private url(path: string): string {
    return `${this.base}/api/v1/admin/settings/${path}`;
  }

  site(): Observable<SiteSettings> {
    return this.http.get<{ data: SiteSettings }>(this.url('site')).pipe(map((r) => r.data));
  }

  saveSite(s: SiteSettings): Observable<SiteSettings> {
    return this.http.put<{ data: SiteSettings }>(this.url('site'), s).pipe(map((r) => r.data));
  }

  maintenance(): Observable<MaintenanceSettings> {
    return this.http.get<{ data: MaintenanceSettings }>(this.url('maintenance')).pipe(map((r) => r.data));
  }

  saveMaintenance(m: Pick<MaintenanceSettings, 'enabled' | 'messages'>): Observable<MaintenanceSettings> {
    return this.http.put<{ data: MaintenanceSettings }>(this.url('maintenance'), m).pipe(map((r) => r.data));
  }

  renewMaintenanceToken(): Observable<MaintenanceSettings> {
    return this.http.post<{ data: MaintenanceSettings }>(this.url('maintenance/token'), {}).pipe(map((r) => r.data));
  }

  seo(): Observable<SeoSettings> {
    return this.http.get<{ data: SeoSettings }>(this.url('seo')).pipe(map((r) => r.data));
  }

  saveSeo(s: SeoSettings): Observable<SeoSettings> {
    return this.http.put<{ data: SeoSettings }>(this.url('seo'), s).pipe(map((r) => r.data));
  }
}
