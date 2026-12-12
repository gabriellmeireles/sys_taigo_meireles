import { ChangeDetectionStrategy, Component, computed, effect, inject, input, output, signal, untracked, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ToastService, UiButton, UiFormField, UiInput } from '@tm/ui';
import { CatalogApi } from '../../core/api/catalog.api';
import { BANNER_LINK_PAGES, ContentApi, PageSectionData, SECTION_LABELS, SectionField, SectionType, TimelineItem } from '../../core/api/content.api';
import { errorMessage, fieldErrors } from '../../core/api/errors';
import { LOCALES, Locale } from '../../core/api/models';
import { ImageField } from '../../shared/image-field';
import { TextEditor } from '../../shared/text-editor/text-editor';
import { LocaleBar, LocalizedForm } from '../../shared/localized-form';

/** Quais campos cada tipo de seção usa. */
const USES: Record<SectionType, { heading?: string; body?: string; attribution?: boolean; cta?: boolean; image?: 1 | 2; side?: boolean; artwork?: boolean; timeline?: boolean; tone?: boolean; link?: boolean }> = {
  hero_artwork: { artwork: true, tone: true },
  manifesto: { body: 'Texto do manifesto', attribution: true },
  intro: { heading: 'Título', body: 'Apresentação breve', cta: true, image: 1 },
  banner: { heading: 'Título', body: 'Texto curto', cta: true, image: 1, link: true },
  text: { heading: 'Título', body: 'Texto' },
  image_text: { heading: 'Título', body: 'Texto', image: 1, side: true },
  quote: { body: 'Citação', attribution: true },
  wide_image: { body: 'Legenda', image: 1 },
  image_pair: { body: 'Legenda', image: 2 },
  timeline: { heading: 'Título', timeline: true },
};

/** Formulário de uma seção (bloco) do Início ou do Sobre. */
@Component({
  selector: 'adm-section-editor',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [TextEditor, ReactiveFormsModule, UiButton, UiFormField, UiInput, ImageField, LocaleBar],
  templateUrl: './section-editor.html',
})
export class SectionEditor {
  private readonly api = inject(ContentApi);
  private readonly catalog = inject(CatalogApi);
  private readonly toasts = inject(ToastService);
  private readonly fb = inject(FormBuilder);

  readonly pageKey = input.required<string>();
  readonly types = input.required<SectionType[]>();
  /** Seção existente; null = nova. */
  readonly section = input<PageSectionData | null>(null);
  readonly saved = output<PageSectionData>();
  readonly cancelled = output<void>();

  protected readonly labels = SECTION_LABELS;
  protected readonly linkPages = BANNER_LINK_PAGES;
  protected readonly margins = [
    { value: 'none', label: 'Nenhum (encostado)' },
    { value: 'small', label: 'Pequeno' },
    { value: '', label: 'Normal' },
    { value: 'large', label: 'Grande' },
  ];
  protected readonly tab = signal<Locale>('pt-BR');
  protected readonly saving = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly artworks = signal<{ id: number; title: string; year: number }[]>([]);

  protected readonly form = this.fb.nonNullable.group({
    section_type: ['text' as SectionType],
    is_visible: [true],
    artwork_id: [null as number | null],
    image_side: ['left' as 'left' | 'right'],
    tone: ['light' as 'light' | 'dark'],
    /** Botão do banner: '' = sem botão, 'url' = endereço externo, senão a página do site. */
    link: [''],
    link_url: [''],
    /** Margens do banner: '' = normal (a mesma das outras seções). */
    margin_top: [''],
    margin_bottom: [''],
  });
  protected readonly texts = new LocalizedForm<SectionField>(this.fb, ['heading', 'body', 'attribution', 'cta_label']);
  /** Linha do tempo por idioma. */
  protected readonly timeline = signal<Record<Locale, TimelineItem[]>>({ 'pt-BR': [], en: [], es: [] });
  private timelineLoaded: Record<Locale, string> = { 'pt-BR': '[]', en: '[]', es: '[]' };

  private readonly type = signal<SectionType>('text');
  protected readonly uses = computed(() => USES[this.type()]);
  /** Citação, manifesto e legendas: só negrito e itálico (o site mostra numa linha de texto). */
  protected readonly inlineBody = computed(() => ['manifesto', 'quote', 'wide_image', 'image_pair', 'banner'].includes(this.type()));
  protected readonly link = signal('');
  private readonly image1 = viewChild<ImageField>('image1');
  private readonly image2 = viewChild<ImageField>('image2');
  protected readonly initialImages = signal<{ a: (import('../../core/api/models').Media | null)[]; b: (import('../../core/api/models').Media | null)[] } | null>(null);

