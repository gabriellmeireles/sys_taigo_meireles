import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiInlineText } from '@tm/ui';
import type { PageData, PressData, PressItem, PressType } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n, LOCALE_NAMES, TextKey } from '../../core/i18n';
import { SiteConfig } from '../../core/site-config';
import { formatSize, yearOf } from '../../shared/dates';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';
import { YoutubeFacade } from '../../shared/youtube-facade';

const TYPES: PressType[] = ['article', 'interview', 'video', 'document', 'link'];

/** Imprensa (docs/02 §3.8): matérias, entrevistas, vídeos e documentos; kit de imprensa. */
@Component({
  selector: 'tm-press-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, DirectChannels, Icon, YoutubeFacade, UiInlineText],
  templateUrl: './press-page.html',
  styleUrl: './press-page.scss',
})
export class PressPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);

  /** ?tipo=interview */
  readonly tipo = input<string | undefined>();
  protected readonly type = computed<PressType | null>(() => ((TYPES as string[]).includes(this.tipo() ?? '') ? (this.tipo() as PressType) : null));

  protected readonly data = signal<PressData | null>(null);
  protected readonly page = signal<PageData | null>(null);
  protected readonly error = signal(false);
  protected readonly items = computed(() => (this.data()?.items ?? []).filter((i) => !this.type() || i.type === this.type()));
  protected readonly types = computed(() => TYPES.filter((t) => this.data()?.types.includes(t)));

  constructor() {
    effect(() => {
      const locale = this.i18n.locale();
      untracked(() => this.load(locale));
    });
  }

  protected load(locale = this.i18n.locale()): void {
    this.error.set(false);
    this.api.press(locale).subscribe({ next: (d) => this.data.set(d), error: () => this.error.set(true) });
    this.api.page('press', locale).subscribe({ next: (p) => this.page.set(p), error: () => this.page.set(null) });
  }

  protected label(t: PressType): string {
    return this.i18n.t(`press.${t}` as TextKey);
  }

  protected year(i: PressItem): string {
    return yearOf(i.published_on);
  }

  protected download(i: PressItem): string {
    const size = formatSize(i.document!.size_bytes, this.i18n.locale());
    const lang = i.document!.locale && i.document!.locale !== this.i18n.locale()
      ? ` · ${this.i18n.t('press.lang', { lang: LOCALE_NAMES[i.document!.locale] })}` : '';
    return this.i18n.t('press.download', { size }) + lang;
  }
}
