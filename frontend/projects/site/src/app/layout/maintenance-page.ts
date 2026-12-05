import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { DOCUMENT } from '@angular/common';
import { UiLogo } from '@tm/ui';
import { Maintenance } from '../core/maintenance';

/** Tela única do modo manutenção: só o logo e a mensagem do painel, no idioma do visitante. */
@Component({
  selector: 'tm-maintenance-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiLogo],
  template: `
    <main class="tm-maintenance" [attr.lang]="locale">
      <ui-logo class="tm-maintenance__logo" variant="selo" />
      <p class="tm-maintenance__message">{{ message() }}</p>
    </main>
  `,
  styles: `
    /* Fundo grafite com logo e texto em branco */
    :host { display: block; min-height: 100vh; background: #262626; color: #ffffff; }
    .tm-maintenance {
      min-height: 100vh; display: grid; place-content: center; justify-items: center;
      gap: var(--space-6); padding: var(--space-7) var(--space-5); text-align: center;
    }
    .tm-maintenance__logo { width: min(180px, 50vw); height: auto; }
    .tm-maintenance__message { max-width: 42ch; margin: 0; font-size: var(--fs-body-lg); white-space: pre-line; color: inherit; }
  `,
})
export class MaintenancePage {
  private readonly maintenance = inject(Maintenance);
  protected readonly locale = this.maintenance.locale();
  protected readonly message = computed(() => this.maintenance.message(this.locale));

  constructor() {
    const doc = inject(DOCUMENT);
    doc.documentElement.lang = this.locale;
    doc.title = 'Taigo Meireles';
    // Sem faixa clara ao puxar a página além do fim (rolagem elástica no celular)
    doc.documentElement.style.background = '#262626';
    // Não indexar a tela de manutenção (o HTML já sai com status 503)
    const robots = doc.querySelector('meta[name="robots"]') ?? doc.head.appendChild(doc.createElement('meta'));
    robots.setAttribute('name', 'robots');
    robots.setAttribute('content', 'noindex');
  }
}