  constructor() {
    this.form.controls.section_type.valueChanges.subscribe((t) => this.type.set(t));
    this.form.controls.link.valueChanges.subscribe((l) => this.link.set(l));
    effect(() => {
      const s = this.section();
      const types = this.types();
      untracked(() => this.load(s, types));
    });
    this.catalog.artworks({ per_page: 100 }).subscribe((r) => this.artworks.set(r.data.map((a) => ({ id: a.id, title: a.title, year: a.year }))));
  }

  private load(s: PageSectionData | null, types: SectionType[]): void {
    const type = s?.section_type ?? types[0];
    this.form.reset({
      section_type: type,
      is_visible: s?.is_visible ?? true,
      artwork_id: s?.artwork?.id ?? null,
      image_side: s?.settings?.image_side ?? 'left',
      tone: s?.settings?.tone ?? 'light',
      link: s?.settings?.link_url ? 'url' : (s?.settings?.link_page ?? ''),
      link_url: s?.settings?.link_url ?? '',
      margin_top: s?.settings?.margin_top ?? '',
      margin_bottom: s?.settings?.margin_bottom ?? '',
    });
    this.type.set(type);
    this.link.set(this.form.controls.link.value);
    this.texts.patch(s?.translations);
    const tl = {} as Record<Locale, TimelineItem[]>;
    for (const l of LOCALES) {
      tl[l] = (s?.translations?.[l]?.items ?? []).map((i) => ({ year: String(i.year ?? ''), text: i.text ?? '' }));
      this.timelineLoaded[l] = JSON.stringify(tl[l]);
    }
    this.timeline.set(tl);
    this.initialImages.set({ a: [s?.media ?? null], b: [s?.media_2 ?? null] });
  }

  protected addRow(): void {
    this.timeline.update((t) => ({ ...t, [this.tab()]: [...t[this.tab()], { year: '', text: '' }] }));
  }

  protected setRow(i: number, field: keyof TimelineItem, value: string): void {
    this.timeline.update((t) => ({ ...t, [this.tab()]: t[this.tab()].map((r, idx) => (idx === i ? { ...r, [field]: value } : r)) }));
  }

  protected removeRow(i: number): void {
    this.timeline.update((t) => ({ ...t, [this.tab()]: t[this.tab()].filter((_, idx) => idx !== i) }));
  }

  protected save(): void {
    if (this.image1()?.busy() || this.image2()?.busy()) {
      this.toasts.show('Aguarde o envio das imagens terminar.', 'error');
      return;
    }
    const v = this.form.getRawValue();
    const translations = this.texts.payload();
    if (this.uses().timeline) {
      for (const l of LOCALES) {
        const rows = this.timeline()[l].filter((r) => r.text.trim());
        if (l === 'pt-BR' || JSON.stringify(this.timeline()[l]) !== this.timelineLoaded[l]) {
          translations[l] = { ...(translations[l] ?? {}), items: rows as never };
        }
      }
    }
    const body = {
      section_type: v.section_type,
      is_visible: v.is_visible,
      artwork_id: this.uses().artwork ? v.artwork_id : null,
      media_file_id: this.uses().image ? (this.image1()?.id() ?? null) : null,
      media_file_id_2: this.uses().image === 2 ? (this.image2()?.id() ?? null) : null,
      settings: {
        image_side: this.uses().side ? v.image_side : undefined,
        tone: this.uses().tone ? v.tone : undefined,
        link_page: this.uses().link && v.link && v.link !== 'url' ? v.link : undefined,
        link_url: this.uses().link && v.link === 'url' ? v.link_url.trim() || undefined : undefined,
        margin_top: this.uses().link && v.margin_top ? v.margin_top : undefined,
        margin_bottom: this.uses().link && v.margin_bottom ? v.margin_bottom : undefined,
      },
      translations,
    };
    this.saving.set(true);
    this.errors.set({});
    const s = this.section();
    (s ? this.api.updateSection(this.pageKey(), s.id, body) : this.api.createSection(this.pageKey(), body)).subscribe({
      next: (saved) => {
        this.saving.set(false);
        this.toasts.show('Seção salva e publicada.');
        this.saved.emit(saved);
      },
      error: (e) => {
        this.saving.set(false);
        this.errors.set(Object.fromEntries(Object.entries(fieldErrors(e)).map(([k, m]) => [k, m[0]])));
        this.toasts.show(errorMessage(e, 'Não foi possível salvar a seção.'), 'error');
      },
    });
  }
}
