import { NgTemplateOutlet } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/**
 * Texto formatado do painel. O editor visual do painel (Tiptap) grava neste formato, um markdown
 * simples que também dá para escrever à mão:
 *
 *   linha em branco      → novo parágrafo
 *   Enter                → quebra de linha (dentro do parágrafo)
 *   **negrito**          → negrito
 *   *itálico*            → itálico
 *   [texto](endereço)    → link (https://…, mailto:… ou /caminho do site)
 *   ## Título            → título (com âncora)
 *   ### Subtítulo        → subtítulo
 *   - item               → lista
 *   1. item              → lista numerada
 *   > texto              → citação (linha só com ">" separa parágrafos dentro dela)
 *   \*                   → asterisco literal
 *
 * Nunca interpreta HTML: tudo é exibido como texto, então não há como injetar código.
 * As mesmas regras valem no backend (App\Domain\Content\FormattedText) e no editor
 * (admin/src/app/shared/text-editor/markdown.ts).
 */

/** Trecho de texto com a sua formatação. */
export interface InlineSpan {
  text: string;
  bold?: boolean;
  italic?: boolean;
  href?: string;
}

export type TextBlock =
  | { kind: 'p'; spans: InlineSpan[] }
  | { kind: 'h2' | 'h3'; text: string; id: string }
  | { kind: 'ul' | 'ol'; items: InlineSpan[][] }
  | { kind: 'quote'; paras: InlineSpan[][] };

// ***ambos***, **negrito**, *itálico*; o marcador não pode encostar em espaço por dentro
// ("2 * 3 * 4" continua texto). \* escapa o asterisco.
const EMPHASIS = /(?<!\\)\*\*\*(?=\S)([\s\S]+?)(?<=[^\s\\])\*\*\*|(?<!\\)\*\*(?=\S)([\s\S]+?)(?<=[^\s\\])\*\*|(?<!\\)\*(?=[^\s*])([\s\S]+?)(?<=[^\s\\*])\*/g;

/** Endereços aceitos num link: web, e-mail e caminhos do próprio site. */
export const LINK_URL = /^(https?:\/\/[^\s<>()]+|mailto:[^\s<>()]+|\/[^\s<>()]*|#[^\s<>()]*)$/i;
const LINK = /(?<!\\)\[([^\]\n]+)\]\(([^\s()]+)\)/g;

export const BULLET = /^[-•*]\s+/;
export const ORDERED = /^\d{1,3}[.)]\s+/;
export const QUOTE = /^>\s?/;

function unescape(text: string): string {
  return text.replace(/\\([*[\]])/g, '$1');
}

type Format = Omit<InlineSpan, 'text'>;

function pushSpan(spans: InlineSpan[], text: string, fmt: Format): void {
  if (!text) return;
  const last = spans[spans.length - 1];
  if (last && !!last.bold === !!fmt.bold && !!last.italic === !!fmt.italic && last.href === fmt.href) {
    last.text += text;
  } else {
    spans.push({
      text,
      ...(fmt.bold ? { bold: true } : {}),
      ...(fmt.italic ? { italic: true } : {}),
      ...(fmt.href ? { href: fmt.href } : {}),
    });
  }
}

function parseEmphasis(source: string, base: Format, spans: InlineSpan[]): void {
  let at = 0;
  for (const m of source.matchAll(EMPHASIS)) {
    pushSpan(spans, unescape(source.slice(at, m.index)), base);
    const fmt = m[1] !== undefined
      ? { ...base, bold: true, italic: true }
      : m[2] !== undefined ? { ...base, bold: true } : { ...base, italic: true };
    parseEmphasis(m[1] ?? m[2] ?? m[3], fmt, spans);
    at = m.index + m[0].length;
  }
  pushSpan(spans, unescape(source.slice(at)), base);
}

/** "texto com **negrito**, *itálico* e [link](https://…)" → trechos. Quebras de linha ficam no texto. */
export function parseInline(text: string | null | undefined): InlineSpan[] {
  const source = text ?? '';
  const spans: InlineSpan[] = [];
  let at = 0;
  for (const m of source.matchAll(LINK)) {
    if (!LINK_URL.test(m[2])) continue; // endereço não aceito (ex.: javascript:) → fica como texto
    parseEmphasis(source.slice(at, m.index), {}, spans);
    parseEmphasis(m[1], { href: m[2] }, spans);
    at = m.index + m[0].length;
  }
  parseEmphasis(source.slice(at), {}, spans);
  return spans;
}

/** Remove os marcadores de uma linha de texto (para títulos, meta tags e leitores de tela). */
export function plainText(text: string | null | undefined): string {
  return parseInline(text).map((s) => s.text).join('');
}

/** "Como chegar" → "como-chegar" (âncoras do índice). */
export function anchorId(text: string): string {
  return text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'secao';
}

