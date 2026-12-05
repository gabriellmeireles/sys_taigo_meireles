# Publicação — VPS Linux CORE da Integrator

Passo a passo para colocar a plataforma no ar em `taigomeireles.com` (decisões P-15 e P-27).
Tudo roda em Docker, igual ao desenvolvimento, com um proxy (Caddy) que cuida do HTTPS.

```
Internet ─► Caddy (80/443, HTTPS automático) ─┬─► web (nginx) ─► site · painel · API (PHP)
                                              ├─► sites WordPress (cada um no seu contêiner)
                                              └─► Portainer (painel do servidor, com senha)
Internos: db (MySQL) · worker (fila) · scheduler (tarefas) · libretranslate
```

| Endereço | O quê |
|---|---|
| `https://taigomeireles.com` | site (`www.` redireciona para cá) |
| `https://admin.taigomeireles.com` | painel |
| `https://api.taigomeireles.com` | API e imagens |
| `https://servidor.taigomeireles.com` | Portainer: contêineres, logs e memória (seção 9) |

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
| A | `servidor` | IPv4 do servidor (Portainer, seção 9) |
| AAAA | `@`, `www`, `admin`, `api`, `servidor` | IPv6 do servidor |

E-mail (P-15):

| Tipo | Nome | Valor | Para quê |
|---|---|---|---|
| MX | `@` | os 3 do Zoho (`mx.zoho.com`, `mx2…`, `mx3…`) | caixa `contato@` |
| TXT | `@` | `v=spf1 include:zohomail.com include:spf.brevo.com ~all` | um único SPF (Brevo envia, Zoho recebe/envia) |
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
das imagens, PDFs) em `/srv/backups/taigo/`, e de cada site WordPress o banco e o `wp-content`
em `/srv/backups/wp-<nome>/`, mantendo 14 dias. Agendar no cron do deploy:

```bash
crontab -e
30 2 * * * bash /srv/taigo/deploy/backup.sh >> /srv/backups/backup.log 2>&1
```

**Cópia fora do servidor:** sem ela, um problema no VPS leva junto os backups. Lá fora ficam as
pastas `taigo/` e `wp-<nome>/`, uma subpasta por dia, e só os **últimos 30 dias** (o script apaga
os mais antigos). Destino escolhido (04/12/2026): **Google Drive, criptografado** — os backups
têm as mensagens do formulário (dados pessoais), então o Drive só vê arquivos embaralhados.

Configuração (uma vez, como **deploy** no servidor; `rclone` já instalado):

1. `rclone config` → `n` (novo) → nome **`gdrive`** → tipo **`drive`** (Google Drive).
   - `client_id` e `client_secret`: Enter (em branco).
   - `scope`: **`drive.file`** (o rclone só enxerga as pastas que ele mesmo criar).
   - `service_account_file`: Enter. `Edit advanced config?` `n`.
   - `Use web browser to automatically authenticate?` **`n`** (o servidor não tem navegador).
     Ele mostra um comando `rclone authorize "drive" "…"`.
2. **No seu computador** (Ubuntu/WSL, com `sudo apt install rclone`), rode esse comando exatamente
   como apareceu: abre o navegador, você entra na conta Google e autoriza. O terminal mostra um
   código (token) longo — copie tudo e cole no servidor, na pergunta `config_token>`.
   `Configure this as a Shared Drive?` `n` → `y` (confirmar). Se aparecer o erro *"listing Team
   Drives failed … insufficient authentication scopes"*, é esperado com o `drive.file` e **o remote
   já ficou salvo** (confira com `rclone listremotes`): siga para o passo 3 com outro `rclone config`.
3. Ainda no `rclone config`: `n` (novo) → nome **`gdrive-cripto`** → tipo **`crypt`** →
   `remote`: **`gdrive:taigo-backups`** → `filename_encryption`: `standard` →
   `directory_name_encryption`: `true` → senha: **`g`** (gerar), 128 bits, aceitar → segunda senha
   (salt): **`g`** de novo → `y` → `q` (sair).
4. **Guarde as duas senhas geradas** (e o conteúdo de `~/.config/rclone/rclone.conf`) no seu
   gerenciador de senhas. **Sem elas, os backups do Drive não podem ser abertos** — e se o servidor
   for perdido, o `rclone.conf` dele vai junto.
5. Em `deploy/.env`: `BACKUP_REMOTE=gdrive-cripto:` e teste: `bash deploy/backup.sh` e
   `rclone ls gdrive-cripto:` (nomes legíveis aqui; no Drive aparecem embaralhados).

Para restaurar a partir do Drive num servidor novo: recriar os dois remotes com as **mesmas**
senhas (ou copiar o `rclone.conf` guardado) e `rclone copy gdrive-cripto:taigo/AAAA-MM-DD ./`.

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

Sem cPanel (o plano não tem, e ele não convive com o Docker). No lugar: o **wp-admin** de cada
site para o dia a dia, o **Portainer** para ver e controlar os contêineres, o **Adminer** para o
banco e **SFTP** para os arquivos. Cada site roda isolado (contêiner e banco próprios) em
`/srv/sites/<nome>/`, e o Caddy dá o HTTPS.

### Criar um site

DNS do domínio do site: registros A/AAAA de `@` e `www` para o servidor. Depois, como deploy:

