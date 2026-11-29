import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiTranslationBadge } from '@tm/ui';
import { ContentApi, PageListItem } from '../../core/api/content.api';
import { errorMessage } from '../../core/api/errors';

/** Tela 4.8 — Páginas fixas do site. */
@Component({
  selector: 'adm-pages-list-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, UiTranslationBadge],
  template: `
    <div class="adm-page-head">
      <div class="ui-stack" style="--stack-gap: var(--space-2)">
        <span class="ui-eyebrow">Conteúdo</span>
        <h1>Páginas</h1>
      </div>
    </div>
    <section class="adm-panel">
      @if (error()) {
        <ui-state kind="error" [title]="error()!"><button uiButton="secondary" type="button" (click)="load()">Tentar novamente</button></ui-state>
      } @else if (!pages()) {
        <ui-skeleton shape="text" [lines]="8" />
      } @else {
        <table class="adm-table adm-table--simple">
          <caption class="ui-visually-hidden">Páginas do site</caption>
          <thead><tr><th scope="col">Página</th><th scope="col">Traduções</th><th scope="col">Atualizada</th><th scope="col"><span class="ui-visually-hidden">Ações</span></th></tr></thead>
          <tbody>
            @for (p of pages(); track p.key) {
              <tr>
                <td>
                  <a [routerLink]="['/paginas', p.key]">{{ p.title }}</a>
                  @if (p.has_sections) { <span class="ui-caption"> · {{ p.sections_count }} seção(ões)</span> }
                </td>
                <td data-label="Traduções">
                  <span class="ui-cluster" style="--cluster-gap: var(--space-2)">
                    <ui-translation-badge [state]="p.translation_states.en" prefix="EN " />
                    <ui-translation-badge [state]="p.translation_states.es" prefix="ES " />
                  </span>
                </td>
                <td data-label="Atualizada">{{ fmt(p.updated_at) }}</td>
                <td class="adm-table__actions"><a uiButton="link" [routerLink]="['/paginas', p.key]">Editar</a></td>
              </tr>
            }
          </tbody>
        </table>
      }
    </section>
  `,
})
export class PagesListPage {
  private readonly api = inject(ContentApi);
  protected readonly pages = signal<PageListItem[] | null>(null);
  protected readonly error = signal<string | null>(null);

  constructor() {
    this.load();
  }

  protected fmt(iso: string | null): string {
    return iso ? new Date(iso).toLocaleDateString('pt-BR') : '—';
  }

  protected load(): void {
    this.error.set(null);
    this.api.pages().subscribe({ next: (p) => this.pages.set(p), error: (e) => this.error.set(errorMessage(e, 'Não foi possível carregar as páginas.')) });
  }
}
