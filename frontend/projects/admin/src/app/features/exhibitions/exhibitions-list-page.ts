import { ChangeDetectionStrategy, Component, effect, inject, signal, untracked } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState, UiTranslationBadge } from '@tm/ui';
import { ContentApi, ExhibitionListItem, WHEN_LABELS, When } from '../../core/api/content.api';
import { errorMessage } from '../../core/api/errors';

/** Tela 4.9 — Exposições: Atuais · Futuras · Passadas (calculadas pelas datas). */
@Component({
  selector: 'adm-exhibitions-list-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiSkeleton, UiState, UiTranslationBadge],
  template: `
    <div class="adm-page-head">
      <div class="ui-stack" style="--stack-gap: var(--space-2)">
        <span class="ui-eyebrow">Conteúdo</span>
        <h1>Exposições</h1>
      </div>
      <a uiButton="primary" routerLink="/exposicoes/nova">+ Nova exposição</a>
    </div>
    <div class="adm-segmented adm-tabs-filter" role="group" aria-label="Filtrar exposições">
      @for (f of filters; track f.value) {
        <button type="button" [attr.aria-pressed]="when() === f.value" (click)="when.set(f.value)">{{ f.label }}</button>
      }
    </div>
    <section class="adm-panel">
      @if (error()) {
        <ui-state kind="error" [title]="error()!"><button uiButton="secondary" type="button" (click)="load()">Tentar novamente</button></ui-state>
      } @else if (!items()) {
        <ui-skeleton shape="text" [lines]="6" />
      } @else if (items()!.length === 0) {
        <ui-state title="Nenhuma exposição por aqui."><a uiButton="primary" routerLink="/exposicoes/nova">Cadastrar exposição</a></ui-state>
      } @else {
        <table class="adm-table">
          <caption class="ui-visually-hidden">Exposições</caption>
          <thead><tr><th scope="col"><span class="ui-visually-hidden">Capa</span></th><th scope="col">Título</th><th scope="col">Local</th><th scope="col">Datas</th><th scope="col">Traduções</th><th scope="col"><span class="ui-visually-hidden">Ações</span></th></tr></thead>
          <tbody>
            @for (e of items(); track e.id) {
              <tr>
                <td class="adm-table__thumb">
                  @if (e.cover?.preview_url) { <img class="adm-thumb" [src]="e.cover!.preview_url" alt="" /> } @else { <span class="adm-thumb"></span> }
                </td>
                <td><a [routerLink]="['/exposicoes', e.id]">{{ e.title }}</a><br /><span class="ui-caption">{{ whenLabels[e.when] }}</span></td>
                <td data-label="Local">{{ e.venue_name }}@if (e.city) {, {{ e.city }}}</td>
                <td data-label="Datas">{{ date(e.start_date) }}@if (e.end_date && e.end_date !== e.start_date) { – {{ date(e.end_date) }}}</td>
                <td data-label="Traduções">
                  <span class="ui-cluster" style="--cluster-gap: var(--space-2)">
                    <ui-translation-badge [state]="e.translation_states.en" prefix="EN " />
                    <ui-translation-badge [state]="e.translation_states.es" prefix="ES " />
                  </span>
                </td>
                <td class="adm-table__actions"><a uiButton="link" [routerLink]="['/exposicoes', e.id]">Editar</a></td>
              </tr>
            }
          </tbody>
        </table>
      }
    </section>
  `,
})
export class ExhibitionsListPage {
  private readonly api = inject(ContentApi);
  protected readonly whenLabels = WHEN_LABELS;
  protected readonly filters: { value: When | ''; label: string }[] = [
    { value: '', label: 'Todas' }, { value: 'current', label: 'Atuais' }, { value: 'upcoming', label: 'Futuras' }, { value: 'past', label: 'Passadas' },
  ];
  protected readonly when = signal<When | ''>('');
  protected readonly items = signal<ExhibitionListItem[] | null>(null);
  protected readonly error = signal<string | null>(null);

  constructor() {
    effect(() => {
      const w = this.when();
      untracked(() => this.load(w));
    });
  }

  protected date(iso: string): string {
    return iso.split('-').reverse().join('/');
  }

  protected load(when = this.when()): void {
    this.error.set(null);
    this.items.set(null);
    this.api.exhibitions(when).subscribe({
      next: (i) => this.items.set(i),
      error: (e) => this.error.set(errorMessage(e, 'Não foi possível carregar as exposições.')),
    });
  }
}
