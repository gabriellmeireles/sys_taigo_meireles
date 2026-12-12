import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';
import { Locale, Media, TranslationState } from './models';

/** Textos por idioma de um conteúdo, com o estado da tradução. */
export type Translations<F extends string> = Partial<Record<Locale, Partial<Record<F, string | null>> & {
  translation_status?: string;
  is_outdated?: boolean;
  slug?: string;
}>>;

export interface Localized<F extends string> {
  translations: Translations<F>;
  translation_states: Record<Locale, TranslationState>;
}

export type PageKey = 'home' | 'about' | 'gallery' | 'available' | 'exhibitions' | 'studio' | 'press' | 'contact' | 'privacy' | 'terms';
export type PageField = 'title' | 'intro' | 'body' | 'seo_title' | 'seo_description';
export type SectionField = 'heading' | 'body' | 'attribution' | 'cta_label';
export type SectionType = 'hero_artwork' | 'manifesto' | 'intro' | 'banner' | 'text' | 'image_text' | 'quote' | 'wide_image' | 'image_pair' | 'timeline';

export interface PageListItem {
  key: PageKey;
  title: string;
  has_sections: boolean;
  sections_count: number;
  translation_states: Record<Locale, TranslationState>;
  updated_at: string | null;
}

export interface TimelineItem { year: string; text: string }

export interface PageSectionData extends Localized<SectionField> {
  id: number;
  section_type: SectionType;
  is_visible: boolean;
  sort_order: number;
  artwork: { id: number; title: string; year: number } | null;
  media: Media | null;
  media_2: Media | null;
  settings: { image_side?: 'left' | 'right'; tone?: 'light' | 'dark'; link_page?: string; link_url?: string; margin_top?: string; margin_bottom?: string };
  translations: Translations<SectionField> & Partial<Record<Locale, { items?: TimelineItem[] | null }>>;
}

export interface PageData extends Localized<PageField> {
  key: PageKey;
  has_sections: boolean;
  section_types: SectionType[];
  sections: PageSectionData[];
  updated_at: string | null;
}

export interface SectionPayload {
  section_type: SectionType;
  is_visible: boolean;
  artwork_id: number | null;
  media_file_id: number | null;
  media_file_id_2: number | null;
  settings: { image_side?: string; tone?: string; link_page?: string; link_url?: string; margin_top?: string; margin_bottom?: string };
  translations: Record<string, Record<string, unknown>>;
}

export type When = 'current' | 'upcoming' | 'past';
export type ExhibitionField = 'title' | 'summary' | 'description' | 'location_note' | 'seo_title' | 'seo_description';

export interface ExhibitionListItem {
  id: number;
  title: string;
  venue_name: string;
  city: string | null;
  start_date: string;
  end_date: string | null;
  when: When;
  cover: Media | null;
  translation_states: Record<Locale, TranslationState>;
}

export interface ExhibitionData extends Localized<ExhibitionField> {
  id: number;
  start_date: string;
  end_date: string | null;
  when: When;
  venue_name: string;
  city: string | null;
  country_code: string | null;
  venue_url: string | null;
  cover: Media | null;
  video_url: string | null;
  images: Media[];
  artworks: { id: number; title: string; year: number; thumbnail_url: string | null }[];
}

export interface ExhibitionPayload {
  start_date: string;
  end_date: string | null;
  venue_name: string;
  city: string | null;
  country_code: string | null;
  venue_url: string | null;
  cover_media_id: number | null;
  video_url: string | null;
  images: number[];
  artwork_ids: number[];
  translations: Record<string, Record<string, string | null>>;
}

export type StudioTheme = 'space' | 'process' | 'backstage';
export type StudioField = 'title' | 'caption';

export interface StudioItemData extends Localized<StudioField> {
  id: number;
  item_type: 'photo' | 'video';
  theme: StudioTheme;
  layout_hint: 'normal' | 'wide' | 'tall';
  sort_order: number;
  media: Media | null;
  video_url: string | null;
  youtube_id: string | null;
}

export interface StudioPayload {
  item_type: 'photo' | 'video';
  theme: StudioTheme;
  layout_hint: 'normal' | 'wide' | 'tall';
  media_file_id: number | null;
  video_url: string | null;
  translations: Record<string, Record<string, string | null>>;
}

export type PressType = 'article' | 'interview' | 'video' | 'document' | 'link';
export type PressField = 'title' | 'summary';

export interface PressItemData extends Localized<PressField> {
  id: number;
  item_type: PressType;
  title: string;
  outlet_name: string | null;
  published_on: string | null;
  external_url: string | null;
  video_url: string | null;
  document: { id: number; original_filename: string; size_bytes: number; url: string } | null;
  document_locale: Locale | null;
  cover: Media | null;
  is_press_kit: boolean;
}

export interface PressPayload {
  item_type: PressType;
  outlet_name: string | null;
  published_on: string | null;
  external_url: string | null;
  video_url: string | null;
  document_media_id: number | null;
  document_locale: Locale | null;
  cover_media_id: number | null;
  is_press_kit: boolean;
  translations: Record<string, Record<string, string | null>>;
}

