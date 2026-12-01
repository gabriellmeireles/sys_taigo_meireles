# Plataforma digital — Taigo Meireles

Site público trilíngue + painel administrativo (Angular) + API REST (Laravel) + MySQL.

## Estrutura

| Pasta | Conteúdo |
|---|---|
| `backend/` | API Laravel 13 (PHP 8.4). Modelo de dados em `database/sql/schema_v1.sql`, aplicado pela migração `2026_11_26_000000_create_platform_schema` |
| `frontend/` | Workspace Angular 22: apps `site` e `admin`, biblioteca `ui` (design system) |
| `docker/` | Imagens de desenvolvimento (PHP-FPM, nginx, Node LTS) |
| `scripts/` | Utilitários do ambiente e testes rápidos |
| `docs/` | Especificação da V1 |

## Ambiente de desenvolvimento (Docker no WSL2)

Pré-requisitos: Docker Desktop com integração WSL2 ligada para a distribuição Ubuntu, e o projeto dentro do sistema de arquivos do WSL (ex.: `~/projetos/taigo-meireles`).

```bash
cp .env.example .env                 # portas e credenciais do compose (só na primeira vez)
docker compose up -d --build         # sobe tudo
docker compose run --rm api php artisan migrate --seed   # cria as tabelas (primeira vez)
```

| Serviço | Endereço |
|---|---|
| Site público (`ng serve site`) | http://localhost:4200 |
| Painel (`ng serve admin`) | http://localhost:4201 |
| API Laravel (nginx + PHP-FPM) | http://localhost:8000 (saúde: `/up`) |
| Mailpit (e-mails capturados) | http://localhost:8025 |
| MySQL 8.4 | `localhost:3307` (usuário/senha/banco em `.env`) |
| LibreTranslate (tradução automática, só PT/EN/ES) | sem porta no computador: só a API o acessa, em `http://libretranslate:5000` na rede do Docker (teste com `bash scripts/smoke-translate.sh`) |

Administrador de teste (só em `local`): ver `backend/database/seeders/DevAdminSeeder.php`.

Comandos úteis:

```bash
docker compose run --rm api php artisan <comando>        # artisan / composer
docker compose run --rm node npm install <pacote>        # npm / ng no workspace Angular
docker compose logs -f worker                            # fila e agendador
bash scripts/migrate-fresh.sh                            # recria o banco local do zero (apaga os dados)
bash scripts/smoke-db.sh                                 # testa as regras do banco e o rollback
bash scripts/smoke-up.sh                                 # sobe tudo e confere se cada serviço responde
bash scripts/test.sh                                     # testes automatizados do backend (banco taigo_test)
bash scripts/smoke-auth.sh                               # login do painel ponta a ponta (CSRF, sessão, CORS, e-mail)
bash scripts/test-frontend.sh                            # testes (Vitest) de ui, site e admin + build de produção
bash scripts/restart-frontend.sh                         # reinicia o ng serve (após mudar angular.json ou pacotes)
```

Design system: biblioteca `@tm/ui` em `frontend/projects/ui`; vitrine em http://localhost:4200/design-system (ver `docs/04-design-system.md` §5.10).

Na primeira vez com um volume do MySQL que já existia, crie o banco de testes: `bash scripts/create-test-db.sh`.

## API do painel — autenticação (etapa 1)

Sessão com cookie (Laravel Sanctum, modo SPA). O painel chama `GET /sanctum/csrf-cookie` e depois envia o cabeçalho `X-XSRF-TOKEN` com o valor do cookie `XSRF-TOKEN`.

| Método e rota (`/api/v1/admin/...`) | Função |
|---|---|
| `POST auth/login` | Entrar (e-mail e senha; 5 tentativas por minuto por e-mail+IP) |
| `POST auth/logout` | Sair |
| `GET auth/me` · `PATCH auth/me` | Ver ou alterar nome e e-mail da própria conta |
| `PUT auth/password` | Trocar a própria senha (exige a atual; encerra as outras sessões) |
| `POST auth/forgot-password` | Enviar link de redefinição (60 min); resposta igual exista ou não o e-mail |
| `POST auth/reset-password` | Redefinir a senha com o link |
| `POST auth/accept-invite` | Definir a senha a partir do convite (72 h) |
| `GET admins` · `POST admins` | Listar · convidar administrador |
| `PATCH admins/{id}` · `DELETE admins/{id}` | Renomear, ativar/desativar · excluir (não vale para a própria conta) |
| `POST admins/{id}/resend-invite` | Reenviar convite |

