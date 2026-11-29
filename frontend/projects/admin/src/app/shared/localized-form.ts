import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { FormBuilder, FormControl, FormGroup } from '@angular/forms';
import { UiTranslationBadge } from '@tm/ui';
import { LOCALES, LOCALE_LABELS, Locale, TranslationState } from '../core/api/models';

/**
 * Textos de um conteúdo nos três idiomas: um FormGroup por idioma com os mesmos campos.
 * O português é a origem; os outros idiomas só são enviados quando alguém escreveu neles
 * (o que estiver vazio é traduzido automaticamente pelo servidor).
 */
export class LocalizedForm<F extends string> {
  readonly group: FormGroup<Record<Locale, FormGroup<Record<F, FormControl<string>>>>>;
  private loaded: Partial<Record<Locale, Record<string, string>>> = {};

  /** O FormBuilder fica na assinatura para os editores criarem o formulário no mesmo lugar dos outros. */
  constructor(_fb: FormBuilder, readonly fields: readonly F[]) {
    const make = () => new FormGroup(
      Object.fromEntries(fields.map((f) => [f, new FormControl('', { nonNullable: true })])) as Record<F, FormControl<string>>,
    );
    this.group = new FormGroup({ 'pt-BR': make(), en: make(), es: make() });
  }

  locale(l: Locale): FormGroup<Record<F, FormControl<string>>> {
    return this.group.controls[l];
  }

  patch(translations: Partial<Record<Locale, Partial<Record<string, unknown>>>> | undefined): void {
    for (const l of LOCALES) {
      const values = Object.fromEntries(this.fields.map((f) => [f, String(translations?.[l]?.[f] ?? '')]));
      this.loaded[l] = values;
      this.group.controls[l].reset(values as never);
    }
  }

  /** Português sempre; outros idiomas só se mudaram em relação ao que veio do servidor. */
  payload(): Record<string, Record<string, string | null>> {
    const out: Record<string, Record<string, string | null>> = {};
    for (const l of LOCALES) {
      const v = this.group.controls[l].getRawValue() as Record<string, string>;
      const changed = this.fields.some((f) => (v[f] ?? '').trim() !== (this.loaded[l]?.[f] ?? '').trim());
      if (l === 'pt-BR' || changed) {
        out[l] = Object.fromEntries(this.fields.map((f) => [f, v[f]?.trim() ? v[f].trim() : null]));
      }
    }
    return out;
  }
}

/** Abas PT | EN | ES com o estado da tradução de cada idioma. */
@Component({
  selector: 'adm-locale-bar',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiTranslationBadge],
  template: `
    <div class="adm-locale-tabs" role="group" aria-label="Idioma dos textos">
      @for (l of locales; track l) {
        <button type="button" [attr.aria-pressed]="current() === l" (click)="selected.emit(l)">
          {{ labels[l] }}
          @if (l !== 'pt-BR' && states()?.[l]; as s) { <ui-translation-badge [state]="s" /> }
        </button>
      }
    </div>
    @if (current() !== 'pt-BR') {
      <p class="adm-translation-note">Campos vazios são traduzidos automaticamente a partir do português. O que você escrever aqui fica como revisado.</p>
    }
  `,
})
export class LocaleBar {
  protected readonly locales = LOCALES;
  protected readonly labels = LOCALE_LABELS;
  readonly current = input.required<Locale>();
  readonly states = input<Record<Locale, TranslationState> | null>(null);
  readonly selected = output<Locale>();
}
