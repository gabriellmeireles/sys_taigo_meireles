import { Params } from '@angular/router';
import type { SiteLocale } from '@tm/ui';
import type { FilterOptions } from '../../core/api/models';

/**
 * Estado da galeria na URL (docs/06 §7.2): pode ser compartilhado e sobrevive à troca de idioma.
 *   ?q=mar&technique=oleo-sobre-tela,acrilica&year=2024&status=available&page=2
 */
export interface GalleryState {
  q: string;
  category: string[];
  technique: string[];
  series: string[];
  year: number[];
  status: string[];
  page: number;
}

export type ListKey = 'category' | 'technique' | 'series' | 'status';

const list = (v: unknown): string[] =>
  typeof v === 'string' && v ? v.split(',').map((s) => s.trim()).filter(Boolean) : [];

export function parseGalleryState(params: Params): GalleryState {
  const page = Number(params['page']);
  return {
    q: typeof params['q'] === 'string' ? params['q'] : '',
    category: list(params['category']),
    technique: list(params['technique']),
    series: list(params['series']),
    year: list(params['year']).map(Number).filter((n) => Number.isInteger(n)),
    status: list(params['status']).filter((s) => ['available', 'reserved', 'sold'].includes(s)),
    page: Number.isInteger(page) && page > 1 ? page : 1,
  };
}

/** Query string correspondente (sem chaves vazias). */
export function toParams(s: GalleryState): Params {
  const p: Params = {};
  if (s.q.trim()) p['q'] = s.q.trim();
  for (const key of ['category', 'technique', 'series', 'status'] as const) {
    if (s[key].length) p[key] = s[key].join(',');
  }
  if (s.year.length) p['year'] = s.year.join(',');
  if (s.page > 1) p['page'] = String(s.page);
  return p;
}

/** Chave da busca sem a página (mudou → recomeça da página 1). */
export function filterKey(s: GalleryState): string {
  return JSON.stringify({ ...s, page: undefined });
}

export function activeFilterCount(s: GalleryState): number {
  return s.category.length + s.technique.length + s.series.length + s.year.length + s.status.length;
}

/** Traduz os slugs das taxonomias para outro idioma (seletor PT | EN | ES). */
export function translateParams(s: GalleryState, options: FilterOptions, to: SiteLocale): Params {
  const map = (group: 'category' | 'technique' | 'series') =>
    s[group].map((slug) => options[group].find((o) => o.slug === slug || Object.values(o.slugs).includes(slug))?.slugs[to] ?? slug);
  return toParams({ ...s, category: map('category'), technique: map('technique'), series: map('series') });
}
