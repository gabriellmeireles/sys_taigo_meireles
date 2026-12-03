import { HttpClient, HttpEvent, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';
import { Locale, Media } from './models';

export interface LibraryItem extends Media {
  kind: 'image' | 'document';
  mime_type: string;
  created_at: string | null;
  usage_count: number;
  has_alt: boolean;
}

export interface MediaUse {
  type: string;
  title: string;
  link: string | null;
}

export interface LibraryDetail extends Omit<LibraryItem, 'usage_count' | 'has_alt'> {
  optimized_bytes: number;
  translations: Record<Locale, { alt_text: string | null; caption: string | null }>;
  usage: MediaUse[];
}

export interface LibraryFilters {
  kind: '' | 'image' | 'document';
  filter: '' | 'unused' | 'no_alt' | 'failed';
  /** Onde é usado: qualquer lugar ("any") ou um tipo de conteúdo. */
  used_in: '' | 'any' | 'artwork' | 'exhibition' | 'studio' | 'press' | 'page' | 'series' | 'seo';
  q: string;
  page: number;
}

/** Biblioteca de mídia (tela 4.12). */
@Injectable({ providedIn: 'root' })
export class MediaLibraryApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  private url(path = ''): string {
    return `${this.base}/api/v1/admin/media${path}`;
  }

  list(f: LibraryFilters): Observable<{ data: LibraryItem[]; meta: { current_page: number; last_page: number; total: number } }> {
    let params = new HttpParams().set('page', f.page);
    if (f.kind) params = params.set('kind', f.kind);
    if (f.filter) params = params.set('filter', f.filter);
    if (f.used_in) params = params.set('used_in', f.used_in);
    if (f.q.trim()) params = params.set('q', f.q.trim());
    return this.http.get<{ data: LibraryItem[]; meta: { current_page: number; last_page: number; total: number } }>(this.url(), { params });
  }

  /** Envia uma imagem ou um PDF (com eventos de progresso). */
  upload(file: File): Observable<HttpEvent<{ data: Media }>> {
    const body = new FormData();
    body.append('file', file);
    const path = file.type === 'application/pdf' ? '/documents' : '';
    return this.http.post<{ data: Media }>(this.url(path), body, { reportProgress: true, observe: 'events' });
  }

  /**
   * Substitui o arquivo mantendo o registro (os lugares que o usam passam a mostrar o novo).
   * A imagem é processada na hora: a resposta já traz o detalhe atualizado.
   */
  replace(id: number, file: File): Observable<HttpEvent<{ data: LibraryDetail }>> {
    const body = new FormData();
    body.append('file', file);
    return this.http.post<{ data: LibraryDetail }>(this.url(`/${id}/replace`), body, { reportProgress: true, observe: 'events' });
  }

  details(id: number): Observable<LibraryDetail> {
    return this.http.get<{ data: LibraryDetail }>(this.url(`/${id}/details`)).pipe(map((r) => r.data));
  }

  save(id: number, translations: LibraryDetail['translations']): Observable<LibraryDetail> {
    return this.http.put<{ data: LibraryDetail }>(this.url(`/${id}`), { translations }).pipe(map((r) => r.data));
  }

  reprocess(id: number): Observable<LibraryDetail> {
    return this.http.post<{ data: LibraryDetail }>(this.url(`/${id}/reprocess`), {}).pipe(map((r) => r.data));
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(this.url(`/${id}`));
  }
}
