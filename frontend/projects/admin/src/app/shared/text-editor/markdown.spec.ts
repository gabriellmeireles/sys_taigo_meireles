import { docToMarkdown, inlineToMarkdown, markdownToDoc } from './markdown';

const t = (text: string, ...marks: string[]) => ({ type: 'text', text, ...(marks.length ? { marks: marks.map((m) => (m.startsWith('http') || m.startsWith('/') ? { type: 'link', attrs: { href: m } } : { type: m })) } : {}) });

describe('editor ↔ texto gravado', () => {
  it('ida e volta preserva todos os formatos', () => {
    const md = [
      'Taigo é **artista plástico** e *pintor*.\nVive em ***São Paulo***.',
      '## Formação',
      '- Pintura a **óleo**\n- Desenho',
      '1. primeiro\n2. segundo',
      '> Pintar é *lembrar*.\n>\n> Outro parágrafo.',
      'Veja [o **site**](https://exemplo.com/a?b=1) e [contato](/pt/contato).',
      '### Prêmios',
      'Fim com 2 \\* 3.',
    ].join('\n\n');
    expect(docToMarkdown(markdownToDoc(md))).toBe(md);
  });

  it('espaços ficam fora dos marcadores e asterisco literal é escapado', () => {
    expect(inlineToMarkdown([t('um '), t('forte ', 'bold'), t('e 2*3')])).toBe('um **forte** e 2\\*3');
  });

  it('negrito com link no meio e quebra de linha', () => {
    expect(inlineToMarkdown([t('ver ', 'bold'), t('site', 'bold', 'https://a.com'), { type: 'hardBreak' }, t('fim')]))
      .toBe('**ver** [**site**](https://a.com)\nfim');
  });

  it('listas dentro de listas são achatadas e parágrafos vazios somem', () => {
    const doc = {
      type: 'doc',
      content: [
        { type: 'paragraph' },
        { type: 'bulletList', content: [
          { type: 'listItem', content: [{ type: 'paragraph', content: [t('a')] }, { type: 'bulletList', content: [
            { type: 'listItem', content: [{ type: 'paragraph', content: [t('a.1')] }] },
          ] }] },
        ] },
        { type: 'paragraph' },
      ],
    };
    expect(docToMarkdown(doc)).toBe('- a\n- a.1');
  });

  it('campo curto: parágrafos viram quebras de linha', () => {
    const doc = { type: 'doc', content: [{ type: 'paragraph', content: [t('um', 'italic')] }, { type: 'paragraph', content: [t('dois')] }] };
    expect(docToMarkdown(doc, true)).toBe('*um*\ndois');
    expect(markdownToDoc('*um*\ndois', true)).toEqual({ type: 'doc', content: [{ type: 'paragraph', content: [t('um', 'italic'), { type: 'hardBreak' }, t('dois')] }] });
  });

  it('texto vazio vira documento com um parágrafo vazio', () => {
    expect(markdownToDoc('')).toEqual({ type: 'doc', content: [{ type: 'paragraph' }] });
    expect(docToMarkdown(markdownToDoc(''))).toBe('');
  });
});
