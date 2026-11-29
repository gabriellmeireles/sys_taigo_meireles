import { Injectable, computed, signal } from '@angular/core';
import type { SiteLocale } from '@tm/ui';

/**
 * Textos fixos da interface nos três idiomas (P-13: i18n em tempo de execução —
 * troca de idioma sem recarregar). Títulos de páginas e textos editáveis vêm da API.
 */
const pt = {
  'skip': 'Ir para o conteúdo',
  'nav.label': 'Navegação principal',
  'nav.about': 'Sobre',
  'nav.gallery': 'Galeria',
  'nav.available': 'Disponíveis',
  'nav.exhibitions': 'Exposições',
  'nav.studio': 'Ateliê',
  'nav.press': 'Imprensa',
  'nav.contact': 'Contato',
  'menu.open': 'Menu',
  'menu.close': 'Fechar',
  'lang.label': 'Idioma',
  'lang.switch': 'Ver em {lang}',
  'footer.site': 'Site',
  'footer.contact': 'Contato',
  'footer.language': 'Idioma',
  'footer.privacy': 'Política de Privacidade',
  'footer.terms': 'Termos de Uso',
  'status.available': 'Disponível',
  'status.reserved': 'Reservada',
  'status.sold': 'Vendida',
  'price.onRequest': 'Preço sob consulta',
  'common.retry': 'Tentar novamente',
  'common.loading': 'Carregando',
  'common.newTab': '(abre em nova aba)',
  'home.viewArtwork': 'Ver obra',
  'home.recent': 'Obras recentes',
  'home.viewGallery': 'Ver galeria',
  'home.viewAvailable': 'Ver obras disponíveis',
  'home.availableCount': '{n} obras disponíveis para aquisição',
  'home.availableCountOne': '1 obra disponível para aquisição',
  'home.ctaTitle': 'Interessado em uma obra?',
  'home.ctaText': 'Fale diretamente com o ateliê.',
  'home.form': 'Formulário',
  'home.about': 'Sobre',
  'home.aboutCta': 'Conheça o artista',
  'gallery.count': '{n} obras',
  'gallery.countOne': '1 obra',
  'gallery.search': 'Buscar por nome',
  'gallery.searchPlaceholder': 'Buscar por nome…',
  'gallery.filters': 'Filtros',
  'gallery.filtersButton': 'Filtros ({n})',
  'gallery.clear': 'Limpar',
  'gallery.clearFilters': 'Limpar filtros',
  'gallery.category': 'Categoria',
  'gallery.technique': 'Técnica',
  'gallery.series': 'Série',
  'gallery.year': 'Ano',
  'gallery.status': 'Disponibilidade',
  'gallery.activeFilters': 'Filtros ativos',
  'gallery.removeFilter': 'Remover filtro {name}',
  'gallery.loadMore': 'Carregar mais obras',
  'gallery.empty': 'Nenhuma obra encontrada com esses filtros.',
  'gallery.error': 'Não foi possível carregar as obras.',
  'gallery.showResults': 'Ver {n} obras',
  'gallery.showResultsOne': 'Ver 1 obra',
  'available.empty': 'No momento não há obras disponíveis.',
  'available.emptyText': 'Fale com o ateliê para conhecer as próximas obras.',
  'artwork.breadcrumb': 'Caminho',
  'artwork.images': 'Imagens da obra',
  'artwork.openImage': 'Abrir imagem {n} em tela cheia',
  'artwork.category': 'Categoria',
  'artwork.series': 'Série',
  'artwork.askWhatsapp': 'Consultar pelo WhatsApp',
  'artwork.askInstagram': 'Consultar pelo Instagram',
  'artwork.askEmail': 'Consultar por e-mail',
  'artwork.about': 'Sobre a obra',
  'artwork.video': 'Vídeo',
  'artwork.moreFromSeries': 'Outras obras da série',
  'artwork.related': 'Outras obras',
  'artwork.viewSeries': 'Ver série',
  'artwork.reservedNotice': 'Esta obra está reservada.',
  'artwork.similar': 'Consultar obras semelhantes',
  'artwork.viewAvailable': 'Ver disponíveis',
  'artwork.soldNotice': 'Obra vendida — pertence a uma coleção particular.',
  'artwork.commission': 'Encomendas e obras semelhantes: fale com o ateliê',
  'artwork.notFound': 'Obra não encontrada',
  'artwork.notFoundText': 'O endereço pode ter mudado ou a obra foi retirada do site.',
  'artwork.imageFailed': 'Imagem indisponível',
  'contact.copied': 'Referência copiada — cole na mensagem',
  'video.play': 'Reproduzir vídeo: {title}',
  'video.privacy': 'O vídeo é carregado do YouTube só depois do clique.',
  'viewer.label': 'Visualizador de imagens',
  'viewer.close': 'Fechar',
  'viewer.prev': 'Imagem anterior',
  'viewer.next': 'Próxima imagem',
  'viewer.zoomIn': 'Aproximar',
  'viewer.zoomOut': 'Afastar',
  'viewer.reset': 'Ajustar à tela',
  'viewer.counter': '{n} / {total}',
  'notFound.title': 'Página não encontrada',
  'notFound.text': 'O endereço pode ter mudado.',
  'notFound.gallery': 'Ir para a galeria',
  'notFound.home': 'Voltar ao início',
  'error.title': 'Estamos com uma instabilidade momentânea.',
  'error.text': 'Tente novamente em instantes ou fale diretamente com o ateliê.',
  'soon.title': 'Em breve',
  'soon.text': 'Esta página está sendo preparada.',
  'offline': 'Você está sem conexão.',
};

