#!/usr/bin/env bash
# Backup do banco e dos arquivos enviados (a Integrator não oferece backup — é nosso).
# Agendado pelo cron do usuário deploy (README, passo 7), todo dia às 02:30:
#   30 2 * * * bash /srv/taigo/deploy/backup.sh >> /srv/backups/backup.log 2>&1
#
# Guarda em /srv/backups/taigo/AAAA-MM-DD/: banco (sql.gz) e originais + PDFs + base de países
# (as versões otimizadas das imagens não entram: dá para regerar a partir dos originais).
# Mantém 14 dias no servidor. Se BACKUP_REMOTE estiver definido em deploy/.env (destino do
# rclone, ex.: "b2:taigo-backups"), copia também para fora do servidor.
set -euo pipefail
cd "$(dirname "$0")/.."

C=(docker compose -f deploy/compose.yml --env-file deploy/.env)
day="$(date +%F)"
dest="/srv/backups/taigo/${day}"
mkdir -p "$dest"

db_user="$(grep -E '^DB_USERNAME=' deploy/.env | cut -d= -f2)"
db_name="$(grep -E '^DB_DATABASE=' deploy/.env | cut -d= -f2)"

# Senha pela variável do próprio contêiner (não aparece na lista de processos)
"${C[@]}" exec -T db sh -c "MYSQL_PWD=\"\$MYSQL_PASSWORD\" mysqldump -u'${db_user}' --single-transaction --quick --no-tablespaces '${db_name}'" \
  | gzip -9 > "${dest}/banco.sql.gz"

tar -C backend/storage/app -czf "${dest}/arquivos.tar.gz" private

find /srv/backups/taigo -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +

remote="$(grep -E '^BACKUP_REMOTE=' deploy/.env | cut -d= -f2- || true)"
if [ -n "$remote" ] && command -v rclone >/dev/null; then
  rclone copy "$dest" "${remote}/${day}" --quiet
fi

echo "$(date '+%F %T') backup ok: $(du -sh "$dest" | cut -f1) em ${dest}"
