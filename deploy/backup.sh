#!/usr/bin/env bash
# Backup do banco e dos arquivos enviados (a Integrator não oferece backup — é nosso).
# Agendado pelo cron do usuário deploy (README, passo 7), todo dia às 02:30:
#   30 2 * * * bash /srv/taigo/deploy/backup.sh >> /srv/backups/backup.log 2>&1
#
# Plataforma, em /srv/backups/taigo/AAAA-MM-DD/: banco (sql.gz) e originais + PDFs + base de
# países (as versões otimizadas das imagens não entram: dá para regerar a partir dos originais).
# Sites WordPress (/srv/sites/<nome>), em /srv/backups/wp-<nome>/AAAA-MM-DD/: banco e wp-content
# (temas, plugins, imagens; o núcleo do WordPress se reinstala).
# Mantém 14 dias no servidor. Se BACKUP_REMOTE estiver definido em deploy/.env (destino do
# rclone, ex.: "b2:taigo-backups"), copia também para fora do servidor, em <destino>/taigo/… e
# <destino>/wp-<nome>/….
set -euo pipefail
umask 077   # os backups têm dados pessoais (mensagens, e-mails): só o usuário deploy lê
cd "$(dirname "$0")/.."

C=(docker compose -f deploy/compose.yml --env-file deploy/.env)
day="$(date +%F)"
root="/srv/backups"
remote="$(grep -E '^BACKUP_REMOTE=' deploy/.env | cut -d= -f2- || true)"
failed=0

# Apaga os dias antigos e manda o dia de hoje para fora do servidor
finish() {
  local name="$1" dest="$root/$1/$day"
  find "$root/$name" -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +
  if [ -n "$remote" ] && command -v rclone >/dev/null; then
    # Copia o dia e, lá fora, guarda só os últimos REMOTE_KEEP_DAYS (o Drive grátis tem 15 GB e
    # cada backup leva todos os originais das imagens)
    rclone copy "$dest" "${remote}/${name}/${day}" --quiet
    rclone delete "${remote}/${name}" --min-age "${REMOTE_KEEP_DAYS:-30}d" --quiet || true
    rclone rmdirs "${remote}/${name}" --leave-root --quiet || true
  fi
  echo "$(date '+%F %T') backup ok: ${name} $(du -sh "$dest" | cut -f1) em ${dest}"
}

# --- Plataforma ---
dest="$root/taigo/$day"
mkdir -p "$dest"
db_user="$(grep -E '^DB_USERNAME=' deploy/.env | cut -d= -f2)"
db_name="$(grep -E '^DB_DATABASE=' deploy/.env | cut -d= -f2)"
# Senha pela variável do próprio contêiner (não aparece na lista de processos)
"${C[@]}" exec -T db sh -c "MYSQL_PWD=\"\$MYSQL_PASSWORD\" mysqldump -u'${db_user}' --single-transaction --quick --no-tablespaces '${db_name}'" \
  | gzip -9 > "${dest}/banco.sql.gz"
tar -C backend/storage/app -czf "${dest}/arquivos.tar.gz" private
finish taigo

# --- Sites WordPress ---
for site in "${WP_SITES_DIR:-/srv/sites}"/*/; do
  [ -f "${site}.env" ] || continue
  name="wp-$(basename "$site")"
  dest="$root/$name/$day"
  mkdir -p "$dest"
  if (cd "$site" && docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" mariadb-dump -uwordpress --single-transaction --quick wordpress') \
       | gzip -9 > "${dest}/banco.sql.gz" \
     && tar -C "${site}html" -czf "${dest}/wp-content.tar.gz" wp-content; then
    finish "$name"
  else
    echo "$(date '+%F %T') ERRO no backup de ${name}"
    failed=1
  fi
done

exit "$failed"
