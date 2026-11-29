import { ChangeDetectionStrategy, Component, computed, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton } from '@tm/ui';
import type { PageKey } from '../../core/api/models';
import { I18n } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { DirectChannels } from '../../shared/direct-channels';

/** Páginas das etapas 6 e 7 (Sobre, Exposições, Ateliê, Imprensa, Contato, legais). */
@Component({
  selector: 'tm-soon-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, DirectChannels],
  template: `
    <section class="ui-container ui-section tm-soon">
      <p class="ui-eyebrow">{{ i18n.t('soon.title') }}</p>
      <h1>{{ title() }}</h1>
      <p class="ui-body-lg ui-muted">{{ i18n.t('soon.text') }}</p>
      @if (pageKey() === 'contact') {
        <tm-direct-channels [showEmail]="true" />
      } @else {
        <a uiButton="primary" [routerLink]="config.pagePath('gallery', i18n.locale())">{{ i18n.t('home.viewGallery') }}</a>
      }
    </section>
  `,
  styles: `.tm-soon { display: grid; gap: var(--space-5); justify-items: start; min-height: 50vh; align-content: center; }`,
})
export class SoonPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  readonly pageKey = input.required<PageKey>();
  protected readonly title = computed(() => this.config.pageTitle(this.pageKey(), this.i18n.locale()));
}
