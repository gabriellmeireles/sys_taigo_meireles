# Tutorial do painel — site Taigo Meireles

Guia passo a passo para quem cuida do site: cadastrar obras, escrever os textos, responder mensagens e acompanhar as visitas. Tudo é feito pelo **painel administrativo**, sem precisar de programador.

> Os prints foram feitos no ambiente de testes, com obras e textos de exemplo. No site oficial o endereço do painel é **admin.taigomeireles.com**.

## Antes de começar

- **O português é a língua de origem.** Você escreve tudo em português; o painel gera o inglês e o espanhol automaticamente, e você pode revisar.
- **Salvar publica na hora.** Não existe rascunho: ao clicar em *Salvar* ou *Salvar e publicar*, o site já mostra a mudança.
- **Campos com \*** são obrigatórios. Os textos cinza abaixo de cada campo explicam o que vai nele.
- **Textos longos** (descrições, biografia, apresentação) usam um **editor visual**: o texto já aparece formatado enquanto você escreve. Barra de botões: **N** (negrito), *I* (itálico), link, **T** (título), **T** pequeno (subtítulo), lista, lista numerada, citação, desfazer e refazer. Selecione o trecho e clique no botão. **Enter** abre outro parágrafo e **Shift+Enter** quebra a linha. Atalhos: Ctrl+B, Ctrl+I, Ctrl+K (link), Ctrl+Z (desfazer). Para um link, selecione o texto, clique no botão de link e digite o endereço (`site.com.br`, um e-mail ou um caminho do site, como `/pt/contato`).
- **Textos curtos** (resumos, legendas, citações, introduções e marcos da linha do tempo) aceitam só negrito, itálico e quebra de linha (Enter).
- **Imagens:** JPG, PNG, TIFF ou WebP, até 30 MB cada. O painel guarda o original sem mexer e cria versões leves para o site.
- **Por segurança**, a sessão termina depois de 1 hora sem uso. É só entrar de novo.

## 1. Entrar no painel

![Tela de entrada do painel](../../frontend/projects/admin/public/tutorial/img/01-entrar.jpg)

1. Abra o endereço do painel no navegador.
2. Digite seu **e-mail** e sua **senha**. O ícone do olho mostra a senha enquanto você digita.
3. Clique em **Entrar**. Você chega ao **Dashboard**.

Depois de 5 tentativas erradas seguidas, o painel pede para esperar um minuto antes de tentar de novo.

### Esqueci minha senha

![Tela para recuperar a senha](../../frontend/projects/admin/public/tutorial/img/02-esqueci-senha.jpg)

1. Na tela de entrada, clique em **Esqueci minha senha**.
2. Digite o e-mail cadastrado e envie.
3. Abra o e-mail que chegar e clique no link (vale por 60 minutos).
4. Escolha a nova senha (mínimo de 12 caracteres) e entre normalmente.

Por segurança, a mensagem na tela é a mesma exista ou não uma conta com aquele e-mail.

### Sair

Clique em **Sair**, no canto superior direito. **Ver o site ↗** abre o site público em outra aba.

## 2. Dashboard: as visitas do site

O Dashboard é a primeira tela do painel. Ele mostra como o site está sendo visitado, **sem usar cookies** e sem guardar dados pessoais de quem visita.

![Dashboard com os números do período](../../frontend/projects/admin/public/tutorial/img/03-dashboard.jpg)

1. Escolha o período no topo: **Hoje**, **7 dias**, **30 dias** ou **Personalizado** (escolha as datas *De* e *Até*).
2. Os cartões mostram **Acessos**, **Visitantes únicos**, **Mensagens recebidas**, **Cliques no WhatsApp** e **Cliques no Instagram**. A seta indica se subiu ou caiu em relação ao período anterior do mesmo tamanho.
3. Role a página para ver os gráficos: **Acessos por dia**, **Contato por obra** (quais obras geram mais conversas por WhatsApp, Instagram e formulário), **Obras mais vistas**, **De onde vêm as visitas** (Google, redes sociais, links), **Países** e **Idiomas e aparelhos**.

