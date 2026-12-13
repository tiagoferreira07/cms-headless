# Projeto CMS Headless: estado, decisões e regras

Este ficheiro passa o projeto das conversas no claude.ai para o Claude Code no VS Code. Resume o que foi decidido e feito até **12 de dezembro de 2026, 23:55**. O plano completo está em [`docs/ARQUITETURA.md`](ARQUITETURA.md).

Antes de começar uma tarefa, confirma no GitHub o estado real dos PRs e do `main` (`git fetch`, `gh pr list`): este resumo pode já estar atrasado.

## Objetivo

O Tiago quer um CMS base para mostrar a clientes. Quando um cliente avança, a base é copiada para um projeto só dele, com o seu design, a sua base de dados e o seu servidor. Não é uma instalação partilhada por vários sites. A cópia está explicada em [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md).

Hoje a base tem coleções com campos tipados, registos com revisões e agendamento, ficheiros, chaves de API, webhooks, membros e utilizadores. Desde o PR 7 tem também páginas montadas com componentes, pré-visualização ao vivo, menus, definições do site, histórico de atividade e o comando `cms:novo-cliente`.

## Decisões tomadas

| Tema | Decisão | Origem |
| --- | --- | --- |
| Base de dados | PostgreSQL 17 instalado com Homebrew no Mac, vista no DBeaver. O CI testa SQLite e PostgreSQL. | Tiago |
| Dados de cada cliente | Cada projeto tem a sua base de dados e o seu utilizador PostgreSQL, com o nome do projeto (ex.: `padaria_silva`). Nada é partilhado entre clientes nem com a base de demonstração. | Tiago |
| Site de cada cliente | Blade dentro do mesmo projeto Laravel: CMS e site são um só projeto por cliente. A API pública fica para casos especiais. | Tiago |
| Sites por instalação | Um só. A tabela `sites` fica com uma linha e a API não cria nem apaga sites. | PR 3 |
| Componentes das páginas | Definidos no código: uma classe em `app/Blocks/` e uma view em `resources/views/blocks/`. O cliente só escolhe e preenche no painel. | Recomendação do arquiteto, seguida até o Tiago dizer o contrário |
| Criar um cliente | `php artisan cms:novo-cliente "Nome" --seed` cria a base de dados e o utilizador, escreve o `.env`, gera a `APP_KEY` e corre as migrações. Recusa-se se a base de dados já existir. | Tiago, PR 7 |
| Pré-visualização | `iframe` da mesma origem. O editor troca o conteúdo de `[data-cms-blocks]` e ouve cliques em `[data-block-id]`. `postMessage` só para um front-end separado. | PR 6 e PR 7 |
| Visual do backoffice | Geist e Geist Mono, cinzentos neutros (`#f5f5f7`, `#1d1d1f`), um só azul (`#0071e3`) para foco e seleção, botão principal preto, sem gradientes. Modo claro, automático e escuro. Usar sempre os tokens de `resources/css/admin.css`. | Tiago gostou, PR 6 |
| Língua | Interface, README, documentação e respostas em português de Portugal. | Tiago |

**Por decidir pelo Tiago**

- Instalar o Playwright como dependência de desenvolvimento para os testes ponta a ponta (decisão 3 da arquitetura). A recomendação é sim.
- Imagens em vários tamanhos e disco S3 (B11): parado a pedido do Tiago.

## Regras de trabalho

1. Responde sempre em português de Portugal.
2. Trabalha de forma independente. As decisões técnicas tomam-se sem perguntar, seguindo `docs/ARQUITETURA.md`.
3. Pergunta ao Tiago **só** antes de:
   - fazer merge no `main`;
   - instalar software no Mac dele, ou acrescentar dependências ao projeto (Composer ou npm);
   - uma escolha que muda o produto.
