import { ChangeDetectionStrategy, Component, ElementRef, inject, input, output, signal } from '@angular/core';
import { Icon } from '../../shared/icon';

export interface FilterChoice {
  value: string;
  label: string;
  count: number;
}

let nextId = 0;

/** Lista de opções com múltipla seleção (OU dentro do grupo). */
@Component({
  selector: 'tm-filter-options',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <fieldset class="tm-fopts">
      <legend [class.ui-visually-hidden]="hideLegend()">{{ label() }}</legend>
      @for (o of options(); track o.value) {
        <label class="tm-fopts__item">
          <input type="checkbox" [checked]="selected().includes(o.value)" (change)="toggle(o.value)" />
          <span>{{ o.label }}</span>
          <span class="tm-fopts__count">{{ o.count }}</span>
        </label>
      }
    </fieldset>
  `,
  styles: `
    .tm-fopts { margin: 0; padding: 0; border: 0; display: grid; gap: var(--space-1); }
    legend { padding: 0; margin-bottom: var(--space-2); font-size: var(--fs-eyebrow); letter-spacing: var(--tracking-eyebrow); text-transform: uppercase; color: var(--text-muted); }
    .tm-fopts__item { display: flex; align-items: center; gap: var(--space-3); min-height: var(--touch-target); cursor: pointer; }
    input { width: 18px; height: 18px; margin: 0; accent-color: var(--color-charcoal); flex: none; }
    .tm-fopts__count { margin-left: auto; font-size: var(--fs-caption); color: var(--text-muted); }
  `,
})
export class FilterOptionsList {
  readonly label = input.required<string>();
  readonly options = input.required<FilterChoice[]>();
  readonly selected = input<string[]>([]);
  readonly hideLegend = input(false);
  readonly changed = output<string[]>();

  protected toggle(value: string): void {
    const current = this.selected();
    this.changed.emit(current.includes(value) ? current.filter((v) => v !== value) : [...current, value]);
  }
}

/** Botão "Categoria ▾" com painel de opções (desktop/tablet). Fecha com Esc e clique fora. */
@Component({
  selector: 'tm-filter-dropdown',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [FilterOptionsList, Icon],
  host: {
    class: 'tm-fdrop',
    '(document:click)': 'onDocumentClick($event)',
    '(keydown.escape)': 'close(true)',
  },
  template: `
    <button #trigger type="button" class="tm-fdrop__btn" [attr.aria-expanded]="open()" [attr.aria-controls]="panelId"
            [class.is-active]="selected().length > 0" (click)="open.set(!open())">
      {{ label() }}@if (selected().length) { <span> ({{ selected().length }})</span> }
      <tm-icon name="chevron-down" />
    </button>
    <div class="tm-fdrop__panel" [id]="panelId" [hidden]="!open()">
      <tm-filter-options [label]="label()" [hideLegend]="true" [options]="options()" [selected]="selected()"
                         (changed)="changed.emit($event)" />
    </div>
  `,
  styles: `
    :host { position: relative; flex: none; }
    .tm-fdrop__btn {
      display: inline-flex; align-items: center; gap: var(--space-2); min-height: var(--touch-target);
      padding: 0 var(--space-3); border: 1px solid var(--border-decor); background: var(--surface);
      font-size: var(--fs-body-sm); cursor: pointer; white-space: nowrap;
    }
    .tm-fdrop__btn.is-active { border-color: var(--color-charcoal); }
    .tm-fdrop__btn[aria-expanded='true'] tm-icon { transform: rotate(180deg); }
    .tm-fdrop__panel {
      position: absolute; top: calc(100% + 4px); left: 0; z-index: 20; min-width: 260px; max-height: 360px;
      overflow-y: auto; padding: var(--space-3) var(--space-4); background: var(--surface);
      border: 1px solid var(--border-decor); box-shadow: var(--shadow-overlay);
    }
  `,
})
export class FilterDropdown {
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  readonly label = input.required<string>();
  readonly options = input.required<FilterChoice[]>();
  readonly selected = input<string[]>([]);
  readonly changed = output<string[]>();

  protected readonly open = signal(false);
  protected readonly panelId = `tm-fdrop-${nextId++}`;

  protected onDocumentClick(event: Event): void {
    if (this.open() && !this.host.nativeElement.contains(event.target as Node)) this.open.set(false);
  }

  protected close(focusTrigger: boolean): void {
    if (!this.open()) return;
    this.open.set(false);
    if (focusTrigger) this.host.nativeElement.querySelector('button')?.focus();
  }
}
