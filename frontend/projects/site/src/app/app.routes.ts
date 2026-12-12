import { Routes } from '@angular/router';
import {
  artworkMatcher, exhibitionMatcher, homeMatcher, localized, localizedNotFoundMatcher, pageMatcher, seriesMatcher,
} from './core/localized-routes';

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
    matcher: seriesMatcher,
    data: { mode: 'series' },
    loadComponent: () => import('./features/gallery/gallery-page').then((m) => m.GalleryPage),
  }),
  localized({
    matcher: pageMatcher('available'),
    data: { mode: 'available' },
    loadComponent: () => import('./features/gallery/gallery-page').then((m) => m.GalleryPage),
  }),
  localized({ matcher: pageMatcher('contact'), loadComponent: () => import('./features/contact/contact-page').then((m) => m.ContactPage) }),
  localized({ matcher: artworkMatcher, loadComponent: () => import('./features/artwork/artwork-page').then((m) => m.ArtworkPage) }),
  localized({ matcher: pageMatcher('about'), loadComponent: () => import('./features/about/about-page').then((m) => m.AboutPage) }),
  localized({ matcher: pageMatcher('exhibitions'), loadComponent: () => import('./features/exhibitions/exhibitions-page').then((m) => m.ExhibitionsPage) }),
  localized({ matcher: exhibitionMatcher, loadComponent: () => import('./features/exhibitions/exhibition-page').then((m) => m.ExhibitionPage) }),
  localized({ matcher: pageMatcher('studio'), loadComponent: () => import('./features/studio/studio-page').then((m) => m.StudioPage) }),
  localized({ matcher: pageMatcher('press'), loadComponent: () => import('./features/press/press-page').then((m) => m.PressPage) }),
  ...(['privacy', 'terms'] as const).map((key) => localized({
    matcher: pageMatcher(key),
    data: { pageKey: key },
    loadComponent: () => import('./features/legal/legal-page').then((m) => m.LegalPage),
  })),

  localized({ matcher: localizedNotFoundMatcher, loadComponent: () => import('./features/not-found/not-found-page').then((m) => m.NotFoundPage) }),
  localized({ path: '**', loadComponent: () => import('./features/not-found/not-found-page').then((m) => m.NotFoundPage) }),
];
