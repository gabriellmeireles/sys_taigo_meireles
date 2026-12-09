import {
  ChangeDetectionStrategy, Component, ElementRef, OnDestroy, afterNextRender, computed, effect, forwardRef, inject, input, output, signal,
  untracked, viewChild,
} from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { LINK_URL, UiFormField } from '@tm/ui';
import { docToMarkdown, markdownToDoc } from './markdown';

let nextId = 0;

/**
 * Editor visual dos textos do painel (Tiptap). Grava o markdown simples que o site entende
 * (ui/src/lib/rich-text): negrito, itálico, link, título, subtítulo, listas e citação.
 * Atalhos: Ctrl+B, Ctrl+I, Ctrl+K (link), Shift+Enter (quebra de linha), Ctrl+Z/Ctrl+Y.
 * Digitar "## ", "- ", "1. " ou "> " no começo da linha também formata.
 *
 *   <ui-form-field label="Texto"><adm-text-editor formControlName="body" /></ui-form-field>
 *   <adm-text-editor [inline]="true" [text]="valor" (textChange)="…" />   (sem formulário)
 *
 * [inline]="true" para campos curtos (resumos, legendas, citações): só negrito, itálico e
 * quebra de linha (Enter), num parágrafo só.
 */
@Component({
  selector: 'adm-text-editor',
  changeDetection: ChangeDetectionStrategy.OnPush,
  providers: [{ provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => TextEditor), multi: true }],
  host: { class: 'adm-editor', '[class.adm-editor--disabled]': 'disabled()' },
  template: `
    <div class="adm-editor__bar" role="toolbar" [attr.aria-label]="'Formatação: ' + label()" (mousedown)="keepFocus($event)">
      <button type="button" class="adm-editor__btn" title="Negrito (Ctrl+B)" aria-label="Negrito" [attr.aria-pressed]="is('bold')" (click)="run('bold')"><b>N</b></button>
      <button type="button" class="adm-editor__btn" title="Itálico (Ctrl+I)" aria-label="Itálico" [attr.aria-pressed]="is('italic')" (click)="run('italic')"><i>I</i></button>
      @if (!inline()) {
        <button type="button" class="adm-editor__btn" title="Link (Ctrl+K)" aria-label="Link" [attr.aria-pressed]="is('link')" (click)="openLink()">
          <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M6.5 9.5l3-3M7 4.5l1.3-1.3a2.6 2.6 0 0 1 3.7 3.7L10.7 8.2M9 11.5l-1.3 1.3a2.6 2.6 0 0 1-3.7-3.7L5.3 7.8" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        </button>
        <span class="adm-editor__sep" aria-hidden="true"></span>
        <button type="button" class="adm-editor__btn" title="Título" aria-label="Título" [attr.aria-pressed]="is('h2')" (click)="run('h2')">T</button>
        <button type="button" class="adm-editor__btn adm-editor__btn--small" title="Subtítulo" aria-label="Subtítulo" [attr.aria-pressed]="is('h3')" (click)="run('h3')">T</button>
        <span class="adm-editor__sep" aria-hidden="true"></span>
        <button type="button" class="adm-editor__btn" title="Lista" aria-label="Lista" [attr.aria-pressed]="is('bulletList')" (click)="run('bulletList')">
          <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><circle cx="2.5" cy="4" r="1.5"/><circle cx="2.5" cy="8" r="1.5"/><circle cx="2.5" cy="12" r="1.5"/><rect x="6" y="3.25" width="9" height="1.5"/><rect x="6" y="7.25" width="9" height="1.5"/><rect x="6" y="11.25" width="9" height="1.5"/></svg>
        </button>
        <button type="button" class="adm-editor__btn" title="Lista numerada" aria-label="Lista numerada" [attr.aria-pressed]="is('orderedList')" (click)="run('orderedList')">
          <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><text x="0" y="5.5" font-size="5" font-family="sans-serif">1</text><text x="0" y="9.5" font-size="5" font-family="sans-serif">2</text><text x="0" y="13.5" font-size="5" font-family="sans-serif">3</text><rect x="6" y="3.25" width="9" height="1.5"/><rect x="6" y="7.25" width="9" height="1.5"/><rect x="6" y="11.25" width="9" height="1.5"/></svg>
        </button>
        <button type="button" class="adm-editor__btn" title="Citação" aria-label="Citação" [attr.aria-pressed]="is('blockquote')" (click)="run('blockquote')">
          <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 9.5c0-3 1.3-4.6 3.5-5.5l.4.9C5.6 5.6 5 6.6 5 7.6h1.8v4H3zm6 0c0-3 1.3-4.6 3.5-5.5l.4.9c-1.3.7-1.9 1.7-1.9 2.7h1.8v4H9z"/></svg>
        </button>
      }
      <span class="adm-editor__spacer"></span>
      <button type="button" class="adm-editor__btn" title="Desfazer (Ctrl+Z)" aria-label="Desfazer" [disabled]="!can('undo')" (click)="run('undo')">
        <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M5 4L2 7l3 3M2.5 7H10a3.5 3.5 0 0 1 0 7H8" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </button>
      <button type="button" class="adm-editor__btn" title="Refazer (Ctrl+Y)" aria-label="Refazer" [disabled]="!can('redo')" (click)="run('redo')">
        <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M11 4l3 3-3 3M13.5 7H6a3.5 3.5 0 0 0 0 7h2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </button>
    </div>

    @if (linkOpen()) {
      <div class="adm-editor__link" role="group" aria-label="Link">
        <label class="ui-visually-hidden" [for]="uid + '-link'">Endereço do link</label>
        <input #linkInput class="ui-input" type="text" [id]="uid + '-link'" [value]="linkValue()" placeholder="https://… ou /pt/contato"
               (input)="linkValue.set($any($event.target).value); linkError.set('')" (keydown.enter)="$event.preventDefault(); applyLink()"
               (keydown.escape)="closeLink()" [attr.aria-invalid]="linkError() ? 'true' : null" [attr.aria-describedby]="linkError() ? uid + '-link-err' : null" />
        <button type="button" class="adm-editor__btn adm-editor__btn--text" (click)="applyLink()">Aplicar</button>
        @if (is('link')) { <button type="button" class="adm-editor__btn adm-editor__btn--text" (click)="removeLink()">Tirar link</button> }
        <button type="button" class="adm-editor__btn adm-editor__btn--text" (click)="closeLink()">Cancelar</button>
        @if (linkError()) { <p class="adm-editor__error" [id]="uid + '-link-err'">{{ linkError() }}</p> }
      </div>
    }

    <div #host class="adm-editor__host"></div>
  `,
  styles: `
    :host { display: block; }
    .adm-editor__bar { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; padding: 4px; border: 1px solid var(--border-control); border-bottom: 0; border-radius: var(--radius) var(--radius) 0 0; background: var(--surface-alt); }
    .adm-editor__btn { min-width: 34px; height: 32px; padding: 0 8px; border: 0; border-radius: var(--radius); background: transparent; color: var(--text); font: inherit; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
    .adm-editor__btn svg { fill: currentColor; }
    .adm-editor__btn:not(:disabled):hover { background: var(--surface); }
    .adm-editor__btn:disabled { opacity: 0.35; cursor: default; }
    .adm-editor__btn:focus-visible { outline: var(--focus-ring); outline-offset: 1px; }
    .adm-editor__btn[aria-pressed='true'] { background: var(--surface); box-shadow: inset 0 -2px 0 var(--text); }
    .adm-editor__btn--small { font-size: 12px; }
    .adm-editor__btn--text { font-size: 13px; text-decoration: underline; }
    .adm-editor__sep { width: 1px; height: 20px; margin: 0 4px; background: var(--border-decor); }
    .adm-editor__spacer { flex: 1; }
    .adm-editor__link { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: var(--space-2); border: 1px solid var(--border-control); border-bottom: 0; background: var(--surface-alt); }
    .adm-editor__link input { flex: 1 1 240px; min-height: 36px; }
    .adm-editor__error { flex-basis: 100%; margin: 0; font-size: var(--fs-caption); color: var(--color-error, #a0281e); }
  `,
})
export class TextEditor implements ControlValueAccessor, OnDestroy {
  readonly inline = input(false);
  /** Linhas visíveis (altura mínima). */
  readonly rows = input(5);
  /** Uso sem formulário: valor e mudança. */
  readonly text = input<string | null | undefined>(undefined);
  readonly textChange = output<string>();