## API do painel — catálogo (etapa 3a)

| Método e rota (`/api/v1/admin/...`) | Função |
|---|---|
| `GET` · `POST` · `PUT {id}` · `DELETE {id}` `categories`, `techniques`, `series` | Nome por idioma (PT obrigatório), slug automático; exclusão bloqueada se houver obras |
| `PUT categories/order` (idem techniques, series) | Nova ordem: `{ "ids": [3, 1, 2] }` |
| `GET artworks` | Lista com busca (`q`), filtros (`status`, `series_id`, `category_id`, `technique_id`, `year`) e miniatura |
| `GET` · `POST` · `PUT {id}` · `DELETE {id}` `artworks` | Obra completa: dados, traduções, vídeo do YouTube e imagens (ordem + uma principal) |
| `PATCH artworks/{id}/status` | Troca rápida de status |
| `POST media` | Upload de imagem (JPG, PNG, TIFF, WebP até 30 MB); gera versões na fila |
| `GET media/{id}` · `GET media/{id}/original` | Situação do processamento · baixar o original |

**Imagens**: o original fica privado em `storage/app/private/media/originals`; as versões (480, 960, 1600 e 2400 px em WebP e JPEG, nunca maiores que o original, e 1200×630 para compartilhamento) ficam em `storage/app/public/media` e são servidas em `/storage/...`. Processadas com Imagick: orientação aplicada, EXIF/GPS removidos, perfil de cor mantido, sem marca d'água.

**Obras de teste**: `bash scripts/import-dev-artworks.sh` importa `dev-data/series/<série>/<TÍTULO> - <altura>x<largura>cm - <ano>.jpg` (pasta fora do Git) com status e preços fictícios. `bash scripts/check-media.sh` resume as imagens processadas.

## Traduções (etapa 4)

- Ao salvar em português, a fila traduz EN e ES pelo LibreTranslate (`TRANSLATION_PROVIDER=libretranslate`; `none` desliga). O fornecedor fica atrás da interface `App\Domain\Localization\Translator` — para trocar, crie outra implementação e registre em `AppServiceProvider`.
- Estados: **automática** (pode ser refeita a cada mudança do português), **revisada** (editada por alguém; nunca é sobrescrita sozinha), **desatualizada** (revisada, mas o português mudou depois), **ausente** (o site mostra o português).
- Nomes de séries, técnicas e categorias são traduzidos à mão (sem glossário no LibreTranslate).
- Painel: `/traducoes` (progresso por idioma, filtros, gerar/retraduzir) e avisos por idioma no editor de obra (`/obras/:id?idioma=en`).
- API: `GET admin/translations?locale=en&state=&type=&q=`, `GET admin/translations/progress`, `POST admin/translations/{type}/{id}/{locale}/auto`.
- `php artisan translations:sync --type=artwork` agenda o que falta (ex.: após importar conteúdo). `bash scripts/translate-dev.sh` faz isso no ambiente local e mostra o resultado.

## Painel (etapa 3b)

http://localhost:4201 — entre com o administrador de teste (`backend/database/seeders/DevAdminSeeder.php`).

| Rota | Tela |
|---|---|
| `/entrar` · `/esqueci-a-senha` · `/redefinir-senha` · `/definir-senha` | Login, pedido de link, nova senha (link do e-mail) e primeira senha (convite) |
| `/obras` | Lista com busca, filtros por status e série, status editável na linha, miniatura e selos de tradução |
| `/obras/nova` · `/obras/:id` | Editor: dados, textos por idioma (PT/EN/ES), imagens (arrastar e soltar, progresso, processamento, ordem, principal), vídeo, status e preço, SEO com prévia; aviso de alterações não salvas |
| `/series` · `/tecnicas` · `/categorias` | Nome por idioma, ordem, exclusão bloqueada quando em uso |
| `/dashboard` | Tela inicial: métricas do site (etapa 8) |
| `/midia` | Biblioteca: busca, filtros (tipo, sem uso, sem texto alternativo, com falha), onde cada arquivo é usado, texto alternativo e legenda por idioma, baixar original, reprocessar, excluir só sem uso |
| `/seo` | Padrões (complemento do título, descrição padrão, imagem ao compartilhar, situação da indexação) e lista de todas as páginas públicas por idioma com o título/descrição reais, problemas (longo, curto, ausente, repetido, sem tradução) e edição rápida |
| `/configuracoes/site` | Textos do site por idioma (nome, rodapé, avisos de vendida/reservada, preço sob consulta), regra de preço, fundo da moldura, redes sociais, prazos de guarda |
| `/administradores` | Convidar, reenviar convite, desativar/reativar e excluir (não vale para si mesmo nem para o último ativo) |

