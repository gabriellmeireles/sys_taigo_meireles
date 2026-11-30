import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';

export type KpiKey =
  | 'page_views' | 'unique_visitors' | 'contact_messages' | 'whatsapp_clicks'
  | 'instagram_clicks' | 'email_cta_clicks' | 'artwork_views';

export type DimensionKey = 'channel' | 'referrer_domain' | 'utm_source' | 'country' | 'site_locale' | 'browser_language' | 'device';

export interface DimensionRow {
  value: string;
  page_views: number;
  unique_visitors: number;
}

export interface DashboardData {
  period: {
    from: string;
    to: string;
    days: number;
    previous_from: string;
    previous_to: string;
    timezone: string;
    granularity: 'hour' | 'day';
  };
  kpis: Record<KpiKey, { value: number; previous: number }>;
  /** key = "AAAA-MM-DD" (por dia) ou "HH" (por hora) */
  series: { key: string; page_views: number; unique_visitors: number }[];
  top_artworks: { id: number; title: string | null; views: number; unique_visitors: number }[];
  contact_by_artwork: { id: number; title: string | null; whatsapp: number; instagram: number; email: number; total: number }[];
  dimensions: Record<DimensionKey, DimensionRow[]>;
}

/** Dashboard de métricas (docs/07 §8.7). Datas no fuso do site (America/Sao_Paulo). */
@Injectable({ providedIn: 'root' })
export class DashboardApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  load(from: string, to: string): Observable<DashboardData> {
    return this.http
      .get<{ data: DashboardData }>(`${this.base}/api/v1/admin/dashboard`, { params: { from, to } })
      .pipe(map((r) => r.data));
  }
}
