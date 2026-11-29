import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { Router } from '@angular/router';
import { detectLocale } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';

/** "/" só escolhe o idioma: lembrado → navegador → inglês (S-01, S-02). */
@Component({
  selector: 'tm-root-redirect',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: '',
})
export class RootRedirect {
  constructor() {
    const config = inject(SiteConfig);
    const router = inject(Router);
    const locale = detectLocale();
    const query = window.location.search;
    void router.navigateByUrl(config.pagePath('home', locale) + query, { replaceUrl: true });
  }
}
