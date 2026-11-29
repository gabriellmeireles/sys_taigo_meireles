import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiTranslationBadge } from '@tm/ui';
import { ContentApi, PRESS_LABELS, PressItemData } from '../../core/api/content.api';
import { errorMessage } from '../../core/api/errors';

/** Tela 4.11 — Imprensa: lista por data. */
@Component({
  selector: 'adm-press-list-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, UiTranslationBadge],
  template: `
    <div class="adm-page-head">
      <div class="ui-stack" style="--stack-gap: var(--space-2)">
        <span class="ui-eyebrow">Conteúdo</span>
        <h1>Imprensa</h1>
      </div>
      <a uiButton="primary" routerLink="/imprensa/novo">+ Novo item</a>
    </div>
    <section class="adm-panel">
      @if (error()) {
        <ui-state kind="error" [title]="error()!"><button uiButton="secondary" type="button" (click)="load()">Tentar novamente</button></ui-state>
      } @else if (!items()) {
        <ui-skeleton shape="text" [lines]="6" />
      } @else if (items()!.length === 0) {
        <ui-state title="Nenhum item de imprensa ainda."><a uiButton="primary" routerLink="/imprensa/novo">Cadastrar o primeiro</a></ui-state>
      } @else {
        <table class="adm-table adm-table--simple">
          <caption class="ui-visually-hidden">Itens de imprensa</caption>
          <thead><tr><th scope="col">Título</th><th scope="col">Tipo</th><th scope="col">Data</th><th scope="col">Traduções</th><th scope="col"><span class="ui-visually-hidden">Ações</span></th></tr></thead>
          <tbody>
            @for (i of items(); track i.id) {
              <tr>
                <td>
                  <a [routerLink]="['/imprensa', i.id]">{{ i.title }}</a>
                  @if (i.outlet_name) { <br /><span class="ui-caption">{{ i.outlet_name }}</span> }
                </td>
                <td data-label="Tipo">{{ labels[i.item_type] }}@if (i.is_press_kit) { · kit }</td>
                <td data-label="Data">{{ i.published_on ? i.published_on.split('-').reverse().join('/') : '—' }}</td>
                <td data-label="Traduções">
                  <span class="ui-cluster" style="--cluster-gap: var(--space-2)">
                    <ui-translation-badge [state]="i.translation_states.en" prefix="EN " />
                    <ui-translation-badge [state]="i.translation_states.es" prefix="ES " />
                  </span>
                </td>
                <td class="adm-table__actions"><a uiButton="link" [routerLink]="['/imprensa', i.id]">Editar</a></td>
              </tr>
            }
          </tbody>
        </table>
      }
    </section>
  `,
})
export class PressListPage {
  private readonly api = inject(ContentApi);
  protected readonly labels = PRESS_LABELS;
  protected readonly items = signal<PressItemData[] | null>(null);
  protected readonly error = signal<string | null>(null);

  constructor() {
    this.load();
  }

  protected load(): void {
    this.error.set(null);
    this.api.pressItems().subscribe({
      next: (i) => this.items.set(i),
      error: (e) => this.error.set(errorMessage(e, 'Não foi possível carregar a imprensa.')),
    });
  }
}
