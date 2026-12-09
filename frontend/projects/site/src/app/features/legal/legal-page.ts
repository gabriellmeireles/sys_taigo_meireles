import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { UiButton, UiSkeleton, UiState, UiRichText, UiInlineText, parseTextBlocks } from '@tm/ui';
import type { PageData, PageKey } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { formatDate } from '../../shared/dates';

/**
 * Política de Privacidade e Termos de Uso (docs/02 §3.10): texto longo com índice de âncoras
 * (lateral fixo no desktop, recolhível no celular) e data de atualização.
 */
@Component({
  selector: 'tm-legal-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiButton, UiSkeleton, UiState, UiRichText, UiInlineText],
  template: `
    <article class="ui-container tm-legal">
      @if (error()) {
        <h1 class="ui-visually-hidden">{{ config.pageTitle(pageKey(), i18n.locale()) }}</h1>
        <ui-state kind="error" [title]="i18n.t('error.title')">
          <button uiButton="primary" type="button" (click)="load()">{{ i18n.t('common.retry') }}</button>
        </ui-state>
      } @else if (!page()) {
        <h1 class="ui-visually-hidden">{{ config.pageTitle(pageKey(), i18n.locale()) }}</h1>
        <ui-skeleton shape="text" [lines]="10" />
      } @else {
        <header class="tm-legal__head">
          <h1>{{ page()!.title }}</h1>
          @if (updated()) { <p class="ui-muted">{{ updated() }}</p> }
          @if (page()!.intro) { <p class="ui-body-lg"><ui-inline-text [text]="page()!.intro" /></p> }
        </header>
        <div class="tm-legal__layout">
          @if (toc().length > 1) {
            <nav class="tm-legal__toc" [attr.aria-label]="i18n.t('legal.toc')">
              <details [open]="wide">
                <summary class="ui-eyebrow">{{ i18n.t('legal.toc') }}</summary>
                <ol>
                  @for (h of toc(); track h.id) { <li><a [href]="'#' + h.id" (click)="go($event, h.id)">{{ h.text }}</a></li> }
                </ol>
              </details>
            </nav>
          }
          <div class="tm-legal__body">
            @if (page()!.body) {
              <ui-rich-text class="ui-prose" [text]="page()!.body" />
            } @else {
              <p class="ui-muted">{{ i18n.t('legal.empty') }}</p>
            }
          </div>
        </div>
      }
    </article>
  `,
  styles: `
    .tm-legal { padding-block: var(--space-7) var(--section-gap); }
    .tm-legal__head { display: grid; gap: var(--space-3); max-width: 68ch; margin-bottom: var(--space-7); }
    .tm-legal__layout { display: grid; gap: var(--space-6); }
    @media (min-width: 1024px) {
      .tm-legal__layout { grid-template-columns: 3fr 1fr 8fr; }
      .tm-legal__body { grid-column: 3; }
      .tm-legal__toc { position: sticky; top: calc(64px + var(--space-6)); align-self: start; }
      summary { pointer-events: none; list-style: none; }
      summary::-webkit-details-marker { display: none; }
    }
    .tm-legal__toc { border-left: 1px solid var(--border-decor); padding-left: var(--space-4); }
    summary { cursor: pointer; min-height: var(--touch-target); display: flex; align-items: center; }
    ol { margin: var(--space-2) 0 0; padding: 0; list-style: none; display: grid; gap: var(--space-2); font-size: var(--fs-body-sm); }
    ol a { color: var(--text-muted); text-decoration: none; }
    ol a:hover { color: var(--text); text-decoration: underline; }
    .tm-legal__body { max-width: 72ch; }
  `,
})
export class LegalPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);

  readonly pageKey = input.required<PageKey>();
  protected readonly page = signal<PageData | null>(null);
  protected readonly error = signal(false);
  /** Índice aberto no desktop; recolhido no celular. */
  protected readonly wide = typeof window !== 'undefined' && window.matchMedia('(min-width: 1024px)').matches;

  protected readonly toc = computed(() =>
    parseTextBlocks(this.page()?.body).filter((b): b is { kind: 'h2'; text: string; id: string } => b.kind === 'h2'));
  protected readonly updated = computed(() => {
    const at = this.page()?.updated_at;
    return at ? this.i18n.t('legal.updated', { date: formatDate(at.slice(0, 10), this.i18n.locale()) }) : '';
  });

  constructor() {
    effect(() => {
      const key = this.pageKey();
      const locale = this.i18n.locale();
      untracked(() => this.load(key, locale));
    });
  }

  protected load(key = this.pageKey(), locale = this.i18n.locale()): void {
    this.error.set(false);
    this.api.page(key, locale).subscribe({ next: (p) => this.page.set(p), error: () => this.error.set(true) });
  }

  /** Âncora sem mudar a rota (a URL do Angular não tem o #). */
  protected go(event: Event, id: string): void {
    event.preventDefault();
    const el = document.getElementById(id);
    // Quem pediu menos movimento no sistema vai direto, sem rolagem animada
    const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    el?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    el?.setAttribute('tabindex', '-1');
    el?.focus({ preventScroll: true });
  }
}
