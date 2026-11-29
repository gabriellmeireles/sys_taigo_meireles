import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router, RouterLink } from '@angular/router';
import { Observable, Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { ToastService, UiButton, UiConfirmDialog, UiSkeleton, UiState } from '@tm/ui';
import { ContactApi, MailStatus, MessageDetail, MessageSummary } from '../../core/api/contact.api';
import { errorMessage } from '../../core/api/errors';
import { LOCALE_LABELS } from '../../core/api/models';

type StatusFilter = 'all' | 'unread' | 'read';

const MAIL_LABELS: Record<MailStatus, string> = {
  pending: 'na fila',
  sent: 'enviada ✓',
  failed: 'falhou',
  disabled: 'desligada para este idioma',
};

/**
 * Tela 4.4 — Mensagens. Lista + leitura lado a lado (desktop); lista → detalhe (celular).
 * Abrir marca como lida. Respostas são feitas fora do sistema (e-mail/WhatsApp do ateliê, S-11).
 */
@Component({
  selector: 'adm-messages-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, UiButton, UiConfirmDialog, UiSkeleton, UiState],
  templateUrl: './messages-page.html',
  styleUrl: './messages-page.scss',
})
export class MessagesPage {
  private readonly api = inject(ContactApi);
  private readonly toasts = inject(ToastService);
  private readonly router = inject(Router);

  /** Parâmetro de rota /mensagens/:id. */
  readonly id = input<string | undefined>();
  protected readonly selectedId = computed(() => (this.id() ? Number(this.id()) : null));

  protected readonly status = signal<StatusFilter>('all');
  protected readonly q = signal('');
  protected readonly page = signal(1);
  protected readonly list = signal<MessageSummary[] | null>(null);
  protected readonly meta = signal<{ current_page: number; last_page: number; total: number } | null>(null);
  protected readonly listError = signal<string | null>(null);
  protected readonly detail = signal<MessageDetail | null>(null);
  protected readonly detailError = signal<string | null>(null);
  protected readonly checked = signal<Set<number>>(new Set());
  protected readonly working = signal(false);
  protected readonly confirm = signal<{ ids: number[]; text: string } | null>(null);

  protected readonly filters: { value: StatusFilter; label: string }[] = [
    { value: 'all', label: 'Todas' },
    { value: 'unread', label: 'Não lidas' },
    { value: 'read', label: 'Lidas' },
  ];
  protected readonly localeLabels = LOCALE_LABELS;
  protected readonly mailLabels = MAIL_LABELS;
  protected readonly allChecked = computed(() => {
    const l = this.list();
    return !!l?.length && l.every((m) => this.checked().has(m.id));
  });

  private readonly search$ = new Subject<string>();

  constructor() {
    this.search$.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((q) => {
      this.q.set(q);
      this.page.set(1);
    });

    effect(() => {
      const filters = { status: this.status(), q: this.q(), page: this.page() };
      untracked(() => this.loadList(filters));
    });

    effect(() => {
      const id = this.selectedId();
      untracked(() => (id ? this.loadDetail(id) : this.detail.set(null)));
    });
  }

  protected onSearch(value: string): void {
    this.search$.next(value.trim());
  }

  protected setStatus(value: StatusFilter): void {
    this.status.set(value);
    this.page.set(1);
  }

  protected toggle(id: number): void {
    this.checked.update((s) => {
      const next = new Set(s);
      if (next.has(id)) next.delete(id); else next.add(id);
      return next;
    });
  }

  protected toggleAll(): void {
    const l = this.list() ?? [];
    this.checked.set(this.allChecked() ? new Set() : new Set(l.map((m) => m.id)));
  }

  protected bulk(action: 'read' | 'unread'): void {
    const ids = [...this.checked()];
    this.working.set(true);
    this.api.bulk(ids, action).subscribe({
      next: () => {
        this.working.set(false);
        this.checked.set(new Set());
        this.toasts.show(action === 'read' ? 'Marcadas como lidas.' : 'Marcadas como não lidas.');
        this.reloadList();
      },
      error: (e) => {
        this.working.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected askDelete(ids: number[]): void {
    const text = ids.length === 1
      ? 'A mensagem será excluída definitivamente. Esta ação não pode ser desfeita.'
      : `${ids.length} mensagens serão excluídas definitivamente. Esta ação não pode ser desfeita.`;
    this.confirm.set({ ids, text });
  }

  protected confirmDelete(): void {
    const c = this.confirm();
    if (!c) return;
    this.working.set(true);
    const done = () => {
      this.working.set(false);
      this.confirm.set(null);
      this.checked.set(new Set());
      this.toasts.show(c.ids.length === 1 ? 'Mensagem excluída.' : 'Mensagens excluídas.');
      if (this.selectedId() && c.ids.includes(this.selectedId()!)) void this.router.navigate(['/mensagens']);
      this.reloadList();
    };
    const fail = (e: unknown) => {
      this.working.set(false);
      this.toasts.show(errorMessage(e), 'error');
    };
    const request: Observable<unknown> = c.ids.length === 1 ? this.api.delete(c.ids[0]) : this.api.bulk(c.ids, 'delete');
    request.subscribe({ next: done, error: fail });
  }

  protected markUnread(m: MessageDetail): void {
    this.api.setRead(m.id, false).subscribe({
      next: () => {
        this.toasts.show('Marcada como não lida.');
        void this.router.navigate(['/mensagens']);
        this.reloadList();
      },
      error: (e) => this.toasts.show(errorMessage(e), 'error'),
    });
  }

  protected resend(m: MessageDetail): void {
    this.working.set(true);
    this.api.resend(m.id).subscribe({
      next: (d) => {
        this.working.set(false);
        this.detail.set(d);
        this.toasts.show('Reenvio solicitado.');
        this.reloadList();
      },
      error: (e) => {
        this.working.set(false);
        this.toasts.show(errorMessage(e), 'error');
      },
    });
  }

  protected replyMail(m: MessageDetail): string {
    const subject = m.artwork ? `Re: ${m.artwork.title}` : 'Re: sua mensagem pelo site';
    return `mailto:${m.email}?subject=${encodeURIComponent(subject)}`;
  }

  /** WhatsApp só quando o telefone parece completo (com DDI); o número fica como foi digitado. */
  protected whatsapp(m: MessageDetail): string | null {
    const digits = (m.phone ?? '').replace(/\D+/g, '');
    return digits.length >= 10 ? `https://wa.me/${digits}` : null;
  }

  protected when(iso: string, full = false): string {
    const d = new Date(iso);
    const today = new Date();
    const sameDay = d.toDateString() === today.toDateString();
    if (!full && sameDay) return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    return d.toLocaleString('pt-BR', full
      ? { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }
      : { day: '2-digit', month: '2-digit', year: '2-digit' });
  }

  protected goPage(delta: number): void {
    this.page.update((p) => Math.max(1, p + delta));
  }

  protected reloadList(): void {
    this.loadList({ status: this.status(), q: this.q(), page: this.page() });
  }

  private loadList(filters: { status: StatusFilter; q: string; page: number }): void {
    this.listError.set(null);
    this.api.messages(filters).subscribe({
      next: (r) => {
        this.list.set(r.data);
        this.meta.set(r.meta);
      },
      error: (e) => this.listError.set(errorMessage(e, 'Não foi possível carregar as mensagens.')),
    });
  }

  private loadDetail(id: number): void {
    this.detailError.set(null);
    this.detail.set(null);
    this.api.message(id).subscribe({
      next: (d) => {
        this.detail.set(d);
        // Reflete "lida" na lista sem recarregar tudo
        this.list.update((l) => l?.map((m) => (m.id === id ? { ...m, is_read: true } : m)) ?? l);
      },
      error: (e) => this.detailError.set(errorMessage(e, 'Mensagem não encontrada.')),
    });
  }
}
