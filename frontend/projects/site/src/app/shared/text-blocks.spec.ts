import { UrlSegment } from '@angular/router';
import { exhibitionMatcher } from '../core/localized-routes';
import { fallbackConfig, setActiveConfig } from '../core/site-config';
import { formatRange, formatSize } from './dates';
import { anchorId, parseTextBlocks } from './text-blocks';

describe('parseTextBlocks', () => {
  it('separa parágrafos, títulos com âncora e listas', () => {
    const blocks = parseTextBlocks('Primeiro parágrafo\ncom quebra.\n\n## Formulário de contato\nTexto.\n- um\n- dois\n\n### Detalhe\nFim.');
    expect(blocks).toEqual([
      { kind: 'p', text: 'Primeiro parágrafo\ncom quebra.' },
      { kind: 'h2', text: 'Formulário de contato', id: 'formulario-de-contato' },
      { kind: 'p', text: 'Texto.' },
      { kind: 'ul', items: ['um', 'dois'] },
      { kind: 'h3', text: 'Detalhe', id: 'detalhe' },
      { kind: 'p', text: 'Fim.' },
    ]);
  });

  it('nunca interpreta HTML e gera âncoras únicas', () => {
    const blocks = parseTextBlocks('<script>x</script>\n\n## Dados\n\n## Dados');
    expect(blocks[0]).toEqual({ kind: 'p', text: '<script>x</script>' });
    expect(blocks.filter((b) => b.kind === 'h2').map((b) => (b as { id: string }).id)).toEqual(['dados', 'dados-2']);
    expect(anchorId('Vídeos e Instagram')).toBe('videos-e-instagram');
    expect(parseTextBlocks(null)).toEqual([]);
  });
});

describe('datas e tamanhos', () => {
  it('intervalo e data única no idioma', () => {
    // O Intl usa espaços finos em volta do traço
    expect(formatRange('2026-03-12', '2026-04-30', 'en').replace(/\s/g, ' ')).toBe('Mar 12 – Apr 30, 2026');
    expect(formatRange('2026-03-12', null, 'en')).toBe('Mar 12, 2026');
  });
  it('tamanho de arquivo', () => {
    expect(formatSize(2.4 * 1024 * 1024, 'pt-BR')).toBe('2,4 MB');
    expect(formatSize(300, 'en')).toBe('1 KB');
  });
});

describe('rota da exposição', () => {
  const segs = (path: string) => path.split('/').filter(Boolean).map((p) => new UrlSegment(p, {}));
  beforeEach(() => setActiveConfig(fallbackConfig()));

  it('usa o segmento traduzido da página Exposições', () => {
    expect(exhibitionMatcher(segs('/pt/exposicoes/horizontes'))?.posParams?.['slug'].path).toBe('horizontes');
    expect(exhibitionMatcher(segs('/en/exhibitions/horizons'))?.posParams?.['slug'].path).toBe('horizons');
    expect(exhibitionMatcher(segs('/en/exposicoes/horizontes'))).toBeNull();
  });
});
