# Projeto CMS Headless: estado, decisões e regras

Este ficheiro passa o projeto das conversas no claude.ai para o Claude Code no VS Code. Resume o que foi decidido e feito até **14 de dezembro de 2026** (PRs 15 a 18 no `main`: testes ponta a ponta, verificação em dois passos, imagens em vários tamanhos e "Gravar" como rascunho; "Apagar já" nos ficheiros no PR 19). O plano completo está em [`docs/ARQUITETURA.md`](ARQUITETURA.md).

Antes de começar uma tarefa, confirma no GitHub o estado real dos PRs e do `main` (`git fetch`, `gh pr list`): este resumo pode já estar atrasado.

## Objetivo

O Tiago quer um CMS base para mostrar a clientes. Quando um cliente avança, a base é copiada para um projeto só dele, com o seu design, a sua base de dados e o seu servidor. Não é uma instalação partilhada por vários sites. A cópia está explicada em [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md).

Hoje a base tem páginas montadas com 11 componentes (entre eles um Slideshow com fotografias e vídeos) e um editor com pré-visualização ao vivo, menus, Definições, o ecrã Aparência (forma do cabeçalho e do rodapé, com pré-visualização), formulário de contacto com ecrã Mensagens, coleções com campos tipados, registos com versões e agendamento, ficheiros (com "onde é usado" e caixote), histórico de atividade no ecrã Início, sitemap e robots, "A minha conta" com verificação em dois passos e recuperação da palavra-passe, chaves de API, webhooks, membros e utilizadores, o comando `cms:novo-cliente`, o site público em Blade e a API pública. Tudo em português, painel e site pensados primeiro para o telemóvel, com uma demonstração completa. O estado de cada funcionalidade está em [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md).

O objetivo do Tiago para a base (13/12): **um CMS sem bugs e previsível**, para que, a partir da maqueta de um cliente, um agente desenvolva o site sem surpresas. O caminho está em [`GUIA-AGENTES.md`](GUIA-AGENTES.md).

## Decisões tomadas

