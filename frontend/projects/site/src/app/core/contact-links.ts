import { Injectable, computed, inject } from '@angular/core';
import { ToastService } from '@tm/ui';
import { environment } from '../../environments/environment';
import type { ArtworkCardData } from './api/models';
import { I18n } from './i18n';
import { SiteConfig } from './site-config';

/**
 * Links diretos de contato (docs/02 §3.5):
 *  - WhatsApp: https://wa.me/{número}?text={mensagem}, com {titulo}, {ano} e {url};
 *  - Instagram: https://ig.me/m/{usuário} (DM). O Instagram não aceita texto pronto,
 *    então a referência da obra é copiada para colar na conversa (P-10).
 */
@Injectable({ providedIn: 'root' })
export class ContactLinks {
  private readonly config = inject(SiteConfig);
  private readonly i18n = inject(I18n);
  private readonly toasts = inject(ToastService);

  readonly channels = computed(() => this.config.data().contact);

  whatsapp(artwork?: Pick<ArtworkCardData, 'title' | 'year' | 'path'> | null): string | null {
    const c = this.channels();
    if (!c.whatsapp_number) return null;
    const messages = c.messages?.[this.i18n.locale()];
    const template = artwork ? messages?.whatsapp_artwork_message : messages?.whatsapp_general_message;
    const text = template ? this.fill(template, artwork) : '';
    return `https://wa.me/${c.whatsapp_number}${text ? `?text=${encodeURIComponent(text)}` : ''}`;
  }

  instagram(): string | null {
    const user = this.channels().instagram_username;
    return user ? `https://ig.me/m/${encodeURIComponent(user)}` : null;
  }

  instagramProfile(): string | null {
    return this.channels().instagram_url;
  }

  email(artwork?: Pick<ArtworkCardData, 'title' | 'year' | 'path'> | null): string | null {
    const address = this.channels().public_email;
    if (!address) return null;
    return artwork ? `mailto:${address}?subject=${encodeURIComponent(`${artwork.title} (${artwork.year})`)}` : `mailto:${address}`;
  }

  /** Antes de abrir a DM: copia a referência da obra e avisa. Não impede a navegação. */
  copyInstagramReference(artwork: Pick<ArtworkCardData, 'title' | 'year' | 'path'>): void {
    const template = this.channels().messages?.[this.i18n.locale()]?.instagram_copy_text ?? '{titulo} ({ano}) {url}';
    const text = this.fill(template, artwork);
    navigator.clipboard?.writeText(text).then(
      () => this.toasts.show(this.i18n.t('contact.copied'), 'info'),
      () => undefined,
    );
  }

  private fill(template: string, artwork?: Pick<ArtworkCardData, 'title' | 'year' | 'path'> | null): string {
    if (!artwork) return template;
    return template
      .replaceAll('{titulo}', artwork.title)
      .replaceAll('{ano}', String(artwork.year))
      .replaceAll('{url}', `${environment.siteUrl}${artwork.path}`);
  }
}
