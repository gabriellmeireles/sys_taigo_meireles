#!/usr/bin/env bash
# Preparação do VPS (Ubuntu 24.04, uma vez, como root). Ver deploy/README.md, passo 2.
#
#   git clone https://github.com/gabriellmeireles/sys_taigo_meireles.git /tmp/taigo
#   sudo bash /tmp/taigo/deploy/server-setup.sh
#
# Faz: atualizações automáticas de segurança, Docker, firewall (22, 80, 443), fail2ban,
# memória de troca (swap) de 2 GB, sysstat (histórico de CPU — política da Integrator),
# fuso America/Sao_Paulo e o usuário "deploy" (dono de /srv/taigo e /srv/sites, sem senha, só chave SSH).
set -euo pipefail

[ "$(id -u)" = 0 ] || { echo "Rode como root: sudo bash $0"; exit 1; }
. /etc/os-release
[ "${ID:-}" = ubuntu ] || echo "Aviso: testado em Ubuntu 24.04; este servidor é ${PRETTY_NAME:-desconhecido}."

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }

step "Atualizando o sistema"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get -y -q upgrade
apt-get -y -q install ca-certificates curl git ufw fail2ban unattended-upgrades sysstat rclone
dpkg-reconfigure -f noninteractive unattended-upgrades

step "Fuso horário"
timedatectl set-timezone America/Sao_Paulo

step "Docker (repositório oficial)"
if ! command -v docker >/dev/null; then
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update -q
  apt-get -y -q install docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
systemctl enable --now docker

step "Firewall: só SSH, HTTP e HTTPS"
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 443/udp
ufw --force enable

step "fail2ban (bloqueia tentativas repetidas de login no SSH)"
systemctl enable --now fail2ban

step "Swap de 2 GB (folga para os 6 GB de memória)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
sysctl -w vm.swappiness=10 >/dev/null
grep -q '^vm.swappiness' /etc/sysctl.conf || echo 'vm.swappiness=10' >> /etc/sysctl.conf

step "sysstat: histórico de uso de CPU (comando sar)"
sed -i 's/^ENABLED="false"/ENABLED="true"/' /etc/default/sysstat || true
systemctl enable --now sysstat

step "Usuário deploy e pasta /srv/taigo"
if ! id deploy >/dev/null 2>&1; then
  adduser --disabled-password --gecos "" deploy
fi
usermod -aG docker deploy
install -d -o deploy -g deploy /srv/taigo /srv/sites /srv/backups
if [ -f /root/.ssh/authorized_keys ] && [ ! -f /home/deploy/.ssh/authorized_keys ]; then
  install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
  install -m 600 -o deploy -g deploy /root/.ssh/authorized_keys /home/deploy/.ssh/authorized_keys
  echo "  chave SSH do root copiada para o usuário deploy"
fi

cat <<'MSG'

Pronto. Próximos passos (deploy/README.md):
  1. Teste entrar como deploy:   ssh deploy@IP-DO-SERVIDOR
  2. Só depois de confirmar que a chave funciona, desligue senha no SSH (neste terminal, como root;
     o usuário deploy não tem sudo):
       echo 'PasswordAuthentication no' > /etc/ssh/sshd_config.d/00-sem-senha.conf
       systemctl restart ssh
     (em sshd_config.d porque, no Ubuntu 24.04, vale a primeira regra lida, e a imagem do
     provedor pode trazer lá uma que liga a senha)
  3. Como deploy: clone o repositório em /srv/taigo e rode deploy/init-env.sh
MSG
