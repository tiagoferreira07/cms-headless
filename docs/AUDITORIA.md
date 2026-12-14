# Auditoria de segurança, fiabilidade e mobile, e plano de reestruturação

Revisão do `main` (`dad62c4`) feita a 13 de dezembro de 2026, ficheiro a ficheiro. Cada problema diz onde está, o que pode correr mal e como se corrige. As funcionalidades estão em [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md) e o mapa dos ficheiros em [`ESTRUTURA.md`](ESTRUTURA.md).

## Estado depois do PR 11 (manhã de 13/12)

As tabelas de baixo descrevem o `main` como estava antes (`dad62c4`) e ficam como registo. O que o PR 11 resolveu (e, no S5, o PR 12, passo 2.8; no F12, o PR 13):

| Problema | Estado |
| --- | --- |
| S1, S2, S3, S6, S8, S9, S10, S11 | Resolvidos. |
| S4 | Em parte: CSP e cabeçalhos no painel. O painel num subdomínio próprio continua a ser a recomendação para produção (decisão 5). |
| S5 | Resolvido no passo 2.8 (PR 12): as respostas do painel saem por API Resources (`app/Http/Resources`), cada um com a lista explícita de campos, e o formato que o painel recebe não mudou. Uma coluna nova numa tabela já não sai sozinha (o `AdminResponsesTest` prova-o). Saíram também o `site` e a `collection` inteiros que algumas respostas de gravar traziam por arrasto. |
| S7 | Feito: "A minha conta" e recuperação por email (PR 11); verificação em dois passos (PR 16). |
| F1, F2, F3, F4, F5, F6, F7, F8, F9, F10, F11, F13 | Resolvidos. No F11 ficou a regra da API: editores e owners mudam menus; Definições só para quem gere (também na API). |
| F12 | Resolvido (PR 13): um registo no caixote já não ocupa o endereço (índice único parcial, como nas páginas); a API do painel vê, repõe e apaga de vez páginas, registos e ficheiros (`/api/admin/sites/{site}/trash`, contrato em [`api-admin-paginas.md`](api-admin-paginas.md#caixote)); e o ecrã Caixote (`TrashView`) mostra-os com filtros por tipo, "Repor" para editores e owners e "Apagar de vez" com confirmação para quem gere, em cartões no telemóvel. As confirmações de apagar dizem que fica no Caixote, e o histórico tem frases para repor e apagar de vez. |
| F14 | Decidido pelo gestor: mantém-se `authorizeSite` e a validação no controlador ou na Action; as API Resources entraram no passo 2.8 (PR 12). `ARQUITETURA.md` foi atualizado. |
| Mobile-first | Painel e site refeitos a partir de 390 px (passos 3.1 e 3.2). Imagens em vários tamanhos (B11) no PR 17. |

Bugs encontrados e corrigidos pelo caminho: conteúdo que apontava para ficheiros, páginas ou registos apagados deixava de se gravar; editores e leitores conseguiam ler as Definições pela API; o botão da chamada para ação "claro" ficava invisível; o editor pedia a pré-visualização ao servidor também para quem só lê (ficava vazia); o botão principal do painel ficava ilegível ao passar o rato; confirmar um diálogo dentro de um formulário gravava também o formulário.

**Gravidade:** **Alta** = pode dar acesso a quem não devia ou perder dados de clientes; **Média** = falha real, mas precisa de outra condição para fazer estragos; **Baixa** = incómodo ou risco pequeno.

## O que já está bem

Para não se mexer no que funciona:

- Palavras-passe com hash; chaves de API guardadas só como hash SHA-256; segredos dos webhooks cifrados na base de dados.
- O painel usa um cookie de sessão httpOnly com proteção CSRF, em vez de tokens guardados no navegador.
- Entrada no painel limitada a 5 tentativas por minuto por email e IP.
- Todos os métodos do painel que tocam num site verificam o papel (`authorizeSite`), e os de contas verificam o super admin; os registos, páginas e versões estão presos ao site pela rota (`scopeBindings`).
- Texto rico limpo por `HtmlCleaner` (Symfony HtmlSanitizer); SVG recusado nos ficheiros; links validados (só `http`, `https`, `mailto`, `tel` e caminhos internos).
- Filtros da API pública só aceitam campos conhecidos: nada do pedido chega ao SQL sem ser verificado.
- Webhooks só para HTTPS e endereços públicos, sem seguir redirecionamentos.
- Pré-visualização com link assinado de 30 minutos, só para uma página.
- `cms:novo-cliente` cria uma base de dados e um utilizador PostgreSQL por cliente, com palavra-passe aleatória e `APP_KEY` própria.
- 161 testes, verdes no CI: 158 em SQLite e os 161 em PostgreSQL 17 (os 3 do `cms:novo-cliente` só correm em PostgreSQL).

## 1. Segurança

| # | Gravidade | Problema | Onde | Correção |
| --- | --- | --- | --- | --- |
| S1 | **Alta** | **Script escondido nas definições.** `PATCH /api/admin/sites/{site}` aceita `settings` sem validação e passa à frente das regras das Definições. Um owner pode gravar `javascript:…` no link do Instagram, que o rodapé do site público põe num `href`. O site público está no mesmo endereço que `/admin`: se o super admin, com a sessão do painel aberta, carregar nessa ligação, o script corre com a sessão dele e pode, por exemplo, criar outro super admin. (Na pré-visualização do editor os cliques em ligações são cancelados, por isso o risco está no site.) | `Admin/SiteController::validated`, `views/site/default.blade.php` | **Corrigido no passo 1.1:** a rota recusa `settings` (as definições só mudam por `/settings`) e valida `domains`; os links das definições que não sejam `http` ou `https` nunca chegam ao site nem à API. |
| S2 | **Alta** | **Palavras-passe de demonstração conhecidas.** O seeder cria `admin@example.test` / `password` como super admin sempre que `APP_ENV` não é `production`. Uma demonstração posta online para um cliente com `APP_ENV=local` ou `staging` fica aberta a qualquer pessoa. `cms:novo-cliente --seed` faz o mesmo na base do cliente. | `database/seeders/DatabaseSeeder.php` | Gerar uma palavra-passe aleatória e mostrá-la no terminal (ou ler `CMS_DEMO_PASSWORD`). |
| S3 | Média | **Sem cabeçalhos de segurança.** Não há `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` nem `Strict-Transport-Security`. Outro site pode abrir o painel dentro de um `iframe` e enganar o utilizador (clickjacking), e os ficheiros carregados não têm `nosniff`. | `bootstrap/app.php` | Um middleware com estes cabeçalhos; CSP própria para o painel. |
| S4 | Média | **Site e painel no mesmo endereço, pré-visualização sem `sandbox`.** Qualquer script do site do cliente (estatísticas, chat, um componente mal feito) corre com a sessão do painel quando se abre o editor. | `page-builder/PreviewFrame.vue`, decisão de arquitetura do PR 6 | Agora: CSP (S3) e não pôr scripts de terceiros no layout. Em produção: painel num subdomínio próprio (ex. `admin.cliente.pt`). |
| S5 | Média | **Respostas do painel devolvem modelos inteiros** (`response()->json($site)`, `$user`, `$webhook`). Uma coluna sensível acrescentada no futuro sai automaticamente na API. | Controladores em `Admin/` | API Resources, como o `ARQUITETURA.md` já pede. |
| S6 | Média | **Webhooks e DNS rebinding.** A proteção contra pedidos à rede interna confirma o IP do domínio, mas o pedido volta a perguntar ao DNS, que pode responder outro IP. Precisa de um owner mal-intencionado. | `Webhooks/WebhookUrlGuard`, `Jobs/SendWebhook` | Fixar no pedido o IP que foi verificado. |
| S7 | Média | **Contas frágeis.** Sem segundo fator, sem "esqueci-me da palavra-passe" e só o super admin muda palavras-passe: um editor nem a própria muda. | `Admin/UserController` | Ecrã "A minha conta" e recuperação por email; 2FA depois (ver decisões). |
| S8 | Baixa | **O histórico não regista eventos de segurança:** entradas no painel, contas criadas ou apagadas, papéis mudados, chaves e webhooks criados ou revogados. | `Support/Activity` e quem o chama | Registar estes eventos. |
| S9 | Baixa | Uma chave de API só com a permissão "preview" também lê: a permissão "read" nunca é verificada. | `Middleware/AuthenticateApiKey` | Exigir "read" nas rotas de leitura. |
| S10 | Baixa | A API pública responde `Cache-Control: public` a pedidos com chave: um CDN pode servir a resposta a quem não tem chave. O conteúdo é público, por isso o impacto é pequeno. | `Api/V1/Concerns/PublicApiResponses` | `private`, ou `Vary: Authorization`. |
| S11 | Baixa | O guia de produção não diz para ligar `SESSION_SECURE_COOKIE`, servir só por HTTPS, desligar `APP_DEBUG` e baixar o `LOG_LEVEL`. | `NOVO-CLIENTE.md` passo 7 | Lista de verificação de produção. |

## 2. Fiabilidade

| # | Gravidade | Problema | Onde | Correção |
| --- | --- | --- | --- | --- |
| F1 | **Alta** | **O formulário de contacto não funciona.** O componente envia para `/formularios/contacto`, que não existe: o visitante vê um erro e a mensagem perde-se. | `views/blocks/contact-form.blade.php` | B9: rota, gravar em `form_submissions`, aviso por email, anti-spam, ecrã Mensagens. Até lá, não mostrar este componente. |
| F2 | **Alta** | **Uma página publicada não se tira do ar pelo painel.** O editor só cria, grava e publica. Despublicar, apagar, repor versões, duplicar, reordenar e agendar existem na API, com testes, mas sem botões. | `views/PageEditorView.vue`, `views/PagesView.vue` | Ligar estes botões à API que já existe. |
| F3 | Média | **O editor ainda pode fingir que grava.** Se uma leitura de teste der 404, `pagesApi.js` passa a dados falsos e "grava" sem gravar. | `page-builder/pagesApi.js`, `demoBlocks.js`, `demoRenderer.js` | D4: apagar os dados falsos. |
| F4 | Média | **Apagar um ficheiro parte páginas e registos sem aviso.** Não se verifica se está a ser usado, e o ficheiro sai do disco logo (o registo fica no caixote, a imagem não). | `Admin/MediaController::destroy` | Mostrar onde é usado e pedir confirmação; apagar do disco só ao esvaziar o caixote. |
| F5 | Média | **Erros em inglês num painel em português.** `APP_LOCALE=en` e não há pasta `lang/`: "The title field is required." Além disso, várias mensagens estão escritas à mão em inglês nos controladores e nas Actions (ex.: "These credentials do not match our records." em `AuthController`), e as traduções não as apanham. | `config/app.php`, `.env.example`, `app/Http/Controllers/Admin/`, `app/Actions/` | `APP_LOCALE=pt_PT`, traduções do Laravel em `lang/pt_PT` e as mensagens escritas à mão passadas para português. |
| F6 | Média | **O CI não compila o painel.** Um erro de JavaScript só aparece no navegador; não há testes do Vue. | `.github/workflows/ci.yml` | Passo `npm ci && npm run build` no CI; testes ponta a ponta com a decisão 3. |
| F7 | Média | **Sem cópias de segurança nem guia de servidor.** Nada explica como copiar a base de dados e `storage/app/public`, nem como manter o worker e o agendador a correr. | `NOVO-CLIENTE.md` | Guia de produção com `pg_dump` diário, cópia dos ficheiros e `supervisor` ou equivalente. |
| F8 | Média | **Webhooks parados sem aviso.** Com `php artisan serve` não há worker da fila: os webhooks ficam em espera e nada o diz no painel. | README, `Admin/WebhookController` | `composer run dev` já arranca o worker; o ecrã Webhooks deve mostrar entregas pendentes. |
| F9 | Baixa | **Definições sem efeito.** Cores, horário e link do mapa gravam-se mas o site não os usa. | `views/site/default.blade.php` | Usar no layout, ou tirar até o design novo. |
| F10 | Baixa | Histórico de atividade sem ecrã: "Início" só redireciona para Páginas. | `views/HomeView.vue` | Ecrã Início com a atividade recente. |
| F11 | Baixa | **Regras diferentes no painel e no servidor:** a API deixa editores mudar menus, o painel só mostra Menus ao owner. | `Admin/MenuController`, `components/AppShell.vue` | Decidir uma regra (recomendo owner) e usá-la nos dois. |
| F12 | Baixa | O endereço (slug) de um registo apagado continua ocupado e não há caixote no painel para o repor ou apagar de vez. | `Actions/SaveEntry`, migração `entries` | Caixote no painel. |
| F13 | Estrutura | **Dois sites públicos ao mesmo tempo.** O site de demonstração antigo (`demo.blade.php`, feito a partir das coleções "Página inicial" e "Contactos") e o site novo montado com páginas. As coleções "Contactos" e as Definições guardam o mesmo tipo de dados em dois sítios. A demonstração ainda não cria páginas (DB3). | `DemoSiteController`, `DemoContentSeeder` | DB3: demonstração com páginas, menus e definições; depois retirar o site antigo e as coleções repetidas. |
| F14 | Estrutura | **O documento e o código seguem regras diferentes.** `ARQUITETURA.md` pede Form Requests, API Resources e Policies; o código valida dentro dos controladores e usa `authorizeSite`. Ficaram também restos do desenho para vários sites (`/sites/{site}` em todas as rotas, super admin e owner), embora haja um só site por instalação. | `app/Http/Controllers/Admin/` | O arquiteto decide uma regra e o código passa a segui-la aos poucos, começando pelos ecrãs que forem mexidos. |
| F15 | Baixa | README desatualizado: dizia que a cache e as filas usam Redis (usam a base de dados) e que o painel usa tokens Sanctum (usa sessão). | `README.md` | Corrigido no PR 10. |

## 3. Mobile-first

Mobile-first quer dizer desenhar primeiro para um ecrã de 390 px e acrescentar colunas para ecrãs maiores. Hoje o painel foi desenhado para computador e o site só se adapta em parte.

### Painel (`/admin`)

| Problema | Onde | Efeito num telemóvel |
| --- | --- | --- |
| A barra lateral não fecha | `components/AppShell.vue` (`flex-col md:flex-row`, sem botão de menu) | Umas 15 ligações aparecem todas antes do conteúdo; é preciso descer para ver o ecrã. |
| Editor de páginas com 3 colunas fixas | `views/PageEditorView.vue` (`grid-cols-[280px_minmax(0,1fr)_340px]`) | Não cabe abaixo de cerca de 1000 px: no telemóvel e no tablet ao alto fica inutilizável. |
| Arrastar blocos só com rato | `page-builder/StructureList.vue` (arrastar do HTML5) | No ecrã tátil não se reordena. |
| Tabelas largas | Páginas 720 px, Registos 720 px, Chaves 820 px, Utilizadores e Coleções 640 px, Membros 560 px | Desliza-se para o lado para ver uma linha. |
| Alvos de toque pequenos | Navegação com 32 px de altura, botões do editor com 28 px | Abaixo dos 44 px recomendados; fácil carregar no sítio errado. |
| Letra pequena | 12 a 13,5 px em quase todo o painel | Difícil de ler no telemóvel. |
| Poucos pontos de quebra | 20 classes responsivas em todo o painel, em 6 ficheiros | O resto tem o mesmo aspeto em qualquer ecrã. |

### Site público

| Problema | Onde | Efeito num telemóvel |
| --- | --- | --- |
| Sem menu para telemóvel | `views/site/default.blade.php` | As ligações do topo partem em várias linhas; não há botão de menu. |
| Submenus abertos | `views/site/_menu-item.blade.php` | Os submenus aparecem como listas por baixo do menu do topo, em qualquer ecrã. |
| Site de demonstração sem navegação | `views/demo.blade.php` (`hidden md:flex`) | No telemóvel o menu desaparece e não há alternativa. |
| Imagens no tamanho original | `views/blocks/_image.blade.php` | Uma fotografia de 10 MB descarrega inteira no telemóvel. Resolvido no PR 17 (B11): cópias WebP e `srcset`. |
| Componentes | `views/blocks/*.blade.php` | Estão escritos de uma coluna para duas (`md:`), o que está certo; falta afinar tamanhos de letra e espaços com o design novo. |

## 4. Base de dados: PostgreSQL ou SQLite?

**A decisão é PostgreSQL 17** (Homebrew, visto no DBeaver), em desenvolvimento e em produção. Uma instalação configurada como no DB4 já tem `DB_CONNECTION=pgsql` no `.env`. O SQLite aparecia em cinco sítios, e por isso parecia que o projeto ainda o usava:

| Onde | O que dizia | Agora |
| --- | --- | --- |
| `.env.example` | `DB_CONNECTION=sqlite` ("sem nada para instalar") | PostgreSQL local (`127.0.0.1:5432`, base `cms_headless`, utilizador `cms`). |
| `composer run setup` | Criava `database/database.sqlite` | Já não cria; pede a base PostgreSQL feita antes. |
| `config/database.php` | SQLite quando o `.env` não diz nada | PostgreSQL quando o `.env` não diz nada. |
| `README.md` e `NOVO-CLIENTE.md` | "A base de dados é SQLite", "abre no TablePlus", "confirma que tem `DB_CONNECTION=sqlite`" | Passos com PostgreSQL do Homebrew e DBeaver. |
| `phpunit.xml` | Testes em SQLite na memória | **Fica assim, de propósito:** os testes são rápidos e nunca apagam a tua base local. O CI corre-os também em PostgreSQL 17. |

Se tens um ficheiro `database/database.sqlite` antigo, confirma primeiro com `php artisan db:show`: se aparecer `PostgreSQL`, o ficheiro é um resto do primeiro arranque, não é usado e podes apagá-lo. Se aparecer `SQLite`, o teu `.env` ainda é antigo: segue os passos "Sem Docker" do README (criar a base PostgreSQL, mudar as linhas `DB_` para as do `.env.example` e correr as migrações) antes de apagar o ficheiro.

## 5. Plano de reestruturação

**Objetivo (Tiago, 13/12):** um CMS sem bugs e previsível, para que, a partir da maquete de um cliente, um agente consiga desenvolver o site sem surpresas. Por isso o plano acaba com um guia para agentes e com testes dos fluxos principais.

Por ordem. Cada passo é um PR pequeno, com testes e aprovado pela revisão de código antes de pedir o merge.

| Fase | Passo | O que muda | Resolve | Estado |
| --- | --- | --- | --- | --- |
| 0 | Documentação e base de dados (PR 10, feito) | Estes três documentos; PostgreSQL por omissão em todo o lado | Lista de funcionalidades, mapa dos ficheiros, SQLite | Feito (PR 10) |
| 1. Segurança | 1.1 | Fechar o script nas definições (primeiro, porque o repositório é público). | S1 | Feito (PR 11) |
|  | 1.2 | Demonstração com palavra-passe aleatória | S2 | Feito (PR 11) |
|  | 1.3 | Cabeçalhos de segurança e CSP | S3, S4 (parte) | Feito (PR 11) |
|  | 1.4 | Webhooks com IP fixo, chaves com "read", cache privada | S6, S9, S10 | Feito (PR 11) |
|  | 1.5 | Histórico com eventos de segurança | S8 | Feito (PR 11) |
|  | 1.6 | Guia de produção: HTTPS, cookies seguros, cópias de segurança, worker e agendador | S11, F7 | Feito (PR 11) |
| 2. Fiabilidade | 2.1 | D4: retirar os dados falsos do editor | F3 | Feito (PR 11) |
|  | 2.2 | Páginas completas no painel: despublicar, apagar, versões, agendar, duplicar | F2 | Feito (PR 11) |
|  | 2.3 | B9: formulário de contacto e ecrã Mensagens | F1 | Feito (PR 11) |
|  | 2.4 | Português nas mensagens do servidor | F5 | Feito (PR 11) |
|  | 2.5 | Ficheiros: avisar quando estão em uso, caixote | F4, F12 (parte) | Feito (PR 11); caixote para páginas, registos e ficheiros, API e ecrã, no PR 13 |
|  | 2.6 | CI compila o painel | F6 | Feito (PR 11) |
|  | 2.7 | "A minha conta" (mudar a palavra-passe) e recuperação por email | S7 (parte) | Feito (PR 11) |
|  | 2.8 | API Resources nas respostas do painel; para validar e autorizar fica a regra do F14 (`authorizeSite`) | S5, F14 | Feito (PR 12) |
|  | 2.9 | DB3: demonstração com páginas; retirar o site antigo e as coleções repetidas | F13 | Feito (PR 11) |
|  | 2.10 | B10: sitemap e robots a partir das páginas publicadas | Funcionalidade em falta | Feito (PR 11) |
|  | 2.11 | Testes de cada componente (valida e desenha com os dados de exemplo) e dos fluxos principais do painel na API | Previsibilidade | Feito (PR 11) |
|  | 2.12 | Guia para agentes: como passar a maquete de um cliente para o site (layout, tokens de cor e letra, componente novo com a sua view e o seu teste, lista de verificação mobile-first) | Objetivo do Tiago | Feito (PR 11) |
| 3. Mobile-first | 3.1 | Painel: menu em gaveta, tabelas que viram cartões, alvos de 44 px, editor em separadores abaixo de 1024 px, ordenar por toque | Secção 3 | Feito (PR 11) |
|  | 3.2 | Site: layout a partir do telemóvel, botão de menu, submenus | Secção 3 | Feito (PR 11) |
|  | 3.3 | Testes ponta a ponta em 390 px e 1280 px | Playwright | Feito no PR 15: `tests/e2e`, no CI e em `npm run e2e` |
| 4. Design | 4.1 | Novo visual do painel e do site com as referências (apple.com/pt, vercel.com): primeiro um protótipo de um ecrã e de uma página para aprovar, só depois aplicar | Design | Protótipo aprovado a 14/12; aplicado no PR 14 (site, ecrã Aparência, Slideshow). O painel manteve o visual aprovado no PR 6 |

**Decisões que são do Tiago** (cada uma tem uma recomendação; a equipa segue-a até ele dizer o contrário, exceto onde é preciso instalar):

1. Retirar o site de demonstração antigo e as coleções "Página inicial" e "Contactos" quando a demonstração com páginas estiver pronta (passo 2.9). Recomendação: sim. **Feito no PR 11, seguindo a recomendação.**
2. Instalar o Playwright para os testes ponta a ponta (decisão 3 da arquitetura). Recomendação: sim. **Sim do Tiago a 14/12; feito no PR 15.**
3. Segundo fator (2FA): com o Laravel Fortify (dependência nova) ou feito à mão. Recomendação: Fortify, depois da fase 2. **Sim do Tiago a 14/12; feito no PR 16**, à mão com as bibliotecas que o Fortify usa (`pragmarx/google2fa` e `bacon/bacon-qr-code`): o Fortify 1.45 traz também as passkeys e cerca de 20 pacotes que o CMS não usa.
4. Imagens em vários tamanhos (B11, parado): fazem falta para o site ser leve no telemóvel. Recomendação: retomar na fase 3. **Sim do Tiago a 14/12; feito no PR 17** (cópias WebP com o GD, sem dependências novas; o disco S3 fica para quando um cliente o pedir).
5. Em produção, painel num subdomínio próprio (`admin.cliente.pt`). Recomendação: sim, para cada cliente que for para produção.
6. "Gravar" numa página já publicada muda logo o site. Alternativa: guardar as alterações como rascunho até carregar em "Publicar" (precisa de uma versão de trabalho separada da publicada). Recomendação: sim, antes de entregar a um cliente que edita sozinho. **Sim do Tiago a 14/12; feito no PR 18**: coluna `draft` nas páginas, "Publicar alterações" e "Descartar alterações" no editor.
7. Um ficheiro no caixote continua acessível no seu endereço durante os 30 dias. Alternativa: um "Apagar já" que tira o ficheiro do disco logo (útil para dados pessoais). Recomendação: sim, como opção ao lado de "Apagar". **Em parte no PR 13:** "Apagar de vez" no caixote tira o ficheiro do disco logo (só quem gere o site). **Sim do Tiago a 14/12; feito no PR 19:** "Apagar já" no menu de cada ficheiro, só para quem gere.
8. Palavras do painel: ficou o tratamento formal ("Escolha", "Indique"), "gravar" em vez de "guardar" e os estados das páginas no feminino ("Publicada"). Recomendação: manter.
9. Páginas sem Herói não têm `h1` (o título do bloco Texto é `h2`). Alternativa: um campo "título visível" na página, ou o primeiro título passa a `h1`. Recomendação: o primeiro título da página passa a `h1`, no passo do design.
