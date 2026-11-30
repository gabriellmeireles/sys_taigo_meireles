import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { RouterLink } from '@angular/router';
import { UiButton, UiSkeleton, UiState } from '@tm/ui';
import { Subscription } from 'rxjs';
import { DashboardApi, DashboardData, DimensionKey, DimensionRow, KpiKey } from '../../core/api/dashboard.api';
import { errorMessage } from '../../core/api/errors';
import { LineChart, LinePoint, LineSeries } from './line-chart';

type Preset = 'today' | '7d' | '30d' | 'custom';

interface BarRow {
  label: string;
  value: number;
  detail?: string;
  link?: (string | number)[];
}

const TZ = 'America/Sao_Paulo';

/** Cores das séries: paleta categórica validada (cegueira de cores e contraste), sempre na mesma ordem. */
export const SERIES_COLORS = ['#2a78d6', '#eb6834', '#1baf7a'] as const;

const CHANNELS: Record<string, string> = {
  direct: 'Direto (sem origem)',
  search: 'Buscadores',
  social: 'Redes sociais',
  referral: 'Outros sites',
  campaign: 'Campanhas (UTM)',
  unknown: 'Desconhecido',
};
const DEVICES: Record<string, string> = { mobile: 'Celular', tablet: 'Tablet', desktop: 'Computador', unknown: 'Desconhecido' };
const SITE_LOCALES: Record<string, string> = { 'pt-BR': 'Português', en: 'Inglês', es: 'Espanhol' };

/**
 * Dashboard (tela 4.1, docs/07 §8.7): KPIs com variação sobre o período anterior,
 * acessos ao longo do tempo (por hora em "Hoje"), obras mais vistas, origens,
 * países, idiomas e cliques de contato por obra. Período no fuso do site.
 */
@Component({
  selector: 'adm-dashboard-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [NgTemplateOutlet, RouterLink, UiButton, UiSkeleton, UiState, LineChart],
  templateUrl: './dashboard-page.html',
  styleUrl: './dashboard-page.scss',
})
export class DashboardPage {
  private readonly api = inject(DashboardApi);
  private request?: Subscription;

  protected readonly presets: { value: Preset; label: string }[] = [
    { value: 'today', label: 'Hoje' },
    { value: '7d', label: '7 dias' },
    { value: '30d', label: '30 dias' },
    { value: 'custom', label: 'Personalizado' },
  ];
  protected readonly preset = signal<Preset>('7d');
  protected readonly today = todayInSiteZone();
  protected readonly customFrom = signal(shiftDays(this.today, -29));
  protected readonly customTo = signal(this.today);

  protected readonly data = signal<DashboardData | null>(null);
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly kpis: { key: KpiKey; label: string }[] = [
    { key: 'page_views', label: 'Acessos' },
    { key: 'unique_visitors', label: 'Visitantes únicos' },
    { key: 'contact_messages', label: 'Mensagens recebidas' },
    { key: 'whatsapp_clicks', label: 'Cliques no WhatsApp' },
    { key: 'instagram_clicks', label: 'Cliques no Instagram' },
  ];

  protected readonly lineSeries: LineSeries[] = [
    { key: 'page_views', label: 'Acessos', color: SERIES_COLORS[0] },
    { key: 'unique_visitors', label: 'Visitantes únicos', color: SERIES_COLORS[1] },
  ];

  protected readonly contactSeries = [
    { key: 'whatsapp', label: 'WhatsApp', color: SERIES_COLORS[0] },
    { key: 'instagram', label: 'Instagram', color: SERIES_COLORS[1] },
    { key: 'email', label: 'Formulário (e-mail)', color: SERIES_COLORS[2] },
  ] as const;

  protected readonly points = computed<LinePoint[]>(() => {
    const d = this.data();
    if (!d) return [];
    const hourly = d.period.granularity === 'hour';
    return d.series.map((s) => ({
      label: hourly ? `${Number(s.key)}h` : shortDate(s.key),
      title: hourly ? `${s.key}h–${s.key}h59` : longDate(s.key),
      values: { page_views: s.page_views, unique_visitors: s.unique_visitors },
    }));
  });

  protected readonly periodLabel = computed(() => {
    const d = this.data();
    if (!d) return '';
    const p = d.period;
    return p.from === p.to ? longDate(p.from) : `${longDate(p.from)} a ${longDate(p.to)}`;
  });

  protected readonly previousLabel = computed(() => {
    const p = this.data()?.period;
    if (!p) return '';
    return p.previous_from === p.previous_to ? longDate(p.previous_from) : `${shortDate(p.previous_from)} a ${shortDate(p.previous_to)}`;
  });

