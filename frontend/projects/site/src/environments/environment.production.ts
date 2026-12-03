// Ambiente do site em produção (build "production"; ver angular.json → fileReplacements).
// Os endereços saem do próprio domínio, então o mesmo build serve sem recompilar:
//   taigomeireles.com ou www.taigomeireles.com  →  API em api.taigomeireles.com
const root = location.hostname.replace(/^www\./, '');

export const environment = {
  apiBaseUrl: `${location.protocol}//api.${root}`,
  siteUrl: `${location.protocol}//${root}`,
  /** Navegador sem PT/EN/ES → inglês (S-01). */
  defaultLocale: 'en' as const,
};
