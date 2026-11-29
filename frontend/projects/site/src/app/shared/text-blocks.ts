import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

export type TextBlock =
  | { kind: 'p'; text: string }
  | { kind: 'h2' | 'h3'; text: string; id: string }
  | { kind: 'ul'; items: string[] };

/** "Como chegar" → "como-chegar" (âncoras do índice). */
export function anchorId(text: string): string {
  return text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'secao';
}

/**
 * Texto do painel → blocos. Regras simples para quem escreve:
 *   linha em branco separa parágrafos; "## " título; "### " subtítulo; "- " item de lista.
 * Nunca interpreta HTML (o texto é exibido como texto).
 */
export function parseTextBlocks(text: string | null | undefined): TextBlock[] {
  const blocks: TextBlock[] = [];
  const used = new Map<string, number>();
  const id = (t: string) => {
    const base = anchorId(t);
    const n = (used.get(base) ?? 0) + 1;
    used.set(base, n);
    return n > 1 ? `${base}-${n}` : base;
  };
  for (const chunk of (text ?? '').replace(/\r\n?/g, '\n').split(/\n\s*\n/)) {
    const lines = chunk.split('\n').map((l) => l.trim()).filter(Boolean);
    let para: string[] = [];
    let list: string[] = [];
    const flush = () => {
      if (para.length) blocks.push({ kind: 'p', text: para.join('\n') });
      if (list.length) blocks.push({ kind: 'ul', items: list });
      para = [];
      list = [];
    };
    for (const line of lines) {
      const h = /^(#{2,3})\s+(.+)$/.exec(line);
      if (h) {
        flush();
        blocks.push({ kind: h[1].length === 2 ? 'h2' : 'h3', text: h[2], id: id(h[2]) });
      } else if (/^[-•]\s+/.test(line)) {
        if (para.length) { blocks.push({ kind: 'p', text: para.join('\n') }); para = []; }
        list.push(line.replace(/^[-•]\s+/, ''));
      } else {
        if (list.length) { blocks.push({ kind: 'ul', items: list }); list = []; }
        para.push(line);
      }
    }
    flush();
  }
  return blocks;
}

/** Exibe o texto formatado (parágrafos com quebras de linha, títulos com âncora, listas). */
@Component({
  selector: 'tm-text',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'tm-text' },
  template: `
    @for (b of blocks(); track $index) {
      @switch (b.kind) {
        @case ('h2') { <h2 [id]="b.id">{{ b.text }}</h2> }
        @case ('h3') { <h3 [id]="b.id">{{ b.text }}</h3> }
        @case ('ul') { <ul>@for (item of b.items; track $index) { <li>{{ item }}</li> }</ul> }
        @default { <p>{{ b.text }}</p> }
      }
    }
  `,
  styles: `
    :host { display: block; }
    :host > * + * { margin-top: 1em; }
    p { white-space: pre-line; }
    h2 { font-size: var(--fs-h3); margin-top: 1.6em; scroll-margin-top: 96px; }
    h3 { font-size: var(--fs-h4); margin-top: 1.4em; scroll-margin-top: 96px; }
    ul { margin-block: 0; padding-left: 1.25em; }
    li + li { margin-top: 0.4em; }
  `,
})
export class TextBlocks {
  readonly text = input<string | null | undefined>('');
  protected readonly blocks = computed(() => parseTextBlocks(this.text()));
}