4. **Todo o código passa pela revisão de código.** Nenhum PR é proposto ao Tiago para merge sem a aprovação do subagente `revisor-de-codigo`. Os PRs são abertos com a conta do Tiago, por isso o GitHub não deixa usar "Approve": a revisão é um comentário que começa por "✅ Aprovado" ou "🔴 Alterações pedidas", com a etiqueta `review: aprovado` ou `review: alterações pedidas`.
5. Uma tarefa, um ramo e um PR, sempre a partir do `main` atualizado. Nunca trabalhes diretamente no `main`.
6. Cada funcionalidade entra com testes PHPUnit que provam o comportamento e os erros principais. Antes de cada commit corre `vendor/bin/pint --dirty` e os testes afetados. O CI tem de ficar verde.
7. Segue as regras do Laravel Boost no `CLAUDE.md` e as skills em `.claude/skills/`.
8. Design: nada pode parecer feito por IA. Referências do Tiago: [apple.com/pt](https://www.apple.com/pt/), [vercel.com](https://vercel.com) e [landonorris.com](https://landonorris.com) (gosta, mas com menos animações). O Tiago já recusou dois designs do site de demonstração; quer um aspeto moderno que não pareça feito por IA.
9. Skills novas: mostra primeiro as opções (nome, o que faz, autor, número de instalações) e espera que o Tiago escolha. Nunca instales skills de fontes desconhecidas sem avisar.

## Equipa

No claude.ai cada papel era uma conversa separada. No VS Code, a sessão principal faz de gestor de projeto e cada papel é um subagente em `.claude/agents/`.

| Papel | Subagente | Tarefas | Estado |
| --- | --- | --- | --- |
| Gestor de projeto | sessão principal | Divide o trabalho, segue a ordem do plano e só começa uma tarefa com as dependências no `main` | Ativo |
| Arquiteto | `arquiteto` | Mantém `docs/ARQUITETURA.md` e revê os contratos entre áreas | Plano feito |
| Base de dados | `base-de-dados` | DB1–DB5 | Falta DB3 |
| Backend | `backend` | B1–B12 | A seguir: B4, B5, B9, B10 |
| Design do backoffice | `design-backoffice` | D1–D4 | D1–D3 no PR 6; falta D4 |
| Testes | `testes` | T1–T3 | T1 no PR 5; T2 contínuo; T3 à espera |
| Revisão de código | `revisor-de-codigo` | Todos os PRs | Ativo |
| Front-end | `frontend` | F1–F2 | Parado |

## Estado dos PRs

| PR | O que traz | Estado a 12/12 |
| --- | --- | --- |
| [1](https://github.com/tiagoferreira07/cms-headless/pull/1) | CI: PHPUnit em SQLite e PostgreSQL 17, Pint, testes do SDK | No `main` (pelo PR 4) |
| [2](https://github.com/tiagoferreira07/cms-headless/pull/2) | Worker da fila e agendador no Docker | No `main` (pelo PR 4) |
| [3](https://github.com/tiagoferreira07/cms-headless/pull/3) | Base por cliente: um site por instalação, dados de demonstração, guia, arranque sem Docker | No `main` (pelo PR 4) |
| [4](https://github.com/tiagoferreira07/cms-headless/pull/4) | Junta os PRs 1, 2 e 3 | No `main` |
| [5](https://github.com/tiagoferreira07/cms-headless/pull/5) | Testes: de 47 para 121, e corrige um bug que deixava um site sem dono | Aprovado na revisão e autorizado pelo Tiago; estava a entrar no `main` |
| [6](https://github.com/tiagoferreira07/cms-headless/pull/6) | Redesenho do backoffice, Páginas, editor com pré-visualização, Menus, Definições, modo escuro | Rascunho. Visual aprovado pelo Tiago. O commit do modo escuro (`ec3ec86`) espera nova revisão; depois pede-se o merge ao Tiago |
| [7](https://github.com/tiagoferreira07/cms-headless/pull/7) | Backend: páginas, componentes, pré-visualização, menus, definições, atividade, `cms:novo-cliente` | No `main` (`0f10967`) |
| [8](https://github.com/tiagoferreira07/cms-headless/pull/8) | Site público e API pública de páginas, menus e definições (B4, B5) | Aberto; falta a revisão de código |
| [9](https://github.com/tiagoferreira07/cms-headless/pull/9) | Este resumo, a cópia da arquitetura e os subagentes por papel | Aberto; falta a revisão de código |

**Ramos que importam**

- `claude/project-thread-ctrq28`: PR 6.
- `claude/project-thread-7l7h78`: PR 5.
- `claude/project-thread-0ie3kd`: PR 8 (o mesmo ramo do PR 7, agora com B4 e B5).
- `claude/project-thread-qwqvdr`: ramo do PR 3, com um commit a mais (`633d2c5`, design "azulejo" do site de demonstração) que não está no `main`. O Tiago não gostou dele: fica de fora até o front-end recomeçar.

## Próximas tarefas, por ordem

1. **PR 5**: se ainda não estiver no `main`, atualizar com o `main`, confirmar o CI e juntar (o Tiago já autorizou).
2. **PR 6**: nova revisão do modo escuro; com "✅ Aprovado", tirar de rascunho e pedir o merge ao Tiago.
3. **D4**: ligar o editor de páginas à API real (já no `main`) e retirar os dados falsos de `resources/js/admin/page-builder/pagesApi.js`, `demoBlocks.js` e `demoRenderer.js`.
4. **DB3**: seeder de demonstração com 5 páginas montadas com componentes, menus do topo e do rodapé e definições do site.
5. **B4** (em curso no PR 8): site público em Blade, que resolve a página pelo caminho (`GET /{path}`) e devolve 404 quando não existe.
6. **B5** (em curso no PR 8): API pública `GET /api/v1/pages?path=`, `/api/v1/menus/{handle}` e `/api/v1/settings`, mais `cms.page()`, `cms.menu()` e `cms.settings()` no SDK. Itens de menu que apontam para páginas no lixo não podem aparecer.
7. **B9** formulário de contacto e **B10** sitemap e robots.
8. **T2**: testes de cada tarefa à medida que entra. **T3** (Playwright) depois de D4 e do sim do Tiago.
9. **F1–F2** front-end: só depois de B4 e D4 estarem no `main`. Usa as skills `frontend-design` e `web-design-guidelines` e as referências acima.

## Notas por resolver

- O documento pede Form Requests, API Resources e Policies, mas os controladores usam a convenção `authorizeSite`. O arquiteto decide e atualiza o documento.
- O campo `blocks` das coleções ainda não usa o `BlockRegistry`.
- `README.md` e a secção 1 de `NOVO-CLIENTE.md` ainda mandam ver os dados em SQLite e TablePlus; o Tiago usa PostgreSQL e DBeaver.

## Mac do Tiago

- macOS em Apple Silicon, **sem Docker**. Node 22 com nvm. Projeto em `~/Documents/cms-headless`.
- PostgreSQL 17 do Homebrew em `127.0.0.1:5432`, base de dados `cms_headless`, utilizador `cms` (palavra-passe no `.env`). No DBeaver há a ligação "CMS Headless (PostgreSQL)".
- O Laravel corre com `php artisan serve` em http://localhost:8000; painel em `/admin` com `admin@example.test` / `password`.
- Skills instaladas no Claude Code do Tiago: `frontend-design` (Anthropic), `web-design-guidelines` (Vercel) e `find-skills` (Vercel).

## Comandos

```bash
php artisan serve                  # site em http://localhost:8000, painel em /admin
npm run dev                        # painel com recarregamento (ou npm run build)
php artisan migrate                # depois de puxar migrações novas
composer run demo                  # APAGA a base de dados local e recarrega a demonstração
php artisan test --compact         # testes (SQLite em memória, não mexe na base cms_headless)
vendor/bin/pint --dirty            # formatação antes de cada commit
php artisan cms:novo-cliente "Padaria Silva" --seed
```

## Documentos

- [`docs/ARQUITETURA.md`](ARQUITETURA.md): plano, modelo de dados, construtor de páginas, tarefas e estado.
- [`docs/api-admin-paginas.md`](api-admin-paginas.md): contrato da API de páginas, componentes e pré-visualização.
- [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md): como criar o projeto de um cliente.
- [`README.md`](../README.md): instalação e API.
