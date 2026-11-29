import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { API_BASE_URL } from './api-config';
import { Locale } from './models';

export type MailStatus = 'pending' | 'sent' | 'failed' | 'disabled';

export interface MessageSummary {
  id: number;
  name: string;
  email: string;
  excerpt: string;
  artwork_title: string | null;
  locale: Locale;
  is_read: boolean;
  has_mail_problem: boolean;
  created_at: string;
}

export interface MessageDetail extends MessageSummary {
  phone: string | null;
  message: string;
  artwork: { id: number; title: string; year: number; site_url: string | null } | null;
  source_path: string | null;
  read_at: string | null;
  notification_status: MailStatus;
  auto_reply_status: MailStatus;
  last_mail_error: string | null;
}

export interface MessagePage {
  data: MessageSummary[];
  meta: { current_page: number; last_page: number; total: number };
}

export type ContactMessageField = 'whatsapp_general_message' | 'whatsapp_artwork_message' | 'instagram_copy_text';

export interface ContactSettings {
  recipient_email: string;
  whatsapp_number: string | null;
  instagram_username: string | null;
  instagram_url: string | null;
  public_email: string | null;
  public_phone: string | null;
  studio_city: string | null;
  messages: Record<Locale, Record<ContactMessageField, string | null>>;
}

export interface AutoReply {
  is_enabled: boolean;
  subject: string;
  body: string;
  updated_at: string | null;
}

export interface AutoReplies {
  variables: string[];
  templates: Record<Locale, AutoReply>;
}

/** Caixa de entrada e configurações de contato (/api/v1/admin/messages, /settings/...). */
@Injectable({ providedIn: 'root' })
export class ContactApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  /** Contador de não lidas para o menu ("Mensagens (3)"). */
  readonly unread = signal(0);

  private url(path: string): string {
    return `${this.base}/api/v1/admin/${path}`;
  }

  messages(filters: { status?: string; q?: string; page?: number }): Observable<MessagePage> {
    const params: Record<string, string> = {};
    if (filters.status && filters.status !== 'all') params['status'] = filters.status;
    if (filters.q) params['q'] = filters.q;
    if (filters.page && filters.page > 1) params['page'] = String(filters.page);
    return this.http.get<MessagePage>(this.url('messages'), { params });
  }

  refreshUnread(): void {
    this.http.get<{ data: { unread: number } }>(this.url('messages/unread-count'))
      .subscribe({ next: (r) => this.unread.set(r.data.unread), error: () => undefined });
  }

  /** Abrir marca como lida (no servidor) — o contador é atualizado em seguida. */
  message(id: number): Observable<MessageDetail> {
    return this.http.get<{ data: MessageDetail }>(this.url(`messages/${id}`))
      .pipe(map((r) => r.data), tap(() => this.refreshUnread()));
  }

  setRead(id: number, isRead: boolean): Observable<MessageDetail> {
    return this.http.patch<{ data: MessageDetail }>(this.url(`messages/${id}`), { is_read: isRead })
      .pipe(map((r) => r.data), tap(() => this.refreshUnread()));
  }

  bulk(ids: number[], action: 'read' | 'unread' | 'delete'): Observable<number> {
    return this.http.patch<{ data: { affected: number } }>(this.url('messages/bulk'), { ids, action })
      .pipe(map((r) => r.data.affected), tap(() => this.refreshUnread()));
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(this.url(`messages/${id}`)).pipe(tap(() => this.refreshUnread()));
  }

  resend(id: number): Observable<MessageDetail> {
    return this.http.post<{ data: MessageDetail }>(this.url(`messages/${id}/resend`), {}).pipe(map((r) => r.data));
  }

  contactSettings(): Observable<ContactSettings> {
    return this.http.get<{ data: ContactSettings }>(this.url('settings/contact')).pipe(map((r) => r.data));
  }

  saveContactSettings(data: ContactSettings): Observable<ContactSettings> {
    return this.http.put<{ data: ContactSettings }>(this.url('settings/contact'), data).pipe(map((r) => r.data));
  }

  testContactEmail(): Observable<string> {
    return this.http.post<{ data: { sent_to: string } }>(this.url('settings/contact/test-email'), {}).pipe(map((r) => r.data.sent_to));
  }

  autoReplies(): Observable<AutoReplies> {
    return this.http.get<{ data: AutoReplies }>(this.url('settings/auto-replies')).pipe(map((r) => r.data));
  }

  saveAutoReply(locale: Locale, data: Omit<AutoReply, 'updated_at'>): Observable<AutoReplies> {
    return this.http.put<{ data: AutoReplies }>(this.url(`settings/auto-replies/${locale}`), data).pipe(map((r) => r.data));
  }

  testAutoReply(locale: Locale): Observable<string> {
    return this.http.post<{ data: { sent_to: string } }>(this.url(`settings/auto-replies/${locale}/test`), {}).pipe(map((r) => r.data.sent_to));
  }
}
