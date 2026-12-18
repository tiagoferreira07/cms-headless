# Funcionalidades do CMS e como se usa o painel

Estado real a 18 de dezembro de 2026 (até ao PR 23): o que o código faz, o que o painel mostra e o que os testes cobrem. Onde fica cada ficheiro está em [`ESTRUTURA.md`](ESTRUTURA.md); os problemas encontrados e o plano estão em [`AUDITORIA.md`](AUDITORIA.md); como passar a maqueta de um cliente para o site está em [`GUIA-AGENTES.md`](GUIA-AGENTES.md).

## Resumo em quatro frases

1. O servidor está completo para um site de cliente e bem testado: 418 testes PHPUnit passam no CI em PostgreSQL 17 (3 menos em SQLite, porque são só de PostgreSQL), incluindo um teste por componente e um por fluxo principal, e os testes ponta a ponta com o Playwright percorrem o painel e o site a 1280 e a 390 px.
2. O painel (`/admin`) mostra tudo o que o servidor faz, em português, e funciona num telemóvel de 390 px.
3. Há um só site público, montado com páginas. A demonstração cria um site completo (páginas, menus, Definições, imagens e coleções) com uma palavra-passe aleatória.
4. O Tiago aprovou o protótipo do design novo (fase 4) a 14 de dezembro. O painel já tem o ecrã Aparência (a forma do cabeçalho e do rodapé, com pré-visualização ao vivo) e o bloco Slideshow, com vídeos.

## Legenda

| Sinal | Significado |
| --- | --- |
| ✅ | Funciona no servidor e no painel, com testes |
| 🟡 | Funciona em parte (o que falta está na linha) |
| 🔌 | Só existe na API: o servidor faz, o painel não mostra |
| ❌ | Não existe |

## Lista de funcionalidades

### Contas e acesso

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Entrar no painel com email e palavra-passe | ✅ | Cookie de sessão httpOnly com proteção CSRF. Limites: 5 tentativas por minuto por email e IP, e 20 por minuto por IP. As falhas ficam no histórico (apagadas ao fim de 90 dias). |
| Sair | ✅ | |
| A minha conta: nome, email e palavra-passe | ✅ | Pede a palavra-passe atual para mudar o email ou a palavra-passe. Mudar a palavra-passe termina as outras sessões e apaga os tokens. |
| Recuperar a palavra-passe por email | ✅ | "Esqueci-me da palavra-passe" no ecrã de entrada. A resposta é sempre igual, exista a conta ou não; o link vale 60 minutos e uma só vez. Precisa do worker da fila e do email configurado. |
| Utilizadores (criar, editar, apagar) | ✅ | Só o super admin. Palavra-passe com 12+ caracteres, letras e números. |
| Membros do site e papéis (owner, editor, viewer) | ✅ | Só o owner. O site nunca fica sem owner. |
| Verificação em dois passos (2FA) | ✅ | Em A minha conta: liga-se com a palavra-passe e um código lido do QR com uma aplicação de autenticação; dá 8 códigos de recuperação (mostrados uma vez). Na entrada, depois da palavra-passe, pede o código de 6 algarismos ou um código de recuperação. Cada código serve uma vez, e cada conta aceita 5 códigos errados antes de esperar 5 minutos. O super admin desliga-a a quem perdeu o telemóvel (Utilizadores); o único super admin, com `php artisan cms:two-factor-off email`. |
| Tokens para scripts (Sanctum) | 🔌 | `POST /api/admin/login` sem sessão devolve um token de 7 dias. Com a verificação em dois passos ligada, o pedido leva também o `code` da aplicação. |

