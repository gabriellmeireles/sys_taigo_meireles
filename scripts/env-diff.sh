#!/usr/bin/env bash
# Mostra variáveis que existem no .env.example e faltam no .env (raiz e backend), sem exibir valores secretos.
set -uo pipefail
cd "$(dirname "$0")/.."
for pair in ".env.example:.env" "backend/.env.example:backend/.env"; do
  ex=${pair%%:*}; env=${pair##*:}
  echo "== $env"
  [ -f "$env" ] || { echo "  (não existe)"; continue; }
  comm -23 <(grep -oE '^[A-Z_]+=' "$ex" | sort -u) <(grep -oE '^[A-Z_]+=' "$env" | sort -u) | sed 's/^/  falta: /'
done
echo "== SANCTUM_STATEFUL_DOMAINS no backend/.env"
grep -E '^SANCTUM_STATEFUL_DOMAINS=' backend/.env || echo "  (ausente)"
