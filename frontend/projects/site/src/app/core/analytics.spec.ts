import { TestBed } from '@angular/core/testing';
import { Analytics } from './analytics';

/** Métricas do site: lote por sendBeacon, origem só no primeiro acesso, respeito ao "não rastrear". */
describe('Analytics', () => {
  let sent: { url: string; body: { events: Record<string, unknown>[] } }[];
  const nav = navigator as Navigator & { globalPrivacyControl?: boolean };

  beforeEach(() => {
    sent = [];
    vi.useFakeTimers();
    Object.defineProperty(navigator, 'sendBeacon', {
      configurable: true,
      value: (url: string, data: Blob) => {
        void data.text().then((t) => sent.push({ url, body: JSON.parse(t) }));
        return true;
      },
    });
    Object.defineProperty(nav, 'globalPrivacyControl', { configurable: true, value: false });
  });

  afterEach(() => {
    vi.useRealTimers();
    TestBed.resetTestingModule();
  });

  const flushBlobs = async () => {
    await vi.runAllTimersAsync();
    await Promise.resolve();
  };

  it('junta acessos num lote e só manda a origem no primeiro', async () => {
    const a = TestBed.inject(Analytics);
    a.pageView('/pt');
    a.pageView('/pt'); // mesma página (só mudou a query): não conta de novo
    a.pageView('/pt/galeria');
    a.artworkView('tigre-iv');
    await flushBlobs();

    expect(sent).toHaveLength(1);
    expect(sent[0].url).toContain('/api/v1/public/analytics/events');
    const events = sent[0].body.events;
    expect(events.map((e) => e['type'])).toEqual(['page_view', 'page_view', 'artwork_view']);
    expect(events[1]['referrer']).toBe(location.origin);
    expect(events[2]['artwork']).toBe('tigre-iv');
  });

  it('clique em canal de contato sai na hora', async () => {
    const a = TestBed.inject(Analytics);
    a.click('whatsapp_click', 'odisseu');
    await Promise.resolve();
    await Promise.resolve();
    expect(sent[0]?.body.events[0]).toMatchObject({ type: 'whatsapp_click', artwork: 'odisseu' });
  });

  it('com Global Privacy Control não envia nada', async () => {
    Object.defineProperty(nav, 'globalPrivacyControl', { configurable: true, value: true });
    const a = TestBed.inject(Analytics);
    a.pageView('/pt');
    a.click('instagram_click');
    await flushBlobs();
    expect(sent).toHaveLength(0);
  });
});
