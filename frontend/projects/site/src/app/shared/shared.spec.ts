import { UrlSegment } from '@angular/router';
import { exhibitionMatcher } from '../core/localized-routes';
import { fallbackConfig, setActiveConfig } from '../core/site-config';
import { formatRange, formatSize } from './dates';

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