  protected readonly topArtworks = computed<BarRow[]>(() =>
    (this.data()?.top_artworks ?? []).map((a) => ({
      label: a.title ?? `Obra #${a.id}`,
      value: a.views,
      detail: `${fmt(a.unique_visitors)} visitante(s)`,
      link: ['/obras', a.id],
    })),
  );

  protected readonly contactMax = computed(() => Math.max(1, ...(this.data()?.contact_by_artwork ?? []).map((r) => r.total)));

  private readonly regionNames = safeDisplayNames('region');
  private readonly languageNames = safeDisplayNames('language');

  constructor() {
    this.load();
    inject(DestroyRef).onDestroy(() => this.request?.unsubscribe());
  }

  protected setPreset(p: Preset): void {
    this.preset.set(p);
    if (p !== 'custom') this.load();
  }

  protected applyCustom(): void {
    this.load();
  }

  protected reload(): void {
    this.load();
  }

  protected dimension(key: DimensionKey): BarRow[] {
    const rows: DimensionRow[] = this.data()?.dimensions[key] ?? [];
    return rows.map((r) => ({ label: this.dimensionLabel(key, r.value), value: r.page_views, detail: `${fmt(r.unique_visitors)} visitante(s)` }));
  }

  protected max(rows: BarRow[]): number {
    return Math.max(1, ...rows.map((r) => r.value));
  }

  protected kpiValue(key: KpiKey): string {
    return fmt(this.data()?.kpis[key].value ?? 0);
  }

  /** Variação sobre o período anterior: direção (seta + palavra) e percentual. */
  protected delta(key: KpiKey): { dir: 'up' | 'down' | 'flat' | 'new'; text: string; previous: string } {
    const k = this.data()?.kpis[key];
    if (!k) return { dir: 'flat', text: '', previous: '' };
    const previous = fmt(k.previous);
    if (k.previous === 0) {
      return k.value === 0 ? { dir: 'flat', text: 'sem variação', previous } : { dir: 'new', text: 'antes: 0', previous };
    }
    const pct = Math.round(((k.value - k.previous) / k.previous) * 100);
    if (pct === 0) return { dir: 'flat', text: '0%', previous };
    return { dir: pct > 0 ? 'up' : 'down', text: `${pct > 0 ? '+' : '−'}${Math.abs(pct)}%`, previous };
  }

  protected fmt = fmt;
  protected tableDate = (key: string): string =>
    this.data()?.period.granularity === 'hour' ? `${key}h` : longDate(key);

  private load(): void {
    const [from, to] = this.range();
    if (!from || !to || from > to) {
      this.error.set('Escolha uma data inicial anterior ou igual à final.');
      return;
    }
    this.request?.unsubscribe();
    this.loading.set(true);
    this.error.set(null);
    this.request = this.api.load(from, to).subscribe({
      next: (d) => {
        this.data.set(d);
        this.loading.set(false);
      },
      error: (e) => {
        this.loading.set(false);
        this.error.set(errorMessage(e, 'Não foi possível carregar as métricas.'));
      },
    });
  }

  private range(): [string, string] {
    switch (this.preset()) {
      case 'today':
        return [this.today, this.today];
      case '7d':
        return [shiftDays(this.today, -6), this.today];
      case '30d':
        return [shiftDays(this.today, -29), this.today];
      default:
        return [this.customFrom(), this.customTo()];
    }
  }

  private dimensionLabel(key: DimensionKey, value: string): string {
    if (value === '') return 'Desconhecido';
    switch (key) {
      case 'channel':
        return CHANNELS[value] ?? value;
      case 'device':
        return DEVICES[value] ?? value;
      case 'site_locale':
        return SITE_LOCALES[value] ?? value;
      case 'country':
        return this.regionNames?.of(value) ?? value;
      case 'browser_language':
        return capitalize(this.languageNames?.of(value) ?? value);
      default:
        return value;
    }
  }
}

const nf = new Intl.NumberFormat('pt-BR');
function fmt(v: number): string {
  return nf.format(v);
}

function todayInSiteZone(): string {
  // en-CA formata como AAAA-MM-DD
  return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}

function shiftDays(iso: string, days: number): string {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

function shortDate(iso: string): string {
  const [, m, d] = iso.split('-');
  return `${d}/${m}`;
}

function longDate(iso: string): string {
  return new Intl.DateTimeFormat('pt-BR', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })
    .format(new Date(`${iso}T12:00:00Z`));
}

function capitalize(s: string): string {
  return s.charAt(0).toUpperCase() + s.slice(1);
}

function safeDisplayNames(type: 'region' | 'language'): Intl.DisplayNames | null {
  try {
    return new Intl.DisplayNames(['pt-BR'], { type });
  } catch {
    return null;
  }
}
