import { ChangeDetectionStrategy, Component, input } from '@angular/core';

export type IconName =
  | 'whatsapp' | 'instagram' | 'mail' | 'arrow-right' | 'external' | 'close'
  | 'plus' | 'minus' | 'chevron-left' | 'chevron-right' | 'chevron-down' | 'play' | 'search' | 'expand';

/** Ícones de traço fino, decorativos (o texto ao lado ou o aria-label do botão dá o sentido). */
@Component({
  selector: 'tm-icon',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'tm-icon', 'aria-hidden': 'true' },
  styles: `:host { display: inline-flex; width: 1.25em; height: 1.25em; flex: none; } svg { width: 100%; height: 100%; }`,
  template: `
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
      @switch (name()) {
        @case ('whatsapp') {
          <path d="M3.5 20.5l1.3-4.2A8.5 8.5 0 1 1 8 19.4z" />
          <path d="M9 8.6c.2 2.8 3.2 5.9 6.2 6.3l1.2-1.3-1.8-1-1 .8c-1-.4-2.4-1.8-2.9-2.9l.8-1-1-1.8z" />
        }
        @case ('instagram') {
          <rect x="3.5" y="3.5" width="17" height="17" rx="4.5" />
          <circle cx="12" cy="12" r="4" />
          <circle cx="17.2" cy="6.8" r=".6" fill="currentColor" />
        }
        @case ('mail') { <rect x="3" y="5.5" width="18" height="13" /><path d="M3.5 6l8.5 7 8.5-7" /> }
        @case ('arrow-right') { <path d="M4 12h15M14 7l5 5-5 5" /> }
        @case ('external') { <path d="M7 17L17 7M9 7h8v8" /> }
        @case ('close') { <path d="M6 6l12 12M18 6L6 18" /> }
        @case ('plus') { <path d="M12 5v14M5 12h14" /> }
        @case ('minus') { <path d="M5 12h14" /> }
        @case ('chevron-left') { <path d="M15 5l-7 7 7 7" /> }
        @case ('chevron-right') { <path d="M9 5l7 7-7 7" /> }
        @case ('chevron-down') { <path d="M6 9l6 6 6-6" /> }
        @case ('play') { <path d="M8 5.5v13l10.5-6.5z" fill="currentColor" /> }
        @case ('search') { <circle cx="10.5" cy="10.5" r="6" /><path d="M15 15l5 5" /> }
        @case ('expand') { <path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" /> }
      }
    </svg>
  `,
})
export class Icon {
  readonly name = input.required<IconName>();
}
