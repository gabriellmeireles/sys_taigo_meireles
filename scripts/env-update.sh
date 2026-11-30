#!/usr/bin/env bash
# Acrescenta ao .env e ao backend/.env as variáveis novas dos modelos (com o valor do modelo)
# e aplica a regra "só o painel usa sessão" (SANCTUM_STATEFUL_DOMAINS=localhost:4201).
set -uo pipefail
cd "$(dirname "$0")/.."
for pair in ".env.example:.env" "backend/.env.example:backend/.env"; do
  ex=${pair%%:*}; env=${pair##*:}
  [ -f "$env" ] || continue
  while IFS= read -r line; do
    key=${line%%=*}
    grep -qE "^${key}=" "$env" || { echo "$line" >> "$env"; echo "  $env: + $key"; }
  done < <(grep -E '^[A-Z_]+=' "$ex")
done
sed -i -E 's/^SANCTUM_STATEFUL_DOMAINS=.*/SANCTUM_STATEFUL_DOMAINS=localhost:4201/' backend/.env
grep -E '^SANCTUM_STATEFUL_DOMAINS=' backend/.env
