import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { API_BASE_URL } from './api-config';

export interface AdminAccount {
  id: number;
  name: string;
  email: string;
  status: 'active' | 'invited' | 'inactive';
  is_active: boolean;
  is_current: boolean;
  last_login_at: string | null;
  created_at: string | null;
}

/** Administradores (tela 4.20). As regras (não desativar a si mesmo nem o último ativo) ficam na API. */
@Injectable({ providedIn: 'root' })
export class AdminsApi {
  private readonly http = inject(HttpClient);
  private readonly base = inject(API_BASE_URL);

  private url(path = ''): string {
    return `${this.base}/api/v1/admin/admins${path}`;
  }

  list(): Observable<AdminAccount[]> {
    return this.http.get<{ data: AdminAccount[] }>(this.url()).pipe(map((r) => r.data));
  }

  invite(name: string, email: string): Observable<AdminAccount> {
    return this.http.post<{ data: AdminAccount }>(this.url(), { name, email }).pipe(map((r) => r.data));
  }

  update(id: number, changes: { name?: string; email?: string; is_active?: boolean }): Observable<AdminAccount> {
    return this.http.patch<{ data: AdminAccount }>(this.url(`/${id}`), changes).pipe(map((r) => r.data));
  }

  resendInvite(id: number): Observable<void> {
    return this.http.post<void>(this.url(`/${id}/resend-invite`), {});
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(this.url(`/${id}`));
  }
}
