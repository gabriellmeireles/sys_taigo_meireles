import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { filter, interval } from 'rxjs';
import { UiLogo } from '@tm/ui';
import { SITE_URL } from '../core/api/api-config';
import { ContactApi } from '../core/api/contact.api';
import { AuthService } from '../core/auth/auth.service';
import { SessionState } from '../core/auth/session-state';

interface NavItem {
  label: string;
  link?: string;
  /** Mostra o número de mensagens não lidas. */
  badge?: boolean;
  /** Página fora do painel (abre em nova aba), ex.: o tutorial. */
  href?: string;
}

/** Estrutura do painel (tela 4.0): menu lateral escuro + barra superior. */
@Component({
  selector: 'adm-shell',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, UiLogo],
  templateUrl: './shell.html',
})
export class Shell {
  protected readonly session = inject(SessionState);
  protected readonly siteUrl = inject(SITE_URL);
  protected readonly contact = inject(ContactApi);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly menuOpen = signal(false);

  /** Menu lateral. Item sem link aparece como "em breve". */
  protected readonly groups: { title: string | null; items: NavItem[] }[] = [
    { title: null, items: [{ label: 'Dashboard', link: '/dashboard' },{ label: 'Mensagens', link: '/mensagens', badge: true }] },
    {
      title: 'Conteúdo',
      items: [
        { label: 'Obras', link: '/obras' },
        { label: 'Séries', link: '/series' },
        { label: 'Técnicas', link: '/tecnicas' },
        { label: 'Categorias', link: '/categorias' },
        { label: 'Páginas', link: '/paginas' },
        { label: 'Exposições', link: '/exposicoes' },
        { label: 'Ateliê', link: '/atelie' },
        { label: 'Imprensa', link: '/imprensa' },
        { label: 'Mídia', link: '/midia' },
      ],
    },
    { title: 'Idiomas', items: [{ label: 'Traduções', link: '/traducoes' }, { label: 'SEO', link: '/seo' }] },
    {
      title: 'Ajustes',
      items: [
        { label: 'Contato', link: '/configuracoes/contato' },
        { label: 'Respostas automáticas', link: '/configuracoes/respostas-automaticas' },
        { label: 'Site', link: '/configuracoes/site' },
        { label: 'Manutenção', link: '/configuracoes/manutencao' },
        { label: 'Administradores', link: '/administradores' },
        { label: 'Minha conta', link: '/minha-conta' },
      ],
    },
    // Tutorial: página estática em public/tutorial (prints em public/tutorial/img)
    { title: 'Ajuda', items: [{ label: 'Tutorial do painel', href: '/tutorial/index.html' }] },
  ];

  constructor() {
    // No celular, o menu fecha ao navegar; o contador de não lidas é atualizado
    this.router.events
      .pipe(filter((e) => e instanceof NavigationEnd), takeUntilDestroyed())
      .subscribe(() => {
        this.menuOpen.set(false);
        this.contact.refreshUnread();
      });
    // Mensagens chegam a qualquer momento: confere a cada minuto com a aba visível
    interval(60_000).pipe(takeUntilDestroyed()).subscribe(() => {
      if (document.visibilityState === 'visible') this.contact.refreshUnread();
    });
  }

  protected logout(): void {
    this.auth.logout().subscribe(() => this.router.navigate(['/entrar']));
  }
}