  /** Nome para leitores de tela quando não está dentro de ui-form-field. */
  readonly ariaLabel = input<string | null>(null);

  private readonly field = inject(UiFormField, { optional: true });
  protected readonly uid = `adm-editor-${nextId++}`;
  protected readonly label = computed(() => this.ariaLabel() ?? this.field?.label() ?? 'texto');

  private readonly host = viewChild.required<ElementRef<HTMLElement>>('host');
  private readonly linkInput = viewChild<ElementRef<HTMLInputElement>>('linkInput');
  private editor: Editor | null = null;
  /** Muda a cada transação, para a barra refletir negrito/itálico ativos. */
  private readonly tick = signal(0);
  protected readonly disabled = signal(false);
  protected readonly linkOpen = signal(false);
  protected readonly linkValue = signal('');
  protected readonly linkError = signal('');

  private value = '';
  private onChange: (v: string) => void = () => {};
  private onTouched: () => void = () => {};

  constructor() {
    afterNextRender(() => this.create());
    // Uso sem formulário: o valor de fora manda (ex.: trocar de idioma)
    effect(() => {
      const t = this.text();
      if (t !== undefined) untracked(() => this.writeValue(t));
    });
  }

  private create(): void {
    const inline = this.inline();
    const extensions = [
      StarterKit.configure({
        heading: inline ? false : { levels: [2, 3] },
        bulletList: inline ? false : undefined,
        orderedList: inline ? false : undefined,
        listItem: inline ? false : undefined,
        listKeymap: inline ? false : undefined,
        blockquote: inline ? false : undefined,
        link: inline ? false : { openOnClick: false, autolink: true, linkOnPaste: true, protocols: ['mailto'], HTMLAttributes: { rel: 'noopener noreferrer', target: null } },
        code: false,
        codeBlock: false,
        horizontalRule: false,
        strike: false,
        underline: false,
      }),
      ...(inline
        ? [
            // Enter quebra a linha em vez de abrir parágrafo (o campo curto é um parágrafo só)
            Extension.create({
              name: 'enterQuebraLinha',
              addKeyboardShortcuts: () => ({ Enter: ({ editor }) => editor.commands.setHardBreak() }),
            }),
          ]
        : [
            Extension.create({
              name: 'atalhoLink',
              addKeyboardShortcuts: () => ({ 'Mod-k': () => { this.openLink(); return true; } }),
            }),
          ]),
    ];

    const initial = this.text() ?? this.value;
    this.value = initial ?? '';
    this.editor = new Editor({
      element: this.host().nativeElement,
      extensions,
      content: markdownToDoc(this.value, inline),
      editable: !this.disabled(),
      editorProps: {
        attributes: {
          class: 'ui-input adm-editor__content',
          role: 'textbox',
          'aria-multiline': 'true',
          'aria-label': this.label(),
          ...(this.field?.describedBy() ? { 'aria-describedby': this.field.describedBy()! } : {}),
          style: `min-height: ${Math.max(2, this.rows()) * 1.6 + 1.5}em`,
        },
      },
      onUpdate: ({ editor }) => {
        const md = docToMarkdown(editor.getJSON(), this.inline());
        if (md === this.value) return;
        this.value = md;
        this.onChange(md);
        this.textChange.emit(md);
      },
      onTransaction: () => this.tick.update((n) => n + 1),
      onBlur: () => this.onTouched(),
    });
  }

