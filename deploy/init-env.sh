#!/usr/bin/env bash
# Gera deploy/.env e backend/.env de produção (uma vez, no servidor, como deploy).
#   bash deploy/init-env.sh taigomeireles.com voce@exemplo.com
# Senhas do banco e APP_KEY são geradas aqui e ficam só no servidor. Depois, preencha à mão
# MAIL_USERNAME e MAIL_PASSWORD (Brevo) em backend/.env.
set -euo pipefail
cd "$(dirname "$0")/.."

domain="${1:-}"; acme="${2:-}"
[ -n "$domain" ] && [ -n "$acme" ] || { echo "Uso: bash deploy/init-env.sh <dominio> <email-para-o-lets-encrypt>"; exit 1; }
for f in deploy/.env backend/.env; do
  [ -f "$f" ] && { echo "$f já existe — nada foi alterado. Apague-o se quiser gerar de novo."; exit 1; }
done

# Lê um bloco finito de bytes aleatórios (com pipefail, "tr </dev/urandom | head" daria SIGPIPE)
rand() { head -c 512 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9' | cut -c1-"$1"; }
db_pass="$(rand 32)"; root_pass="$(rand 32)"
app_key="base64:$(head -c 32 /dev/urandom | base64)"

sed -e "s/^SITE_DOMAIN=.*/SITE_DOMAIN=${domain}/" \
    -e "s/^ACME_EMAIL=.*/ACME_EMAIL=${acme}/" \
    -e "s/^DB_PASSWORD=.*/DB_PASSWORD=${db_pass}/" \
    -e "s/^DB_ROOT_PASSWORD=.*/DB_ROOT_PASSWORD=${root_pass}/" \
    -e "s/^APP_UID=.*/APP_UID=$(id -u)/" -e "s/^APP_GID=.*/APP_GID=$(id -g)/" \
    deploy/.env.example > deploy/.env

sed -e "s/__DOMINIO__/${domain}/g" \
    -e "s/__DB_DATABASE__/taigo/" -e "s/__DB_USERNAME__/taigo/" \
    -e "s/__DB_PASSWORD__/${db_pass}/" \
    -e "s#__APP_KEY__#${app_key}#" \
    deploy/backend.env.example > backend/.env

chmod 600 deploy/.env backend/.env
echo "Criados deploy/.env e backend/.env (só o usuário $(whoami) lê)."
echo "Falta: MAIL_USERNAME e MAIL_PASSWORD (Brevo) em backend/.env. Depois: bash deploy/deploy.sh"
