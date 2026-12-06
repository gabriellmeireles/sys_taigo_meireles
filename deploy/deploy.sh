#!/usr/bin/env bash
# Publica a versão atual (no servidor, como deploy, em /srv/taigo).
#   bash deploy/deploy.sh            git pull + build + migrações + reinício
#   bash deploy/deploy.sh --no-pull  usa o código como está (ex.: primeiro deploy)
set -euo pipefail
cd "$(dirname "$0")/.."

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
C=(docker compose -f deploy/compose.yml --env-file deploy/.env)

[ -f deploy/.env ] && [ -f backend/.env ] || { echo "Rode antes: bash deploy/init-env.sh <dominio> <email>"; exit 1; }
domain="$(grep -E '^SITE_DOMAIN=' deploy/.env | cut -d= -f2)"

if [ "${1:-}" != "--no-pull" ]; then
  step "Código (git pull)"
  git pull --ff-only
fi
echo "  versão: $(git log -1 --format='%h %s')"

step "Imagem do PHP"
"${C[@]}" build api

step "Site e painel (build de produção do Angular)"
"${C[@]}" run --rm --no-deps node npm ci --no-audit --no-fund
"${C[@]}" run --rm --no-deps node npx ng build site
"${C[@]}" run --rm --no-deps node npx ng build admin

step "Banco e tradução"
"${C[@]}" up -d db libretranslate

step "Dependências do backend (sem as de desenvolvimento)"
"${C[@]}" run --rm api composer install --no-dev --optimize-autoloader --no-interaction --no-progress

step "Migrações e dados iniciais"
"${C[@]}" run --rm api php artisan migrate --force
"${C[@]}" run --rm api php artisan db:seed --class=ContactSettingsSeeder --force
"${C[@]}" run --rm api php artisan storage:link --force >/dev/null 2>&1 || true
if ! "${C[@]}" run --rm api test -f storage/app/private/geoip/country.mmdb; then
  "${C[@]}" run --rm api php artisan geoip:update || echo "  ! base de países não baixada (o site funciona; país fica 'Desconhecido')"
fi

step "Caches de produção"
"${C[@]}" run --rm api php artisan optimize

step "Subindo os serviços"
"${C[@]}" up -d --remove-orphans
# OPcache não relê o código sozinho em produção: reinicia o PHP para valer a versão nova
"${C[@]}" restart api worker scheduler web

step "Conferindo"
# Tenta por até 60 s: logo após subir, o PHP ainda inicia e, na primeira vez, o Caddy ainda
# está emitindo os certificados (aí a resposta é 000).
ok=1
for url in "https://api.${domain}/up" "https://${domain}/" "https://admin.${domain}/"; do
  code=000
  for _ in $(seq 1 20); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$url" || true)"
    [ "$code" = 200 ] && break
    sleep 3
  done
  # Site em manutenção (ligada no painel) responde 503 de propósito: não é erro do deploy
  if [ "$code" = 503 ] && [ "$url" = "https://${domain}/" ] \
    && curl -s --max-time 10 "https://api.${domain}/api/v1/public/maintenance" | grep -q '"enabled":true'; then
    printf '  %-45s %s (manutenção ligada no painel)\n' "$url" "$code"
    continue
  fi
  printf '  %-45s %s\n' "$url" "$code"
  [ "$code" = 200 ] || ok=0
done
if [ "$ok" = 1 ]; then
  echo "Pronto."
else
  echo "Algum endereço não respondeu 200. Veja: docker compose -f deploy/compose.yml --env-file deploy/.env logs --tail=50 caddy web api"
  exit 1
fi
