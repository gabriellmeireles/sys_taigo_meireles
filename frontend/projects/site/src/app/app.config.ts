import { ApplicationConfig, inject, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideHttpClient, withFetch } from '@angular/common/http';
import { provideRouter, withComponentInputBinding, withInMemoryScrolling } from '@angular/router';
import { Maintenance } from './core/maintenance';
import { SiteConfig } from './core/site-config';
import { routes } from './app.routes';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideHttpClient(withFetch()),
    // Idiomas e segmentos traduzidos precisam estar prontos antes da primeira rota
    provideAppInitializer(() => {
      const config = inject(SiteConfig);
      const maintenance = inject(Maintenance);
      return Promise.all([config.load(), maintenance.load()]).then(() => undefined);
    }),
    provideRouter(
      routes,
      withComponentInputBinding(),
      // Rolagem tratada no App (docs/06 §7.1): topo só quando a página muda, não nos filtros;
      // ao voltar no histórico, a posição anterior
      withInMemoryScrolling({ scrollPositionRestoration: 'disabled', anchorScrolling: 'enabled' }),
    ),
  ],
};
