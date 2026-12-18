# Arquitetura do CMS Headless

12 de dezembro de 2026 · Tiago

> Cópia do documento de arquitetura escrito no claude.ai ([original](https://claude.ai/artifact/GQZg2HjXRkr3SGnBEY5ZhU)), com o estado das tarefas a 18 de dezembro de 2026 (atualizado no PR 24, com tudo o que entrou até ao PR 23). A partir de agora é este ficheiro a referência: quando uma decisão ou uma tarefa mudar, atualiza-o no mesmo PR. O resumo do projeto e as regras de trabalho estão em [`docs/PROJETO.md`](PROJETO.md).

## Visão geral

O CMS é uma base única que se copia para cada cliente: cada cópia é um projeto Laravel próprio, com uma só base de dados, um só site e um design feito à medida. A base que se mostra ao cliente já traz páginas montadas com componentes, coleções (projetos, equipa, artigos), ficheiros, menus e definições do site.

O que já existia com o PR 3 (hoje no `main`) e se mantém:

- **Laravel 13 / PHP 8.4**, API de administração com tokens Sanctum e API pública só de leitura com chaves API.
- **Painel Vue 3 + Tailwind 4** em `/admin`, com coleções, registos, revisões, ficheiros, webhooks, membros e utilizadores.
- **Modelo de conteúdo flexível**: coleções com campos tipados (17 tipos, incluindo `blocks` e `repeater`) e registos guardados em JSON.
- **Um site por instalação**: a tabela `sites` fica com uma linha; o guia NOVO-CLIENTE.md explica a cópia por cliente.
- **SDK JS** em `packages/cms-client` e site de demonstração em `/` (Blade).

O que este documento desenhou para a visão do Tiago, e que já está todo no `main`: um **construtor de páginas** com componentes e **pré-visualização ao vivo**, menus, definições do site com identidade visual (e o ecrã Aparência), e uma forma clara de **ver a base de dados** num cliente como o DBeaver. Depois vieram o caixote, a verificação em dois passos, as imagens em vários tamanhos e os rascunhos das páginas publicadas; o estado de cada funcionalidade está em [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md).

Princípios de arquitetura:

1. **Os componentes vivem no código**, não na base de dados. Cada componente é uma classe PHP (os campos) e uma view Blade (o aspeto). Assim o design de cada cliente é só trocar views e acrescentar componentes.
2. **A pré-visualização usa as mesmas views que o site público**. O que se vê no editor é exatamente o que o visitante vai ver.
3. **Uma só fonte de validação**: os campos dos componentes usam os mesmos tipos e validadores que os campos das coleções (`FieldTypes`).
4. **Funciona igual em SQLite e PostgreSQL**: PostgreSQL em desenvolvimento local e em produção; o CI testa também SQLite.

## Modelo de dados

As 11 tabelas atuais ficam; juntam-se 6 novas para páginas, menus, histórico e formulários. Todas as colunas JSON são `jsonb` em PostgreSQL e texto em SQLite, sem SQL específico de um motor.

**Tabelas que já existem**

| Tabela | Para que serve | Colunas principais |
| --- | --- | --- |
| users | Contas do painel | name, email, password, is\_super\_admin, two\_factor\_secret, two\_factor\_recovery\_codes, two\_factor\_confirmed\_at (verificação em dois passos, PR 16; os dois primeiros cifrados) |
| sites | O site do cliente (uma linha) | name, slug, domains, settings (JSON) |
| site\_user | Quem pode editar e com que papel | site\_id, user\_id, role (owner, editor, viewer) |
| api\_keys | Chaves da API pública | prefix, key\_hash, abilities, expires\_at, revoked\_at |
| collections | Tipos de conteúdo (Projetos, Equipa…) | handle, kind (collection, singleton), settings |
| fields | Campos de cada coleção | handle, label, type, options, is\_required, sort\_order |
| entries | Registos de cada coleção | status, slug, data (JSON), published\_at |
| entry\_revisions | Histórico de cada registo | entry\_id, status, data, user\_id |
| media | Ficheiros carregados | disk, path, mime\_type, size, width, height, alt, meta (com as cópias WebP em `meta.variants`, PR 17), file\_deleted\_at (o ficheiro já saiu do disco, PR 13), deleted\_at (caixote) |
| webhooks, webhook\_deliveries | Avisos para sistemas externos | url, events, secret / status\_code, attempt |

**Tabelas novas**

| Tabela | Para que serve | Colunas |
| --- | --- | --- |
| pages | Páginas do site, em árvore | id (uuid), site\_id, parent\_id, title, slug, path (único por site), template, status (draft, published, archived), blocks (JSON), seo (JSON: título, descrição, imagem, noindex), draft (JSON: as alterações por publicar de uma página visível, ou nulo; PR 18), edit\_version (sobe a cada alteração, para dois editores não se apagarem um ao outro; PR 23), sort\_order, published\_at, created\_by, updated\_by, timestamps, deleted\_at |
| page\_revisions | Histórico e reposição de páginas | page\_id, status, title, blocks, seo, user\_id, created\_at |
| menus | Menus do site (topo, rodapé) | site\_id, handle (único por site), name |
| menu\_items | Ligações de cada menu, com submenus | menu\_id, parent\_id, label, type (page, entry, url), page\_id, entry\_id, url, open\_in\_new\_tab, sort\_order |
| activity\_log | Quem fez o quê e quando | site\_id, user\_id, action, subject\_type, subject\_id, changes (JSON), created\_at |
| form\_submissions | Mensagens do formulário de contacto | site\_id, form (handle), data (JSON), ip\_hash, read\_at, created\_at |

**Decisões do modelo**

- **Páginas têm tabela própria** em vez de serem uma coleção. Precisam de árvore, caminho completo (`/servicos/web`), SEO e menus, que as coleções não têm. Os artigos, projetos e equipa continuam como coleções.
- **Os blocos de uma página ficam num só campo JSON** (`pages.blocks`), uma lista ordenada de `{id, type, data}`. Guardar a página inteira de uma vez torna simples a revisão, a reposição e a pré-visualização. O `id` de cada bloco é um uuid curto que o editor usa para selecionar o bloco na pré-visualização.
- **Identidade do site em `sites.settings`**: logótipo, cores, tipo de letra, contactos, redes sociais e SEO por omissão. Os campos destas definições são declarados no código, como os componentes.
- **Sem tabela de componentes**: a lista de componentes vem do código (secção seguinte), por isso cada cliente pode ter componentes diferentes sem migrações.
- **Fase 2** (só se um cliente pedir): `redirects` (from\_path, to\_path, status\_code) e pastas de ficheiros (`media_folders`).

**Ver a base de dados.** Em desenvolvimento, o PostgreSQL corre localmente e vê-se no DBeaver (gratuito), com os dados de ligação do ficheiro .env. O HeidiSQL só existe para Windows. A tarefa da base de dados fecha quando o Tiago abrir o DBeaver e vir as tabelas com os dados de demonstração.

**Uma base de dados por cliente.** Cada projeto de cliente tem a sua própria base de dados PostgreSQL e o seu próprio utilizador, com o nome do projeto (por exemplo `padaria_silva`, utilizador `padaria_silva`). Nenhum cliente partilha base de dados, utilizador ou ficheiros com outro, nem com a base de demonstração (`cms_headless`, utilizador `cms`). O utilizador de cada cliente só tem acesso à sua base de dados.

## Construtor de páginas e pré-visualização ao vivo

Uma página é uma lista de componentes (Herói, Slideshow, Texto, Imagem e texto, Galeria, Cartões, Testemunhos, Perguntas frequentes, Chamada para ação, Formulário de contacto, Lista de coleção). O editor mostra à esquerda os componentes, ao centro a página tal como vai ficar, e à direita os campos do componente escolhido. Cada alteração aparece na pré-visualização em menos de meio segundo, sem gravar.

**Como se define um componente**

Cada componente são dois ficheiros:

- `app/Blocks/HeroBlock.php`: nome, ícone, categoria e a lista de campos, com os mesmos tipos das coleções (`text`, `richtext`, `media`, `select`, `relation`…) e um tipo novo, `repeater`, para listas de itens dentro do bloco (cartões, perguntas, testemunhos).
- `resources/views/blocks/hero.blade.php`: o HTML do componente, com as classes do design do cliente.

Um `BlockRegistry` encontra todos os componentes e serve-os ao painel em `GET /api/admin/blocks`. O painel desenha o formulário de cada componente a partir dessa descrição, por isso um componente novo não precisa de código Vue. O campo `blocks` das coleções deve passar a usar o mesmo registo, para que um artigo também possa ser montado com componentes (ainda por fazer: ver as notas em [`PROJETO.md`](PROJETO.md#notas-por-resolver)).

**Como funciona a pré-visualização**

1. O editor abre um `iframe` com `/preview/pagina/{id}?token=…`. O token é assinado, curto (30 minutos) e só serve para essa página.
2. Essa rota desenha a página com o layout e as views do site público, e marca cada bloco com `data-block-id`.
3. Quando o Tiago muda um campo, o editor espera 300 ms e envia o rascunho inteiro (JSON, sem gravar) para `POST /api/admin/sites/{site}/preview/render`.
4. O servidor valida os blocos, desenha só o HTML e devolve-o. Como a pré-visualização tem a mesma origem que `/admin`, o editor troca diretamente o conteúdo de `[data-cms-blocks]` dentro do `iframe`, sem recarregar nem perder a posição.
5. O editor escuta os cliques em `[data-block-id]` dentro do `iframe` e abre os campos desse bloco. Arrastar na lista à esquerda reordena. Só um front-end separado precisaria de `postMessage`.
6. Botões de largura: computador (1280 px), tablet (768 px) e telemóvel (390 px).

```mermaid
sequenceDiagram
    participant E as Editor (/admin)
    participant S as Servidor Laravel
    participant I as iframe /preview/pagina/{id}
    E->>I: abre com token assinado (30 min)
    I->>S: GET /preview/pagina/{id}?token=…
    S-->>I: página com o layout e as views do site, blocos com data-block-id
    E->>S: POST /api/admin/sites/{site}/preview/render (rascunho, 300 ms depois de cada alteração)
    S-->>E: HTML dos blocos (nada é gravado)
    E->>I: troca o conteúdo de [data-cms-blocks]
    I-->>E: clique num [data-block-id] abre os campos desse bloco
```

O servidor desenha o rascunho com as mesmas views do site público; a base de dados só muda quando se grava ou publica.

**Gravar e publicar**

Cada gravação guarda uma versão (no máximo 50 por página). Publicar muda o estado para `published`, define `published_at` (agora ou numa data futura, com o agendamento) e dispara o webhook `page.published`. O botão "Ver no site" abre a página publicada.

- **Página já publicada (PR 18).** "Gravar" guarda o título, o layout, os blocos e o SEO na coluna `draft`, e o site continua com a versão publicada até "Publicar alterações". O endereço, a página-mãe e a ordem mudam logo. "Descartar alterações" esquece o rascunho e guarda uma versão com o conteúdo publicado (PR 23). Gravar só o rascunho e descartá-lo não mudam o `updated_at`, por isso o `lastmod` do sitemap e o `updated_at` da API pública só mudam quando o site muda (PR 23).
- **Duas pessoas na mesma página (PR 23).** O editor manda o `edit_version` que abriu em cada "Gravar" e "Publicar". Se entretanto outra pessoa gravou a página, o servidor responde 409 e não escreve nada; as alterações ficam no navegador e voltam a aparecer depois de recarregar. Um pedido sem `edit_version` (outros clientes da API) grava como antes.
- **Página inicial.** É a página de primeiro nível com o endereço vazio (`/`). "Tornar página inicial" (menu de cada página, `POST …/pages/{page}/home`, PR 20) passa outra página para lá, e a antiga fica com um endereço feito a partir do título.
- Um texto vazio (`""`) nos campos dos blocos, dos registos e das Definições é guardado como `null`, como a API já faz com os pedidos (PR 23).

**Se um cliente tiver um front-end separado** (Nuxt, Next, Astro), o contrato é o mesmo: o `iframe` aponta para o URL de pré-visualização desse front-end, que recebe o rascunho por `postMessage` (de outra origem, o editor não pode mexer no iframe diretamente) através de uma função do SDK (`cms.onPreview(callback)`). A base usa Blade, por isso este caso fica para quando aparecer.

## Funcionalidades do backend e API

A fase 1 tem 8 funcionalidades novas; tudo o que já existe (coleções, registos, revisões, ficheiros, webhooks, chaves API, membros, agendamento) mantém-se.

| # | Funcionalidade | Rotas principais | Fase |
| --- | --- | --- | --- |
| B1 | Registo de componentes (`BlockRegistry`, classes em `app/Blocks`, tipo `repeater`, validação de blocos) | `GET /api/admin/blocks` | 1 |
| B2 | Páginas: criar, editar, árvore, reordenar, duplicar, revisões, repor, publicar e agendar; rascunho de uma página publicada (PR 18), tornar página inicial (PR 20) | `/api/admin/sites/{site}/pages`, `…/pages/{page}/revisions`, `…/pages/reorder`, `…/pages/{page}/draft`, `…/pages/{page}/home` | 1 |
| B3 | Pré-visualização: token assinado, rota da página e desenho do rascunho | `GET /preview/pagina/{page}`, `POST /api/admin/sites/{site}/preview/render` | 1 |
| B4 | Site público em Blade: resolver o caminho, desenhar a página com os componentes, 404 | `GET /{path}` | 1 |
| B5 | API pública para páginas, menus e definições (com ficheiros e relações já resolvidos) | `GET /api/v1/pages?path=`, `/api/v1/menus/{handle}`, `/api/v1/settings` | 1 |
| B6 | Menus e itens, com submenus e ligações a páginas, registos ou URLs | `/api/admin/sites/{site}/menus` | 1 |
| B7 | Definições do site declaradas no código (identidade, contactos, redes, SEO por omissão; cabeçalho e rodapé, no ecrã Aparência, desde o PR 14) | `GET/PATCH /api/admin/sites/{site}/settings`, `POST /api/admin/sites/{site}/appearance/preview` (pré-visualização da Aparência, sem gravar) | 1 |
| B8 | Histórico de atividade (eventos de modelo para páginas, registos, ficheiros, utilizadores) | `GET /api/admin/sites/{site}/activity` | 1 |
| B9 | Formulário de contacto: guardar mensagem, aviso por email, anti-spam (limite + campo isco) | `POST /formularios/contacto` (rota do site, com CSRF), `/api/admin/sites/{site}/submissions` | 2 |
| B10 | Sitemap e robots | `GET /sitemap.xml`, `/robots.txt` | 2 |
| B11 | Imagens em vários tamanhos (feito no PR 17: cópias WebP em `media.meta.variants`, `variants` no objeto de cada ficheiro, `srcset` no site, `cms:media-variants`) e disco S3 (por fazer) | dentro de `media` | 2 |
| B12 | Redirecionamentos 301/302 | `/api/admin/sites/{site}/redirects` | 2 |

**Regras para todo o backend**

- Autorização por papel (`owner`, `editor`, `viewer`) com `authorizeSite()` em cada método, e validação no controlador ou na Action que grava. Foi a regra que o código seguiu desde o início; o gestor decidiu mantê-la a 13/12 (F14) em vez de mudar tudo para Form Requests e Policies.
- Respostas do painel (passo 2.8, S5): nenhum modelo sai inteiro (`response()->json($modelo)`, `toArray()`). Os modelos saem por API Resources em `app/Http/Resources`, cada um com a lista explícita de campos, sem o embrulho `data` que o painel não espera: `response()->json(new XResource($modelo))`, `XResource::collection($lista)` e, nas listas paginadas, `$paginador->through(fn ($m) => new XResource($m))`, para manter o formato plano do Laravel. Relações e contagens só com `whenLoaded` e `whenCounted`. Os Resources têm `#[PreserveKeys]`, para os campos JSON saírem como estão gravados. Ficaram como estavam as respostas que já eram listas explícitas: `Media::toPublicArray()` (a mesma da API pública e dos blocos), `FormSubmission::toAdminArray()` e os membros (a conta de quem entrou passou a sair pelo `AccountResource` no PR 16); as Definições e o catálogo de componentes não são modelos. Código novo usa sempre um Resource. O `AdminResponsesTest` fixa a lista de campos de cada resposta.
- Mensagens para o utilizador sempre em português de Portugal (`lang/pt_PT`), com os nomes dos campos do painel.
- Toda a lógica de gravar uma página numa Action (`SavePage`), como já existe `SaveEntry`, para o painel e os testes usarem o mesmo caminho.
- HTML de texto rico limpo pelo `HtmlCleaner` existente, também dentro dos blocos.
- Nenhum SQL específico de PostgreSQL fora de `if (DB::getDriverName() === 'pgsql')`.

## Estrutura do backoffice

O painel continua em Vue 3 + Tailwind 4 em `/admin`. A barra lateral está agrupada assim (cada grupo só aparece a quem tem o papel):

| Grupo | Ecrãs | Quem vê |
| --- | --- | --- |
| Conteúdo | Início (atividade recente, atalhos), Páginas, Coleções e registos, Ficheiros, Mensagens, Caixote (PR 13) | Todos; o Caixote só editores e owners |
| Site | Menus, Aparência (cabeçalho e rodapé, PR 14), Definições (identidade, contactos, SEO) | Menus para editores e owners; Aparência e Definições só para quem gere |
| Programadores | Construtor de coleções, Chaves API, Webhooks | Quem gere |
| Equipa | Membros, Utilizadores | Membros para quem gere; Utilizadores só para o super admin |

Fora da barra lateral: "A minha conta" (nome, palavra-passe e verificação em dois passos, PR 16), a entrada com recuperação da palavra-passe e o pedido do código de 6 algarismos.

**Editor de página** (o ecrã mais importante)

- **Barra de topo**: título, caminho, estado, desfazer e refazer, larguras (computador, tablet, telemóvel), Gravar, Publicar.
- **Painel esquerdo** (280 px): separadores "Estrutura" (lista dos blocos da página, arrastar para ordenar, duplicar, esconder, apagar) e "Adicionar" (catálogo de componentes com miniatura e pesquisa).
- **Centro**: a pré-visualização no `iframe`, com contorno no bloco escolhido e um botão "+" entre blocos para inserir ali.
- **Painel direito** (340 px): os campos do bloco escolhido, gerados a partir do registo de componentes; sem bloco escolhido, mostra os dados da página (título, caminho, página-mãe, SEO).
- Gravar automático do rascunho no navegador a cada alteração, para não se perder trabalho; aviso ao sair com alterações por gravar.

**Organização do código Vue**

- `resources/js/admin/views/`: um ficheiro por ecrã, como hoje.
- `resources/js/admin/components/ui/`: peças base reutilizáveis (botão, campo, tabela, modal, separadores, lista arrastável), para o design ser consistente.
- `resources/js/admin/page-builder/`: editor, pré-visualização, catálogo e formulário dinâmico, com o estado da página num só módulo (histórico para desfazer).
- O `FieldInput.vue` existente passa a ser usado também dentro dos blocos, com o novo `RepeaterInput.vue`.

## Estratégia de testes

Cada funcionalidade só entra com testes que provam o comportamento e os erros principais; o CI (PR 1) corre tudo em SQLite e em PostgreSQL 17 a cada PR.

| Nível | Ferramenta | O que cobre | Já existe |
| --- | --- | --- | --- |
| Funcionalidade (API) | PHPUnit, `php artisan test` | Cada rota: permissões por papel, validação, respostas, revisões, publicação, webhooks | Sim: 418 testes PHPUnit no `main` a 18/12 |
| Componentes | PHPUnit | Cada componente valida os seus campos e a sua view desenha sem erros com dados de exemplo | Sim (PR 11) |
| Pré-visualização | PHPUnit | Token inválido ou expirado é recusado; o rascunho não é gravado; HTML igual ao da página publicada | Sim (PR 7 e PR 11) |
| Base de dados | PHPUnit + CI | Migrações sobem e descem em SQLite e PostgreSQL; seeders de demonstração correm | Sim (PR 1 e PR 11) |
| Ponta a ponta | Playwright | Entrar, criar página, adicionar componentes, ver a pré-visualização mudar, publicar, abrir no site; papéis, 2FA, caixote, página inicial | Sim (PR 15 em diante), a 1280 e a 390 px |
| SDK | Testes do pacote | Funções novas (`getPage`, `getMenu`, `onPreview`) | Sim, parcial |

**Regras**

- Usar factories (criar `PageFactory`, `MenuFactory`, `MenuItemFactory`) em vez de criar dados à mão.
- Um teste por comportamento, com nome que diz o que prova.
- O agente de testes revê cada PR das outras áreas e acrescenta o que faltar; não reescreve testes que já passam.
- Playwright (`@playwright/test`) é dependência de desenvolvimento desde o PR 15, com o sim do Tiago. Corre no CI e no computador com `npm run e2e`.

## Divisão de tarefas por papel

O trabalho corre em 4 etapas; a base de dados abre caminho, o backend e o design do backoffice avançam em paralelo sobre o contrato da API deste documento, e o front-end só começa na etapa 3. Antes de tudo, o PR 3 deve ser fundido, porque todas as tarefas partem dele.

| Tarefa | Papel | O que entrega | Depende de | Etapa | Estado |
| --- | --- | --- | --- | --- | --- |
| DB1 | Base de dados | Migrações de pages, page\_revisions, menus, menu\_items, activity\_log, form\_submissions | PR 3 fundido | 1 | Feito (PR 7) |
| DB2 | Base de dados | Modelos, relações e factories (Page, PageRevision, Menu, MenuItem, ActivityLog, FormSubmission) | DB1 | 1 | Feito (PR 7) |
| DB3 | Base de dados | Seeder de demonstração: 5 páginas com componentes, menu do topo e do rodapé, definições do site | DB2, B1 | 2 | Feito (PR 11): 7 páginas publicadas, rascunho, página agendada, menus, Definições, imagens e coleções; site antigo retirado |
| DB4 | Base de dados | Ligar o .env ao PostgreSQL local, correr migrações e seeders, e guia curto para ver a base no DBeaver; fecha quando o Tiago vir as tabelas | DB3 | 2 | Feito: PostgreSQL local, Tiago viu as tabelas no DBeaver |
| B1 | Backend | Registo de componentes, tipo `repeater`, 10 componentes base (só campos) | PR 3 fundido | 1 | Feito (PR 7); o 11.º, Slideshow, no PR 14 |
| B2 | Backend | API de páginas com revisões, publicação e agendamento | DB2, B1 | 2 | Feito (PR 7) |
| B3 | Backend | Pré-visualização (token, rota, desenho do rascunho) | B2, F1 | 3 | Feito (PR 7) |
| B4–B5 | Backend | Site público por caminho e API pública de páginas, menus, definições; SDK | B2, B6, B7 | 3 | Feito (PR 8) |
| B6–B8 | Backend | Menus, definições do site, histórico de atividade | DB2 | 2 | Feito (PR 7) |
| B9–B10 | Backend | Formulário de contacto com ecrã Mensagens; sitemap e robots | B4 | 2 | Feito (PR 11) |
| D1 | Design backoffice | Peças base da interface (`components/ui`) e nova barra lateral | PR 3 fundido | 1 | Feito (PR 6) |
| D2 | Design backoffice | Ecrãs Páginas (árvore), Menus e Definições, primeiro com dados falsos | D1 | 2 | Feito (PR 6) |
| D3 | Design backoffice | Editor de página: estrutura, catálogo, formulário dinâmico, desfazer | D1, B1 | 2 | Feito (PR 6) |
| D4 | Design backoffice | Ligar o editor à pré-visualização ao vivo e à API real | D3, B2, B3 | 3 | Feito (PR 11) |
| T1 | Testes | Plano de testes e revisão dos testes atuais; base para CI do PR 1 | nenhuma | 1 | Feito (PR 5) |
| T2 | Testes | Testes de cada tarefa DB e B à medida que entram | cada tarefa | 1–3 | Contínuo; no PR 11, um teste por componente e um por fluxo principal |
| T3 | Testes | Playwright ponta a ponta do editor | D4, decisão 3 | 4 | Feito (PR 15): `tests/e2e` no CI, a 1280 e a 390 px; cada PR de painel acrescenta o seu fluxo |
| F1 | Front-end | Views Blade dos 10 componentes base e layout do site base (cabeçalho, rodapé com menus) | B1, referências do Tiago | 3 | Feito: estrutura no PR 11; design novo da fase 4 no PR 14 (cabeçalho em 4 formas, rodapé em 3, Slideshow e os componentes com o aspeto do protótipo aprovado) |
| F2 | Front-end | Afinar o design base e o primeiro design de cliente | F1, D4 | 4 | Design base feito no PR 14; o design de cada cliente parte daí, pelo caminho em [`GUIA-AGENTES.md`](GUIA-AGENTES.md) |

**DB5 (Base de dados, etapa 1, depende de PR 3; feito no PR 7):** comando `php artisan cms:novo-cliente {nome}` que cria a base de dados e o utilizador PostgreSQL com o nome do cliente, com uma palavra-passe gerada, escreve o `.env`, define `APP_KEY` e corre as migrações e os seeders. Recusa-se a continuar se a base de dados já existir. O guia NOVO-CLIENTE.md passa a usar PostgreSQL e DBeaver em vez de SQLite e TablePlus, e o teste T2 cobre o comando.

**Gestor de projeto**: abre uma conversa por tarefa e não deixa começar uma tarefa antes de as dependências estarem fundidas. Desde 13 de dezembro de 2026 a ordem é a do plano de reestruturação em [`AUDITORIA.md`](AUDITORIA.md#5-plano-de-reestruturação) (segurança, fiabilidade, mobile-first, design); as tarefas por fazer desta tabela entraram nesse plano: D4 no passo 2.1, B9 no 2.3, DB3 no 2.9 e B10 no 2.10 (as quatro feitas no PR 11), T3 no 3.3 e F1–F2 na fase 4 (B9 e B10 estão na tabela das funcionalidades do backend; B11 e B12 continuam na fase 2 dessa tabela, fora do plano, até um cliente os pedir). **Arquiteto**: revê os PRs de B1, B2, B3 e D3, porque definem os contratos entre as áreas.

## Decisões para o Tiago

Cinco decisões mudam o plano; cada uma tem uma recomendação, que é o que a equipa segue até o Tiago dizer o contrário.

| # | Decisão | Recomendação | Porquê | Estado |
| --- | --- | --- | --- | --- |
| 1 | Site de cada cliente (decidido): Blade dentro do mesmo projeto Laravel | Blade no mesmo projeto | Um só projeto por cliente, pré-visualização mais simples e alojamento mais barato; a API continua disponível para casos especiais | Decidido: Blade |
| 2 | Componentes definidos no código, ou criados pelo cliente no painel | No código | Cada componente precisa de HTML e CSS do design; no painel o cliente só escolhe e preenche | Segue-se a recomendação até o Tiago dizer o contrário |
| 3 | Instalar Playwright (testes ponta a ponta) como dependência de desenvolvimento | Sim | É a única forma de testar a pré-visualização ao vivo de forma automática | Decidido: sim (Tiago, 14/12), PR 15 |
| 4 | Base de dados local (decidido): PostgreSQL, visto no DBeaver | PostgreSQL | Escolha do Tiago; o mesmo motor que em produção | Decidido: PostgreSQL |
| 5 | Sites de referência para o design base | Recebidas: apple.com/pt, vercel.com, landonorris.com (com poucas animações) | O front-end está parado à espera disto e de F1 | Recebidas |

Decisões do Tiago depois do documento:

- O backoffice usa o visual do PR 6, com modo escuro; nenhum PR é proposto para merge sem a aprovação da revisão de código.
- 14/12: sim às cinco melhorias, feitas uma por PR. Testes ponta a ponta com o Playwright (PR 15). Verificação em dois passos com `pragmarx/google2fa` e `bacon/bacon-qr-code`, sem o Fortify (PR 16). Imagens em vários tamanhos com o GD (PR 17; o disco S3 fica para quando um cliente o pedir). "Gravar" como rascunho numa página publicada (PR 18). "Apagar já" nos ficheiros (PR 19).
- 17/12: escolheu as correções seguintes. "Tornar página inicial" (PR 20). Um ícone próprio para "Apagar já" e "Apagar de vez" (PR 21). O painel entra noutra porta ou endereço que não o do `APP_URL` (PR 22). As notas das revisões dos rascunhos (PR 23). Esta atualização da documentação (PR 24).
- 18/12: pediu também as cópias de segurança automáticas da base de dados, a imagem Docker de produção, a documentação OpenAPI e a publicação do SDK no npm, um PR de cada vez.
