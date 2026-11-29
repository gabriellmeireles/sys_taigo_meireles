import { Routes } from '@angular/router';
import {
  artworkMatcher, homeMatcher, localized, localizedNotFoundMatcher, pageMatcher,
} from './core/localized-routes';
import type { PageKey } from './core/api/models';

const soon = () => import('./features/soon/soon-page').then((m) => m.SoonPage);

/** Páginas da etapa 7: por enquanto, "Em breve". */
const SOON_PAGES: PageKey[] = ['about', 'exhibitions', 'studio', 'press', 'privacy', 'terms'];

export const routes: Routes = [
  // Raiz: escolhe o idioma (lembrado → navegador → inglês) e redireciona
  { path: '', pathMatch: 'full', loadComponent: () => import('./features/root/root-redirect').then((m) => m.RootRedirect) },
  {
    path: 'design-system',
    title: 'Design system — Taigo Meireles',
    loadComponent: () => import('./design-system/design-system-page').then((m) => m.DesignSystemPage),
  },

  localized({ matcher: homeMatcher, loadComponent: () => import('./features/home/home-page').then((m) => m.HomePage) }),
  localized({
    matcher: pageMatcher('gallery'),
    data: { mode: 'gallery' },
    loadComponent: () => import('./features/gallery/gallery-page').then((m) => m.GalleryPage),
  }),
  localized({
    matcher: pageMatcher('available'),
    data: { mode: 'available' },
    loadComponent: () => import('./features/gallery/gallery-page').then((m) => m.GalleryPage),
  }),
  localized({ matcher: pageMatcher('contact'), loadComponent: () => import('./features/contact/contact-page').then((m) => m.ContactPage) }),
  localized({ matcher: artworkMatcher, loadComponent: () => import('./features/artwork/artwork-page').then((m) => m.ArtworkPage) }),
  ...SOON_PAGES.map((key) => localized({ matcher: pageMatcher(key), data: { pageKey: key }, loadComponent: soon })),

  localized({ matcher: localizedNotFoundMatcher, loadComponent: () => import('./features/not-found/not-found-page').then((m) => m.NotFoundPage) }),
  localized({ path: '**', loadComponent: () => import('./features/not-found/not-found-page').then((m) => m.NotFoundPage) }),
];
