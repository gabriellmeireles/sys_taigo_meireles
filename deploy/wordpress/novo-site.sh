#!/usr/bin/env bash
# Cria um site WordPress no servidor (como deploy), já instalado e com HTTPS.
#   bash deploy/wordpress/novo-site.sh <nome> <domínio> <e-mail-do-administrador> ["Título"]
#   ex.: bash deploy/wordpress/novo-site.sh loja minhaloja.com.br voce@exemplo.com "Minha Loja"
#
# Antes: DNS A/AAAA de <domínio> e www.<domínio> apontando para o servidor.
# Faz: pasta /srv/sites/<nome> (compose, .env com senhas aleatórias, php.ini), sobe WordPress +
# MariaDB, instala o WordPress pelo WP-CLI (sem a tela de instalação aberta na internet), liga as
# atualizações automáticas de plugins e temas e cria o endereço no Caddy (www → domínio).
# A senha do administrador do WordPress aparece uma vez no final.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
taigo="$(cd "$here/../.." && pwd)"
sites_dir="${WP_SITES_DIR:-/srv/sites}"

name="${1:-}"; domain="${2:-}"; email="${3:-}"; title="${4:-${2:-}}"
if [ -z "$name" ] || [ -z "$domain" ] || [ -z "$email" ]; then
  sed -n '2,4p' "$0" | sed 's/^# \{0,1\}//'; exit 1
fi
[[ "$name" =~ ^[a-z0-9][a-z0-9-]{0,30}$ ]] || { echo "Nome inválido: use letras minúsculas, números e hífen (ex.: loja)."; exit 1; }
[[ "$domain" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "Domínio inválido: $domain (sem https:// e sem www)."; exit 1; }
domain="${domain#www.}"

dir="${sites_dir}/${name}"
caddy_file="${taigo}/deploy/caddy/sites/${name}.caddy"
C=(docker compose -f "${taigo}/deploy/compose.yml" --env-file "${taigo}/deploy/.env")

[ -e "$dir" ] && { echo "Já existe: $dir"; exit 1; }
[ -e "$caddy_file" ] && { echo "Já existe: $caddy_file"; exit 1; }
[ -d "$sites_dir" ] && [ -w "$sites_dir" ] || { echo "A pasta $sites_dir não existe ou não é do usuário $(whoami) (o server-setup.sh a cria)."; exit 1; }
"${C[@]}" ps --status running caddy | grep -q caddy || { echo "O Caddy não está rodando (bash deploy/deploy.sh)."; exit 1; }

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
rand() { head -c 512 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9' | cut -c1-"$1"; }

step "Pasta ${dir}"
mkdir -p "${dir}/html"
cp "${here}/compose.yml" "${here}/php.ini" "$dir/"
umask 077
cat > "${dir}/.env" <<EOF
# Site WordPress "${name}" (${domain}). Senhas geradas por novo-site.sh: não versionar.
COMPOSE_PROJECT_NAME=wp-${name}
WP_NAME=${name}
WP_DOMAIN=${domain}
APP_UID=$(id -u)
APP_GID=$(id -g)
DB_PASSWORD=$(rand 32)
DB_ROOT_PASSWORD=$(rand 32)
EOF
umask 022
cd "$dir"

step "WordPress e banco"
docker compose up -d
for _ in $(seq 1 90); do
  [ -f html/wp-config.php ] && break
  sleep 2
done
[ -f html/wp-config.php ] || { echo "O WordPress não terminou de iniciar. Veja: cd $dir && docker compose logs"; exit 1; }

step "Instalação (WP-CLI)"
admin_pw="$(rand 24)"
wp() { docker compose run --rm -T cli wp "$@"; }
wp core install --url="https://${domain}" --title="$title" --admin_user=admin \
  --admin_email="$email" --admin_password="$admin_pw" --skip-email
wp option update blogdescription "" >/dev/null
wp language core install pt_BR --activate >/dev/null || echo "  ! idioma pt_BR não instalado (dá para trocar em Configurações)"
wp plugin delete hello >/dev/null 2>&1 || true
wp plugin auto-updates enable --all >/dev/null || true
wp theme auto-updates enable --all >/dev/null || true

step "Endereço no Caddy (HTTPS)"
cat > "$caddy_file" <<EOF
# WordPress "${name}" (criado por deploy/wordpress/novo-site.sh)
www.${domain} {
	redir https://${domain}{uri} permanent
}

${domain} {
	encode zstd gzip
	request_body {
		max_size 64MB
	}
	reverse_proxy wp-${name}:80 {
		header_down -Server
	}
}
EOF
"${C[@]}" exec caddy caddy reload --config /etc/caddy/Caddyfile

cat <<EOF

Pronto: https://${domain}  (painel: https://${domain}/wp-admin)
  usuário: admin
  senha:   ${admin_pw}

Guarde a senha agora (ela não será mostrada de novo). Próximos passos:
  - Plugin "WP Mail SMTP" com a conta Brevo (deploy/README.md, seção 9).
  - Arquivos por SFTP: deploy@<servidor>, pasta ${dir}/html
EOF