| Tema | Decisão | Origem |
| --- | --- | --- |
| Base de dados | PostgreSQL 17 também em desenvolvimento local, vista num cliente gráfico (DBeaver). O CI testa SQLite e PostgreSQL. | Tiago |
| Dados de cada cliente | Cada projeto tem a sua base de dados e o seu utilizador PostgreSQL, com o nome do projeto (ex.: `padaria_silva`). Nada é partilhado entre clientes nem com a base de demonstração. | Tiago |
| Site de cada cliente | Blade dentro do mesmo projeto Laravel: CMS e site são um só projeto por cliente. A API pública fica para casos especiais. | Tiago |
| Sites por instalação | Um só. A tabela `sites` fica com uma linha e a API não cria nem apaga sites. | PR 3 |
| Componentes das páginas | Definidos no código: uma classe em `app/Blocks/` e uma view em `resources/views/blocks/`. O cliente só escolhe e preenche no painel. | Recomendação do arquiteto, seguida até o Tiago dizer o contrário |
| Criar um cliente | `php artisan cms:novo-cliente "Nome" --seed` cria a base de dados e o utilizador, escreve o `.env`, gera a `APP_KEY` e corre as migrações. Recusa-se se a base de dados já existir. | Tiago, PR 7 |
| Pré-visualização | `iframe` da mesma origem. O editor troca o conteúdo de `[data-cms-blocks]` e ouve cliques em `[data-block-id]`. `postMessage` só para um front-end separado. | PR 6 e PR 7 |
| Visual do backoffice | Geist e Geist Mono, cinzentos neutros (`#f5f5f7`, `#1d1d1f`), um só azul (`#0071e3`) para foco e seleção, botão principal preto, sem gradientes. Modo claro, automático e escuro. Usar sempre os tokens de `resources/css/admin.css`. | Tiago gostou, PR 6 |
| Língua | Interface, README, documentação, mensagens do servidor e respostas em português de Portugal. No painel, tratamento formal ("Escolha", "Indique"). | Tiago; tom formal escolhido no PR 11 |
| Ordem do trabalho | Segurança, depois fiabilidade, depois mobile-first e por fim o design ([`AUDITORIA.md`](AUDITORIA.md#5-plano-de-reestruturação)). | Tiago, 13/12 |
| Papéis | Editores e owners mudam menus; Definições, chaves, webhooks e membros só para quem gere. | PR 11 (F11) |
| Validar e autorizar | `authorizeSite()` e validação no controlador ou na Action, como o código já fazia. As respostas do painel saem por API Resources (`app/Http/Resources`), nunca o modelo inteiro. | Gestor, PR 11 (F14); Resources no PR 12 (passo 2.8) |
| Demonstração | Um só site, montado com páginas, menus e Definições. O site antigo e as coleções "Página inicial" e "Contactos" saíram. Palavra-passe aleatória (ou `CMS_DEMO_PASSWORD`). | Recomendação seguida, PR 11 |
| Caixote | Páginas e registos apagados ficam no caixote até alguém os repor ou apagar de vez; os ficheiros saem do disco ao fim de 30 dias. O caixote não guarda endereços: ao repor, um endereço ocupado passa ao primeiro livre (`-2`). Ver e repor: editores e owners; apagar de vez: só quem gere. Em Ficheiros, "Apagar já" (só quem gere) tira um ficheiro do disco logo, sem passar pelo caixote, para dados pessoais. | Backend, PR 13 (F12); "Apagar já": Tiago (sim a 14/12), PR 19 |
| Aparência do site | Protótipo aprovado pelo Tiago (14/12). Inter Tight nos títulos e Inter no texto, fundo branco, uma cor de destaque (`color_accent`). O cabeçalho tem 4 formas (clássico, centrado, flutuante, ecrã inteiro) e o rodapé 3 (simples, colunas, grande), escolhidas no ecrã Aparência (grupos `header` e `footer` das Definições, `App\Support\Appearance`). Botão de destaque no cabeçalho desligado por omissão: o Tiago recusou o convite a reunião que a demonstração tinha. Nos botões, "Pedir orçamento" ou "Falar connosco". | Tiago, PR 14 |
| Testes ponta a ponta | Playwright (`@playwright/test`, dependência de desenvolvimento) em `tests/e2e`, a 1280 e a 390 px, com uma base SQLite própria e a demonstração. Correm no CI; no computador, `npm run e2e`. | Tiago, PR 15 |
| Verificação em dois passos | Código de 6 algarismos de uma aplicação de autenticação (TOTP) e 8 códigos de recuperação, ligada por cada pessoa em A minha conta. Feita à mão em `App\Support\TwoFactor` com `pragmarx/google2fa` e `bacon/bacon-qr-code`, as bibliotecas que o Fortify usa por baixo, sem o Fortify (traria passkeys e cerca de 20 pacotes que não usamos). O login pede o código num segundo pedido, sem guardar nada no servidor entre os dois. Telemóvel perdido: o super admin desliga-a em Utilizadores, ou `cms:two-factor-off` no servidor. | Tiago (sim a 14/12), PR 16 |
| Páginas publicadas | "Gravar" numa página visível guarda o título, o layout, os blocos e o SEO na coluna `draft`, e o site continua com a versão publicada até "Publicar alterações" (um PATCH com `status`). O endereço, a página-mãe e a ordem mudam logo. "Descartar alterações" esquece o rascunho. Só nas páginas; os registos das coleções continuam a mudar ao gravar. | Tiago (sim a 14/12), PR 18 |
| Imagens em vários tamanhos | Cópias WebP de 480, 960, 1600 e 2400 px de cada JPEG, PNG e WebP, feitas com o GD (sem dependências novas) ao enviar o ficheiro, e `srcset` com o `sizes` de cada componente no site. As antigas com `cms:media-variants`. O disco S3 (a outra metade do B11) fica para quando um cliente o pedir. | Tiago (sim a 14/12), PR 17 |
| Vídeos | MP4 e WebM na biblioteca, até 20 MB (`CMS_MEDIA_MAX_KB`). Um campo de ficheiro aceita `image`, `video` ou `any`, e o servidor confirma-o. Nos slides, sem som, em ciclo e com imagem de capa. | PR 14 |

**Por decidir pelo Tiago:** a lista, com recomendações, está no fim de [`AUDITORIA.md`](AUDITORIA.md#5-plano-de-reestruturação). A 14/12 o Tiago disse sim às cinco que faltavam: testes ponta a ponta com o Playwright (PR 15), 2FA, imagens em vários tamanhos (B11), "Gravar" como rascunho numa página publicada e "Apagar já" nos ficheiros. Fazem-se por esta ordem, um PR de cada vez.

## Regras de trabalho

1. Responde sempre em português de Portugal.
2. Trabalha de forma independente. As decisões técnicas tomam-se sem perguntar, seguindo `docs/ARQUITETURA.md`.
3. Pergunta ao Tiago **só** antes de:
   - fazer merge no `main`;
   - instalar software no computador dele, ou acrescentar dependências ao projeto (Composer ou npm);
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
| Base de dados | `base-de-dados` | DB1–DB5 | Todas feitas (DB3 no PR 11) |
| Backend | `backend` | B1–B12 | Feitas até B10; B11 sem o S3 no PR 17; B12 fora do plano; passo 2.8 (API Resources) no PR 12; API do caixote (F12) no PR 13; pré-visualização da Aparência e vídeos no PR 14; verificação em dois passos no PR 16; imagens em vários tamanhos (B11) no PR 17 |
| Design do backoffice | `design-backoffice` | D1–D4 | Todas feitas (D4 no PR 11); mobile-first feito; ecrã Caixote (F12) no PR 13; ecrã Aparência no PR 14; "Publicar alterações" e "Descartar alterações" no editor no PR 18 |
| Testes | `testes` | T1–T3 | T1, T2 e T3 feitos (teste por componente e por fluxo; ponta a ponta com o Playwright no PR 15) |
| Revisão de código | `revisor-de-codigo` | Todos os PRs | Ativo |
| Front-end | `frontend` | F1–F2 | Design novo da fase 4 aplicado no PR 14 (cabeçalhos, rodapés, Slideshow e os componentes); o design de cada cliente parte daqui ([`GUIA-AGENTES.md`](GUIA-AGENTES.md)) |

## Estado dos PRs

| PR | O que traz | Estado a 14/12 |
| --- | --- | --- |
| [1](https://github.com/tiagoferreira07/cms-headless/pull/1) | CI: PHPUnit em SQLite e PostgreSQL 17, Pint, testes do SDK | No `main` (pelo PR 4) |
| [2](https://github.com/tiagoferreira07/cms-headless/pull/2) | Worker da fila e agendador no Docker | No `main` (pelo PR 4) |
| [3](https://github.com/tiagoferreira07/cms-headless/pull/3) | Base por cliente: um site por instalação, dados de demonstração, guia, arranque sem Docker | No `main` (pelo PR 4) |
| [4](https://github.com/tiagoferreira07/cms-headless/pull/4) | Junta os PRs 1, 2 e 3 | No `main` |
| [5](https://github.com/tiagoferreira07/cms-headless/pull/5) | Testes: de 47 para 121, e corrige um bug que deixava um site sem dono | No `main` |
| [6](https://github.com/tiagoferreira07/cms-headless/pull/6) | Redesenho do backoffice, Páginas, editor com pré-visualização, Menus, Definições, modo escuro | No `main` |
| [7](https://github.com/tiagoferreira07/cms-headless/pull/7) | Backend: páginas, componentes, pré-visualização, menus, definições, atividade, `cms:novo-cliente` | No `main` (`0f10967`) |
| [8](https://github.com/tiagoferreira07/cms-headless/pull/8) | Site público e API pública de páginas, menus e definições (B4, B5) | No `main` |
| [9](https://github.com/tiagoferreira07/cms-headless/pull/9) | Este resumo, a cópia da arquitetura e os subagentes por papel | No `main` |
| [10](https://github.com/tiagoferreira07/cms-headless/pull/10) | Funcionalidades, mapa de ficheiros, auditoria e plano; PostgreSQL por omissão em todo o lado | No `main` (`dd79294`) |
| [11](https://github.com/tiagoferreira07/cms-headless/pull/11) | Fases 1 a 3 do plano: segurança, fiabilidade (B9, B10, D4, DB3, mensagens em português, testes), mobile-first, e esta documentação | No `main` (`e4c390e`) |
| [12](https://github.com/tiagoferreira07/cms-headless/pull/12) | Passo 2.8 (S5): as respostas do painel saem por API Resources, com a lista explícita de campos e o mesmo formato | No `main` (`cff6dbd`) |
| [13](https://github.com/tiagoferreira07/cms-headless/pull/13) | F12: caixote no painel e na API (ver, repor e apagar de vez páginas, registos e ficheiros) e registos no caixote sem endereço ocupado | No `main` (`1cc1fb3`) |
| [14](https://github.com/tiagoferreira07/cms-headless/pull/14) | Fase 4: design novo do site, ecrã Aparência (cabeçalho e rodapé), bloco Slideshow com fotografias e vídeos, vídeos na biblioteca | No `main` (`e51ae12`) |
| [15](https://github.com/tiagoferreira07/cms-headless/pull/15) | Passo 3.3: testes ponta a ponta com o Playwright (painel e site, 1280 e 390 px) no CI e em `npm run e2e` | No `main` (`6d052a8`) |
| [16](https://github.com/tiagoferreira07/cms-headless/pull/16) | Verificação em dois passos no painel (A minha conta, entrada com código, códigos de recuperação, desligar em Utilizadores e com `cms:two-factor-off`) | No `main` (`50ad21f`) |
| [17](https://github.com/tiagoferreira07/cms-headless/pull/17) | B11: imagens em vários tamanhos (cópias WebP, `srcset` no site, `variants` na API, `cms:media-variants`) | No `main` (`c97e752`) |
| [18](https://github.com/tiagoferreira07/cms-headless/pull/18) | "Gravar" numa página publicada guarda as alterações à parte até "Publicar alterações"; "Descartar alterações" | No `main` (`bea143a`) |
| [19](https://github.com/tiagoferreira07/cms-headless/pull/19) | "Apagar já" em Ficheiros: o ficheiro sai do disco logo, sem passar pelo caixote (só quem gere) | Aberto |

**Ramo antigo que importa**

- `claude/project-thread-qwqvdr`: ramo do PR 3, com um commit a mais (`633d2c5`, design "azulejo" do site de demonstração) que não está no `main`. O Tiago não gostou dele: fica de fora até o front-end recomeçar.

## Próximas tarefas, por ordem

O plano de reestruturação de 13/12 está em [`docs/AUDITORIA.md`](AUDITORIA.md#5-plano-de-reestruturação). As cinco melhorias que o Tiago aprovou a 14/12 estão nos PRs 15 a 19. Não há outra tarefa decidida; as candidatas são as notas abaixo e o disco S3 (a outra metade do B11), quando um cliente o pedir.

## Notas por resolver

- O campo `blocks` das coleções ainda não usa o `BlockRegistry`.
- Repor uma versão antiga que nomeie um registo apagado de vez, ou um ficheiro cuja linha já saiu, dá 422: as versões não são limpas. Correção prevista: ao repor uma versão, tirar as referências a coisas que já não existem.
- Um `.env` antigo com `APP_LOCALE=en` mostra as mensagens do servidor em inglês: muda para `pt_PT` (como no `.env.example`).
- Desde o PR 14 o servidor confirma o `accept` dos campos de ficheiro também nos campos antigos (logótipo, imagem do Herói…): um registo antigo com um PDF num campo só de imagens dá 422 ao voltar a gravar ou ao repor uma versão, até se escolher uma imagem.
- O painel escreve "até 20 MB" no seletor e em Ficheiros: se um cliente mudar `CMS_MEDIA_MAX_KB`, convém mudar também esse texto (a API ainda não devolve o limite).
- Com `php artisan serve`, os vídeos de 20 MB precisam de `upload_max_filesize` e `post_max_size` maiores no `php.ini` (costumam ser 2M e 8M) e de `CMS_MEDIA_MAX_KB=20480` num `.env` antigo.

## Ambiente local

- Desenvolvimento sem Docker: PHP 8.4 (com as extensões GD e exif), Composer, Node 22 e PostgreSQL 17, com a ligação à base de dados no `.env`.
- O Laravel corre com `php artisan serve` em http://localhost:8000; painel em `/admin` com `admin@example.test` (ou `editor@example.test`) e a palavra-passe que o `composer run demo` mostra no fim. Para ter sempre a mesma, define `CMS_DEMO_PASSWORD` no `.env`.
- Os detalhes de cada computador (pasta, base de dados, ferramentas e skills instaladas) ficam em `docs/LOCAL.md`, que está no `.gitignore` e nunca vai para o GitHub. Se existir, lê-o.

## Comandos

```bash
php artisan serve                  # site em http://localhost:8000, painel em /admin
npm run dev                        # painel com recarregamento (ou npm run build)
php artisan migrate                # depois de puxar migrações novas
composer run demo                  # APAGA a base de dados local e recarrega a demonstração
php artisan test --compact         # testes (SQLite em memória, não mexe na base local)
npm run e2e                        # testes ponta a ponta no navegador (precisa de npm run build e, uma vez, npx playwright install chromium)
vendor/bin/pint --dirty            # formatação antes de cada commit
php artisan cms:novo-cliente "Padaria Silva" --seed
php artisan cms:two-factor-off email    # desliga a verificação em dois passos de quem perdeu o telemóvel
php artisan cms:media-variants     # cópias mais pequenas das imagens enviadas antes do PR 17
```

## Documentos

- [`docs/ARQUITETURA.md`](ARQUITETURA.md): plano, modelo de dados, construtor de páginas, tarefas e estado.
- [`docs/FUNCIONALIDADES.md`](FUNCIONALIDADES.md): o que o CMS faz, o estado real de cada funcionalidade e como se usa o painel.
- [`docs/ESTRUTURA.md`](ESTRUTURA.md): que ficheiro faz o quê.
- [`docs/AUDITORIA.md`](AUDITORIA.md): problemas de segurança, fiabilidade e mobile, o plano de reestruturação, o que já está feito e as decisões do Tiago.
- [`docs/GUIA-AGENTES.md`](GUIA-AGENTES.md): como passar a maqueta de um cliente para o site (layout, cores e letra, componente novo, lista mobile-first).
- [`docs/api-admin-paginas.md`](api-admin-paginas.md): contrato da API do painel (páginas, componentes, pré-visualização, mensagens, conta, ficheiros em uso, histórico).
- [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md): como criar o projeto de um cliente.
- [`README.md`](../README.md): instalação e API.