![Gráficos e contato por obra](../../frontend/projects/admin/public/tutorial/img/04-dashboard-graficos.jpg)

Embaixo de cada gráfico, **Ver os números em tabela** mostra os mesmos dados em forma de lista.

## 3. Mensagens

Tudo que os visitantes enviam pelo formulário do site chega aqui (e também por e-mail). O número vermelho ao lado de **Mensagens**, no menu, mostra quantas ainda não foram lidas.

![Menu com o aviso de mensagens não lidas](../../frontend/projects/admin/public/tutorial/img/05-menu-mensagens.jpg)

![Caixa de entrada com uma mensagem aberta](../../frontend/projects/admin/public/tutorial/img/11-mensagem.jpg)

1. Clique em **Mensagens** no menu.
2. Use **Todas**, **Não lidas** e **Lidas** para filtrar, ou a busca por nome, e-mail ou texto.
3. Clique numa mensagem para ler. Ela fica marcada como lida.
4. Quando a mensagem foi enviada da página de uma obra, aparece **Obra: …** com links para ver a obra no site ou editá-la.
5. Para responder, clique em **Responder por e-mail** (abre seu programa de e-mail com o endereço do visitante) ou **WhatsApp**, quando ele deixou o telefone.
6. **Marcar como não lida** devolve o aviso; **Excluir** apaga a mensagem.
7. Para várias de uma vez, marque as caixinhas à esquerda (ou **Selecionar todas desta página**) e escolha a ação.

Embaixo aparece se o aviso para o ateliê e a confirmação para o visitante foram enviados. Se algum falhou, há um botão para **reenviar**.

As mensagens são apagadas automaticamente depois do prazo escolhido em **Ajustes → Site** (padrão: 24 meses).

## 4. Obras

### A lista de obras

![Lista de obras](../../frontend/projects/admin/public/tutorial/img/20-obras.jpg)

- **+ Nova obra** cadastra uma obra.
- Busque pelo título ou filtre por **Status** e **Série**.
- A coluna **Status** pode ser trocada direto na lista (Disponível, Reservada, Vendida), sem abrir a obra.
- **Preço** mostra os valores, ou *oculto* quando a obra não exibe preço.
- **Traduções** mostra se o inglês (EN) e o espanhol (ES) estão ◌ *Automática*, ✓ *Revisada* ou — *Ausente*.
- Clique no título para editar.

### Cadastrar uma obra

![Formulário de nova obra](../../frontend/projects/admin/public/tutorial/img/21-obra-nova.jpg)

1. Clique em **+ Nova obra**.
2. Em **Dados**, preencha **Título** e **Ano** (obrigatórios), as dimensões em centímetros (altura × largura; profundidade é opcional) e escolha **Série**, **Técnica** e **Categoria**. Se faltar uma opção, cadastre antes em *Séries*, *Técnicas* ou *Categorias* (seção 5).
3. Escreva a **Descrição** da obra. Use **Observação sobre as dimensões** para casos como dípticos.
4. Em **Imagens**, arraste as fotos para a área tracejada ou clique em *selecione os arquivos*. Pode enviar várias; **a primeira vira a principal**. Use as setas ↑ ↓ para mudar a ordem e **Remover** para tirar uma foto.
5. Se a foto já está no site, use **Escolher da Mídia** (veja abaixo).
6. **Vídeo** (opcional): cole o link do YouTube. O vídeo só carrega quando o visitante clica.
7. Em **Status e preço**, escolha o status. Os preços em reais e dólares são opcionais; marque **Exibir preço no site** para mostrá-los. Sem essa opção, o site mostra *Preço sob consulta*. Obras vendidas ou reservadas nunca mostram preço.
8. Em **SEO e compartilhamento** você pode ajustar o endereço da página e o texto que aparece no Google e nas prévias do WhatsApp. Se deixar vazio, o painel usa o título e a descrição. A prévia logo abaixo mostra como vai ficar.
9. Clique em **Salvar e publicar**. A obra já aparece no site, e as traduções para inglês e espanhol são geradas em seguida.

