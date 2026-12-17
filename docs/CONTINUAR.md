# Como continuar o desenvolvimento

Nota de continuidade para quem retoma o projeto (pessoa ou assistente) em outro computador ou numa sessão nova. Atualizada em 03/12/2026, após a etapa 10a (kit de publicação).

## 1. Preparar o computador

1. Instalar **WSL2 com Ubuntu**, **Docker Desktop** (Settings → Resources → WSL integration → ligar para o Ubuntu), **Git** e **GitHub CLI** (`gh auth login`).
2. Clonar **dentro do WSL** (numa pasta do Windows, como `/mnt/c` ou `/mnt/d`, tudo fica muito lento):
   ```bash
   mkdir -p ~/projetos && cd ~/projetos
   git clone https://github.com/gabriellmeireles/sys_taigo_meireles.git taigo-meireles
   cd taigo-meireles
   ```
3. (Opcional) Copiar a pasta das obras de teste para `dev-data/series/` — ela não está no Git (direitos do artista). Formato: `dev-data/series/<série>/<TÍTULO> - <altura>x<largura>cm - <ano>.jpg`.
4. Rodar:
   ```bash
   bash scripts/setup-dev.sh
   ```
   Para ver o site completo com textos de exemplo (Sobre, exposições, ateliê, imprensa), depois das obras de teste:
   ```bash
   docker compose run --rm api php artisan dev:sample-content
   ```
   Cria os `.env`, instala dependências (Composer e npm, dentro dos contêineres), gera a `APP_KEY`, cria os bancos (desenvolvimento e testes), roda migrações e seeders, sobe tudo, importa e traduz as obras de teste (se `dev-data/series` existir) e confere se cada serviço responde.

Endereços: site http://localhost:4200 (desenvolvimento) · site como em produção http://localhost:4300 (build + meta dinâmica; gere antes com `bash scripts/ng.sh npx ng build site`) · painel http://localhost:4201 (login em `backend/database/seeders/DevAdminSeeder.php`) · API http://localhost:8000 · e-mails http://localhost:8025 · banco `localhost:3307`.

Se o push pedir senha no WSL, use o login do GitHub CLI como credencial do repositório:
```bash
git config credential.https://github.com.helper '!gh auth git-credential'
```
(no Windows com `gh` instalado só no Windows: `'!"/mnt/c/Program Files/GitHub CLI/gh.exe" auth git-credential'`).

## 2. Onde estamos

| Etapa | Situação | Commit |
|---|---|---|
| Especificação V1 (`docs/`) e decisões (`docs/09-decisoes-e-pendencias.md`) | Pronta | `17da60f` e seguintes |
| Ambiente Docker no WSL2 | Pronto | `17da60f` |
| 1 — API: login do painel (Sanctum SPA), senha, convites, administradores | Pronta | `1232065` |
| 2 — Design system `@tm/ui` + marca (logo, favicon) | Pronta | `025dc92` |
| 3a — API do catálogo, imagens (Imagick), importador de obras de teste | Pronta | `7d90982` |
| 3b — Painel: estrutura, login, obras, séries/técnicas/categorias | Pronta | `36ebe88` |
| 4 — Traduções automáticas (LibreTranslate), central de traduções, interruptor | Pronta | `2593f30` |
| 5 — Site público: rotas por idioma, Início, Galeria, Disponíveis, página da obra, SEO (meta pelo Laravel, sitemap) | Pronta | `663f4ac` |
| 6 — Contato: formulário com anti-spam, e-mails, caixa de entrada, configurações, retenção de 24 meses | Pronta | `4bb9299` |
| 7 — Sobre, Exposições, Ateliê, Imprensa, Privacidade/Termos (API `006b3db`, painel `edaa619`, site) | Pronta | `5f3c5bc` |
| 8 — Métricas sem cookies, agregação diária e Dashboard do painel | Pronta | `0e095d1` |
| 9 — Acabamento: dados estruturados, acessibilidade (WCAG 2.2 AA) e telas em celular/tablet | Pronta | `576dc98` |
| Melhorias do painel: Mídia, SEO, Site, Administradores; balão de não lidas; datas do Dashboard | Pronta | `72f57e8` |
| Mídia em todos os campos de imagem; substituir arquivo e filtro "Onde é usado"; tutorial do painel | Pronta | `78b58eb`, `59c93da` |
| Segurança (cabeçalhos, limites de imagem, nginx) e decisões de produção/hospedagem (P-15) | Pronta | `2423114`, `a958e0f` |
| Logos novos (cabeçalho, rodapé com Ateliê, e-mails), rodapé com direitos reservados e modo manutenção pelo painel — publicados em 05/12 | Pronta | `51b2f28`, `bfa4077` |
| 10a — Kit de publicação (`deploy/`): Docker de produção com Caddy (HTTPS), scripts de servidor, deploy e backup; testado localmente | Pronta | `ce73733` |
| **10b — Contratar o VPS e publicar** (seguir `deploy/README.md`) | **Em andamento** — **site no ar** em https://taigomeireles.com (04/12) e **aberto ao público: manutenção desligada pelo usuário** (conferido em 09/12; ficou ligada desde 06/12), **liberado para os buscadores em 09/12**; e-mail, administrador e editor visual prontos; Google Search Console feito (17/12); falta desligar a senha do SSH | — |

Documento de especificação também no claude.ai (conta do projeto): "Plataforma Taigo Meireles — Especificação V1" — https://claude.ai/artifact/HnmUrziVYLaM1g9UCwsvHe