### Páginas e editor

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Lista de páginas em árvore | ✅ | Filtros por estado (incluindo Arquivadas), ordenar com setas, ações por linha. No telemóvel, cartões em vez de tabela. |
| Criar, duplicar e apagar página | ✅ | Apagar manda para o caixote. Uma página com subpáginas não se apaga. |
| Editor com componentes e pré-visualização ao vivo | ✅ | Catálogo de 11 componentes, lista para ordenar (arrastar com o rato, setas no toque), campos do bloco, larguras de computador, tablet e telemóvel, desfazer e refazer, rascunho guardado no navegador. Abaixo de 1024 px fica em separadores: Estrutura, Conteúdo, Pré-visualização. |
| Gravar e publicar | ✅ | Cada gravação cria uma versão (guarda as últimas 50). Numa página por publicar, "Gravar" grava a página. Numa página publicada, "Gravar" guarda as alterações à parte (o site continua igual, e a data de alteração do sitemap também) e "Publicar alterações" põe-nas no site; "Descartar alterações" esquece-as e guarda uma versão com o que o site mostra. A lista de páginas assinala as que têm alterações por publicar. O endereço e a página-mãe mudam logo. Se outra pessoa gravou a página depois de a abrir, "Gravar" é recusado com um aviso (nada se perde: as alterações ficam no navegador e voltam ao recarregar). |
| Despublicar, arquivar, agendar | ✅ | No menu "⋯" do editor. Agendar publica numa data futura; o agendador põe-na no site. |
| Versões e repor uma versão antiga | ✅ | |
| Imagem de partilha (SEO) por página | ✅ | Tem prioridade sobre a das Definições. |
| Slideshow com fotografias e vídeos | ✅ | Até 6 slides; cada um é uma fotografia ou um vídeo (MP4 ou WebM, sem som e em ciclo), com imagem de capa, imagem para telemóvel (opcional), antetítulo, título, texto e dois botões. No bloco: altura, passar sozinho, segundos em cada slide e escurecer as imagens. O campo do vídeo só mostra e aceita vídeos, com a primeira imagem, o tamanho e a duração. O campo do vídeo só aparece num slide do tipo "vídeo". |
| Erros junto ao campo | ✅ | Um 422 do servidor aparece no campo do bloco certo, em português. |

**Os 11 componentes** (`app/Blocks/`): Herói, Slideshow, Texto, Imagem e texto, Galeria, Cartões, Testemunhos, Perguntas frequentes, Chamada para ação, Formulário de contacto e Lista de coleção. Todos têm campos validados, um exemplo e uma view Blade pensada primeiro para o telemóvel. Um teste percorre todos (incluindo os que forem criados depois): o exemplo valida, a view desenha, o texto sai escapado e os links perigosos são recusados.