### Escolher uma imagem que já está na Mídia

![Janela Escolher da Mídia](../../frontend/projects/admin/public/tutorial/img/23-obra-escolher-midia.jpg)

1. Clique em **Escolher da Mídia**.
2. Busque pelo nome do arquivo e clique nas imagens desejadas (pode marcar várias).
3. Clique em **Usar selecionadas**.

Essa opção existe em todos os lugares que pedem imagem: obras, exposições, ateliê, imprensa, páginas, séries e SEO.

### Editar, traduzir e excluir

![Edição de uma obra](../../frontend/projects/admin/public/tutorial/img/22-obra-editar.jpg)

- As abas no topo — **PT (origem)**, **EN** e **ES** — trocam o idioma dos textos. Veja como revisar uma tradução na seção 11.
- Mudou algo? Clique em **Salvar e publicar**.
- **Excluir obra** fica no rodapé e pede confirmação. Não há lixeira: a exclusão é definitiva. Para tirar uma obra do ar sem perdê-la, prefira marcá-la como *Vendida*.

## 5. Séries, técnicas e categorias

Toda obra tem **uma série, uma técnica e uma categoria**. As três telas funcionam do mesmo jeito.

![Lista de séries](../../frontend/projects/admin/public/tutorial/img/25-series.jpg)

![Cadastrar uma nova série](../../frontend/projects/admin/public/tutorial/img/28-serie-nova.jpg)

1. Clique em **+ Nova série** (ou técnica, ou categoria).
2. Escreva o nome em português. Os nomes em inglês e espanhol são opcionais e **traduzidos à mão** (nomes de série costumam ser títulos próprios). Vazio, o site usa o português.
3. Clique em **Salvar**.
4. As setas ↑ ↓ definem a ordem em que aparecem nos filtros do site.
5. **Editar** muda o nome; **Excluir** só funciona quando nenhuma obra usa o item.

| Técnicas | Categorias |
|---|---|
| ![Técnicas](../../frontend/projects/admin/public/tutorial/img/26-tecnicas.jpg) | ![Categorias](../../frontend/projects/admin/public/tutorial/img/27-categorias.jpg) |

## 6. Páginas

Aqui ficam os textos das páginas fixas do site: Início, Sobre, Galeria, Obras disponíveis, Exposições, Ateliê, Imprensa, Contato, Política de Privacidade e Termos de Uso.

![Lista de páginas](../../frontend/projects/admin/public/tutorial/img/30-paginas.jpg)

### Textos da página

![Edição dos textos de uma página](../../frontend/projects/admin/public/tutorial/img/31-pagina-editar.jpg)

1. Clique em **Editar** na página desejada.
2. Em **Textos**, ajuste o **Título** e a **Introdução** (o texto curto no topo). O endereço da página é fixo.
3. Os campos **Título para buscadores** e **Descrição para buscadores** são opcionais.
4. Clique em **Salvar textos**.

### Seções (blocos da página)

Início e Sobre são montadas por **seções**: obra em destaque, manifesto, biografia, trajetória, imagem com texto e outros blocos.

![Lista de seções da página Sobre](../../frontend/projects/admin/public/tutorial/img/34-pagina-secoes.jpg)

1. Use ↑ ↓ para mudar a ordem dos blocos.
2. **Ocultar** tira o bloco do site sem apagar (e **Mostrar** traz de volta).
3. **Editar** abre o bloco; **Excluir** apaga.
4. **+ Adicionar seção** cria um bloco novo: escolha o **Tipo de bloco**, preencha os campos e clique em **Salvar seção**.

![Nova seção](../../frontend/projects/admin/public/tutorial/img/32-pagina-secao.jpg)

![Edição de uma seção](../../frontend/projects/admin/public/tutorial/img/33-pagina-secao-editar.jpg)

## 7. Exposições

![Lista de exposições](../../frontend/projects/admin/public/tutorial/img/35-exposicoes.jpg)

O site separa sozinho as exposições em **Em cartaz**, **Futuras** e **Passadas**, pelas datas.