## 3. O que foi feito por último e o que falta

### Feito (03/12/2026)

- **Kit de publicação `deploy/` (etapa 10a, `ce73733`)** — tudo o que dá para preparar antes de o servidor existir:
  - `deploy/compose.yml`: produção em Docker (projeto `taigo`) — Caddy com HTTPS automático (Let's Encrypt; `www` → raiz; rede `proxy` também para os WordPress), nginx com site/painel/API, PHP-FPM, worker, scheduler, MySQL e LibreTranslate.
  - Scripts: `server-setup.sh` (Docker, firewall, fail2ban, swap, sysstat, usuário `deploy`), `init-env.sh` (gera `deploy/.env` e `backend/.env` com senhas aleatórias), `deploy.sh` (build, migrações, caches, reinício, conferência dos 3 endereços), `backup.sh` (banco + originais, 14 dias, cópia externa via rclone).
  - `deploy/README.md`: passo a passo completo (contratar, servidor, DNS e e-mail, primeira publicação, primeiro administrador, atualizações, backup/restauração, buscadores, WordPress).
  - Correções: `TRUSTED_PROXIES` era ignorado (agora `TrustConfiguredProxies`, lido da configuração); `ContactSettingsSeeder` não sobrescreve mais o painel; site e painel em produção deduzem a API do domínio; comandos `admin:invite` e `media:regenerate`.
  - Testado localmente com a pilha de produção inteira (`taigo.localhost`): HTTPS, redirecionamentos, meta dinâmica, convite + login com cookie seguro, envio de imagem e versões pela fila. Testes: 133 backend, 49 frontend.
- **Biblioteca de Mídia refinada** — "Substituir arquivo" mantendo os vínculos (`POST admin/media/{id}/replace`), filtro "Onde é usado"; envio de vários arquivos na tela da Mídia; escolher da Mídia em todos os campos de imagem.
- **Tutorial do painel** — página em `frontend/projects/admin/public/tutorial/index.html` (prints em `…/tutorial/img/`), publicada com o painel em `admin.taigomeireles.com/tutorial/index.html` e ligada no menu lateral (Ajuda → Tutorial do painel, nova aba; 06/12). Versão em texto: `docs/tutorial/README.md` (usa os mesmos prints). Se uma tela mudar, refazer o print **com nome novo** (o nginx guarda imagens no cache do navegador por 1 ano) e atualizar o texto.

### Em andamento (04–09/12/2026) — retomar daqui

- **VPS:** `vps13169.integrator.host` — IPv4 `184.107.166.175`, IPv6 `2607:f748:c2:113:1c00:58ff:fe00:b59`. Ubuntu 24.04.5, 4 núcleos, 5,8 GB, 99 GB.
- **Passo 2 feito (04/12):** chave SSH copiada para o root; `server-setup.sh` rodado (Docker 29, Compose, firewall 22/80/443, fail2ban, swap 2 GB, sysstat, fuso America/Sao_Paulo, atualizações automáticas); usuário `deploy` entra pela chave e usa o Docker; `/srv/taigo` e `/srv/backups` criados. SSH com chave funcionando para root e deploy (`/etc/ssh/sshd_config.d/00-sem-senha.conf` controla a senha — ver o aviso abaixo).
  ```bash
  ssh deploy@184.107.166.175     # trabalho do dia a dia (deploy, logs)
  ssh root@184.107.166.175       # só para administração do sistema
  ```
- **⚠ Login por senha RELIGADO TEMPORARIAMENTE (04/12)**, a pedido, para cadastrar a chave do outro computador (só o root aceita senha). Em poucas horas no ar o fail2ban já tinha 94 tentativas falhas de robôs — desligar de novo assim que possível. **No outro computador (Ubuntu/WSL):**
  ```bash
  ssh-keygen -t ed25519 -C "nome-do-pc"                         # se ainda não existir ~/.ssh/id_ed25519.pub
  ssh-copy-id -i ~/.ssh/id_ed25519.pub root@184.107.166.175     # pede a senha de root da Integrator
  ssh root@184.107.166.175 'cat ~/.ssh/authorized_keys >> /home/deploy/.ssh/authorized_keys && sort -u -o /home/deploy/.ssh/authorized_keys /home/deploy/.ssh/authorized_keys'
  ssh deploy@184.107.166.175 true && echo "chave ok no deploy"
  ```
  **Depois, desligar a senha** (a partir de qualquer computador com chave):
  ```bash
  ssh root@184.107.166.175 "printf 'PasswordAuthentication no\nKbdInteractiveAuthentication no\nPermitRootLogin prohibit-password\n' > /etc/ssh/sshd_config.d/00-sem-senha.conf && sshd -t && systemctl restart ssh"
  ```
  Se todos perderem acesso: console da VPS no painel da Integrator.
- **Passo 3 (DNS, Namecheap — Advanced DNS):** A e AAAA de `@`, `www`, `admin`, `api`, `servidor` → `184.107.166.175` / `2607:f748:c2:113:1c00:58ff:fe00:b59` ✓. Os nameservers são da própria Namecheap (`dns1/dns2.registrar-servers.com`); conferir sempre neles: `dig +short <nome> @dns1.registrar-servers.com` (no servidor; o `dig` não está no WSL).
- **E-mail — Zoho Mail grátis configurado pelo usuário (04/12)** (o primeiro cadastro só ofereceu planos pagos; depois o plano gratuito foi obtido). DNS conferido no `dns1.registrar-servers.com`:
  - ✓ MX `mx.zoho.com` (10), `mx2.zoho.com` (20), `mx3.zoho.com` (50); TXT `zoho-verification=…`; DKIM do Zoho (`zmail._domainkey`); DKIM da Brevo (`brevo1`/`brevo2._domainkey` → `b1`/`b2.taigomeireles-com.dkim.brevo.com`); `brevo-code:…`; DMARC (`p=none`, relatórios para a Brevo).
  - ✓ **SPF** (04/12): `v=spf1 include:zohomail.com include:spf.brevo.com ~all` — único SPF do domínio.
  - ✓ Chave SMTP da Brevo no `backend/.env` do servidor (login `…@smtp-brevo.com`), 04/12.
- **Passo 5 feito (04/12):** `/srv/taigo` clonado; `deploy/.env` e `backend/.env` gerados (`init-env.sh taigomeireles.com contato@taigomeireles.com`); `deploy.sh --no-pull` ok. Certificados Let's Encrypt emitidos para `taigomeireles.com`, `www`, `admin`, `api`. Conferido: site, painel e API respondem 200 por IPv4 e IPv6; `www`→raiz e `http`→`https`; `noindex` e `robots.txt` bloqueando (SITE_INDEXABLE=false); cabeçalhos de segurança. Memória ~1,1 GB de 5,8 GB. `deploy.sh` agora espera até 60 s na conferência (antes dava `000` enquanto os certificados saíam).
- **Sessão de 08–09/12 — retomar daqui:**
  - **Editor visual dos textos (Tiptap), commit `b77311e`, publicado (no ar em 09/12).** Detalhes na seção 4 ("Conteúdos"). Testado localmente (painel, site, tradução real EN/ES); os atalhos digitados (`## `, `- `, `1. `, `> ` no começo da linha) não puderam ser testados pela automação — conferir à mão na primeira vez. Decisão do usuário: Introdução das páginas fica no modo curto (só negrito, itálico, quebra de linha); Texto no modo completo.
  - **Botão "+ Nova obra" (`1c21449`, publicado em 09/12):** no topo da página de uma obra já cadastrada, para cadastrar a próxima sem voltar à lista. Testes e build ok; falta conferir no navegador.
  - **SSH bloqueado na rede do computador `3CR6423`** (09/12): a porta 22 abre, mas a troca de dados do SSH trava — o mesmo acontece com o GitHub na 22 (na 443 passa). Não é a VPS. Daqui só dá para publicar trocando de rede (roteador do celular, casa) ou pelo console da VPS no painel da Integrator.
  - **⚠ Ainda pendente: desligar a senha do SSH** (comando acima). Confirmar antes que a chave do outro computador já foi cadastrada.
  - Ambiente local: depois de um `git pull` com migração nova, rodar `docker compose exec api php artisan migrate` (em 09/12 o site local dava 500 em `/public/maintenance` por falta da migração da manutenção). Depois de instalar pacotes npm, `bash scripts/restart-frontend.sh`.
- **Feito em 04–06/12 (antes era "Próximo"):** DNS de e-mail, chave SMTP da Brevo no servidor e primeiro administrador.
- Domínios dos 3 WordPress e se precisam migrar: só quando chegar o item 12.

### Falta (etapa 10b — publicar), na ordem

1. [x] **Contratar** o VPS Linux CORE da Integrator com **Ubuntu 24.04**; anotar IPv4/IPv6 (sem senha em conversa nem no Git). Contas Brevo e Zoho criadas.
2. [x] **Preparar o servidor**: chave SSH, `server-setup.sh` como root, testar `ssh deploy@…` (`deploy/README.md`, passos 1–2). Feito em 04/12. **Pendente:** desligar de novo o login por senha depois de cadastrar a chave do outro computador (ver acima).
3. [x] **DNS** (`deploy/README.md`, passo 3) — feito em 04/12 (A/AAAA, MX do Zoho, SPF, DKIM do Zoho e da Brevo, DMARC): A/AAAA de `@`, `www`, `admin`, `api`, `servidor`; MX do Zoho; SPF único (Brevo + Zoho), DKIM da Brevo e do Zoho, DMARC.
4. [x] **E-mail** (04/12: Zoho grátis para `contato@`, Brevo enviando pelo site): Brevo — autenticar o domínio, remetente `no-reply@taigomeireles.com`, gerar chave SMTP; Zoho — caixa `contato@taigomeireles.com`.
5. [x] **Primeira publicação** (04/12) como `deploy` em `/srv/taigo`: `git clone`, `init-env.sh taigomeireles.com <email>`, preencher `MAIL_USERNAME`/`MAIL_PASSWORD` em `backend/.env`, `deploy.sh --no-pull`.
6. [x] **Primeiro administrador** (04/12): convite aceito em `contato@taigomeireles.com`; Ajustes → Contato e e-mails de teste feitos pelo usuário.
7. [ ] **Conteúdo real**: obras, textos do Sobre, exposições etc. (o banco de produção começa vazio; nada do desenvolvimento é copiado). **09/12:** já há obras, Sobre, exposição, Ateliê e Imprensa no ar; confirmar com o usuário se está completo.
8. [x] **Backup** (04–05/12): cron do `deploy` todo dia 02:30 (log em `/srv/backups/backup.log`), 14 dias no servidor em `/srv/backups/taigo/AAAA-MM-DD/`. **Cópia fora: Google Drive criptografado** (rclone: remote `gdrive`, escopo `drive.file`, pasta `taigo-backups`; remote `gdrive-cripto` do tipo crypt; `BACKUP_REMOTE=gdrive-cripto:` em `deploy/.env`), guardando 30 dias. Testado em 05/12: backup enviado, nomes e conteúdo embaralhados no Drive, download decifrado idêntico ao local. **As duas senhas do crypt ficam com o usuário (gerenciador de senhas)** — sem elas não dá para abrir os backups do Drive.
9. [ ] **Textos jurídicos** de Privacidade e Termos (P-25, do advogado) no painel. **05/12:** textos do advogado recebidos e formatados para o campo "Texto" do painel (`##` título, `###` subtítulo, `-` lista; título e data saem, o site já mostra) em `docs/textos/politica-de-privacidade.txt` e `docs/textos/termos-de-uso.txt`. O texto de Direitos Autorais virou o item 6 dos Termos (6.1–6.6), no lugar do item 6 antigo — decisão do usuário, sem página própria. **09/12:** as duas páginas já têm texto no ar (não conferido se é igual ao dos arquivos). **Falta** levar ao advogado: (a) o site **não tem newsletter** (citada na Privacidade 3.3, 4 e 6 e nos Termos 7); (b) o IP não é gravado (só hash diário nas métricas), mais favorável que a Privacidade 3.4; (c) transferência internacional já existe (Brevo, Zoho, Google Drive dos backups; confirmar com a Integrator onde fica o datacenter); (d) ressalva de que as matérias de imprensa pertencem aos veículos. **11/12:** o usuário decidiu **manter a newsletter** nos textos (ela virá depois) — avisar o advogado de que a política a descreve antes de existir. As versões EN/ES automáticas estavam erradas (títulos quebrados, `contato@` virou `contact@`/`contacto@`, "taigomeireles. Com.", "Tago Meireles"); foram **traduzidas à mão** e publicadas como "manual" (`docs/textos/privacy-policy.en.md`, `politica-de-privacidad.es.md`, `terms-of-use.en.md`, `terminos-de-uso.es.md`). Se o português mudar, EN/ES ficam "desatualizados" e precisam ser revistos à mão (dá para partir desses arquivos). **11/12, corrigido no tradutor:** o `LibreTranslateTranslator` põe nome ("Taigo Meireles", "Taigo"), e-mails, endereços web e domínios dentro de `<span translate="no">` e os devolve exatamente como eram (`KEEP_NAMES`/`KEEP_PATTERNS`; outro nome que não deve ser traduzido entra em `KEEP_NAMES`).
   - Rodapé do site: "© {ano} Taigo Meireles. Todos os direitos reservados." nos três idiomas (`footer.rights`), publicado em 05/12 (`51b2f28`).
10. [x] **Buscadores liberados em 09/12**, a pedido do usuário: `SITE_INDEXABLE=true` no `backend/.env` do servidor + `deploy.sh --no-pull`. Conferido no ar: `robots.txt` com `Allow: /` e sitemap, páginas com `index, follow`, 147 endereços do sitemap respondendo 200, painel continua `noindex`. **Google Search Console feito pelo usuário (17/12):** propriedade do tipo Domínio, TXT `google-site-verification=…` em `@` na Namecheap (conferido no `dns1.registrar-servers.com`, junto com SPF, Brevo e Zoho) e sitemap enviado. Para bloquear de novo: `SITE_INDEXABLE=false` e o mesmo deploy.
11. [ ] **Painel do servidor**: `bash deploy/portainer/ativar.sh` (Portainer em `servidor.taigomeireles.com`, com senha).
12. [ ] **Sites WordPress** no mesmo servidor, quando for a hora: um comando por site, `deploy/wordpress/novo-site.sh <nome> <dominio> <email> "Título"` (seção 9 do `deploy/README.md`); DNS do domínio do site e a Brevo autenticada nele. Junto com o primeiro site, agendar no cron a atualização semanal das imagens (`deploy/wordpress/atualizar-imagens.sh`, domingo 03:30).
13. [ ] Depois de 2–4 semanas de e-mail sem problemas: DMARC de `p=none` para `p=quarantine`.

Para testar o kit de novo sem servidor: copiar o projeto para outra pasta (sem `vendor`, `node_modules`, `.env`), `bash deploy/init-env.sh taigo.localhost teste@exemplo.test` e `bash deploy/deploy.sh --no-pull` (certificado local do Caddy: use `curl -k`); no fim, `docker compose -f deploy/compose.yml --env-file deploy/.env down -v`.

## 4. Decisões que valem para o código (resumo)

Detalhes em `docs/09-decisoes-e-pendencias.md`.

- PHP 8.4 · Laravel 13 · Angular 22 · MySQL 8.4 · Node LTS · tudo em Docker no WSL2.
- Série, técnica e categoria obrigatórias (uma de cada); dimensões só em cm (altura × largura × profundidade).
- Preços opcionais, obrigatórios com "exibir preço" ligado; preço só aparece para obras disponíveis.
- Upload até 30 MB (JPG, PNG, TIFF, WebP); original privado; versões 480/960/1600/2400 WebP+JPEG e 1200×630; sem marca d'água.
- Tradução automática: LibreTranslate (trocável); nomes de séries/técnicas/categorias traduzidos à mão.
- Texto apagado em EN/ES (06/12): campo apagado num idioma revisado recebe a tradução automática só nele (`TranslationSync::fillEmpty`, job `TranslateEntity` com `onlyEmpty`); idioma todo apagado volta a ser automático (`resetToAuto`) e é retraduzido. Antes, o campo ficava vazio e o site mostrava o português. Páginas que já estavam assim só mudam ao salvar de novo ou retraduzir.
- Imagens da obra: o editor não salva enquanto alguma imagem está enviando ou processando (aviso "Aguarde…"); imagem com falha não é gravada; o site só mostra a obra com a imagem principal pronta.
- Sessão do painel expira após 1 h; tokens de senha 60 min, convite 72 h.
- Mensagens de contato apagadas após 24 meses (`site_settings.message_retention_days = 730`).
- Sem banner de cookies; fontes locais; YouTube só após clique.
- Site público (etapa 5): segmentos das páginas em `page_translations` (editáveis na etapa 7); obra em `/pt/obras`, `/en/artworks`, `/es/obras` (`config/platform.php`). A API pública aplica a regra de preço e nunca expõe o e-mail destinatário. A meta dinâmica fica em `routes/site.php` (`/_shell/{caminho}`, `sitemap.xml`, `robots.txt`), sem sessão nem cookies; em produção o servidor do site encaminha para `/_shell` tudo que não é arquivo (modelo em `docker/nginx/default.conf`, porta 4300). Indexação liga com `SITE_INDEXABLE=true`.
- Contato (etapa 6): `POST /api/v1/public/contact-messages` com campo armadilha `website`, tempo mínimo (`elapsed_ms`, `CONTACT_MIN_SECONDS`) e limite por IP (5 a cada 10 min, 30 por dia); envio de robô recebe 201 e é descartado. Notificação (Reply-To = visitante) e confirmação no idioma saem pela fila; falha fica registrada e tem [Reenviar] no painel. `contact:prune` roda todo dia às 03:15 (retenção em `site_settings.message_retention_days`). Os e-mails de desenvolvimento chegam no Mailpit.
- Conteúdos (etapa 7): textos do painel são gravados como um markdown simples — linha em branco separa parágrafos, quebra de linha simples é quebra dentro do parágrafo, `**negrito**`, `*itálico*`, `[texto](endereço)` (só `https://`, `mailto:` e caminhos `/…`), `## ` título, `### ` subtítulo, `- ` lista, `1. ` lista numerada, `> ` citação. **Editor visual Tiptap (09/12, MIT, só no painel)**: `admin/src/app/shared/text-editor/` (`<adm-text-editor formControlName="…" [inline]="…" [rows]="…" />`; sem formulário: `[text]`/`(textChange)`); `markdown.ts` converte documento ↔ texto usando o mesmo parser do site (subníveis de lista são achatados; campos `[inline]` só têm negrito, itálico e quebra de linha). Site: `ui/src/lib/rich-text/rich-text.ts` (`ui-rich-text` para textos longos; `ui-inline-text` para resumos, legendas, citações, introduções e linha do tempo, sem links porque costumam estar dentro de cartões-link; `plainText` tira os marcadores), montado sem HTML (sem risco de injeção; endereço de link fora da lista vira texto). Backend: `Domain/Content/FormattedText` tira os marcadores das meta descrições e protege a formatação na tradução — o `LibreTranslateTranslator` manda cada linha sem o prefixo de bloco, com `<b>`/`<i>`/`<a>` no modo HTML, e remonta (no modo texto o LibreTranslate trocava `## Formação` por `# Formation #`). Link interno (`/pt/…`) continua apontando para a página em português nas traduções. O site carrega Open Sans 400/600 normal e itálico (sem eles o negrito saía "inventado" pelo navegador). Tradução automática também para páginas, seções, exposições, ateliê e imprensa (`TranslatableTypes`); o segmento de URL das páginas nunca muda. PDFs da imprensa só são públicos enquanto um item os usa (`/api/v1/public/documents/{uuid}`).
- Métricas (etapa 8): `POST /api/v1/public/analytics/events` (sendBeacon, sem cookies; DNT/GPC respeitados), hash diário do visitante com sal descartado, IP e User-Agent nunca gravados. `analytics:aggregate` roda às 00:10 e apaga brutos com mais de 90 dias; hoje é calculado na hora. País por IP (P-19): base DB-IP Lite baixada por `php artisan geoip:update` (fora do Git, atualizada todo dia 3) e ligada com `GEOIP_DRIVER=mmdb`; com ela ligada o rodapé do site mostra "IP Geolocation by DB-IP" (exigência da licença CC BY 4.0). Os testes sempre rodam com `GEOIP_DRIVER=none`. No desenvolvimento os IPs são da rede do Docker, então o país fica "Desconhecido". Atrás de proxy/CDN em produção, configurar `trustProxies` para o IP real (etapa 9). Dados fictícios: `php artisan dev:sample-analytics --fresh`.
- Acabamento (etapa 9): JSON-LD com `Person` (id fixo `/#artist`), `WebSite` no Início, `VisualArtwork` (com `Offer` só quando o preço aparece), `ExhibitionEvent` e `BreadcrumbList`. Auditoria com axe-core (WCAG 2.2 AA) em todas as páginas do site e do painel: zero violações. Texto secundário sobre fundo mist usa `--text-muted-on-alt` (o grafite ficava em 4,0:1). Cabeçalho/rodapé com papéis de landmark. Menu completo do site só a partir de 1200px (em 1024 não cabia). Sem rolagem lateral de 320px a 1440px.
- Painel completo (30/11): Mídia (`GET/PUT/DELETE admin/media`, `media/{id}/details`, `media/{id}/reprocess`; uso calculado em `Domain/Media/MediaUsage`), SEO (`admin/seo`, `admin/seo/{tipo}/{id}/{idioma}` pelo mesmo `TranslationWriter` do editor; `admin/settings/seo`), Site (`admin/settings/site`) e Administradores. Textos do site, texto alternativo e legenda são escritos à mão por idioma; vazio em EN/ES usa o português campo a campo. O complemento do título é guardado sem espaço e o espaço é posto ao montar o título.
- Segurança (30/11): `AddSecurityHeaders` (nosniff, X-Frame-Options DENY, Referrer-Policy, Permissions-Policy, COOP; CSP `default-src none` nas respostas JSON; `no-store` no painel; HSTS em HTTPS). CORS só com os métodos usados. nginx: `server_tokens off`, só `index.php` executa, `/storage` serve apenas imagens (o resto é 404), cabeçalhos também nos estáticos do site. Envio: PDF conferido pelo conteúdo (`%PDF-`), imagens acima de 150 MP recusadas e limites de recursos no Imagick (contra "bomba de descompressão"). LibreTranslate sem porta no computador (só a API o acessa). **Produção (etapa 10):** `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` conforme a hospedagem, HTTPS obrigatório; avaliar CSP para o HTML do site (o Angular injeta CSS com `onload`, exige teste).
- Substituir arquivo da Mídia (03/12): mesmo registro, então obras, exposições e páginas mostram o arquivo novo sem reescolher; texto alternativo e legenda continuam. Imagem: só por imagem, processada na própria requisição (até 180 s; `fastcgi_read_timeout 180s` no nginx) com **uuid novo** (endereço novo, o cache do navegador não mostra a antiga); se o processamento falhar, nada muda e o site segue com a atual; recusada enquanto a imagem ainda está "Processando". PDF: só por PDF, mesmo uuid (o link público `/documents/{uuid}` não muda).
- Publicação (etapa 10a, 03/12): `deploy/compose.yml` (projeto `taigo`) = Caddy (80/443, Let's Encrypt; `www` → raiz; rede `proxy` também para os WordPress) → nginx com três `server_name` (site com meta dinâmica, painel estático, API) → PHP-FPM, worker, scheduler, MySQL (384 MB de cache) e LibreTranslate (até 1,6 GB), código montado de `/srv/taigo`. Site e painel em produção deduzem a API do próprio domínio (`environment.production.ts`: `taigomeireles.com` → `api.taigomeireles.com`), sem recompilar. Proxies confiáveis lidos da configuração na requisição (`TrustConfiguredProxies`; antes o `env()` no bootstrap era ignorado sempre). `ContactSettingsSeeder` só cria o que falta (roda a cada deploy). Comandos novos: `admin:invite email nome [--link]` (primeiro administrador) e `media:regenerate [--all]` (versões das imagens a partir dos originais, ex.: após restaurar backup). Teste local do kit: copiar o projeto para outra pasta, `init-env.sh taigo.localhost …` e `deploy.sh --no-pull` (o Caddy emite certificado local; `curl -k`).
- **Só o painel usa sessão**: `SANCTUM_STATEFUL_DOMAINS=localhost:4201`. Se o site estiver na lista, o formulário recebe 419 (CSRF). Em outro computador com `backend/.env` antigo, tire `localhost:4200` dessa linha.
- Produção (decidido em 01/12): domínio `taigomeireles.com` — site na raiz (`www` redireciona), painel em `admin.`, API em `api.` (valores prontos comentados no fim de `backend/.env.example`); e-mails saem de `no-reply@taigomeireles.com`; Instagram `instagram.com/taigomeireles` (já vem no seeder); LibreTranslate no próprio servidor.
- Hospedagem e e-mail (decidido em 03/12, P-15): **VPS Linux CORE da Integrator** (integrator.com.br/plano-vps-linux: 4 vCPU AMD EPYC, 6 GB, 100 GB NVMe, 1 IPv4 + 1 IPv6, servidor no Brasil, acesso root, sem painel e sem suporte a configuração; o site não cita backup, então o backup do banco e das imagens para fora do servidor é nosso). Política de CPU da Integrator: só limita quem mantém todos os núcleos no máximo na maior parte de 7 dias; instalar `sysstat` para ter o histórico. No mesmo servidor ficarão também **3 sites WordPress** (cada um em contêiner próprio, com banco separado, atrás de um proxy único com HTTPS). **Envio de e-mail dos 4 domínios: Brevo** (plano grátis, 300/dia somando todos; SMTP no `.env` e plugin WP Mail SMTP nos WordPress). **Caixa de e-mail: só `contato@taigomeireles.com`, no Zoho Mail grátis** (os outros 3 domínios só enviam, sem MX). DNS: um único SPF por domínio (Brevo, e no taigomeireles.com também Zoho), DKIM e DMARC. Em Ajustes → Contato, o e-mail que recebe as mensagens passa a ser `contato@taigomeireles.com`.
- Gerenciar os WordPress sem cPanel (decidido em 04/12, opção 2): cPanel e painéis parecidos (CloudPanel, HestiaCP…) querem o servidor limpo e as portas 80/443, então não convivem com o Docker. No lugar: wp-admin no dia a dia; **Portainer** (`deploy/portainer/`, em `servidor.<domínio>`, atrás do `basic_auth` do Caddy e com o administrador criado por arquivo de senha — nunca a tela de criação aberta); **Adminer** sob demanda só por túnel SSH (`deploy/wordpress/adminer.sh`); **SFTP** como deploy. Sites em `/srv/sites/<nome>` criados por `deploy/wordpress/novo-site.sh` (WordPress 6 + PHP 8.4 rodando com o UID do deploy, MariaDB 11.4 próprio, instalação pelo WP-CLI em pt_BR, atualizações automáticas, `DISALLOW_FILE_EDIT`, limites de memória 512 MB + 256 MB). `backup.sh` inclui os WordPress (banco + `wp-content`) e grava com `umask 077`; destino externo em `<remoto>/taigo/` e `<remoto>/wp-<nome>/`. Imagens (PHP, Apache, MariaDB) atualizadas toda semana por `deploy/wordpress/atualizar-imagens.sh` no cron (domingo 03:30). Testado localmente (04/12): 2 sites, HTTPS, `www`, Portainer com e sem senha, Adminer, backup e a atualização semanal.

- Marca (05/12, `bfa4077`): logos novos recebidos em `dev-data/logo/` (fora do Git; SVGs do Illustrator). Tratados e copiados para `frontend/projects/ui/brand/`: `horizontal.svg` (cabeçalho do site, menu do celular e barra do painel; mão aumentada 25% sobre o original, texto no mesmo tamanho), `selo.svg` (selo do artista: rodapé, login do painel, manutenção; letras convertidas de texto Cinzel para desenho) e `atelie.svg` (rodapé, link para a página do Ateliê). Todos recortados no desenho (viewBox) e pretos: o `ui-logo` usa o SVG como máscara e pinta com a cor do texto, por isso o logo do Ateliê (marrom no original) aparece claro no rodapé escuro. Para trocar um logo: mesmo tratamento (recortar, texto em curvas), ajustar `aspect-ratio` em `ui/styles/_brand.scss`. E-mails: `backend/resources/mail/logo-email.png` (480×160, gerado do "Cabeçalho e-mail"), anexado ao e-mail pelo `mail/layout.blade.php` (`$message->embed`); convite e redefinição de senha usam `mail/notification.blade.php` (mesmo layout). Rodapé: os dois logos lado a lado (centralizados no celular) e "© ano Taigo Meireles. Todos os direitos reservados." (`footer.rights`).
- Rodapé (07/12, `a3b08f6`): canto inferior direito com os links Política de Privacidade · Termos de Uso e, logo abaixo, a assinatura "Developed by be2in" (`site/public/img/developed-by-be2in.png`, branca, 192×27, vinda de `dev-data/logo/developedByWhite.png`), com link para https://be2in.com.br em nova aba. No celular fica abaixo do copyright, alinhada à direita. Imagem pequena: se vier uma versão 2× ou SVG, trocar o arquivo com outro nome (o nginx guarda imagens por 1 ano).
- Galeria e Disponíveis (07/12, `b5cf841`): filtros de Categoria, Técnica e Série aparecem sempre que houver pelo menos uma opção; Ano e Situação só com duas ou mais (`gallery-page.ts`).
- Ordem do painel no site (11/12): o Início desenhava destaque, manifesto e apresentação numa ordem fixa; agora segue a ordem das seções do painel (`b1a5ac1`: a API mantém `hero_artwork` em `sections`; `home-page.ts` monta `blocks`; o cabeçalho só fica sobre a imagem se o destaque for o primeiro; sem a seção, o destaque vai no topo). O Ateliê perdeu o `grid-auto-flow: dense`, que embaralhava os itens (`61fd61a`; pode sobrar buraco na grade conforme os formatos). Revisado o resto: seções do Sobre, filtros, imagens das obras (a principal primeiro), obras e imagens das exposições e a Galeria já seguem o painel; exposições, imprensa e "recentes" do Início são por data/ano de propósito (o painel não ordena exposições nem imprensa à mão). A API do Início tem cache de 60 s.
- Seção **Banner** no Início (11/12): tipo `banner` (migração `2026_12_11_000000_add_banner_section`, só no Início). Imagem obrigatória; título, texto curto e botão opcionais; botão leva a uma página do site (`settings.link_page`, uma de `PageSection::LINK_PAGES`, no idioma de quem visita) ou a um endereço externo (`settings.link_url`, nova aba). No site usa as mesmas classes da chamada do Ateliê (`tm-hstudio`: largura total, até 80vh, quadro branco); sem texto nem botão, só a imagem. Pode haver vários, na ordem do painel. Conferido no painel e no site locais. Espaço acima/abaixo pelo painel (`settings.margin_top`/`margin_bottom`: `none`, `small` = metade do `--section-gap`, vazio = normal, `large` = 1,5×; `PageSection::MARGINS`). As margens não se somam: entre duas seções vale a maior.
- **Galeria por séries** (12/12): `/galeria` mostra as séries com obras no site, na ordem do painel (capa 4:5, nome, quantidade; 1/2/3 colunas, espaço 48/64/96 px); séries sem obras ficam escondidas. Cada série em `/galeria/{slug-da-série}` (rota `seriesMatcher`, `mode: 'series'`) lista as obras dela com busca e filtros (sem o filtro de série; opções só das obras da série via `filters?series=`). API `GET public/series`; resolve `type: 'series'` (slug de outro idioma = 301, série vazia/inexistente = 404); séries no sitemap. Endereços antigos: `?series=x` leva à página da série; outros filtros (`?year=…`) continuam mostrando a lista de todas as obras. Cadastro da obra: chave **Capa da galeria** (`artworks.is_series_cover`, migração `2026_12_12_000000_add_artwork_series_cover`): uma por série, marcar uma desmarca a anterior (`ArtworkWriter`); sem capa marcada, usa a primeira obra da série na ordem do painel. Não há "Outras obras": `series_id` é obrigatório no banco. **17/12:** capas marcadas pelo usuário (Lazarus, Ecrã, Nova Natura, Imago; Altares ainda sem obras no site).
- Prévia de links (12/12): todas as páginas já mandam título, descrição e imagem 1200×630 no HTML (`SiteShell`). Se o WhatsApp mostrar um link sem imagem, é a cópia guardada por ele quando o endereço foi visto antes — o mesmo endereço com `?v=2` no fim mostra certo (confirmado pelo usuário). Facebook/Instagram: "Scrape Again" em developers.facebook.com/tools/debug. Na mesma data, a página **Exposições** tinha "teste"/"test"/"prueba" na introdução (aparecia no site e na prévia): introdução apagada e descrição para buscadores escrita nos três idiomas, direto no conteúdo de produção (manual, sem mudar código).
- Manutenção (05/12, `bfa4077`): painel em Ajustes → Manutenção (`admin/settings/maintenance`, `…/token`). Ligada, o site mostra só o selo e a mensagem do idioma (fundo #262626, texto branco; vazio usa o texto padrão de `Domain/Site/Maintenance`); `GET public/maintenance` sem cache; o HTML (`/_shell`) responde **503 + Retry-After** para os buscadores; métricas não contam. Painel e API continuam funcionando. Endereço de pré-visualização (`/?preview=<código>`) grava o código no navegador e mostra o site normal; "Gerar novo endereço" invalida o anterior. Para ver como visitante depois de usar a pré-visualização: janela anônima. `deploy.sh` (06/12, `7824d06`): com a manutenção ligada o site responde 503 e a conferência mostra "manutenção ligada no painel" em vez de erro. Mudança no próprio `deploy.sh` só vale na execução seguinte (o script já está em execução quando o `git pull` o atualiza): rodar de novo com `--no-pull`.
- E-mails (06/12, `541fb84`): cabeçalho com fundo branco fixo (`bgcolor` + estilo), `logo-email.png` com fundo branco (não transparente) e `<meta name="color-scheme" content="light">`, para leitores em modo escuro não escurecerem o cabeçalho. Teste no ar confirmado pelo usuário: o logo chega. **11/12 (`5e4948b`):** no modo escuro o logo preto sumia; agora vai também `logo-email-dark.png` (branco, fundo transparente) e o layout troca para cabeçalho `#1f1f1f` com o logo branco via `@media (prefers-color-scheme: dark)` (Apple Mail) e `[data-ogsc]`/`[data-ogsb]` (Outlook). O Gmail não entende: fica o logo preto sobre fundo branco. Conferido no Mailpit nos dois modos; **falta** o usuário conferir um e-mail real no celular em modo escuro.

## 5. Como trabalhamos

- Comandos rodam nos contêineres; atalhos em `scripts/` (`artisan.sh`, `ng.sh`, `test.sh`, `test-frontend.sh`, `restart-frontend.sh`, `smoke-*.sh`). Depois de mudar código de jobs, reinicie o worker: `docker compose restart worker`.
- Testes: backend no MySQL (`taigo_test`, com tradutor falso — nunca chama o LibreTranslate); frontend com Vitest. Rodar ambos antes de cada commit.
- Toda tela é conferida no navegador (desktop e celular) antes de fechar a etapa.
- Um commit por etapa (ou parte), mensagem em português descrevendo o que entrou; push no `main`.
- Textos de interface em português do Brasil; código e comentários em português onde ajuda a entender regras de negócio.
- Mudanças no banco: sempre nova migração (o `schema_v1.sql` é a base histórica).

## 6. Como publicar uma alteração (site no ar)

Fluxo: **muda no computador → testa → GitHub → o servidor busca e publica.** Nunca editar arquivos direto no servidor (`/srv/taigo`): o próximo `git pull` do deploy entraria em conflito.

1. **Alterar e ver localmente** (ambiente de desenvolvimento ligado com `docker compose up -d`): site em `frontend/projects/site/`, estilos do design system em `frontend/projects/ui/styles/`, painel em `frontend/projects/admin/`, API em `backend/`. O site em http://localhost:4200 recarrega a cada alteração; conferir desktop e celular (F12, modo responsivo).
2. **Testar:** `bash scripts/test-frontend.sh` (testes + build de produção; se passa aqui, passa no servidor) e, se mexeu no backend, `bash scripts/test.sh`. Para ver como fica em produção: `bash scripts/ng.sh npx ng build site` e abrir http://localhost:4300.
3. **GitHub:**
   ```bash
   git add -A
   git commit -m "Site: <o que mudou>"
   git push origin main
   ```
4. **Publicar:**
   ```bash
   ssh deploy@184.107.166.175
   cd /srv/taigo && bash deploy/deploy.sh
   ```
   Sem `--no-pull`, o script puxa o `main`, recompila site e painel, roda migrações, reinicia e confere os três endereços (200). Fora do ar só alguns segundos no reinício.
5. **Se der errado:** `git revert HEAD && git push origin main` no computador e rodar o `deploy.sh` de novo no servidor.

O assistente pode fazer os passos 1–3 e também o 4, a partir de um computador com a chave SSH cadastrada no servidor.
