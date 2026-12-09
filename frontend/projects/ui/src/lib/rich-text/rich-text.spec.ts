import { Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { UiInlineText, UiRichText, anchorId, parseInline, parseTextBlocks, plainText } from './rich-text';

describe('parseInline', () => {
  it('negrito, itálico e os dois juntos', () => {
    expect(parseInline('um **forte** e *leve* e ***ambos***.')).toEqual([
      { text: 'um ' }, { text: 'forte', bold: true }, { text: ' e ' }, { text: 'leve', italic: true },
      { text: ' e ' }, { text: 'ambos', bold: true, italic: true }, { text: '.' },
    ]);
  });

  it('itálico dentro de negrito', () => {
    expect(parseInline('**a *b* c**')).toEqual([{ text: 'a ', bold: true }, { text: 'b', bold: true, italic: true }, { text: ' c', bold: true }]);
  });

  it('asterisco solto, encostado em espaço ou escapado continua texto', () => {
    expect(parseInline('2 * 3 * 4')).toEqual([{ text: '2 * 3 * 4' }]);
    expect(parseInline('** solto **')).toEqual([{ text: '** solto **' }]);
    expect(parseInline('\\*nota\\*')).toEqual([{ text: '*nota*' }]);
    expect(parseInline('sem fim **aqui')).toEqual([{ text: 'sem fim **aqui' }]);
  });

  it('mantém quebras de linha e nunca interpreta HTML', () => {
    expect(parseInline('linha 1\n**linha 2**')).toEqual([{ text: 'linha 1\n' }, { text: 'linha 2', bold: true }]);
    expect(parseInline('<b>x</b>')).toEqual([{ text: '<b>x</b>' }]);
    expect(plainText('**Taigo** *Meireles*')).toBe('Taigo Meireles');
  });
});

describe('parseTextBlocks', () => {
  it('separa parágrafos, títulos com âncora e listas', () => {
    const blocks = parseTextBlocks('Primeiro **parágrafo**\ncom quebra.\n\n## Formulário de *contato*\nTexto.\n- um\n- **dois**\n\n### Detalhe\nFim.');
    expect(blocks).toEqual([
      { kind: 'p', spans: [{ text: 'Primeiro ' }, { text: 'parágrafo', bold: true }, { text: '\ncom quebra.' }] },
      { kind: 'h2', text: 'Formulário de contato', id: 'formulario-de-contato' },
      { kind: 'p', spans: [{ text: 'Texto.' }] },
      { kind: 'ul', items: [[{ text: 'um' }], [{ text: 'dois', bold: true }]] },
      { kind: 'h3', text: 'Detalhe', id: 'detalhe' },
      { kind: 'p', spans: [{ text: 'Fim.' }] },
    ]);
  });

  it('gera âncoras únicas', () => {
    const blocks = parseTextBlocks('## Dados\n\n## Dados');
    expect(blocks.map((b) => (b as { id: string }).id)).toEqual(['dados', 'dados-2']);
    expect(anchorId('Vídeos e Instagram')).toBe('videos-e-instagram');
    expect(parseTextBlocks(null)).toEqual([]);
  });

  it('lista numerada e citação com parágrafos', () => {
    expect(parseTextBlocks('1. um\n2. **dois**\n- solto\n\n> Pintar é *lembrar*.\n> segunda linha\n>\n> outro parágrafo\n\nFim.')).toEqual([
      { kind: 'ol', items: [[{ text: 'um' }], [{ text: 'dois', bold: true }]] },
      { kind: 'ul', items: [[{ text: 'solto' }]] },
      { kind: 'quote', paras: [
        [{ text: 'Pintar é ' }, { text: 'lembrar', italic: true }, { text: '.\nsegunda linha' }],
        [{ text: 'outro parágrafo' }],
      ] },
      { kind: 'p', spans: [{ text: 'Fim.' }] },
    ]);
  });

  it('"*texto*" no começo da linha é itálico, não lista', () => {
    expect(parseTextBlocks('*Ateliê* aberto')).toEqual([{ kind: 'p', spans: [{ text: 'Ateliê', italic: true }, { text: ' aberto' }] }]);
  });
});

describe('links', () => {
  it('link com formatação dentro e endereços aceitos', () => {
    expect(parseInline('Veja [o **site**](https://exemplo.com/a?b=1) e [contato](/pt/contato).')).toEqual([
      { text: 'Veja ' }, { text: 'o ', href: 'https://exemplo.com/a?b=1' }, { text: 'site', bold: true, href: 'https://exemplo.com/a?b=1' },
      { text: ' e ' }, { text: 'contato', href: '/pt/contato' }, { text: '.' },
    ]);
    expect(parseInline('[e-mail](mailto:a@b.com)')).toEqual([{ text: 'e-mail', href: 'mailto:a@b.com' }]);
  });

  it('endereço perigoso fica como texto', () => {
    expect(parseInline('[x](javascript:alert(1))')).toEqual([{ text: '[x](javascript:alert(1))' }]);
    expect(parseInline('[x](data:text/html,oi)')).toEqual([{ text: '[x](data:text/html,oi)' }]);
    expect(plainText('Veja [o site](https://a.com).')).toBe('Veja o site.');
  });
});

@Component({
  imports: [UiRichText, UiInlineText],
  template: `<ui-rich-text [text]="text()" /><p><ui-inline-text [text]="text()" /></p>`,
})
class RichHost {
  readonly text = signal('Olá **mundo** e *bem-vindo*.\n\n<script>alert(1)</script>');
}

describe('UiRichText e UiInlineText', () => {
  it('renderiza strong/em e mostra HTML como texto', async () => {
    const fixture = TestBed.createComponent(RichHost);
    fixture.detectChanges();
    await fixture.whenStable();
    const rich: HTMLElement = fixture.nativeElement.querySelector('ui-rich-text');
    expect(rich.querySelectorAll('p').length).toBe(2);
    expect(rich.querySelector('strong')?.textContent).toBe('mundo');
    expect(rich.querySelector('em')?.textContent).toBe('bem-vindo');
    expect(fixture.nativeElement.querySelector('script')).toBeNull();
    expect(rich.textContent).toContain('<script>alert(1)</script>');
    const inline: HTMLElement = fixture.nativeElement.querySelector('ui-inline-text');
    expect(inline.querySelector('strong')?.textContent).toBe('mundo');
  });
});