type Dict = Record<keyof typeof pt, string>;

const en: Dict = {
  'skip': 'Skip to content',
  'nav.label': 'Main navigation',
  'nav.about': 'About',
  'nav.gallery': 'Gallery',
  'nav.available': 'Available',
  'nav.exhibitions': 'Exhibitions',
  'nav.studio': 'Studio',
  'nav.press': 'Press',
  'nav.contact': 'Contact',
  'menu.open': 'Menu',
  'menu.close': 'Close',
  'lang.label': 'Language',
  'lang.switch': 'View in {lang}',
  'footer.site': 'Site',
  'footer.contact': 'Contact',
  'footer.language': 'Language',
  'footer.privacy': 'Privacy Policy',
  'footer.terms': 'Terms of Use',
  'status.available': 'Available',
  'status.reserved': 'Reserved',
  'status.sold': 'Sold',
  'price.onRequest': 'Price on request',
  'common.retry': 'Try again',
  'common.loading': 'Loading',
  'common.newTab': '(opens in a new tab)',
  'home.viewArtwork': 'View work',
  'home.recent': 'Recent works',
  'home.viewGallery': 'View gallery',
  'home.viewAvailable': 'View available works',
  'home.availableCount': '{n} works available for acquisition',
  'home.availableCountOne': '1 work available for acquisition',
  'home.ctaTitle': 'Interested in a work?',
  'home.ctaText': 'Talk directly to the studio.',
  'home.form': 'Form',
  'home.about': 'About',
  'home.aboutCta': 'Meet the artist',
  'gallery.count': '{n} works',
  'gallery.countOne': '1 work',
  'gallery.search': 'Search by title',
  'gallery.searchPlaceholder': 'Search by title…',
  'gallery.filters': 'Filters',
  'gallery.filtersButton': 'Filters ({n})',
  'gallery.clear': 'Clear',
  'gallery.clearFilters': 'Clear filters',
  'gallery.category': 'Category',
  'gallery.technique': 'Technique',
  'gallery.series': 'Series',
  'gallery.year': 'Year',
  'gallery.status': 'Availability',
  'gallery.activeFilters': 'Active filters',
  'gallery.removeFilter': 'Remove filter {name}',
  'gallery.loadMore': 'Load more works',
  'gallery.empty': 'No works match these filters.',
  'gallery.error': 'The works could not be loaded.',
  'gallery.showResults': 'Show {n} works',
  'gallery.showResultsOne': 'Show 1 work',
  'available.empty': 'There are no works available at the moment.',
  'available.emptyText': 'Contact the studio to learn about upcoming works.',
  'artwork.breadcrumb': 'Breadcrumb',
  'artwork.images': 'Images of the work',
  'artwork.openImage': 'Open image {n} in full screen',
  'artwork.category': 'Category',
  'artwork.series': 'Series',
  'artwork.askWhatsapp': 'Ask on WhatsApp',
  'artwork.askInstagram': 'Ask on Instagram',
  'artwork.askEmail': 'Ask by email',
  'artwork.about': 'About the work',
  'artwork.video': 'Video',
  'artwork.moreFromSeries': 'More from the series',
  'artwork.related': 'More works',
  'artwork.viewSeries': 'View series',
  'artwork.reservedNotice': 'This work is reserved.',
  'artwork.similar': 'Ask about similar works',
  'artwork.viewAvailable': 'View available works',
  'artwork.soldNotice': 'Sold — this work belongs to a private collection.',
  'artwork.commission': 'Commissions and similar works: contact the studio',
  'artwork.notFound': 'Work not found',
  'artwork.notFoundText': 'The address may have changed or the work was removed from the site.',
  'artwork.imageFailed': 'Image unavailable',
  'contact.copied': 'Reference copied — paste it in the message',
  'video.play': 'Play video: {title}',
  'video.privacy': 'The video loads from YouTube only after you click.',
  'viewer.label': 'Image viewer',
  'viewer.close': 'Close',
  'viewer.prev': 'Previous image',
  'viewer.next': 'Next image',
  'viewer.zoomIn': 'Zoom in',
  'viewer.zoomOut': 'Zoom out',
  'viewer.reset': 'Fit to screen',
  'viewer.counter': '{n} / {total}',
  'notFound.title': 'Page not found',
  'notFound.text': 'The address may have changed.',
  'notFound.gallery': 'Go to the gallery',
  'notFound.home': 'Back to home',
  'error.title': 'We are experiencing a temporary issue.',
  'error.text': 'Try again in a moment or contact the studio directly.',
  'soon.title': 'Coming soon',
  'soon.text': 'This page is being prepared.',
  'offline': 'You are offline.',
};

