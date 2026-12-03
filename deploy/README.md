# Publicação — VPS Linux CORE da Integrator

Passo a passo para colocar a plataforma no ar em `taigomeireles.com` (decisões P-15 e P-27).
Tudo roda em Docker, igual ao desenvolvimento, com um proxy (Caddy) que cuida do HTTPS.

```
Internet ─► Caddy (80/443, HTTPS automático) ─┬─► web (nginx) ─► site · painel · API (PHP)
                                              └─► sites WordPress (cada um no seu contêiner)
Internos: db (MySQL) · worker (fila) · scheduler (tarefas) · libretranslate
```

| Endereço | O quê |
|---|---|
| `https://taigomeireles.com` | site (`www.` redireciona para cá) |
| `https://admin.taigomeireles.com` | painel |
| `https://api.taigomeireles.com` | API e imagens |

> Senhas, chaves e tokens nunca vão para o Git nem para conversas: são digitados só no servidor.

## 1. Contratar e acessar

1. Contratar o **VPS Linux CORE** com **Ubuntu 24.04** (64 bits).
2. Anotar o **IPv4** e o **IPv6** do servidor e a senha de root enviada pela Integrator.
3. No seu computador (WSL), criar uma chave SSH se ainda não tiver: `ssh-keygen -t ed25519`.
4. Copiar a chave para o servidor: `ssh-copy-id root@IP-DO-SERVIDOR` (pede a senha de root uma vez).

## 2. Preparar o servidor (uma vez)

```bash
ssh root@IP-DO-SERVIDOR
git clone https://github.com/gabriellmeireles/sys_taigo_meireles.git /tmp/taigo
bash /tmp/taigo/deploy/server-setup.sh
```

O script instala Docker, firewall (só 22, 80 e 443), fail2ban, atualizações automáticas de
segurança, 2 GB de swap, `sysstat` (histórico de CPU — a Integrator só limita quem fica com os
núcleos no máximo por dias) e cria o usuário **deploy**, dono de `/srv/taigo`.

Teste `ssh deploy@IP-DO-SERVIDOR` em outro terminal. **Só depois**, desligue o login por senha
(comandos que o script mostra no final).

## 3. DNS do domínio

No painel onde o domínio está registrado, criar (TTL 1 h):

| Tipo | Nome | Valor |
|---|---|---|
| A | `@` | IPv4 do servidor |
| A | `www` | IPv4 do servidor |
| A | `admin` | IPv4 do servidor |
| A | `api` | IPv4 do servidor |
| AAAA | `@`, `www`, `admin`, `api` | IPv6 do servidor |

E-mail (P-15):

| Tipo | Nome | Valor | Para quê |
|---|---|---|---|
| MX | `@` | os 3 do Zoho (`mx.zoho.com`, `mx2…`, `mx3…`) | caixa `contato@` |
| TXT | `@` | `v=spf1 include:spf.brevo.com include:zoho.com ~all` | um único SPF (Brevo envia, Zoho recebe/envia) |
| TXT | (o que a Brevo indicar) | chave DKIM da Brevo | assinatura do `no-reply@` |
| TXT | (o que o Zoho indicar) | chave DKIM do Zoho | assinatura do `contato@` |
| TXT | `_dmarc` | `v=DMARC1; p=none; rua=mailto:contato@taigomeireles.com` | relatórios; depois de 2–4 semanas sem problemas, `p=quarantine` |

Na **Brevo**: adicionar e autenticar o domínio `taigomeireles.com`, criar o remetente
`no-reply@taigomeireles.com` e gerar uma **chave SMTP** (SMTP & API → SMTP).

Os certificados HTTPS só saem depois que os registros A/AAAA apontarem para o servidor
(confira com `dig +short admin.taigomeireles.com`).

## 4. Primeira publicação

Como **deploy**:

```bash
cd /srv/taigo
git clone https://github.com/gabriellmeireles/sys_taigo_meireles.git .
bash deploy/init-env.sh taigomeireles.com seu-email@exemplo.com
nano backend/.env          # preencher MAIL_USERNAME e MAIL_PASSWORD (login e chave SMTP da Brevo)
bash deploy/deploy.sh --no-pull
```

`init-env.sh` gera `deploy/.env` e `backend/.env` (senhas do banco e `APP_KEY` aleatórias, só o
usuário deploy lê). `deploy.sh` compila site e painel, instala o PHP sem pacotes de
desenvolvimento, roda migrações, baixa a base de países, liga os caches e sobe tudo. No fim ele
confere os três endereços (devem responder `200`).