/** Texto do painel → blocos (parágrafos, títulos, listas e citações). */
export function parseTextBlocks(text: string | null | undefined): TextBlock[] {
  const blocks: TextBlock[] = [];
  const used = new Map<string, number>();
  const id = (t: string) => {
    const base = anchorId(t);
    const n = (used.get(base) ?? 0) + 1;
    used.set(base, n);
    return n > 1 ? `${base}-${n}` : base;
  };
  for (const chunk of (text ?? '').replace(/\r\n?/g, '\n').split(/\n[ \t]*\n/)) {
    const lines = chunk.split('\n').map((l) => l.trim()).filter(Boolean);
    let para: string[] = [];
    let list: { kind: 'ul' | 'ol'; items: string[] } | null = null;
    let quote: string[][] | null = null;
    const flush = () => {
      if (para.length) blocks.push({ kind: 'p', spans: parseInline(para.join('\n')) });
      if (list) blocks.push({ kind: list.kind, items: list.items.map((i) => parseInline(i)) });
      if (quote) {
        const paras = quote.filter((q) => q.length).map((q) => parseInline(q.join('\n')));
        if (paras.length) blocks.push({ kind: 'quote', paras });
      }
      para = [];
      list = null;
      quote = null;
    };
    for (const line of lines) {
      const h = /^(#{2,3})\s+(.+)$/.exec(line);
      const listKind = BULLET.test(line) && !/^\*\S/.test(line) ? 'ul' : ORDERED.test(line) ? 'ol' : null;
      if (h) {
        flush();
        const t = plainText(h[2]);
        blocks.push({ kind: h[1].length === 2 ? 'h2' : 'h3', text: t, id: id(t) });
      } else if (listKind) {
        if (!list || list.kind !== listKind) flush();
        list ??= { kind: listKind, items: [] };
        list.items.push(line.replace(listKind === 'ul' ? BULLET : ORDERED, ''));
      } else if (QUOTE.test(line)) {
        if (!quote) flush();
        quote ??= [[]];
        const content = line.replace(QUOTE, '').trim();
        if (content) quote[quote.length - 1].push(content);
        else quote.push([]);
      } else {
        if (list || quote) flush();
        para.push(line);
      }
    }
    flush();
  }
  return blocks;
}

/** Trechos com negrito/itálico/link (uso interno dos componentes abaixo). */
@Component({
  selector: 'ui-spans',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @for (s of spans(); track $index) {
      @if (s.href) {
        @if (external(s.href)) {
          <a [href]="s.href" target="_blank" rel="noopener noreferrer"><ng-container *ngTemplateOutlet="fmt; context: { $implicit: s }" /></a>
        } @else {
          <a [href]="s.href"><ng-container *ngTemplateOutlet="fmt; context: { $implicit: s }" /></a>
        }
      } @else {
        <ng-container *ngTemplateOutlet="fmt; context: { $implicit: s }" />
      }
    }
    <ng-template #fmt let-s>
      @if (s.bold && s.italic) { <strong><em>{{ s.text }}</em></strong> }
      @else if (s.bold) { <strong>{{ s.text }}</strong> }
      @else if (s.italic) { <em>{{ s.text }}</em> }
      @else { <span>{{ s.text }}</span> }
    </ng-template>
  `,
  // Open Sans 600 e itálicos carregados no angular.json (sem eles o navegador "inventa" o negrito)
  styles: `
    :host { display: contents; }
    strong { font-weight: 600; }
    em { font-style: italic; }
    a { color: inherit; text-decoration: underline; text-underline-offset: 0.2em; }
  `,
  imports: [NgTemplateOutlet],
})
export class UiSpans {
  readonly spans = input.required<InlineSpan[]>();
  protected external(href: string): boolean {
    return /^https?:\/\//i.test(href);
  }
}

/**
 * Texto formatado completo: parágrafos, quebras de linha, títulos com âncora, listas, citações,
 * negrito, itálico e links. Uso: <ui-rich-text [text]="pagina.body" />
 */
@Component({
  selector: 'ui-rich-text',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiSpans],
  host: { class: 'ui-rich-text' },
  template: `
    @for (b of blocks(); track $index) {
      @switch (b.kind) {
        @case ('h2') { <h2 [id]="b.id">{{ b.text }}</h2> }
        @case ('h3') { <h3 [id]="b.id">{{ b.text }}</h3> }
        @case ('ul') { <ul>@for (item of b.items; track $index) { <li><ui-spans [spans]="item" /></li> }</ul> }
        @case ('ol') { <ol>@for (item of b.items; track $index) { <li><ui-spans [spans]="item" /></li> }</ol> }
        @case ('quote') { <blockquote>@for (p of b.paras; track $index) { <p><ui-spans [spans]="p" /></p> }</blockquote> }
        @default { <p><ui-spans [spans]="b.spans" /></p> }
      }
    }
  `,
  styles: `
    :host { display: block; }
    :host > * + * { margin-top: 1em; }
    p, li { white-space: pre-line; }
    h2 { font-size: var(--fs-h3); margin-top: 1.6em; scroll-margin-top: 96px; }
    h3 { font-size: var(--fs-h4); margin-top: 1.4em; scroll-margin-top: 96px; }
    ul, ol { margin-block: 0; padding-left: 1.25em; }
    li + li { margin-top: 0.4em; }
    blockquote { margin: 1.4em 0; padding-left: 1.25em; border-left: 2px solid var(--border-decor); font-style: italic; }
    blockquote p { margin: 0; }
    blockquote p + p { margin-top: 0.6em; }
  `,
})
export class UiRichText {
  readonly text = input<string | null | undefined>('');
  protected readonly blocks = computed(() => parseTextBlocks(this.text()));
}

/**
 * Só negrito, itálico e quebras de linha, dentro de um elemento que já existe
 * (resumos, legendas, citações): <p><ui-inline-text [text]="resumo" /></p>
 */
@Component({
  selector: 'ui-inline-text',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [UiSpans],
  template: `<ui-spans [spans]="spans()" />`,
  styles: `:host { white-space: pre-line; }`,
})
export class UiInlineText {
  readonly text = input<string | null | undefined>('');
  // Sem links: resumos e legendas costumam ficar dentro de cartões que já são links
  protected readonly spans = computed(() => parseInline((this.text() ?? '').trim()).map(({ href: _href, ...s }) => s));
}