A API fica em `environment.apiBaseUrl` (`frontend/projects/admin/src/environments/environment.ts`); o painel envia o cookie de sessão e o cabeçalho `X-XSRF-TOKEN` (interceptador em `core/api/api.interceptor.ts`).

Limites do PHP no ambiente: upload 30 MB, memória 1024 MB, 60 s (`docker/php/php.ini`).

## Métricas e Dashboard (etapa 8)

- **Coleta sem cookies**: o site manda lotes por `navigator.sendBeacon` para `POST /api/v1/public/analytics/events` (corpo JSON em `text/plain`, até 20 eventos, 120 lotes/min por IP). Tipos: `page_view`, `artwork_view`, `whatsapp_click`, `instagram_click`, `email_cta_click`; `contact_submit` é gravado pelo próprio formulário. Quem pede "não rastrear" (DNT/Global Privacy Control) não é contado; robôs são descartados.
- **Pseudonimização**: `visitor_day_hash = SHA-256(sal do dia + IP + User-Agent + host)`; o sal é aleatório e expira com o dia (cache). IP e User-Agent nunca são gravados — deles só saem, em memória, país, aparelho e o hash.
- **Origem**: canal (direto, busca, social, outros sites, campanha UTM), domínio de referência e UTM só na página de entrada; navegação interna fica como `internal` e não conta como origem.
- **País (P-19)**: `GEOIP_DRIVER=mmdb` com a base gratuita DB-IP Lite (`php artisan geoip:update`, ~8 MB, fora do Git, atualizada todo mês) ou `none` (país desconhecido). Ligada, o rodapé do site mostra o crédito "IP Geolocation by DB-IP" exigido pela licença CC BY 4.0. No ambiente local os IPs são da rede do Docker, então o país aparece como desconhecido.
- **Agregação**: `php artisan analytics:aggregate` (todo dia 00:10, fuso de São Paulo) consolida os dias encerrados em `analytics_daily_*` e apaga os brutos com mais de 90 dias (`site_settings.analytics_raw_retention_days`). O dia de hoje é calculado na hora.
- **Painel** `/dashboard` (tela inicial após o login): Hoje (por hora) · 7 dias · 30 dias · personalizado (até 366 dias); KPIs com variação sobre o período anterior; acessos por dia/hora; contato por obra; obras mais vistas; origens; países; idiomas e aparelhos. Visitantes únicos do período = soma dos únicos de cada dia (P-18). API: `GET admin/dashboard?from=AAAA-MM-DD&to=AAAA-MM-DD`.
- **Dados de exemplo** (só local): `docker compose run --rm api php artisan dev:sample-analytics --fresh` cria ~45 dias de visitas fictícias.

## Especificação (na ordem pedida)

| # | Seção | Arquivo |
|---|---|---|
| 1–2 | Conceito do produto · Mapa do site e fluxos | [docs/01-conceito-mapa-e-fluxos.md](docs/01-conceito-mapa-e-fluxos.md) |
| 3 | Telas públicas | [docs/02-telas-publicas.md](docs/02-telas-publicas.md) |
| 4 | Telas do painel administrativo | [docs/03-telas-painel-administrativo.md](docs/03-telas-painel-administrativo.md) |
| 5 | Design system | [docs/04-design-system.md](docs/04-design-system.md) |
| 6 | Arquitetura de software e tecnologia | [docs/05-arquitetura.md](docs/05-arquitetura.md) |
| 7 | Interação, responsividade e estados | [docs/06-interacao-responsividade-estados.md](docs/06-interacao-responsividade-estados.md) |
| 8 | Banco de dados (ER e documentação) | [docs/07-banco-de-dados.md](docs/07-banco-de-dados.md) |
| 9 | SQL DDL inicial (MySQL) | [backend/database/sql/schema_v1.sql](backend/database/sql/schema_v1.sql) |
| 10 | Decisões assumidas e pendências | [docs/09-decisoes-e-pendencias.md](docs/09-decisoes-e-pendencias.md) |

Diagramas em Mermaid (renderizam no GitHub, GitLab, VS Code com extensão e na maioria dos editores Markdown).

Convenção: **S-xx** = suposição adotada; **P-xx** = ponto a confirmar com recomendação.
