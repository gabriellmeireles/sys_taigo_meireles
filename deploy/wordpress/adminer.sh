#!/usr/bin/env bash
# Abre o Adminer (gerenciador do banco, parecido com o phpMyAdmin) para um site WordPress,
# só enquanto este comando estiver rodando e só pelo túnel SSH (nunca aberto na internet).
#   bash deploy/wordpress/adminer.sh <nome>
set -euo pipefail
name="${1:-}"
dir="${WP_SITES_DIR:-/srv/sites}/${name}"
[ -n "$name" ] && [ -f "${dir}/.env" ] || { echo "Uso: bash deploy/wordpress/adminer.sh <nome>  (sites: $(ls "${WP_SITES_DIR:-/srv/sites}" 2>/dev/null | tr '\n' ' '))"; exit 1; }
port="${ADMINER_PORT:-8081}"

cat <<EOF
Adminer do site "${name}" em 127.0.0.1:${port} do servidor.

No seu computador, em outro terminal:
  ssh -N -L ${port}:127.0.0.1:${port} deploy@<IP-do-servidor>
e abra http://localhost:${port}
  Servidor: db   ·   Usuário: wordpress   ·   Banco: wordpress
  Senha: linha DB_PASSWORD de ${dir}/.env

Ctrl+C aqui fecha o Adminer.
EOF
exec docker run --rm --name "adminer-${name}" --network "wp-${name}_internal" \
  -e ADMINER_DEFAULT_SERVER=db -p "127.0.0.1:${port}:8080" adminer:latest
