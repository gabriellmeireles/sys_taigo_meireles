import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import type { SiteLocale } from '@tm/ui';
import { I18n, LOCALE_NAMES, LOCALE_SHORT } from '../core/i18n';
import { Seo } from '../core/seo';
import { LOCALES, SiteConfig } from '../core/site-config';

/** PT | EN | ES — leva à página equivalente no outro idioma e lembra a escolha (S-02). */
@Component({
  selector: 'tm-language-switcher',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink],
  host: { class: 'tm-lang' },
  template: `
    <ul class="tm-lang__list" [attr.aria-label]="i18n.t('lang.label')">
      @for (l of links(); track l.code) {
        <li>
          @if (l.current) {
            <span class="tm-lang__item tm-lang__item--current" aria-current="true" [attr.lang]="l.code">
              <span aria-hidden="true">{{ l.short }}</span><span class="ui-visually-hidden">{{ l.name }}</span>
            </span>
          } @else {
            <a class="tm-lang__item" [routerLink]="l.path" [queryParams]="l.query" [attr.hreflang]="l.code"
               [attr.lang]="l.code" (click)="choose(l.code)">
              <span aria-hidden="true">{{ l.short }}</span><span class="ui-visually-hidden">{{ l.name }}</span>
            </a>
          }
        </li>
      }
    </ul>
  `,
  styles: `
    .tm-lang__list { display: flex; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
    li + li::before { content: '|'; color: var(--border-decor); margin-right: var(--space-1); }
    .tm-lang__item {
      display: inline-flex; align-items: center; justify-content: center;
      min-width: var(--touch-target); min-height: var(--touch-target);
      font-size: var(--fs-caption); letter-spacing: var(--tracking-button); text-decoration: none; color: inherit;
    }
    a.tm-lang__item { color: var(--text-muted); }
    a.tm-lang__item:hover { color: var(--text); text-decoration: underline; }
    .tm-lang__item--current { text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 4px; }
  `,
})
export class LanguageSwitcher {
  protected readonly i18n = inject(I18n);
  private readonly seo = inject(Seo);
  private readonly config = inject(SiteConfig);

  protected readonly links = computed(() => {
    const current = this.i18n.locale();
    const alternates = this.seo.alternates();
    const queries = this.seo.alternateQuery();
    return LOCALES.map((code: SiteLocale) => ({
      code,
      short: LOCALE_SHORT[code],
      name: LOCALE_NAMES[code],
      current: code === current,
      path: alternates[code] ?? this.config.pagePath('home', code),
      query: queries[code] ?? null,
    }));
  });

  protected choose(locale: SiteLocale): void {
    this.i18n.remember(locale);
  }
}