```bash
cd /srv/taigo
bash deploy/wordpress/novo-site.sh <nome> <dominio> <email-do-admin> "Título do site"
# ex.: bash deploy/wordpress/novo-site.sh loja minhaloja.com.br voce@exemplo.com "Minha Loja"
```

O script cria a pasta com senhas aleatórias, sobe WordPress (PHP 8.4, segurança até 31/12/2028) e MariaDB, **instala o
WordPress em português** pelo WP-CLI (a tela de instalação nunca fica aberta na internet), liga
as atualizações automáticas de plugins e temas, cria o endereço no Caddy (`www` → domínio) e
mostra uma vez a senha do usuário `admin` do WordPress.

E-mail do site: plugin **WP Mail SMTP** com a mesma conta Brevo (limite grátis de 300 envios/dia
somando os 4 domínios). Na Brevo, autenticar também o domínio do site e pôr no DNS dele o SPF
`v=spf1 include:spf.brevo.com ~all`, o DKIM indicado e o DMARC `v=DMARC1; p=none`. Sem caixa de
e-mail, esses domínios não precisam de MX.

### Portainer (painel do servidor)

Uma vez, depois da primeira publicação e do registro DNS `servidor`:

```bash
bash deploy/portainer/ativar.sh
```

Mostra uma senha (usuário `admin`) que vale para a janela de senha do navegador e para o login
do Portainer em `https://servidor.taigomeireles.com`. Em **Containers** dá para ver se cada site
está no ar, reiniciar, ler os logs e o uso de memória e CPU. O Portainer controla o Docker
inteiro (equivale a root no servidor): não compartilhe essa senha e use-o para acompanhar e
reiniciar; mudanças de estrutura continuam pelos scripts.

### Banco (Adminer) e arquivos (SFTP)

- **Banco:** `bash deploy/wordpress/adminer.sh <nome>` abre o Adminer só enquanto o comando
  roda, e só pelo túnel SSH (o script mostra o comando do túnel e onde está a senha).
- **Arquivos:** SFTP (FileZilla, WinSCP) com `deploy@IP-DO-SERVIDOR` e a mesma chave SSH, pasta
  `/srv/sites/<nome>/html`. Os arquivos são do usuário deploy, então dá para editar e enviar.
- **WP-CLI:** `cd /srv/sites/<nome> && docker compose run --rm cli wp <comando>` (ex.:
  `wp plugin update --all`, `wp user list`).

### Manutenção

- WordPress é o alvo mais comum de ataques: núcleo, plugins e temas se atualizam sozinhos;
  instale só plugins necessários e de fonte conhecida. Edição de código pelo wp-admin desligada
  (`DISALLOW_FILE_EDIT`).
- **Correções do PHP, Apache e MariaDB:** o WordPress se atualiza sozinho, mas as imagens
  (`wordpress:6-php8.4-apache`, `mariadb:11.4`) só mudam quando são baixadas de novo. O
  `deploy/wordpress/atualizar-imagens.sh` faz isso em todos os sites, recria só o que mudou,
  confere se cada WordPress responde e apaga as imagens antigas. Agendar no cron do deploy,
  junto com o backup (domingo às 03:30):
  ```bash
  crontab -e
  30 3 * * 0 bash /srv/taigo/deploy/wordpress/atualizar-imagens.sh >> /srv/backups/atualizacoes.log 2>&1
  ```
  Linhas com `ERRO` no log pedem atenção. Também dá para rodar à mão a qualquer hora.
- **Trocar a versão do PHP** (o 8.4 recebe correções de segurança até 31/12/2028): cada site tem
  a cópia própria do `compose.yml` em `/srv/sites/<nome>/`. Mude ali `php8.4` para a versão nova
  (na imagem `wordpress` e na `cli`), rode `docker compose up -d` e confira o site e os plugins.
  O modelo em `deploy/wordpress/compose.yml` vale para os sites criados depois.
- Backup: entra sozinho no `deploy/backup.sh` (seção 7).
- Remover um site: `cd /srv/sites/<nome> && docker compose down -v`, apagar a pasta e
  `deploy/caddy/sites/<nome>.caddy`, e recarregar o Caddy (comando abaixo).

Recarregar o Caddy depois de mexer em `deploy/caddy/sites/`:
`docker compose -f deploy/compose.yml --env-file deploy/.env exec caddy caddy reload --config /etc/caddy/Caddyfile`.

Memória: o servidor tem 6 GB (mais 2 GB de swap). A plataforma usa cerca de 2,5 GB (MySQL 384 MB
de cache, LibreTranslate até 1,6 GB, PHP e nginx). Cada WordPress tem limite de 512 MB e o banco
dele 256 MB (na prática ~300–500 MB juntos); o Portainer, até 256 MB. Acompanhe pelo Portainer ou
com `docker stats` e `free -h`.

## Comandos úteis

```bash
C="docker compose -f deploy/compose.yml --env-file deploy/.env"
$C ps                                  # o que está rodando
$C logs -f --tail=100 api worker       # erros recentes
$C exec api php artisan about          # versão, ambiente, caches
tail -f backend/storage/logs/laravel-$(date +%F).log
sar -u 1 5                             # CPU agora; "sar -u" sozinho mostra o histórico do dia
```
