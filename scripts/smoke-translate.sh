#!/usr/bin/env bash
# Sobe o LibreTranslate, espera os modelos carregarem e traduz um texto de teste PT -> EN/ES.
# O LibreTranslate não é exposto no computador (só a API o alcança, pela rede do Docker):
# as chamadas saem de dentro do contêiner da API.
set -uo pipefail
cd "$(dirname "$0")/.."
docker compose up -d libretranslate api 2>&1 | tail -1

lt() { # lt <caminho> [json]  → requisição ao LibreTranslate a partir do contêiner da API
  docker compose exec -T api php -r '
    [$path, $body] = [$argv[1], $argv[2] ?? null];
    $opts = $body ? ["http" => ["method" => "POST", "header" => "Content-Type: application/json", "content" => $body, "ignore_errors" => true]] : [];
    $out = @file_get_contents("http://libretranslate:5000".$path, false, stream_context_create($opts));
    if ($out === false) exit(1);
    echo $out;' "$@"
}

echo "aguardando modelos (a primeira vez baixa os idiomas)..."
for i in $(seq 1 80); do
  lt /languages >/dev/null 2>&1 && break
  sleep 10
done
lt /languages | grep -o '"code":"[a-z-]*"' | tr '\n' ' '; echo
for target in en es; do
  lt /translate "{\"q\":\"<p>Óleo sobre tela. A obra faz parte da série <em>Horizonte</em>.</p>\",\"source\":\"pt\",\"target\":\"$target\",\"format\":\"html\"}"
  echo
done
docker stats --no-stream --format '{{.Name}} {{.MemUsage}}' taigo-meireles-libretranslate-1
