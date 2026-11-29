import type { SiteLocale } from '@tm/ui';

/** "2026-03-12" → Date ao meio-dia (evita trocar de dia por fuso). */
export function parseDate(iso: string): Date {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d, 12);
}

/** "12 de mar. de 2026" / "Mar 12, 2026" / "12 mar 2026", no idioma. */
export function formatDate(iso: string, locale: SiteLocale): string {
  return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' }).format(parseDate(iso));
}

/** Intervalo compacto: "12 mar. – 30 abr. 2026" (um dia só quando não há fim). */
export function formatRange(start: string, end: string | null, locale: SiteLocale): string {
  const fmt = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' });
  if (!end || end === start) return fmt.format(parseDate(start));
  return fmt.formatRange(parseDate(start), parseDate(end));
}

export function yearOf(iso: string | null): string {
  return iso ? iso.slice(0, 4) : '';
}

/** Tamanho de arquivo legível: "2,4 MB". */
export function formatSize(bytes: number, locale: SiteLocale): string {
  const mb = bytes / 1024 / 1024;
  const n = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 });
  return mb >= 1 ? `${n.format(mb)} MB` : `${n.format(Math.max(1, Math.round(bytes / 1024)))} KB`;
}