Na primeira vez o LibreTranslate baixa os modelos de PT, EN e ES (alguns minutos); até lá as
traduções automáticas ficam na fila e saem sozinhas depois.

## 5. Primeiro administrador

```bash
docker compose -f deploy/compose.yml --env-file deploy/.env exec api php artisan admin:invite contato@taigomeireles.com "Taigo Meireles"
```

O convite chega por e-mail (vale 72 h). Sem e-mail configurado ainda, acrescente `--link` e o
link de definir senha aparece na tela. Os demais administradores são convidados pelo painel.

Depois, no painel: **Ajustes → Contato** (WhatsApp, e-mail que recebe as mensagens = `contato@`),
**Ajustes → Contato → Enviar e-mail de teste** e **Respostas automáticas → Enviar teste para mim**.

## 6. Atualizações

```bash
cd /srv/taigo && bash deploy/deploy.sh
```

Busca a versão nova do `main`, recompila, migra e reinicia. O site fica fora do ar só alguns
segundos durante o reinício.

## 7. Backup (obrigatório — a Integrator não faz)

`deploy/backup.sh` guarda, por dia, o banco (`banco.sql.gz`) e os arquivos enviados (originais
das imagens, PDFs) em `/srv/backups/taigo/`, mantendo 14 dias. Agendar no cron do deploy:

```bash
crontab -e
30 2 * * * bash /srv/taigo/deploy/backup.sh >> /srv/backups/backup.log 2>&1
```

**Cópia fora do servidor:** sem ela, um problema no VPS leva junto os backups. Instale o
`rclone` (`sudo apt install rclone`), configure um destino (`rclone config` — por exemplo
Backblaze B2, Google Drive ou outro) e informe-o em `deploy/.env`: `BACKUP_REMOTE=nome:pasta`.

Restaurar (servidor novo ou desastre): subir o banco, importar `gunzip -c banco.sql.gz |
docker compose … exec -T db sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'`,
extrair `arquivos.tar.gz` em `backend/storage/app/` e regenerar as versões das imagens:
`docker compose … exec api php artisan media:regenerate` (a fila gera tudo em seguida).

## 8. Liberar para os buscadores

Enquanto o site está em revisão, `SITE_INDEXABLE=false`: o `robots.txt` bloqueia tudo e as
páginas saem com `noindex`. Quando o cliente aprovar: trocar para `true` em `backend/.env` e
rodar `bash deploy/deploy.sh --no-pull`. Depois, cadastrar o site e o `https://taigomeireles.com/sitemap.xml`
no Google Search Console.

## 9. Sites WordPress no mesmo servidor

Cada site WordPress roda no seu próprio contêiner, ligado à rede `proxy`, e o Caddy dá o HTTPS:

1. Criar `/srv/wp-<nome>/compose.yml` com os serviços `wordpress` e `mariadb` (banco próprio),
   com o serviço `wordpress` ligado à rede externa `proxy` e com o nome de contêiner `wp-<nome>`.
2. Criar `deploy/caddy/sites/<nome>.caddy` (modelo em `deploy/caddy/sites/README.md`).
3. Recarregar o Caddy: `docker compose -f deploy/compose.yml --env-file deploy/.env exec caddy caddy reload --config /etc/caddy/Caddyfile`.
4. E-mail: plugin **WP Mail SMTP** com a mesma conta Brevo (limite grátis de 300 envios/dia
   somando os 4 domínios) e SPF/DKIM/DMARC do domínio do site na Brevo.

Memória: o servidor tem 6 GB. A plataforma usa cerca de 2,5 GB (MySQL 384 MB de cache,
LibreTranslate até 1,6 GB, PHP e nginx). Cada WordPress com MariaDB pede ~400–600 MB.
Acompanhe com `docker stats` e `free -h`.

## Comandos úteis

```bash
C="docker compose -f deploy/compose.yml --env-file deploy/.env"
$C ps                                  # o que está rodando
$C logs -f --tail=100 api worker       # erros recentes
$C exec api php artisan about          # versão, ambiente, caches
tail -f backend/storage/logs/laravel-$(date +%F).log
sar -u 1 5                             # CPU agora; "sar -u" sozinho mostra o histórico do dia
```