  ngOnDestroy(): void {
    this.editor?.destroy();
  }

  // ---- ControlValueAccessor ----
  writeValue(value: string | null): void {
    const v = value ?? '';
    if (v === this.value && this.editor) return;
    this.value = v;
    this.editor?.commands.setContent(markdownToDoc(v, this.inline()), { emitUpdate: false });
  }
  registerOnChange(fn: (v: string) => void): void { this.onChange = fn; }
  registerOnTouched(fn: () => void): void { this.onTouched = fn; }
  setDisabledState(disabled: boolean): void {
    this.disabled.set(disabled);
    this.editor?.setEditable(!disabled);
  }

  // ---- barra ----
  /** Botão da barra não tira o foco do texto (a seleção continua lá). */
  protected keepFocus(e: MouseEvent): void {
    if ((e.target as HTMLElement).closest('button')) e.preventDefault();
  }

  protected is(what: string): boolean {
    this.tick();
    const ed = this.editor;
    if (!ed) return false;
    if (what === 'h2') return ed.isActive('heading', { level: 2 });
    if (what === 'h3') return ed.isActive('heading', { level: 3 });
    return ed.isActive(what);
  }

  protected can(what: 'undo' | 'redo'): boolean {
    this.tick();
    return !!this.editor && !this.disabled() && (what === 'undo' ? this.editor.can().undo() : this.editor.can().redo());
  }