![Edição de uma exposição](../../frontend/projects/admin/public/tutorial/img/36-exposicao-editar.jpg)

1. Clique em **+ Nova exposição** (ou em **Editar**).
2. **Datas e local:** início (obrigatório), fim (vazio = evento de um dia), nome do local, cidade, país (sigla de 2 letras, como BR ou PT) e o site do local.
3. **Textos:** título, resumo (aparece na lista) e o texto completo.
4. **Imagens e vídeo:** imagem de capa, galeria de fotos (com ordem e remoção) e um vídeo do YouTube opcional.
5. **Obras exibidas:** marque as obras que estiveram na exposição. Elas aparecem na página da exposição.
6. Clique em **Salvar**.

## 8. Ateliê

A página Ateliê mostra fotos e vídeos do espaço, do processo e dos bastidores, num mosaico.

![Itens do ateliê](../../frontend/projects/admin/public/tutorial/img/40-atelie.jpg)

![Novo item do ateliê](../../frontend/projects/admin/public/tutorial/img/41-atelie-novo.jpg)

1. Clique em **+ Novo item**.
2. Escolha o **Tipo** (foto ou vídeo do YouTube), o **Tema** (O espaço, Processo ou Bastidores) e o **Formato no mosaico** (normal, larga ou alta).
3. Envie a foto ou escolha da Mídia, e escreva título e legenda (opcionais).
4. Salve. Use ← → nos cartões para mudar a ordem; **Editar** e **Excluir** ficam abaixo das setas.

## 9. Imprensa

Matérias, entrevistas, vídeos, links e documentos (como o release ou a biografia em PDF).

![Lista da imprensa](../../frontend/projects/admin/public/tutorial/img/45-imprensa.jpg)

![Edição de um item de imprensa](../../frontend/projects/admin/public/tutorial/img/46-imprensa-editar.jpg)

1. Clique em **+ Novo item**.
2. Escolha o **Tipo** (Matéria, Entrevista, Vídeo, Documento PDF ou Link), o **Veículo** e a **Data de publicação**.
3. Conforme o tipo, informe o **Link externo**, o **Vídeo do YouTube** ou envie o **PDF** (até 30 MB). O PDF só fica público enquanto o item existir.
4. Marque **Faz parte do kit de imprensa** para destacá-lo no kit.
5. Escolha uma **Capa** (opcional), escreva título e resumo e clique em **Salvar**.

## 10. Mídia

A biblioteca com todas as imagens e PDFs enviados ao site.

![Biblioteca de mídia](../../frontend/projects/admin/public/tutorial/img/50-midia.jpg)

- **Enviar:** arraste arquivos para a área tracejada ou clique em *selecione arquivos*. Pode enviar vários de uma vez; cada um tem sua barra de progresso.
- **Buscar e filtrar:** busca pelo nome; **Tudo / Imagens / PDFs**; **Mostrar** (sem uso, sem texto alternativo, com falha); **Onde é usado** (em obras, exposições, ateliê, imprensa, páginas, séries ou SEO).
- Os selos no cartão avisam **Sem texto alt.** e se o arquivo está **Em uso** ou **Sem uso**.

### Detalhe de um arquivo

![Detalhe de uma imagem](../../frontend/projects/admin/public/tutorial/img/51-midia-detalhe.jpg)

Clique num arquivo para ver:

1. **Situação, dimensões e tamanho** do original e das versões otimizadas.
2. **Baixar original:** o arquivo exatamente como foi enviado.
3. **Substituir arquivo:** troca a foto (ou o PDF) por outra, **mantendo todos os lugares onde ela é usada**. Útil para trocar a foto de uma obra por uma versão melhor sem reescolher em cada página. Imagem só troca por imagem, PDF por PDF. Depois de trocar, confira se o texto alternativo ainda descreve a imagem nova.
4. **Gerar versões de novo / Reprocessar:** refaz as versões otimizadas (use se aparecer *Falhou*).
5. **Onde é usado:** a lista de obras, exposições e páginas que usam o arquivo, com links.
6. **Texto alternativo e legenda** por idioma. O texto alternativo descreve a imagem para quem usa leitor de tela e ajuda no Google. Ex.: *“Pintura a óleo de um tigre laranja sobre fundo azul”*. Clique em **Salvar textos**.
7. **Excluir arquivo** só funciona quando ele não é usado em lugar nenhum.

