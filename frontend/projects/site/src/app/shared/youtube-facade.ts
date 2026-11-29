import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { DomSanitizer } from '@angular/platform-browser';
import { I18n } from '../core/i18n';
import { Icon } from './icon';

/**
 * Fachada do YouTube (S-15): nada é carregado do YouTube — nem a miniatura — até o clique.
 * Depois, o player vem de youtube-nocookie.com (privacidade aprimorada).
 */
@Component({
  selector: 'tm-youtube-facade',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [Icon],
  template: `
    <div class="tm-yt">
      @if (playing()) {
        <iframe [src]="embedUrl()" [title]="title()" allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
      } @else {
        <button type="button" class="tm-yt__btn" (click)="playing.set(true)">
          <span class="tm-yt__play"><tm-icon name="play" /></span>
          <span class="tm-yt__label">{{ i18n.t('video.play', { title: title() }) }}</span>
          <span class="tm-yt__note">{{ i18n.t('video.privacy') }}</span>
        </button>
      }
    </div>
    <a class="tm-yt__link" [href]="'https://www.youtube.com/watch?v=' + videoId()" target="_blank" rel="noopener">
      YouTube ↗<span class="ui-visually-hidden"> {{ i18n.t('common.newTab') }}</span>
    </a>
  `,
  styles: `
    .tm-yt { position: relative; aspect-ratio: 16 / 9; background: var(--color-charcoal); }
    iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
    .tm-yt__btn {
      position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
      gap: var(--space-3); width: 100%; border: 0; background: transparent; color: var(--color-paper); cursor: pointer;
      padding: var(--space-5); text-align: center;
    }
    .tm-yt__play {
      display: inline-flex; align-items: center; justify-content: center; width: 72px; height: 72px;
      border: 1px solid currentColor; border-radius: 50%; font-size: 1.75rem; transition: background var(--dur-fast);
    }
    .tm-yt__btn:hover .tm-yt__play { background: rgb(255 255 255 / 12%); }
    .tm-yt__btn:focus-visible { outline: 2px solid var(--color-paper); outline-offset: -6px; }
    .tm-yt__label { font-family: var(--font-title); font-size: var(--fs-h4); letter-spacing: 0.08em; }
    .tm-yt__note { font-size: var(--fs-caption); color: var(--color-stone); }
    .tm-yt__link { display: inline-block; margin-top: var(--space-2); font-size: var(--fs-caption); color: var(--text-muted); }
  `,
})
export class YoutubeFacade {
  protected readonly i18n = inject(I18n);
  private readonly sanitizer = inject(DomSanitizer);
  readonly videoId = input.required<string>();
  readonly title = input('');
  protected readonly playing = signal(false);

  protected readonly embedUrl = computed(() =>
    this.sanitizer.bypassSecurityTrustResourceUrl(
      // O ID é validado no backend (11 caracteres [A-Za-z0-9_-]); encodeURIComponent por garantia
      `https://www.youtube-nocookie.com/embed/${encodeURIComponent(this.videoId())}?autoplay=1&rel=0`,
    ),
  );
}
