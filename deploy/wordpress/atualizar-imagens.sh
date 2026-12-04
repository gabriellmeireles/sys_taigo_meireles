#!/usr/bin/env bash
# Traz as correções de segurança do PHP, do Apache e do MariaDB para os sites WordPress:
# baixa as imagens novas e recria só os contêineres que mudaram (cada site fica fora do ar
# alguns segundos). O WordPress, os plugins e os temas já se atualizam sozinhos; isto cuida do
# que está por baixo deles.
#
# Agendado pelo cron do usuário deploy (deploy/README.md, seção 9), domingo às 03:30, depois
# do backup das 02:30:
#   30 3 * * 0 bash /srv/taigo/deploy/wordpress/atualizar-imagens.sh >> /srv/backups/atualizacoes.log 2>&1
# Também dá para rodar à mão a qualquer hora.
set -uo pipefail
sites_dir="${WP_SITES_DIR:-/srv/sites}"
failed=0
log() { echo "$(date '+%F %T') $*"; }

for site in "$sites_dir"/*/; do
  [ -f "${site}.env" ] || continue
  name="$(basename "$site")"
  cd "$site" || continue

  if ! out="$(docker compose pull --quiet wordpress db cli 2>&1)"; then
    log "ERRO ${name}: não consegui baixar as imagens (o site segue com as atuais)"
    echo "$out" | tail -5
    failed=1; continue
  fi
  docker compose up -d --quiet-pull >/dev/null 2>&1

  # Conferência: o contêiner está no ar e o WordPress responde
  ok=0
  for _ in $(seq 1 30); do
    code="$(docker compose exec -T wordpress curl -s -o /dev/null -w '%{http_code}' http://localhost/ 2>/dev/null || true)"
    case "$code" in 2??|3??) ok=1; break ;; esac
    sleep 2
  done
  php="$(docker compose exec -T wordpress php -r 'echo PHP_VERSION;' 2>/dev/null || echo '?')"
  if [ "$ok" = 1 ]; then
    log "ok ${name}: PHP ${php}"
  else
    log "ERRO ${name}: o WordPress não respondeu depois da atualização (veja: cd ${site} && docker compose logs --tail=50)"
    failed=1
  fi
done

# Apaga as imagens antigas que ficaram sem uso (libera disco)
docker image prune -f >/dev/null
exit "$failed"
