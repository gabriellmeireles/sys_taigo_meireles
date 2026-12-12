/** Contratos da API pública (/api/v1/public). Textos já vêm no idioma pedido. */
import type { SiteLocale } from '@tm/ui';

export type ArtworkStatus = 'available' | 'reserved' | 'sold';
export type PageKey =
  | 'home' | 'about' | 'gallery' | 'available' | 'exhibitions'
  | 'studio' | 'press' | 'contact' | 'privacy' | 'terms';

export interface PublicImage {
  id: number;
  width: number | null;
  height: number | null;
  color: string | null;
  alt: string | null;
  caption: string | null;
  src: string | null;
  srcset: string | null;
  zoom: { src: string; width: number; height: number } | null;
  og: string | null;
}

export interface ArtworkCardData {
  id: number;
  slug: string;
  path: string;
  title: string;
  year: number;
  technique: string | null;
  series_id: number;
  status: ArtworkStatus;
  show_price: boolean;
  price_brl: number | null;
  price_usd: number | null;
  image: PublicImage | null;
}

export interface TaxonomyRef {
  id: number;
  name: string;
  slug: string;
}

export interface ArtworkDetail extends ArtworkCardData {
  description: string | null;
  dimensions: { height_cm: number | null; width_cm: number | null; depth_cm: number | null; note: string | null };
  category: TaxonomyRef | null;
  series: TaxonomyRef | null;
  images: PublicImage[];
  video: { youtube_id: string; title: string | null } | null;
  alternates: Partial<Record<SiteLocale, string>>;
}

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface FilterOption {
  id: number;
  name: string;
  slug: string;
  slugs: Record<SiteLocale, string>;
  count: number;
}

/** Card de série na página Galeria (capa = obra marcada como "Capa da galeria", ou a primeira). */
export interface SeriesCard {
  id: number;
  name: string;
  slug: string;
  slugs: Record<string, string>;
  description: string | null;
  count: number;
  image: PublicImage | null;
}


export interface FilterOptions {
  category: FilterOption[];
  technique: FilterOption[];
  series: FilterOption[];
  year: { value: number; count: number }[];
  status: { value: ArtworkStatus; count: number }[];
}

export interface HomeSection {
  id: number;
  type: string;
  heading: string | null;
  body: string | null;
  attribution: string | null;
  cta_label: string | null;
  items?: { year: string; text: string }[] | null;
  settings: { image_side?: 'left' | 'right'; tone?: 'light' | 'dark'; link_page?: string; link_url?: string; margin_top?: string; margin_bottom?: string } & Record<string, unknown>;
  image: PublicImage | null;
  image_2?: PublicImage | null;
}

export type When = 'current' | 'upcoming' | 'past';

export interface ExhibitionCard {
  id: number;
  slug: string;
  path: string;
  title: string;
  summary: string | null;
  venue_name: string;
  city: string | null;
  country_code: string | null;
  start_date: string;
  end_date: string | null;
  when: When;
  image: PublicImage | null;
}

export interface ExhibitionDetail extends ExhibitionCard {
  description: string | null;
  location_note: string | null;
  venue_url: string | null;
  images: PublicImage[];
  video: { youtube_id: string; title: string | null } | null;
  artworks: ArtworkCardData[];
  alternates: Partial<Record<SiteLocale, string>>;
}

export type StudioTheme = 'space' | 'process' | 'backstage';

export interface StudioItem {
  id: number;
  type: 'photo' | 'video';
  theme: StudioTheme;
  layout: 'normal' | 'wide' | 'tall';
  title: string | null;
  caption: string | null;
  image: PublicImage | null;
  video: { youtube_id: string; title: string | null } | null;
}

export type PressType = 'article' | 'interview' | 'video' | 'document' | 'link';

export interface PressItem {
  id: number;
  type: PressType;
  title: string;
  summary: string | null;
  outlet_name: string | null;
  published_on: string | null;
  external_url: string | null;
  video: { youtube_id: string } | null;
  document: { url: string; size_bytes: number; locale: SiteLocale | null } | null;
  cover: PublicImage | null;
}

export interface PressData {
  items: PressItem[];
  press_kit: PressItem[];
  types: PressType[];
}

export interface HomeData {
  hero: { artwork: ArtworkCardData; tone: 'light' | 'dark' } | null;
  sections: HomeSection[];
  recent: ArtworkCardData[];
  available_count: number;
  exhibitions: { featured: ExhibitionCard | null; past: ExhibitionCard[] };
  studio: { image: PublicImage } | null;
}

export interface SiteTexts {
  site_name: string;
  seo_title_suffix: string;
  default_seo_description: string | null;
  footer_tagline: string | null;
  sold_notice: string | null;
  reserved_notice: string | null;
  price_on_request_label: string | null;
}

export interface ContactChannels {
  whatsapp_number: string | null;
  instagram_username: string | null;
  instagram_url: string | null;
  public_email: string | null;
  public_phone: string | null;
  studio_city: string | null;
  messages: Record<SiteLocale, {
    whatsapp_general_message: string | null;
    whatsapp_artwork_message: string | null;
    instagram_copy_text: string | null;
  }>;
}

export interface SiteConfigData {
  locales: { code: SiteLocale; prefix: string; artwork_segment: string }[];
  fallback_locale: SiteLocale;
  pages: Record<PageKey, Record<SiteLocale, { slug: string; title: string }>>;
  texts: Record<SiteLocale, SiteTexts>;
  contact: ContactChannels;
  hide_price_unless_available: boolean;
  artwork_frame_bg: 'white' | 'mist';
  /** Crédito obrigatório da base de países por IP (DB-IP Lite, CC BY 4.0). */
  geoip_attribution?: boolean;
}

export interface PageData {
  key: PageKey;
  title: string;
  intro: string | null;
  body: string | null;
  updated_at: string | null;
  sections: HomeSection[];
}

export interface RouteMeta {
  status: number;
  type: 'root' | 'home' | 'page' | 'artwork' | 'series' | 'not_found';
  locale: SiteLocale;
  location?: string;
  title: string;
  description: string | null;
  canonical: string | null;
  alternates: Partial<Record<SiteLocale, string>>;
  hreflang: Record<string, string>;
  robots: string;
  og: { type: string; title: string; description: string | null; image: string | null; url: string | null; site_name: string; locale: string };
  json_ld: unknown[];
}