const es: Dict = {
  'skip': 'Ir al contenido',
  'nav.label': 'Navegación principal',
  'nav.about': 'Sobre',
  'nav.gallery': 'Galería',
  'nav.available': 'Disponibles',
  'nav.exhibitions': 'Exposiciones',
  'nav.studio': 'Taller',
  'nav.press': 'Prensa',
  'nav.contact': 'Contacto',
  'menu.open': 'Menú',
  'menu.close': 'Cerrar',
  'lang.label': 'Idioma',
  'lang.switch': 'Ver en {lang}',
  'footer.site': 'Sitio',
  'footer.contact': 'Contacto',
  'footer.language': 'Idioma',
  'footer.privacy': 'Política de Privacidad',
  'footer.terms': 'Términos de Uso',
  'status.available': 'Disponible',
  'status.reserved': 'Reservada',
  'status.sold': 'Vendida',
  'price.onRequest': 'Precio a consultar',
  'common.retry': 'Intentar de nuevo',
  'common.loading': 'Cargando',
  'common.newTab': '(se abre en una pestaña nueva)',
  'home.viewArtwork': 'Ver obra',
  'home.recent': 'Obras recientes',
  'home.viewGallery': 'Ver galería',
  'home.viewAvailable': 'Ver obras disponibles',
  'home.availableCount': '{n} obras disponibles para adquisición',
  'home.availableCountOne': '1 obra disponible para adquisición',
  'home.ctaTitle': '¿Te interesa una obra?',
  'home.ctaText': 'Habla directamente con el taller.',
  'home.form': 'Formulario',
  'home.about': 'Sobre',
  'home.aboutCta': 'Conoce al artista',
  'gallery.count': '{n} obras',
  'gallery.countOne': '1 obra',
  'gallery.search': 'Buscar por nombre',
  'gallery.searchPlaceholder': 'Buscar por nombre…',
  'gallery.filters': 'Filtros',
  'gallery.filtersButton': 'Filtros ({n})',
  'gallery.clear': 'Limpiar',
  'gallery.clearFilters': 'Limpiar filtros',
  'gallery.category': 'Categoría',
  'gallery.technique': 'Técnica',
  'gallery.series': 'Serie',
  'gallery.year': 'Año',
  'gallery.status': 'Disponibilidad',
  'gallery.activeFilters': 'Filtros activos',
  'gallery.removeFilter': 'Quitar filtro {name}',
  'gallery.loadMore': 'Cargar más obras',
  'gallery.empty': 'Ninguna obra coincide con estos filtros.',
  'gallery.error': 'No fue posible cargar las obras.',
  'gallery.showResults': 'Ver {n} obras',
  'gallery.showResultsOne': 'Ver 1 obra',
  'available.empty': 'En este momento no hay obras disponibles.',
  'available.emptyText': 'Habla con el taller para conocer las próximas obras.',
  'artwork.breadcrumb': 'Ruta',
  'artwork.images': 'Imágenes de la obra',
  'artwork.openImage': 'Abrir imagen {n} en pantalla completa',
  'artwork.category': 'Categoría',
  'artwork.series': 'Serie',
  'artwork.askWhatsapp': 'Consultar por WhatsApp',
  'artwork.askInstagram': 'Consultar por Instagram',
  'artwork.askEmail': 'Consultar por correo',
  'artwork.about': 'Sobre la obra',
  'artwork.video': 'Video',
  'artwork.moreFromSeries': 'Otras obras de la serie',
  'artwork.related': 'Otras obras',
  'artwork.viewSeries': 'Ver serie',
  'artwork.reservedNotice': 'Esta obra está reservada.',
  'artwork.similar': 'Consultar obras similares',
  'artwork.viewAvailable': 'Ver disponibles',
  'artwork.soldNotice': 'Obra vendida — pertenece a una colección privada.',
  'artwork.commission': 'Encargos y obras similares: habla con el taller',
  'artwork.notFound': 'Obra no encontrada',
  'artwork.notFoundText': 'La dirección puede haber cambiado o la obra fue retirada del sitio.',
  'artwork.imageFailed': 'Imagen no disponible',
  'contact.copied': 'Referencia copiada — pégala en el mensaje',
  'video.play': 'Reproducir video: {title}',
  'video.privacy': 'El video se carga desde YouTube solo después del clic.',
  'viewer.label': 'Visor de imágenes',
  'viewer.close': 'Cerrar',
  'viewer.prev': 'Imagen anterior',
  'viewer.next': 'Imagen siguiente',
  'viewer.zoomIn': 'Acercar',
  'viewer.zoomOut': 'Alejar',
  'viewer.reset': 'Ajustar a la pantalla',
  'viewer.counter': '{n} / {total}',
  'notFound.title': 'Página no encontrada',
  'notFound.text': 'La dirección puede haber cambiado.',
  'notFound.gallery': 'Ir a la galería',
  'notFound.home': 'Volver al inicio',
  'error.title': 'Estamos con una inestabilidad momentánea.',
  'error.text': 'Inténtalo de nuevo en unos instantes o habla directamente con el taller.',
  'soon.title': 'Próximamente',
  'soon.text': 'Esta página se está preparando.',
  'offline': 'No tienes conexión.',
};