export const SECTION_LABELS: Record<SectionType, string> = {
  hero_artwork: 'Obra em destaque',
  manifesto: 'Manifesto',
  intro: 'Apresentação (Sobre)',
  banner: 'Banner',
  text: 'Texto',
  image_text: 'Imagem + texto',
  quote: 'Citação',
  wide_image: 'Imagem larga',
  image_pair: 'Par de imagens',
  timeline: 'Linha do tempo',
};
/** Páginas que o botão do banner pode abrir (no idioma de quem visita). */
export const BANNER_LINK_PAGES: { key: string; label: string }[] = [
  { key: 'gallery', label: 'Galeria' },
  { key: 'available', label: 'Disponíveis' },
  { key: 'exhibitions', label: 'Exposições' },
  { key: 'studio', label: 'Ateliê' },
  { key: 'press', label: 'Imprensa' },
  { key: 'about', label: 'Sobre' },
  { key: 'contact', label: 'Contato' },
];
export const WHEN_LABELS: Record<When, string> = { current: 'Em cartaz', upcoming: 'Futura', past: 'Passada' };
export const THEME_LABELS: Record<StudioTheme, string> = { space: 'O espaço', process: 'Processo', backstage: 'Bastidores' };
export const PRESS_LABELS: Record<PressType, string> = {
  article: 'Matéria', interview: 'Entrevista', video: 'Vídeo', document: 'Documento (PDF)', link: 'Link',
};

/** Páginas, exposições, ateliê e imprensa no painel. */
@Injectable({ providedIn: 'root' })
export class ContentApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  private url(path: string): string {
    return `${this.base}/api/v1/admin/${path}`;
  }

  private data<T>(o: Observable<{ data: T }>): Observable<T> {
    return o.pipe(map((r) => r.data));
  }

  pages(): Observable<PageListItem[]> { return this.data(this.http.get<{ data: PageListItem[] }>(this.url('pages'))); }
  page(key: string): Observable<PageData> { return this.data(this.http.get<{ data: PageData }>(this.url(`pages/${key}`))); }
  savePage(key: string, translations: Record<string, Record<string, string | null>>): Observable<PageData> {
    return this.data(this.http.put<{ data: PageData }>(this.url(`pages/${key}`), { translations }));
  }
  createSection(key: string, body: SectionPayload): Observable<PageSectionData> {
    return this.data(this.http.post<{ data: PageSectionData }>(this.url(`pages/${key}/sections`), body));
  }
  updateSection(key: string, id: number, body: SectionPayload): Observable<PageSectionData> {
    return this.data(this.http.put<{ data: PageSectionData }>(this.url(`pages/${key}/sections/${id}`), body));
  }
  deleteSection(key: string, id: number): Observable<void> { return this.http.delete<void>(this.url(`pages/${key}/sections/${id}`)); }
  orderSections(key: string, ids: number[]): Observable<PageSectionData[]> {
    return this.data(this.http.put<{ data: PageSectionData[] }>(this.url(`pages/${key}/sections/order`), { ids }));
  }

  exhibitions(when?: When | ''): Observable<ExhibitionListItem[]> {
    return this.data(this.http.get<{ data: ExhibitionListItem[] }>(this.url('exhibitions'), { params: when ? { when } : {} }));
  }
  exhibition(id: number): Observable<ExhibitionData> { return this.data(this.http.get<{ data: ExhibitionData }>(this.url(`exhibitions/${id}`))); }
  saveExhibition(id: number | null, body: ExhibitionPayload): Observable<ExhibitionData> {
    return this.data(id
      ? this.http.put<{ data: ExhibitionData }>(this.url(`exhibitions/${id}`), body)
      : this.http.post<{ data: ExhibitionData }>(this.url('exhibitions'), body));
  }
  deleteExhibition(id: number): Observable<void> { return this.http.delete<void>(this.url(`exhibitions/${id}`)); }

  studioItems(): Observable<StudioItemData[]> { return this.data(this.http.get<{ data: StudioItemData[] }>(this.url('studio-items'))); }
  saveStudioItem(id: number | null, body: StudioPayload): Observable<StudioItemData> {
    return this.data(id
      ? this.http.put<{ data: StudioItemData }>(this.url(`studio-items/${id}`), body)
      : this.http.post<{ data: StudioItemData }>(this.url('studio-items'), body));
  }
  deleteStudioItem(id: number): Observable<void> { return this.http.delete<void>(this.url(`studio-items/${id}`)); }
  orderStudio(ids: number[]): Observable<StudioItemData[]> {
    return this.data(this.http.put<{ data: StudioItemData[] }>(this.url('studio-items/order'), { ids }));
  }

  pressItems(): Observable<PressItemData[]> { return this.data(this.http.get<{ data: PressItemData[] }>(this.url('press-items'))); }
  pressItem(id: number): Observable<PressItemData> { return this.data(this.http.get<{ data: PressItemData }>(this.url(`press-items/${id}`))); }
  savePressItem(id: number | null, body: PressPayload): Observable<PressItemData> {
    return this.data(id
      ? this.http.put<{ data: PressItemData }>(this.url(`press-items/${id}`), body)
      : this.http.post<{ data: PressItemData }>(this.url('press-items'), body));
  }
  deletePressItem(id: number): Observable<void> { return this.http.delete<void>(this.url(`press-items/${id}`)); }
  uploadDocument(file: File): Observable<Media> {
    const body = new FormData();
    body.append('file', file);
    return this.data(this.http.post<{ data: Media }>(this.url('media/documents'), body));
  }
}
