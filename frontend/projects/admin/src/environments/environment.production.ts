// Painel em produção (build "production"; ver angular.json → fileReplacements).
// admin.taigomeireles.com  →  API em api.taigomeireles.com, site em taigomeireles.com
const root = location.hostname.replace(/^admin\./, '');

export const environment = {
  apiBaseUrl: `${location.protocol}//api.${root}`,
  siteUrl: `${location.protocol}//${root}`,
};