export type TextKey = keyof typeof pt;
export const DICTIONARIES: Record<SiteLocale, Dict> = { 'pt-BR': pt, en, es };
export const LOCALE_NAMES: Record<SiteLocale, string> = { 'pt-BR': 'Português', en: 'English', es: 'Español' };
export const LOCALE_SHORT: Record<SiteLocale, string> = { 'pt-BR': 'PT', en: 'EN', es: 'ES' };

const STORAGE_KEY = 'tm.locale';

/** Idioma atual do site (definido pelo prefixo da URL) e tradução dos textos fixos. */
@Injectable({ providedIn: 'root' })
export class I18n {
  readonly locale = signal<SiteLocale>('pt-BR');
  private readonly dict = computed(() => DICTIONARIES[this.locale()]);

  t(key: TextKey, vars: Record<string, string | number> = {}): string {
    let text = this.dict()[key] ?? DICTIONARIES['pt-BR'][key] ?? key;
    for (const [name, value] of Object.entries(vars)) {
      text = text.replaceAll(`{${name}}`, String(value));
    }
    return text;
  }

  /** Plural simples: chave "x" para vários e "xOne" para um. */
  count(key: TextKey, n: number): string {
    const one = `${key}One` as TextKey;
    return n === 1 && one in DICTIONARIES['pt-BR'] ? this.t(one) : this.t(key, { n: n.toLocaleString(this.locale()) });
  }

  /** Escolha manual guardada no aparelho (S-02: localStorage, sem rastreamento). */
  remember(locale: SiteLocale): void {
    try {
      localStorage.setItem(STORAGE_KEY, locale);
    } catch {
      // armazenamento bloqueado: segue sem lembrar
    }
  }
}

/** Idioma para a raiz "/": escolha lembrada → idioma do navegador → inglês. */
export function detectLocale(
  languages: readonly string[] = typeof navigator !== 'undefined' ? navigator.languages ?? [navigator.language] : [],
  stored: string | null = readStored(),
): SiteLocale {
  if (stored === 'pt-BR' || stored === 'en' || stored === 'es') return stored;
  for (const lang of languages) {
    const base = lang.toLowerCase().split('-')[0];
    if (base === 'pt') return 'pt-BR';
    if (base === 'en') return 'en';
    if (base === 'es') return 'es';
  }
  return 'en';
}

function readStored(): string | null {
  try {
    return localStorage.getItem(STORAGE_KEY);
  } catch {
    return null;
  }
}