## 11. Traduções

O site existe em português, inglês e espanhol. O português é a origem; o inglês e o espanhol são traduzidos automaticamente e devem ser **revisados**.

![Central de traduções](../../frontend/projects/admin/public/tutorial/img/55-traducoes.jpg)

1. Clique em **Traduções** no menu. O topo mostra quanto de cada idioma já foi revisado.
2. Escolha o **Idioma** (EN ou ES) e filtre por **Estado**:
   - ◌ **Automática**: traduzida pela máquina, ainda não revisada;
   - **Desatualizada**: o português mudou depois da tradução;
   - — **Ausente**: ainda sem tradução;
   - ✓ **Revisada**: conferida por você.
3. Clique em **Revisar** numa linha. Abre o item já na aba do idioma.

![Revisando uma tradução](../../frontend/projects/admin/public/tutorial/img/56-traducao-revisar.jpg)

4. Abaixo de cada campo aparece o texto original em português. Corrija o que for preciso.
5. Clique em **Salvar e publicar**. A tradução passa a *Revisada*.
6. **Retraduzir automaticamente** pede uma nova tradução à máquina (substitui o texto atual daquele idioma).

Nomes de séries, técnicas e categorias não são traduzidos pela máquina: escreva-os em *Séries*, *Técnicas* e *Categorias*.

## 12. SEO (Google e redes sociais)

SEO é como o site aparece no Google e nas prévias de link do WhatsApp, Instagram e outras redes.

![Padrões de SEO](../../frontend/projects/admin/public/tutorial/img/60-seo.jpg)

1. **Padrões do site:** o complemento do título (ex.: *“Galeria — Taigo Meireles”*), a descrição padrão e a **imagem ao compartilhar** usada quando a página não tem imagem própria (ideal: horizontal, 1200 × 630 px).
2. O aviso **Indexação desligada** aparece só no ambiente de testes. No site oficial ela é ligada.
3. Clique em **Salvar padrões**.

![Páginas do site no SEO](../../frontend/projects/admin/public/tutorial/img/62-seo-lista.jpg)

4. Em **Páginas do site**, cada página e obra mostra o título e a descrição que o Google recebe, com alertas como *Descrição repetida*, *Descrição curta* ou *Título longo*. Marque **Só com problemas** para ver apenas as que precisam de atenção.
5. Clique em **Editar** para escrever um texto próprio. Vazio, o painel usa o padrão.

![Editando o SEO de uma página](../../frontend/projects/admin/public/tutorial/img/61-seo-editar.jpg)

## 13. Ajustes

### Contato

![Ajustes de contato](../../frontend/projects/admin/public/tutorial/img/65-contato.jpg)

- **E-mail que recebe as mensagens:** para onde vão as mensagens do formulário (não aparece no site). **Enviar e-mail de teste** confirma que está chegando; salve antes de testar um endereço novo.
- **WhatsApp:** número com código do país e DDD (ex.: +55 11 99999-9999). Vazio, o botão some do site.
- **Instagram:** o usuário (sem @) e, se quiser, o endereço do perfil.
- **E-mail público, telefone e cidade** (opcionais): aparecem no rodapé e na página Contato.
- **Mensagens pré-preenchidas** por idioma: o texto que já vem escrito quando o visitante clica em WhatsApp numa obra. Use `{titulo}`, `{ano}` e `{url}` para incluir os dados da obra. O Instagram não aceita texto pronto: o site copia a referência para o visitante colar.

### Respostas automáticas

![Respostas automáticas](../../frontend/projects/admin/public/tutorial/img/66-respostas.jpg)

Quem envia o formulário recebe uma confirmação no idioma em que estava navegando.

