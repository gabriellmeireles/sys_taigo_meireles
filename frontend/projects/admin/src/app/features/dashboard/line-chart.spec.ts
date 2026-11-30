import { niceMax } from './line-chart';

describe('niceMax (topo do eixo do gráfico)', () => {
  it('arredonda para um valor limpo, divisível em 4 passos inteiros', () => {
    expect(niceMax(0)).toBe(4);
    expect(niceMax(3)).toBe(4);
    expect(niceMax(7)).toBe(8);
    expect(niceMax(23)).toBe(40);
    expect(niceMax(130)).toBe(200);
    expect(niceMax(1240)).toBe(2000);
    for (const v of [5, 17, 99, 101, 4321]) {
      const m = niceMax(v);
      expect(m).toBeGreaterThanOrEqual(v);
      expect(Number.isInteger(m / 4)).toBe(true);
    }
  });
});
