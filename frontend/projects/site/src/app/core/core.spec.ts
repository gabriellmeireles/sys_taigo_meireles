import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { UrlSegment } from '@angular/router';
import type { SiteConfigData } from './api/models';
import { ContactLinks } from './contact-links';
import { I18n, detectLocale } from './i18n';
import { artworkMatcher, homeMatcher, localizedNotFoundMatcher, pageMatcher } from './localized-routes';
import { SiteConfig, fallbackConfig, setActiveConfig } from './site-config';
import { formatDimensions } from '../features/artwork/artwork-page';
import { parseGalleryState, toParams, translateParams } from '../features/gallery/gallery-query';

const segs = (path: string) => path.split('/').filter(Boolean).map((p) => new UrlSegment(p, {}));

describe('detectLocale', () => {
  it('usa a escolha lembrada antes do navegador', () => {
    expect(detectLocale(['es-ES'], 'pt-BR')).toBe('pt-BR');
  });
  it('reconhece variações de PT, EN e ES', () => {
    expect(detectLocale(['pt-PT'], null)).toBe('pt-BR');
    expect(detectLocale(['fr-FR', 'es-MX'], null)).toBe('es');
    expect(detectLocale(['en-GB'], null)).toBe('en');
  });
  it('sem PT/EN/ES no navegador → inglês', () => {
    expect(detectLocale(['de-DE', 'ja'], null)).toBe('en');
  });
});

describe('rotas por idioma', () => {
  beforeEach(() => setActiveConfig(fallbackConfig()));

  it('Início só com o prefixo', () => {
    expect(homeMatcher(segs('/pt'))).toBeTruthy();
    expect(homeMatcher(segs('/fr'))).toBeNull();
  });

  it('página fixa só com o segmento do próprio idioma', () => {
    expect(pageMatcher('gallery')(segs('/pt/galeria'))).toBeTruthy();
    expect(pageMatcher('gallery')(segs('/en/gallery'))).toBeTruthy();
    expect(pageMatcher('gallery')(segs('/en/galeria'))).toBeNull();
    expect(pageMatcher('available')(segs('/es/disponibles'))).toBeTruthy();
  });

  it('obra com o segmento traduzido e o slug como parâmetro', () => {
    expect(artworkMatcher(segs('/en/artworks/tiger-i'))?.posParams?.['slug'].path).toBe('tiger-i');
    expect(artworkMatcher(segs('/pt/obras/tigre-i'))?.posParams?.['slug'].path).toBe('tigre-i');
    expect(artworkMatcher(segs('/en/obras/tigre-i'))).toBeNull();
  });

  it('outro endereço com idioma válido vira 404 naquele idioma', () => {
    expect(localizedNotFoundMatcher(segs('/es/nada/aqui'))).toBeTruthy();
    expect(localizedNotFoundMatcher(segs('/xx/nada'))).toBeNull();
  });
});

describe('galeria na URL', () => {
  it('lê e escreve filtros, ignorando valores inválidos', () => {
    const s = parseGalleryState({ q: 'mar', technique: 'oleo,acrilica', year: '2024,abc', status: 'sold,xyz', page: '2' });
    expect(s).toEqual({ q: 'mar', category: [], technique: ['oleo', 'acrilica'], series: [], year: [2024], status: ['sold'], page: 2 });
    expect(toParams(s)).toEqual({ q: 'mar', technique: 'oleo,acrilica', year: '2024', status: 'sold', page: '2' });
  });

  it('traduz os slugs dos filtros para o outro idioma', () => {
    const s = parseGalleryState({ technique: 'oleo-sobre-tela' });
    const options = {
      category: [], series: [], year: [], status: [],
      technique: [{ id: 1, name: 'Óleo', slug: 'oleo-sobre-tela', count: 3, slugs: { 'pt-BR': 'oleo-sobre-tela', en: 'oil-on-canvas', es: 'oleo-sobre-lienzo' } }],
    };
    expect(translateParams(s, options, 'en')).toEqual({ technique: 'oil-on-canvas' });
  });
});

describe('formatDimensions', () => {
  it('formata no padrão numérico do idioma', () => {
    expect(formatDimensions({ height_cm: 120.5, width_cm: 90, depth_cm: null, note: null }, 'pt-BR')).toBe('120,5 × 90 cm');
    expect(formatDimensions({ height_cm: 120.5, width_cm: 90, depth_cm: 4, note: null }, 'en')).toBe('120.5 × 90 × 4 cm');
    expect(formatDimensions({ height_cm: 120, width_cm: null, depth_cm: null, note: null }, 'en')).toBeNull();
  });
});

describe('ContactLinks', () => {
  function setup(): ContactLinks {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    const config = TestBed.inject(SiteConfig);
    const data: SiteConfigData = {
      ...fallbackConfig(),
      contact: {
        whatsapp_number: '5511999999999', instagram_username: 'taigomeireles', instagram_url: null,
        public_email: 'contato@exemplo.com', public_phone: null, studio_city: null,
        messages: {
          'pt-BR': { whatsapp_general_message: 'Olá!', whatsapp_artwork_message: 'Interesse em "{titulo}" ({ano}): {url}', instagram_copy_text: null },
          en: { whatsapp_general_message: 'Hi!', whatsapp_artwork_message: 'About "{titulo}" ({ano}): {url}', instagram_copy_text: null },
          es: { whatsapp_general_message: null, whatsapp_artwork_message: null, instagram_copy_text: null },
        },
      },
    };
    (config as unknown as { state: { set(v: SiteConfigData): void } }).state.set(data);
    return TestBed.inject(ContactLinks);
  }

  it('monta o link do WhatsApp com a mensagem da obra no idioma atual', () => {
    const links = setup();
    TestBed.inject(I18n).locale.set('en');
    const url = links.whatsapp({ title: 'Tiger I', year: 2019, path: '/en/artworks/tiger-i' })!;
    expect(url.startsWith('https://wa.me/5511999999999?text=')).toBe(true);
    expect(decodeURIComponent(url.split('text=')[1])).toBe('About "Tiger I" (2019): http://localhost:4200/en/artworks/tiger-i');
  });

  it('Instagram abre a DM; sem mensagem configurada o WhatsApp vai sem texto', () => {
    const links = setup();
    TestBed.inject(I18n).locale.set('es');
    expect(links.instagram()).toBe('https://ig.me/m/taigomeireles');
    expect(links.whatsapp()).toBe('https://wa.me/5511999999999');
  });
});

describe('I18n', () => {
  it('traduz, substitui variáveis e trata o singular', () => {
    const i18n = TestBed.inject(I18n);
    i18n.locale.set('es');
    expect(i18n.t('gallery.removeFilter', { name: 'Óleo' })).toBe('Quitar filtro Óleo');
    expect(i18n.count('gallery.count', 1)).toBe('1 obra');
    expect(i18n.count('gallery.count', 12)).toBe('12 obras');
  });
});