1. Escolha o idioma (PT, EN, ES) e ligue ou desligue **Enviar confirmação**.
2. Escreva o **Assunto** e o **Texto**. Use `{nome}`, `{mensagem}` e `{site}`.
3. A **pré-visualização** mostra como vai chegar. **Enviar teste para mim** manda um exemplo para o seu e-mail.
4. Clique em **Salvar**.

### Site

![Ajustes do site](../../frontend/projects/admin/public/tutorial/img/67-site.jpg)

- **Textos do site** por idioma: nome do site, frase do rodapé, avisos de obra vendida e reservada e o texto de *preço sob consulta*.
- **Obras e preços:** *Mostrar preço só em obras disponíveis* (recomendado ligado) e a cor do fundo da moldura das obras.
- **Redes sociais:** outros perfis do artista (Facebook, YouTube, Behance…).
- **Guarda de dados:** por quanto tempo guardar as mensagens (12, 24, 36 meses ou até você excluir) e o detalhe das visitas.
- Clique em **Salvar**.

## 14. Administradores e Minha conta

### Convidar outra pessoa

![Administradores](../../frontend/projects/admin/public/tutorial/img/70-administradores.jpg)

![Convidar administrador](../../frontend/projects/admin/public/tutorial/img/72-convidar.jpg)

1. Em **Administradores**, clique em **+ Convidar administrador**.
2. Informe **nome** e **e-mail** e clique em **Enviar convite**.
3. A pessoa recebe um e-mail com um link (válido por 72 horas) para criar a própria senha.

Todos os administradores têm as mesmas permissões. Você pode desativar ou excluir outros administradores, mas não a si mesmo nem o último administrador ativo.

### Minha conta

![Minha conta](../../frontend/projects/admin/public/tutorial/img/71-minha-conta.jpg)

- **Dados:** seu nome e o e-mail usado para entrar. Clique em **Salvar dados**.
- **Alterar senha:** digite a senha atual e a nova duas vezes (mínimo de 12 caracteres). Ao trocar, outros navegadores onde você estava conectado são desconectados.

## 15. Como fica no site

Tudo o que você cadastra no painel aparece assim para os visitantes.

![Página inicial do site](../../frontend/projects/admin/public/tutorial/img/80-site-inicio.jpg)

![Galeria de obras](../../frontend/projects/admin/public/tutorial/img/81-site-galeria.jpg)

A **página da obra** mostra as fotos, os dados, o status, o preço (quando liberado) e os botões para consultar pelo WhatsApp, Instagram ou e-mail.

![Página de uma obra](../../frontend/projects/admin/public/tutorial/img/82-site-obra.jpg)

| Obras disponíveis | Exposições |
|---|---|
| ![Obras disponíveis](../../frontend/projects/admin/public/tutorial/img/83-site-disponiveis.jpg) | ![Exposições](../../frontend/projects/admin/public/tutorial/img/84-site-exposicoes.jpg) |

| Contato | No celular |
|---|---|
| ![Página de contato](../../frontend/projects/admin/public/tutorial/img/85-site-contato.jpg) | ![Página da obra no celular](../../frontend/projects/admin/public/tutorial/img/86-site-celular.jpg) |

## Dúvidas frequentes

**Mudei um texto e o site não mudou.** Confira se clicou em *Salvar*. Depois recarregue a página do site (Ctrl+F5 no computador).

**A foto ficou "Processando".** As versões para o site levam alguns segundos. Se aparecer *Falhou*, abra o arquivo na *Mídia* e clique em *Reprocessar*.

**Quero trocar a foto de uma obra.** Na *Mídia*, abra a foto e use *Substituir arquivo*: a obra e todas as páginas que usam a foto passam a mostrar a nova.

**Como esconder o preço?** Desmarque *Exibir preço no site* na obra. Obras vendidas e reservadas nunca mostram preço.

**A tradução automática ficou estranha.** Abra *Traduções*, clique em *Revisar*, corrija e salve. A tradução passa a *Revisada* e não é trocada sozinha.

**Excluí sem querer.** Não há lixeira: exclusões são definitivas. Por isso o painel sempre pede confirmação.
