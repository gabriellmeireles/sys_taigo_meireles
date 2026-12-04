#!/usr/bin/env bash
# Ativa o Portainer em https://servidor.<domínio> (no servidor, como deploy, uma vez).
#   bash deploy/portainer/ativar.sh
# Antes: registro DNS A/AAAA "servidor" apontando para o servidor (deploy/README.md, passo 3).
#
# Gera uma senha forte, mostrada só uma vez neste terminal: guarde-a no seu gerenciador de
# senhas. Ela vale para as duas portas: a do Caddy (janela do navegador) e o login do Portainer
# (usuário "admin" nas duas).
set -euo pipefail
cd "$(dirname "$0")/../.."

C=(docker compose -f deploy/compose.yml --env-file deploy/.env)
[ -f deploy/.env ] || { echo "Rode antes a primeira publicação (deploy/init-env.sh e deploy/deploy.sh)."; exit 1; }
domain="$(grep -E '^SITE_DOMAIN=' deploy/.env | cut -d= -f2)"
pw_file=deploy/portainer/admin-password
site_file=deploy/caddy/sites/_portainer.caddy

if [ -f "$pw_file" ]; then
  echo "O Portainer já foi ativado ($pw_file existe)."
  echo "Para subir de novo: docker compose -f deploy/portainer/compose.yml up -d"
  exit 1
fi

"${C[@]}" ps --status running caddy | grep -q caddy || { echo "O Caddy não está rodando. Rode antes: bash deploy/deploy.sh"; exit 1; }

pw="$(head -c 512 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9' | cut -c1-24)"
umask 077
printf '%s' "$pw" > "$pw_file"
hash="$("${C[@]}" exec -T caddy caddy hash-password --plaintext "$pw")"

cat > "$site_file" <<EOF
# Portainer (criado por deploy/portainer/ativar.sh). Primeira senha: a do Caddy.
servidor.${domain} {
	basic_auth {
		admin ${hash}
	}
	reverse_proxy portainer:9000
}
EOF
chmod 644 "$site_file"

docker compose -f deploy/portainer/compose.yml up -d
"${C[@]}" exec caddy caddy reload --config /etc/caddy/Caddyfile

cat <<EOF

Portainer ativo em https://servidor.${domain}
  usuário: admin
  senha:   ${pw}

Guarde a senha agora (ela não será mostrada de novo). Ela vale para a janela de senha do
navegador e para o login do Portainer.
EOF
