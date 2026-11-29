import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton } from '@tm/ui';
import { I18n } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';

/** 404 (docs/02 §3.11). O HTML inicial já sai com status 404 do servidor. */
@Component({
  selector: 'tm-not-found-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton],
  template: `
    <section class="ui-container ui-section tm-nf">
      <p class="ui-eyebrow">404</p>
      <h1>{{ i18n.t('notFound.title') }}</h1>
      <p class="ui-body-lg ui-muted">{{ i18n.t('notFound.text') }}</p>
      <div class="ui-cluster">
        <a uiButton="primary" [routerLink]="config.pagePath('gallery', i18n.locale())">{{ i18n.t('notFound.gallery') }}</a>
        <a uiButton="link" [routerLink]="config.pagePath('home', i18n.locale())">{{ i18n.t('notFound.home') }}</a>
      </div>
    </section>
  `,
  styles: `.tm-nf { display: grid; gap: var(--space-5); justify-items: start; min-height: 50vh; align-content: center; }`,
})
export class NotFoundPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
}
