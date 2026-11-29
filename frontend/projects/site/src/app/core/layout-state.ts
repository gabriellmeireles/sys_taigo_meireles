import { Injectable, signal } from '@angular/core';

/** Estado visual compartilhado entre páginas e o layout. */
@Injectable({ providedIn: 'root' })
export class LayoutState {
  /** Cabeçalho transparente sobre a obra em destaque (Início com imagem escura). */
  readonly headerOverlay = signal(false);
}
