import { ChangeDetectionStrategy, Component, effect, inject, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiRichText, UiInlineText } from '@tm/ui';
import type { PageData } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { DirectChannels } from '../../shared/direct-channels';
import { PageSections } from '../../shared/page-sections';

/** Sobre o artista (docs/02 §3.2): narrativa em seções configuráveis no painel. */
@Component({
  selector: 'tm-about-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, DirectChannels, PageSections, UiRichText, UiInlineText],
  template: `
    @if (error()) {
      <section class="ui-container ui-section">
        <h1 class="ui-visually-hidden">{{ config.pageTitle('about', i18n.locale()) }}</h1>
        <ui-state kind="error" [title]="i18n.t('error.title')" [message]="i18n.t('error.text')">
          <button uiButton="primary" type="button" (click)="load()">{{ i18n.t('common.retry') }}</button>
          <tm-direct-channels />
        </ui-state>
      </section>
    } @else if (!page()) {
      <section class="ui-container ui-section" aria-busy="true">
        <h1 class="ui-visually-hidden">{{ config.pageTitle('about', i18n.locale()) }}</h1>
        <ui-skeleton shape="text" [lines]="6" />
      </section>
    } @else {
      <header class="ui-container tm-about__head">
        <p class="ui-eyebrow">{{ i18n.t('about.eyebrow') }}</p>
        <h1 class="ui-display">TAIGO MEIRELES</h1>
        @if (page()!.intro) { <p class="ui-body-lg tm-about__intro"><ui-inline-text [text]="page()!.intro" /></p> }
      </header>
      @if (page()!.body) {
        <section class="ui-container"><ui-rich-text class="ui-prose ui-body-lg" [text]="page()!.body" /></section>
      }
      <tm-page-sections [sections]="page()!.sections" />
      <div class="ui-container ui-section tm-about__cta">
        <a uiButton="primary" [routerLink]="config.pagePath('gallery', i18n.locale())">{{ i18n.t('about.viewWorks') }}</a>
        <a uiButton="secondary" [routerLink]="config.pagePath('studio', i18n.locale())">{{ i18n.t('about.visitStudio') }}</a>
      </div>
    }
  `,
  styles: `
    .tm-about__head { display: grid; gap: var(--space-4); padding-block: var(--space-8) var(--space-6); }
    .tm-about__intro { max-width: 60ch; color: var(--text-muted); }
    .tm-about__cta { display: flex; flex-wrap: wrap; gap: var(--space-3); justify-content: center; }
  `,
})
export class AboutPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);
  protected readonly page = signal<PageData | null>(null);
  protected readonly error = signal(false);

  constructor() {
    effect(() => {
      const locale = this.i18n.locale();
      untracked(() => this.load(locale));
    });
  }

  protected load(locale = this.i18n.locale()): void {
    this.error.set(false);
    this.api.page('about', locale).subscribe({ next: (p) => this.page.set(p), error: () => this.error.set(true) });
  }
}
