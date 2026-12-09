import type { JSONContent } from '@tiptap/core';
import { InlineSpan, parseInline, parseTextBlocks } from '@tm/ui';

/**
 * Conversão entre o documento do editor (Tiptap/ProseMirror) e o texto gravado no banco — o
 * markdown simples de @tm/ui (rich-text.ts), que o site, a tradução e o SEO já entendem.
 * A leitura usa o mesmo parser do site, então o editor mostra exatamente o que o site mostra.
 */

type Mark = { type: string; attrs?: Record<string, unknown> };

/* ---------- texto → documento ---------- */

function spansToNodes(spans: InlineSpan[]): JSONContent[] {
  const nodes: JSONContent[] = [];
  for (const s of spans) {
    const marks: Mark[] = [];
    if (s.bold) marks.push({ type: 'bold' });
    if (s.italic) marks.push({ type: 'italic' });
    if (s.href) marks.push({ type: 'link', attrs: { href: s.href } });
    s.text.split('\n').forEach((part, i) => {
      if (i > 0) nodes.push({ type: 'hardBreak' });
      if (part) nodes.push({ type: 'text', text: part, ...(marks.length ? { marks } : {}) });
    });
  }
  return nodes;
}

const paragraph = (spans: InlineSpan[]): JSONContent => {
  const content = spansToNodes(spans);
  return content.length ? { type: 'paragraph', content } : { type: 'paragraph' };
};

export function markdownToDoc(text: string | null | undefined, inline = false): JSONContent {
  if (inline) return { type: 'doc', content: [paragraph(parseInline((text ?? '').trim()))] };
  const content: JSONContent[] = parseTextBlocks(text).map((b): JSONContent => {
    switch (b.kind) {
      case 'h2':
      case 'h3':
        return { type: 'heading', attrs: { level: b.kind === 'h2' ? 2 : 3 }, content: b.text ? [{ type: 'text', text: b.text }] : [] };
      case 'ul':
      case 'ol':
        return {
          type: b.kind === 'ul' ? 'bulletList' : 'orderedList',
          content: b.items.map((item) => ({ type: 'listItem', content: [paragraph(item)] })),
        };
      case 'quote':
        return { type: 'blockquote', content: b.paras.map(paragraph) };
      default:
        return paragraph(b.spans);
    }
  });
  return { type: 'doc', content: content.length ? content : [{ type: 'paragraph' }] };
}

/* ---------- documento → texto ---------- */

interface Run { text: string; bold: boolean; italic: boolean; href: string | null }

/** Texto com os marcadores; quebras de linha (Shift+Enter) viram "\n" ou o separador pedido. */
export function inlineToMarkdown(nodes: JSONContent[] | undefined, lineBreak = '\n'): string {
  // 1. trechos com a mesma formatação juntos
  const runs: Run[] = [];
  for (const n of nodes ?? []) {
    const marks = (n.marks ?? []) as Mark[];
    const run: Run = n.type === 'hardBreak'
      ? { text: '\n', bold: false, italic: false, href: null }
      : {
          text: n.text ?? '',
          bold: marks.some((m) => m.type === 'bold'),
          italic: marks.some((m) => m.type === 'italic'),
          href: (marks.find((m) => m.type === 'link')?.attrs?.['href'] as string | undefined) ?? null,
        };
    // A quebra de linha herda a formatação vizinha para não partir um negrito em dois
    if (n.type === 'hardBreak' && runs.length) Object.assign(run, { ...runs[runs.length - 1], text: '\n' });
    const last = runs[runs.length - 1];
    if (last && last.bold === run.bold && last.italic === run.italic && last.href === run.href) last.text += run.text;
    else if (run.text) runs.push(run);
  }

  // 2. negrito/itálico: espaços e quebras ficam fora dos marcadores ("**a **" não vale)
  const emphasis = (r: Run) => {
    const text = r.text.replace(/\*/g, '\\*');
    const marker = r.bold && r.italic ? '***' : r.bold ? '**' : r.italic ? '*' : '';
    if (!marker) return text;
    const m = /^(\s*)([\s\S]*?)(\s*)$/.exec(text)!;
    return m[2] ? m[1] + marker + m[2] + marker + m[3] : text;
  };

  // 3. links: trechos seguidos com o mesmo endereço formam um link só
  let out = '';
  for (let i = 0; i < runs.length; ) {
    const href = runs[i].href;
    let j = i;
    let inner = '';
    while (j < runs.length && runs[j].href === href) inner += emphasis(runs[j++]);
    if (href) {
      const m = /^(\s*)([\s\S]*?)(\s*)$/.exec(inner)!;
      out += m[2] ? `${m[1]}[${m[2].replace(/\n/g, ' ')}](${href.replace(/[\s()]/g, encodeURIComponent)})${m[3]}` : inner;
    } else {
      out += inner;
    }
    i = j;
  }
  // Linhas em branco dentro de um parágrafo viram quebra simples (senão separariam parágrafos)
  return out.replace(/\n[ \t]*\n+/g, '\n').replace(/[ \t]+\n/g, '\n').trim().replace(/\n/g, lineBreak);
}

/** Texto de um nó qualquer, achatado numa linha (títulos, itens de lista). */
function flatInline(node: JSONContent, sep = ' '): string {
  if (node.type === 'paragraph' || node.type === 'heading') return inlineToMarkdown(node.content, sep);
  return (node.content ?? []).map((c) => flatInline(c, sep)).filter(Boolean).join(sep);
}

/** Itens de uma lista; listas dentro de listas são achatadas (o site não tem subníveis). */
function listItems(list: JSONContent): string[] {
  const items: string[] = [];
  for (const li of list.content ?? []) {
    const own = (li.content ?? []).filter((c) => c.type !== 'bulletList' && c.type !== 'orderedList');
    const text = own.map((c) => flatInline(c)).filter(Boolean).join(' ');
    if (text) items.push(text);
    for (const sub of (li.content ?? []).filter((c) => c.type === 'bulletList' || c.type === 'orderedList')) {
      items.push(...listItems(sub));
    }
  }
  return items;
}

export function docToMarkdown(doc: JSONContent, inline = false): string {
  const blocks = doc.content ?? [];
  if (inline) return blocks.map((b) => flatInline(b, '\n')).filter(Boolean).join('\n');
  const out: string[] = [];
  for (const b of blocks) {
    switch (b.type) {
      case 'heading': {
        const text = flatInline(b).replace(/\*+/g, '').trim();
        if (text) out.push(`${(b.attrs?.['level'] ?? 2) === 2 ? '##' : '###'} ${text}`);
        break;
      }
      case 'bulletList':
      case 'orderedList': {
        const start = Number(b.attrs?.['start'] ?? 1) || 1;
        const items = listItems(b);
        if (items.length) out.push(items.map((t, i) => (b.type === 'bulletList' ? `- ${t}` : `${start + i}. ${t}`)).join('\n'));
        break;
      }
      case 'blockquote': {
        const paras = (b.content ?? []).map((c) => flatInline(c, '\n')).filter(Boolean);
        if (paras.length) out.push(paras.map((p) => p.split('\n').map((l) => `> ${l}`).join('\n')).join('\n>\n'));
        break;
      }
      default: {
        const text = flatInline(b, '\n');
        if (text) out.push(text);
      }
    }
  }
  return out.join('\n\n');
}
