import { Injectable, computed, inject, signal } from '@angular/core';
import { firstValueFrom, timeout } from 'rxjs';
import type { SiteLocale } from '@tm/ui';
import { PublicApi } from './api/public-api';
import { detectLocale } from './i18n';

const PREVIEW_KEY = 'tm.preview';

/**
 * Modo manutenção (Ajustes → Manutenção no painel). Consultado uma vez ao abrir o site.
 * O administrador vê o site normal abrindo o endereço de pré-visualização do painel
 * (?preview=…): o código fica guardado neste navegador.
 */
@Injectable({ providedIn: 'root' })
export class Maintenance {
  private readonly api = inject(PublicApi);
  private readonly messages = signal<Record<SiteLocale, string> | null>(null);
  readonly active = computed(() => this.messages() !== null);

  async load(): Promise<void> {
    try {
      const state = await firstValueFrom(this.api.maintenance(this.previewToken()).pipe(timeout(5000)));
      this.messages.set(state.enabled ? state.messages : null);
    } catch {
      // Sem resposta: segue com o site (a tela de erro normal cuida do resto)
      this.messages.set(null);
    }
  }

  /** Idioma da página: o prefixo da URL (/pt, /en, /es) ou, na raiz, o do navegador. */
  locale(): SiteLocale {
    const prefix = typeof location !== 'undefined' ? location.pathname.split('/')[1] : '';
    if (prefix === 'pt') return 'pt-BR';
    if (prefix === 'en' || prefix === 'es') return prefix;
    return detectLocale();
  }

  message(locale: SiteLocale): string {
    return this.messages()?.[locale] ?? '';
  }

  private previewToken(): string | null {
    if (typeof location === 'undefined') return null;
    const url = new URL(location.href);
    const fromUrl = url.searchParams.get('preview');
    try {
      if (fromUrl) {
        localStorage.setItem(PREVIEW_KEY, fromUrl);
        // Tira o código da barra de endereço (não vai parar em links copiados)
        url.searchParams.delete('preview');
        history.replaceState(history.state, '', url.pathname + url.search + url.hash);
      }
      return fromUrl ?? localStorage.getItem(PREVIEW_KEY);
    } catch {
      return fromUrl;
    }
  }
}