  protected run(what: string): void {
    const c = this.editor?.chain().focus();
    if (!c) return;
    switch (what) {
      case 'bold': c.toggleBold().run(); break;
      case 'italic': c.toggleItalic().run(); break;
      case 'h2': c.toggleHeading({ level: 2 }).run(); break;
      case 'h3': c.toggleHeading({ level: 3 }).run(); break;
      case 'bulletList': c.toggleBulletList().run(); break;
      case 'orderedList': c.toggleOrderedList().run(); break;
      case 'blockquote': c.toggleBlockquote().run(); break;
      case 'undo': c.undo().run(); break;
      case 'redo': c.redo().run(); break;
    }
  }

  // ---- link ----
  protected openLink(): void {
    if (!this.editor || this.inline()) return;
    const current = this.editor.getAttributes('link')['href'] as string | undefined;
    this.linkValue.set(current ?? '');
    this.linkError.set('');
    this.linkOpen.set(true);
    setTimeout(() => this.linkInput()?.nativeElement.focus());
  }

  protected closeLink(): void {
    this.linkOpen.set(false);
    this.editor?.commands.focus();
  }

  protected applyLink(): void {
    const ed = this.editor;
    if (!ed) return;
    let href = this.linkValue().trim();
    if (!href) { this.removeLink(); return; }
    // "www.site.com" ou "site.com.br" → https://…; "fulano@x.com" → mailto:
    if (/^[^\s@/]+@[^\s@/]+\.[^\s@/]+$/.test(href)) href = `mailto:${href}`;
    else if (!/^(https?:|mailto:|\/|#)/i.test(href) && /^[\w-]+(\.[\w-]+)+/.test(href)) href = `https://${href}`;
    if (!LINK_URL.test(href)) {
      this.linkError.set('Endereço inválido. Use um endereço da web (https://…), um e-mail ou um caminho do site (/pt/contato).');
      return;
    }
    const chain = ed.chain().focus().extendMarkRange('link');
    if (ed.state.selection.empty && !ed.isActive('link')) {
      // Sem texto selecionado: o próprio endereço vira o texto do link
      chain.insertContent({ type: 'text', text: href.replace(/^mailto:/, ''), marks: [{ type: 'link', attrs: { href } }] }).run();
    } else {
      chain.setLink({ href }).run();
    }
    this.linkOpen.set(false);
  }

  protected removeLink(): void {
    this.editor?.chain().focus().extendMarkRange('link').unsetLink().run();
    this.linkOpen.set(false);
  }
}
