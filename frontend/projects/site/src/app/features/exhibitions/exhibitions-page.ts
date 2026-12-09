import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiInlineText } from '@tm/ui';
import type { ExhibitionCard, PageData, When } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { formatDate, formatRange, yearOf } from '../../shared/dates';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';

/** Exposições (docs/02 §3.6): em cartaz, próximas e anteriores — classificadas pelas datas. */
@Component({
  selector: 'tm-exhibitions-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, DirectChannels, Icon, UiInlineText],
  templateUrl: './exhibitions-page.html',
  styleUrl: './exhibitions-page.scss',
})
export class ExhibitionsPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);

  protected readonly data = signal<Record<When, ExhibitionCard[]> | null>(null);
  protected readonly page = signal<PageData | null>(null);
  protected readonly error = signal(false);
  protected readonly year = signal<string>('');

  protected readonly years = computed(() => [...new Set((this.data()?.past ?? []).map((e) => yearOf(e.start_date)))]);
  protected readonly past = computed(() => (this.data()?.past ?? []).filter((e) => !this.year() || yearOf(e.start_date) === this.year()));
  protected readonly empty = computed(() => {
    const d = this.data();
    return !!d && !d.current.length && !d.upcoming.length && !d.past.length;
  });

  constructor() {
    effect(() => {
      const locale = this.i18n.locale();
      untracked(() => this.load(locale));
    });
  }

  protected load(locale = this.i18n.locale()): void {
    this.error.set(false);
    this.api.exhibitions(locale).subscribe({ next: (d) => this.data.set(d), error: () => this.error.set(true) });
    this.api.page('exhibitions', locale).subscribe({ next: (p) => this.page.set(p), error: () => this.page.set(null) });
  }

  protected range(e: ExhibitionCard): string {
    return formatRange(e.start_date, e.end_date, this.i18n.locale());
  }

  protected from(e: ExhibitionCard): string {
    return this.i18n.t('exh.from', { date: formatDate(e.start_date, this.i18n.locale()) });
  }

  protected place(e: ExhibitionCard): string {
    return [e.venue_name, e.city].filter(Boolean).join(', ');
  }

  protected yearOf = yearOf;
}
