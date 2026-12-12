import {
  ChangeDetectionStrategy, Component, DestroyRef, ElementRef, Injectable, computed, effect, inject, input, signal, untracked,
  viewChild,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { type SiteLocale, UiButton, UiChip, UiSkeleton, UiState, UiInlineText } from '@tm/ui';
import { Observable, Subject, Subscription, debounceTime, distinctUntilChanged, forkJoin, map, of } from 'rxjs';
import type { ArtworkCardData, FilterOptions, PageData, Paginated, SeriesCard } from '../../core/api/models';
import { PublicApi } from '../../core/api/public-api';
import { I18n, TextKey } from '../../core/i18n';
import { Seo } from '../../core/seo';
import { LOCALES, SiteConfig } from '../../core/site-config';
import { ArtworkTile } from '../../shared/artwork-tile';
import { DirectChannels } from '../../shared/direct-channels';
import { Icon } from '../../shared/icon';
import { FilterChoice, FilterDropdown, FilterOptionsList } from './filter-dropdown';
import {
  GalleryState, ListKey, activeFilterCount, filterKey, parseGalleryState, toParams, translateParams,
} from './gallery-query';

interface Results {
  items: ArtworkCardData[];
  total: number;
  lastPage: number;
  page: number;
}

/** Resultados já carregados por URL: ao voltar no histórico, a lista aparece na hora (§7.1). */
@Injectable({ providedIn: 'root' })
export class GalleryCache {
  private readonly map = new Map<string, Results>();
  get(key: string): Results | undefined { return this.map.get(key); }
  set(key: string, value: Results): void {
    this.map.set(key, value);
    if (this.map.size > 20) this.map.delete(this.map.keys().next().value!);
  }
}

type Group = 'category' | 'technique' | 'series' | 'year' | 'status';

/**
 * Galeria (§3.3) e Obras disponíveis (§3.4): mesma tela, "available" lista só disponíveis,
 * mostra preço e atalhos de contato em cada card.
 * A Galeria abre mostrando as séries (capa, nome e quantidade, na ordem do painel); cada série
 * (/galeria/{série}, mode "series") lista as obras dela com os mesmos filtros e busca.
 * Endereços antigos com filtros (?technique=…) continuam mostrando a lista de todas as obras.
 */
@Component({
  selector: 'tm-gallery-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiChip, UiSkeleton, UiState, ArtworkTile, DirectChannels, Icon, FilterDropdown, FilterOptionsList, UiInlineText],
  templateUrl: './gallery-page.html',
  styleUrl: './gallery-page.scss',
})
export class GalleryPage {
  protected readonly i18n = inject(I18n);
  protected readonly config = inject(SiteConfig);
  private readonly api = inject(PublicApi);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly seo = inject(Seo);
  private readonly cache = inject(GalleryCache);

  readonly mode = input<'gallery' | 'available' | 'series'>('gallery');
  /** Série aberta (/galeria/{slug}). */
  readonly slug = input<string>('');
  protected readonly available = computed(() => this.mode() === 'available');
  protected readonly inSeries = computed(() => this.mode() === 'series');

  protected readonly state = signal<GalleryState>(parseGalleryState({}));
  protected readonly results = signal<Results | null>(null);
  protected readonly loading = signal(true);
  protected readonly loadingMore = signal(false);
  protected readonly error = signal(false);
  protected readonly options = signal<FilterOptions | null>(null);
  protected readonly page = signal<PageData | null>(null);
  protected readonly searchText = signal('');
  /** Séries da Galeria (lista inicial e nome/descrição da série aberta). */
  protected readonly overviewData = signal<SeriesCard[] | null>(null);
  protected readonly overviewError = signal(false);

  private readonly sheet = viewChild<ElementRef<HTMLDialogElement>>('sheet');
  private readonly search$ = new Subject<string>();
  private request?: Subscription;
  private lastFilterKey: string | null = null;

  protected readonly filterCount = computed(() => activeFilterCount(this.state()));
  /** /galeria sem filtros nem busca: mostra as séries em vez da lista de obras. */
  protected readonly overview = computed(() => this.mode() === 'gallery' && !this.filterCount() && !this.state().q);
  /** Série aberta; null enquanto carrega; undefined quando não existe (ou ficou sem obras). */
  protected readonly series = computed(() => {
    const o = this.overviewData();
    if (!this.inSeries() || !o) return null;
    const slug = this.slug();
    return o.find((x) => x.slug === slug || Object.values(x.slugs).includes(slug)) ?? undefined;
  });
  protected readonly galleryPath = computed(() => this.config.pagePath('gallery', this.i18n.locale()));
  protected readonly title = computed(() => {
    if (this.inSeries()) return this.series()?.name ?? '';
    return this.config.pageTitle(this.mode() === 'available' ? 'available' : 'gallery', this.i18n.locale());
  });
  /** Endereço da série no idioma atual. */
  protected seriesPath(slug: string): string {
    return `${this.galleryPath()}/${slug}`;
  }
  protected readonly skeletons = Array.from({ length: 8 }, (_, i) => i);

  protected readonly groups = computed(() => {
    const o = this.options();
    if (!o) return [];
    const s = this.state();
    const groups: { key: Group; label: string; options: FilterChoice[]; selected: string[] }[] = [
      { key: 'category', label: this.i18n.t('gallery.category'), options: o.category.map((c) => ({ value: c.slug, label: c.name, count: c.count })), selected: s.category },
      { key: 'technique', label: this.i18n.t('gallery.technique'), options: o.technique.map((c) => ({ value: c.slug, label: c.name, count: c.count })), selected: s.technique },
      { key: 'series', label: this.i18n.t('gallery.series'), options: o.series.map((c) => ({ value: c.slug, label: c.name, count: c.count })), selected: s.series },
      { key: 'year', label: this.i18n.t('gallery.year'), options: o.year.map((y) => ({ value: String(y.value), label: String(y.value), count: y.count })), selected: s.year.map(String) },
    ];
    if (this.inSeries()) groups.splice(2, 1); // dentro da série, o filtro de série não faz sentido
    if (!this.available()) {
      groups.push({
        key: 'status', label: this.i18n.t('gallery.status'),
        options: o.status.map((st) => ({ value: st.value, label: this.i18n.t(`status.${st.value}` as TextKey), count: st.count })),
        selected: s.status,
      });
    }
    // Séries, categorias e técnicas aparecem sempre que houver opção (mostram o que existe no acervo).
    // Ano e situação com uma opção só não ajudam a filtrar (a menos que já estejam em uso).
    const always: Group[] = ['category', 'technique', 'series'];
    return groups.filter((g) => g.selected.length > 0 || g.options.length > (always.includes(g.key) ? 0 : 1));
  });

  /** Chips dos filtros ativos, com o nome no idioma atual. */
  protected readonly chips = computed(() =>
    this.groups().flatMap((g) => g.selected.map((value) => ({
      group: g.key, value, label: g.options.find((o) => o.value === value)?.label ?? value,
    }))),
  );

  constructor() {
    // URL → estado; estado + idioma → resultados
    this.route.queryParams.pipe(takeUntilDestroyed()).subscribe((params) => {
      const s = parseGalleryState(params);
      this.state.set(s);
      this.searchText.set(s.q);
    });
    effect(() => {
      const s = this.state();
      const locale = this.i18n.locale();
      const mode = this.mode();
      const slug = this.slug();
      if (this.overview()) {
        // Endereço antigo só com ?series=… → página da série
        untracked(() => this.loading.set(false));
        return;
      }
      if (mode === 'gallery' && s.series.length === 1 && activeFilterCount(s) === 1 && !s.q) {
        untracked(() => void this.router.navigateByUrl(this.seriesPath(s.series[0]), { replaceUrl: true }));
        return;
      }
      untracked(() => this.fetch(s, locale, mode, slug));
    });

    // Séries da Galeria (lista e nome da série aberta)
    effect(() => {
      const locale = this.i18n.locale();
      if (this.mode() === 'available') return;
      this.overviewError.set(false);
      this.api.series(locale).subscribe({
        next: (o) => this.overviewData.set(o),
        error: () => this.overviewError.set(true),
      });
    });

    // Filtros e textos da página mudam com o idioma
    effect(() => {
      const locale = this.i18n.locale();
      const onlyAvailable = this.available();
      const series = this.inSeries() ? this.slug() : undefined;
      this.api.filters(locale, onlyAvailable, series).subscribe({ next: (o) => this.options.set(o), error: () => this.options.set(null) });
      // Textos do painel (Introdução): página "Galeria" ou "Disponíveis"
      this.api.page(onlyAvailable ? 'available' : 'gallery', locale).subscribe({ next: (p) => this.page.set(p), error: () => this.page.set(null) });
    });

    // Seletor de idioma leva os filtros traduzidos
    effect(() => {
      const o = this.options();
      const s = this.state();
      if (!o) return;
      const queries: Record<string, ReturnType<typeof translateParams>> = {};
      for (const code of LOCALES) queries[code] = translateParams(s, o, code);
      this.seo.alternateQuery.set(queries);
    });

    // Busca com espera de 300 ms; mínimo 2 caracteres (ou vazio para limpar)
    this.search$.pipe(debounceTime(300), map((v) => v.trim()), distinctUntilChanged(), takeUntilDestroyed())
      .subscribe((q) => {
        if (q.length === 1) return;
        this.navigate({ ...this.state(), q, page: 1 }, true);
      });

    inject(DestroyRef).onDestroy(() => this.request?.unsubscribe());
  }

  protected onSearch(value: string): void {
    this.searchText.set(value);
    this.search$.next(value);
  }

  protected setGroup(group: Group, values: string[]): void {
    const s = this.state();
    const next = { ...s, page: 1 };
    if (group === 'year') next.year = values.map(Number);
    else next[group as ListKey] = values;
    this.navigate(next, true);
  }

  protected removeChip(group: Group, value: string): void {
    const s = this.state();
    const current = group === 'year' ? s.year.map(String) : s[group as ListKey];
    this.setGroup(group, current.filter((v) => v !== value));
  }

  protected clearFilters(): void {
    this.searchText.set('');
    this.navigate({ ...parseGalleryState({}) }, true);
  }

  protected loadMore(): void {
    const r = this.results();
    if (!r || r.page >= r.lastPage) return;
    this.navigate({ ...this.state(), page: r.page + 1 }, true);
  }

  protected retry(): void {
    this.lastFilterKey = null;
    this.fetch(this.state(), this.i18n.locale(), this.mode(), this.slug());
  }

  protected openSheet(): void {
    this.sheet()?.nativeElement.showModal();
  }

  protected closeSheet(): void {
    this.sheet()?.nativeElement.close();
  }

  private navigate(s: GalleryState, replaceUrl: boolean): void {
    void this.router.navigate([], { relativeTo: this.route, queryParams: toParams(s), replaceUrl });
  }

  /**
   * Mesmos filtros e página maior → busca só a página nova e acrescenta ("Carregar mais").
   * Filtros novos (ou chegada direta com ?page=3) → carrega da página 1 até a pedida.
   */
  private fetch(s: GalleryState, locale: SiteLocale, mode: 'gallery' | 'available' | 'series', slug: string): void {
    const key = `${mode}|${slug}|${locale}|${filterKey(s)}`;
    const cacheKey = `${key}|${s.page}`;
    const cached = this.cache.get(cacheKey);
    this.request?.unsubscribe();
    this.error.set(false);

    if (cached) {
      this.lastFilterKey = key;
      this.results.set(cached);
      this.loading.set(false);
      return;
    }

    const current = this.results();
    const append = this.lastFilterKey === key && current && s.page === current.page + 1;
    this.lastFilterKey = key;
    const pages = append ? [s.page] : Array.from({ length: s.page }, (_, i) => i + 1);
    if (append) this.loadingMore.set(true);
    else this.loading.set(true);

    // Dentro da série, a série é fixa (o filtro de série da URL é ignorado)
    const scope = mode === 'series' ? { series: [slug] } : {};
    const requests: Observable<Paginated<ArtworkCardData>>[] = pages.map((page) =>
      this.api.artworks(locale, { ...s, ...scope, page }, mode === 'available'));
    this.request = (requests.length ? forkJoin(requests) : of([])).subscribe({
      next: (responses) => {
        const last = responses[responses.length - 1];
        const items = [...(append ? current!.items : []), ...responses.flatMap((r) => r.data)];
        const result: Results = { items, total: last.meta.total, lastPage: last.meta.last_page, page: Math.min(s.page, last.meta.last_page || 1) };
        this.results.set(result);
        this.cache.set(cacheKey, result);
        this.loading.set(false);
        this.loadingMore.set(false);
      },
      error: () => {
        this.error.set(true);
        this.loading.set(false);
        this.loadingMore.set(false);
      },
    });
  }
}