### Conteúdo

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Coleções com campos tipados | ✅ | 17 tipos: texto, texto longo, texto rico, número, sim/não, data, data e hora, email, URL, link, cor, escolha, ficheiro, relação, JSON, componentes e lista repetida. |
| Coleções de registo único (singletons) | ✅ | |
| Registos: criar, editar, apagar, rascunho e publicação | ✅ | Apagar manda para o caixote, e o endereço (slug) fica livre para outro registo. |
| Versões dos registos e repor | ✅ | |
| Agendar a publicação de um registo | ✅ | O aviso por webhook só sai com o agendador a correr. |
| Campo "componentes" nas coleções | 🟡 | Ainda não usa os mesmos componentes das páginas. |
| Ficheiros: carregar, texto alternativo, escolher | ✅ | Imagens, PDF e vídeos MP4 ou WebM, até 20 MB (`CMS_MEDIA_MAX_KB`). SVG recusado de propósito. Filtros Imagens, Vídeos e Outros. Um campo de ficheiro aceita só imagens, só vídeos ou qualquer ficheiro, e o servidor confirma-o ao gravar. |
| Saber onde um ficheiro é usado antes de o apagar | ✅ | "Onde é usado" na ficha do ficheiro. Apagar um ficheiro em uso mostra as páginas, registos e Definições que o usam e pede confirmação. |
| Caixote: ver, repor e apagar de vez páginas, registos e ficheiros | ✅ | Ecrã Caixote no grupo Conteúdo (API em `/api/admin/sites/{site}/trash`, [`api-admin-paginas.md`](api-admin-paginas.md#caixote)). Ver e repor: editores e owners; apagar de vez: só quem gere, com confirmação. Ao repor, um endereço entretanto ocupado passa ao primeiro livre (`-2`) e o painel diz qual ficou. Uma subpágina só se repõe depois da mãe. Páginas e registos ficam no caixote até alguém decidir; um ficheiro sai do disco ao fim de 30 dias (`cms:media-purge`), ou logo com "Apagar já" em Ficheiros (só quem gere). No telemóvel, cartões em vez de tabela. |
| Conteúdo que aponta para coisas apagadas | ✅ | Depois de apagar um ficheiro, uma página ou um registo, o conteúdo que os usava volta a gravar-se sem eles. |
| Imagens em vários tamanhos | ✅ | Cada JPEG, PNG ou WebP enviado ganha cópias em WebP de 480, 960, 1600 e 2400 px de largura (só as mais estreitas que o original), e o site oferece-as em `srcset` com o `sizes` de cada componente: um telemóvel descarrega a de 480 ou 960 em vez do original. Fotografias tiradas de lado ficam direitas. As imagens antigas ganham cópias com `php artisan cms:media-variants`. Precisa das extensões GD e exif do PHP; sem elas, o site mostra o original. |
| Disco S3 | ❌ | B11, a segunda metade, fica para quando um cliente o pedir. |

### Site

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Site público montado com páginas | ✅ | Layout `resources/views/site/default.blade.php`, a partir do telemóvel: botão de menu abaixo de 1024 px, submenus em acordeão no telemóvel e em lista no computador (rato, teclado e toque), "Saltar para o conteúdo". Funciona sem JavaScript. |
| Menus do topo e do rodapé, com submenus | ✅ | Ligações a páginas ou URLs no painel (ligações a registos só pela API), até 3 níveis. Editores e owners mudam menus. |
| Definições: logótipo, ícone, cores, contactos, horário, mapa, redes sociais, SEO por omissão | ✅ | Só quem gere o site as vê e muda. As cores passam a variáveis CSS do site. |
| Aparência: forma do cabeçalho e do rodapé, com pré-visualização ao vivo | ✅ | Só quem gere o site. Cabeçalho: 4 formas (Clássico, Centrado, Flutuante, Menu em ecrã inteiro), fixo no topo, transparente sobre a primeira imagem, botão de destaque, barra de aviso e logótipo claro. Rodapé: 3 formas (Simples, Colunas, Grande), fundo claro ou escuro, o que mostrar e a chamada para contacto da forma Grande. A pré-visualização é a página inicial desenhada pelo servidor com os valores por gravar (`POST …/appearance/preview`, [`api-admin-paginas.md`](api-admin-paginas.md)). |
| Formulário de contacto e ecrã Mensagens | ✅ | Proteção contra robôs (campo isco e limite por IP), email ao endereço das Definições, ecrã Mensagens com o número por ler. Sem JavaScript obrigatório. |
| Sitemap e robots | ✅ | `/sitemap.xml` com as páginas publicadas sem `noindex`. `/robots.txt` deixa indexar só em produção. |
| Página sem início | ✅ | Sem página inicial publicada, `/` diz que o site ainda não tem página inicial (sem indexar). |
| Redirecionamentos 301 | ❌ | B12, fora do plano atual. |
| Histórico de atividade | ✅ | Ecrã Início, em português simples, com ligação ao que mudou. Os eventos de segurança (entradas, contas, chaves, webhooks) só aparecem a quem gere o site. |

### Para programadores e integrações

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| API pública só de leitura com chaves | ✅ | Coleções, registos (filtros, ordenação, páginas, relações), páginas, menus e definições. 120 pedidos por minuto por chave. Toda a chave tem a permissão de leitura. |
| Chaves de API: criar, revogar, expirar | ✅ | A chave só aparece uma vez; guarda-se só o hash. |
| Modo de pré-visualização na API (`?preview=1`) | ✅ | Só com uma chave que tenha também a permissão "preview". |
| Webhooks assinados, com novas tentativas e histórico | ✅ | Só HTTPS e endereços públicos, com o IP fixado no pedido. O ecrã avisa quando há entregas à espera (worker parado) e mostra a última entrega. |
| SDK JavaScript (`packages/cms-client`) | ✅ | `list`, `get`, `single`, `pages`, `page`, `menu`, `settings` e verificação de webhooks. Não está publicado no npm. |
| `php artisan cms:novo-cliente "Nome" --seed` | ✅ | Base de dados e utilizador PostgreSQL só do cliente, `.env`, `APP_KEY`, migrações e demonstração. |
| `php artisan cms:admin email` | ✅ | Primeiro admin em produção. |
| `php artisan cms:media-variants` | ✅ | Faz as cópias mais pequenas das imagens que ainda não as têm (as enviadas antes do PR 17); `--all` refaz todas. Só conta as imagens que ganharam cópias; se alguma falhar (memória, sem exif, disco), diz qual e acaba com código 1. |
| `php artisan cms:two-factor-off email` | ✅ | Desliga a verificação em dois passos de uma conta (telemóvel e códigos de recuperação perdidos). |
| Imagem Docker de produção | ✅ | `docker/production/Dockerfile` (código, pacotes sem os de desenvolvimento, painel compilado, `pg_dump` 17) e `docker-compose.production.yml` (site, worker, agendador, PostgreSQL 17). Em cada arranque: migrações e caches. O CI constrói a imagem e arranca-a com o PostgreSQL. Guia em `NOVO-CLIENTE.md` §7.8. |
| Documentação OpenAPI | ✅ | A API pública (`/api/v1`) descrita em OpenAPI 3.1, gerada a partir do código pelo Scramble: `docs/openapi.json` no repositório e `/docs/api` no CMS (só num computador local, porque carrega o visualizador de um CDN). Depois de mudar a API, `php artisan scramble:export`; um teste confirma que o ficheiro está em dia. Descreve a chave nos dois cabeçalhos, as respostas 401, 403 e 429 e o formato de cada resposta. A API do painel não está incluída. |
| Tarefas agendadas | ✅ | `cms:publish-scheduled` (cada minuto), `cms:media-purge` e `cms:activity-purge` (todos os dias), `cms:backup` (às 03:00). |
| `php artisan cms:backup` | ✅ | Cópia de segurança da base de dados em `storage/app/private/backups` (ou noutro disco, `CMS_BACKUP_DISK`), com `pg_dump` no PostgreSQL; apaga as cópias com mais de 14 dias. Como repor: README, "Cópias de segurança". Os ficheiros enviados não vão na cópia. |
| Mensagens de erro em português | ✅ | Validação com os nomes dos campos do painel, e 401, 403, 404, 419, 429. Um `.env` antigo com `APP_LOCALE=en` mostra-as em inglês: muda para `pt_PT`. |
| Segurança | ✅ | Cabeçalhos de segurança em tudo, CSP no painel, HSTS em HTTPS, proxies de confiança (`TRUSTED_PROXIES`). Lista de verificação de produção em `NOVO-CLIENTE.md` §7. |
| Testes ponta a ponta (Playwright) | ✅ | `tests/e2e`, a 1280 e a 390 px: site (slideshow, menu, formulário de contacto), criar e publicar uma página com a pré-visualização, "Tornar página inicial", duas pessoas na mesma página, Aparência, ficheiros e caixote, papéis. Correm no CI; no computador, `npm run e2e`. |

## Como funciona o painel, passo a passo

O painel está em `/admin` (em casa: http://localhost:8000/admin). Com os dados de demonstração (`composer run demo`) entras como `admin@example.test` ou `editor@example.test`, com a palavra-passe que o terminal mostra no fim (ou a de `CMS_DEMO_PASSWORD` no `.env`).

**1. Entrar.** Escreves o email e a palavra-passe. O servidor confirma e dá ao navegador um cookie de sessão que dura 2 horas sem uso. Se te enganares 5 vezes num minuto, espera um minuto. Se te esqueceres da palavra-passe, "Esqueci-me da palavra-passe" manda um link por email.

**2. O que vês à esquerda** depende do teu papel no site. No telemóvel e no tablet ao alto, a barra lateral abre com o botão de menu no topo.

| Grupo | Ecrãs | Quem vê |
| --- | --- | --- |
| (topo) | Início | Todos |
| Conteúdo | Páginas, uma entrada por coleção (Trabalhos, Equipa, Notícias…), Ficheiros, Mensagens | Todos |
| Conteúdo | Caixote | Editor e owner |
| Site | Menus | Editor e owner |
| Site | Aparência, Definições | Owner |
| Programadores | Coleções, Chaves de API, Webhooks | Owner |
| Equipa | Membros (owner), Utilizadores (super admin) | Owner e super admin |

O viewer só lê. O editor cria e muda conteúdo, ficheiros e menus. O owner muda também a Aparência, as Definições, a estrutura do site, os acessos e as integrações. O super admin (tu) é owner em tudo e gere as contas. O teu nome, no fundo da barra lateral, abre **A minha conta**.

**3. Início.** Atalhos (nova página, coleções, ficheiros, mensagens por ler) e a atividade recente: quem publicou, mudou, apagou ou repôs o quê, com ligação para abrir.

**4. Páginas.** A lista mostra as páginas em árvore, com estado e endereço. "Nova página" pede título, endereço e página-mãe, e abre o editor. Cada linha tem as ações (abrir, duplicar, tornar página inicial, subir, descer, apagar). A página inicial é a do endereço `/`: «Tornar página inicial» passa outra página para lá, e a antiga fica com um endereço feito a partir do título (também no menu ⋯ do editor). Os menus ligam às páginas e não aos endereços: um item que aponta para a página escolhida passa a abrir `/`.

**5. Editor de página.** Ao centro vês a página como o visitante a vai ver. À esquerda, "Estrutura" lista os blocos (arrastar ou setas para ordenar) e "Adicionar" mostra os 11 componentes. Clicas num bloco e os campos dele aparecem à direita; cada alteração redesenha a pré-visualização sem gravar. Sem bloco escolhido, a direita mostra o título, o endereço, a página-mãe e o SEO (incluindo a imagem de partilha). Os botões de cima mudam a largura (computador, tablet, telemóvel). "Gravar" grava as alterações sem mudar o estado (numa página já publicada, ficam por publicar, com um aviso em cima e "Descartar alterações", e o site só muda com "Publicar alterações"); "Publicar" põe a página no site; o menu "⋯" tem agendar, despublicar, arquivar, versões, duplicar, tornar página inicial e apagar. Se fechares sem gravar, o navegador guarda o rascunho e pergunta se o queres recuperar. No telemóvel, o editor fica em três separadores e os botões de gravar ficam numa barra em baixo. No **Slideshow**, cada slide abre com um clique na lista (o nome é o título), "Adicionar" junta outro e o contador diz quantos há ("3 de 6"). Num slide "vídeo" escolhes o vídeo e a imagem de capa, que o site mostra enquanto o vídeo carrega e a quem prefere menos movimento.

**6. Coleções e registos.** Cada coleção aparece na barra lateral. Abres a lista, filtras por estado ou pesquisas, e "Novo registo" abre o formulário com os campos da coleção. Cada registo tem estado (rascunho, publicado, arquivado), data de publicação (que pode ser no futuro) e um histórico de versões com "Repor".

**7. Ficheiros.** Carregas imagens, PDF ou vídeos (MP4 ou WebM, até 20 MB), escreves o texto alternativo e escolhes os ficheiros a partir dos campos de imagem e de vídeo. Os botões Imagens, Vídeos e Outros filtram a lista. Um campo de vídeo só lista vídeos e mostra a primeira imagem de cada um; se enviares outro tipo de ficheiro a partir dele, o ficheiro fica em Ficheiros e o campo não o aceita. "Onde é usado" mostra as páginas, registos e Definições que usam o ficheiro. Se apagares um ficheiro em uso, o painel mostra onde e pergunta se queres apagar mesmo assim: deixa de aparecer nesses sítios e fica 30 dias no Caixote (passo 9). Quem gere o site tem também "Apagar já" (o ícone do caixote com uma cruz), no menu de cada ficheiro: o ficheiro sai logo do disco e deixa de abrir no seu endereço, sem passar pelo Caixote (para dados pessoais). Não se pode desfazer.

**8. Mensagens.** O que os visitantes escrevem no formulário de contacto, com o número por ler na barra lateral. Abrir marca como lida; podes marcar como por ler ou apagar. O email de aviso vai para o endereço das Definições.

**9. Caixote** (editor e owner). O que se apaga no painel (páginas, registos e ficheiros) vai para aqui e sai do site. Filtras por tipo; cada linha diz onde estava e há quanto tempo foi apagado, e nos ficheiros o dia em que saem de vez (30 dias depois). "Repor" põe tudo como estava; se o endereço entretanto foi usado por outra página ou registo, fica com o primeiro livre (`/sobre-2`) e o painel diz-te qual. Uma subpágina cuja mãe também está no caixote só volta depois dela. "Apagar de vez" (owner) pede confirmação e não se pode desfazer. Páginas e registos ficam no caixote até alguém decidir.

**10. Menus** (editor e owner). Escolhes o menu (topo ou rodapé), juntas ligações a páginas ou a URLs, ordenas com as setas, crias submenus e gravas o menu inteiro de uma vez.

**11. Aparência** (owner). Como o cabeçalho e o rodapé aparecem em todas as páginas. Em cima vês a página inicial como o visitante a vai ver, em Computador ou Telemóvel; cada mudança redesenha-a pouco depois, sem gravar (no separador Rodapé, a pré-visualização mostra o fim da página). No separador **Cabeçalho** escolhes a forma num cartão com o desenho dela, ligas ou desligas "Fixo no topo" e "Transparente sobre a primeira imagem", e ligas o botão de destaque ou a barra de aviso: os campos de texto e link só aparecem quando estão ligados, e o botão ou a barra só aparecem no site depois de preenchidos. "Menu e logótipo" leva aos Menus e tem o logótipo claro, para usar por cima de imagens. No separador **Rodapé** escolhes a forma, o fundo claro ou escuro, o que mostrar (menu do rodapé, contactos, horário, redes sociais, "Voltar ao topo") e a chamada para contacto, que só aparece na forma Grande. "Gravar" grava só a Aparência; um link inválido fica assinalado no campo, e sair com alterações por gravar pede confirmação. Os contactos e o logótipo normal mudam-se nas Definições. Se o site ainda não tiver página inicial, a pré-visualização diz-te para a criar em Páginas.

**12. Definições** (owner). Identidade (logótipo, ícone, cores, frase), contactos, horário, mapa, redes sociais e SEO por omissão. Aparecem no rodapé, no `<head>` e nas cores do site.

**13. Programadores** (owner). Em **Coleções** crias tipos de conteúdo e os seus campos sem programar. Em **Chaves de API** crias a chave que um front-end externo usa. Em **Webhooks** dizes a que endereço avisar quando o conteúdo muda e vês as últimas entregas; um aviso aparece se houver entregas à espera.

**14. Equipa.** Em **Utilizadores** (super admin) crias contas. Em **Membros** (owner) dás a cada conta um papel no site.

**15. Tema.** No fundo da barra lateral escolhes claro, automático ou escuro.
