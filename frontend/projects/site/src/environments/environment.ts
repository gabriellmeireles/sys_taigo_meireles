// Ambiente do site público (docs/05-arquitetura.md §6.12).
export const environment = {
  apiBaseUrl: 'http://localhost:8000',
  siteUrl: 'http://localhost:4200',
  /** Navegador sem PT/EN/ES → inglês (S-01). */
  defaultLocale: 'en' as const,
};
