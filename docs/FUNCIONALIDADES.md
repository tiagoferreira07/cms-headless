# Funcionalidades do CMS e como se usa o painel

Estado real a 13 de dezembro de 2026, medido no `main` (`dad62c4`): o que o código faz, o que o painel mostra e o que os testes cobrem. Onde fica cada ficheiro está em [`ESTRUTURA.md`](ESTRUTURA.md); os problemas encontrados e o plano para os resolver estão em [`AUDITORIA.md`](AUDITORIA.md).

## Resumo em quatro frases

1. O servidor (Laravel) está quase completo e bem testado: 161 testes passam no CI em PostgreSQL 17 (158 também em SQLite).
2. O painel (`/admin`) ainda não mostra tudo o que o servidor sabe fazer. Nas páginas, por exemplo, só se cria, edita e publica: não se despublica, não se apaga e não se repõe uma versão antiga.
3. Há dois sites públicos ao mesmo tempo: o de demonstração antigo (uma só página feita a partir de coleções) e o novo, montado com componentes. Enquanto não houver uma página inicial publicada, `/` mostra o antigo, e a demonstração ainda não cria páginas.
4. Nem o painel nem o site estão pensados primeiro para telemóvel.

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
| Entrar no painel com email e palavra-passe | ✅ | Cookie de sessão httpOnly com proteção CSRF; 5 tentativas por minuto por email e IP. |
| Sair | ✅ | |
| Utilizadores (criar, editar, apagar) | ✅ | Só o super admin. Palavra-passe com 12+ caracteres, letras e números. |
| Membros do site e papéis (owner, editor, viewer) | ✅ | Só o owner. O site nunca fica sem owner. |
| Mudar a própria palavra-passe | ❌ | Só o super admin muda palavras-passe, incluindo a dele no ecrã Utilizadores. Um editor não consegue. |
| Recuperar a palavra-passe por email | ❌ | |
| Segundo fator (2FA) | ❌ | Está no roteiro do README. |
| Tokens para scripts (Sanctum) | 🔌 | `POST /api/admin/login` sem sessão devolve um token de 7 dias. |

### Páginas e editor

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Lista de páginas em árvore | ✅ | Ecrã Páginas. |
| Criar página | ✅ | Título, endereço e página-mãe. |
| Editor com componentes e pré-visualização ao vivo | ✅ | Catálogo de 10 componentes, lista para ordenar, campos à direita, larguras de computador, tablet e telemóvel, desfazer e refazer, rascunho guardado no navegador. |
| Gravar e publicar | ✅ | Cada gravação cria uma versão (guarda as últimas 50). |
| Despublicar ou arquivar | 🔌 | A API aceita `status: draft/archived`; o editor só tem "Publicar". |
| Apagar página | 🔌 | A API manda para o caixote; o painel não tem botão. |
| Versões e repor uma versão antiga | 🔌 | A API guarda e repõe as versões das páginas; o painel só mostra versões nos registos das coleções. |
| Duplicar página, reordenar páginas | 🔌 | |
| Agendar publicação | 🔌 | A API aceita `published_at` no futuro; o editor não tem campo de data. |
| Imagem de partilha (SEO) por página | 🔌 | Título e descrição para pesquisa estão no editor; a imagem não. |
| Dados falsos no editor | 🟡 | `page-builder/pagesApi.js` ainda passa para dados de demonstração se uma leitura der 404. É a tarefa D4. |

**Os 10 componentes** (`app/Blocks/`): Herói, Texto, Imagem e texto, Galeria, Cartões, Testemunhos, Perguntas frequentes, Chamada para ação, Formulário de contacto e Lista de coleção. Todos têm campos validados e uma view Blade. O **Formulário de contacto** envia para `/formularios/contacto`, que ainda não existe (B9): hoje o visitante recebe um erro.

### Conteúdo

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Coleções com campos tipados | ✅ | 17 tipos: texto, texto longo, texto rico, número, sim/não, data, data e hora, email, URL, link, cor, escolha, ficheiro, relação, JSON, componentes e lista repetida. |
| Coleções de registo único (singletons) | ✅ | Ex.: "Página inicial", "Contactos" da demonstração. |
| Registos: criar, editar, apagar, rascunho e publicação | ✅ | |
| Versões dos registos e repor | ✅ | |
| Agendar a publicação de um registo | ✅ | O aviso por webhook só sai com o agendador a correr. |
| Campo "componentes" nas coleções | 🟡 | Ainda não usa os mesmos 10 componentes das páginas. |
| Ficheiros: carregar, texto alternativo, apagar, escolher | ✅ | Imagens, PDF e vídeo até 10 MB. SVG recusado de propósito. |
| Imagens em vários tamanhos, disco S3 | ❌ | B11, parado a pedido do Tiago. |
| Saber onde um ficheiro é usado antes de o apagar | ❌ | |

### Site

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| Menus do topo e do rodapé, com submenus | ✅ | Ligações a páginas, registos ou URLs. |
| Definições: logótipo, ícone, contactos, redes sociais, SEO por omissão | ✅ | |
| Definições: cores, horário, link do mapa | 🟡 | Gravam-se, mas o layout do site não as usa. |
| Site público montado com páginas | ✅ | Layout `resources/views/site/default.blade.php`. Sem menu para telemóvel. |
| Site de demonstração antigo em `/` | 🟡 | Aparece enquanto não há página inicial publicada. No telemóvel não tem menu. |
| Formulário de contacto e caixa de Mensagens | ❌ | B9. A tabela `form_submissions` já existe. |
| Sitemap e robots | ❌ | B10. Há um `public/robots.txt` fixo que deixa indexar tudo. |
| Redirecionamentos 301 | ❌ | B12, fase 2. |
| Histórico de atividade | 🔌 | A API devolve quem fez o quê; não há ecrã. Não regista entradas no painel, utilizadores, papéis, chaves nem webhooks. |

### Para programadores e integrações

| Funcionalidade | Estado | Notas |
| --- | --- | --- |
| API pública só de leitura com chaves | ✅ | Coleções, registos (filtros, ordenação, páginas, relações), páginas, menus e definições. 120 pedidos por minuto por chave. |
| Chaves de API: criar, revogar, expirar | ✅ | A chave só aparece uma vez; guarda-se só o hash. |
| Modo de pré-visualização na API (`?preview=1`) | ✅ | Só com uma chave que tenha a permissão "preview". |
| Webhooks assinados, com novas tentativas e histórico | ✅ | Precisam do worker da fila a correr. Só HTTPS e endereços públicos. |
| SDK JavaScript (`packages/cms-client`) | ✅ | `list`, `get`, `single`, `pages`, `page`, `menu`, `settings` e verificação de webhooks. Não está publicado no npm. |
| `php artisan cms:novo-cliente "Nome" --seed` | ✅ | Base de dados e utilizador PostgreSQL só do cliente, `.env`, `APP_KEY`, migrações. |
| `php artisan cms:admin email` | ✅ | Primeiro admin em produção. |
| `php artisan cms:publish-scheduled` | ✅ | Corre a cada minuto pelo agendador. |
| Testes ponta a ponta (Playwright) | ❌ | Espera pela decisão 3 (instalar o Playwright). |

## Como funciona o painel, passo a passo

O painel está em `/admin` (em casa: http://localhost:8000/admin). Com os dados de demonstração entras como `admin@example.test` / `password`.

**1. Entrar.** Escreves o email e a palavra-passe. O servidor confirma e dá ao navegador um cookie de sessão que dura 2 horas sem uso. Se te enganares 5 vezes num minuto, espera um minuto.

**2. O que vês à esquerda** depende do teu papel no site:

| Grupo | Ecrãs | Quem vê |
| --- | --- | --- |
| Conteúdo | Páginas, uma entrada por coleção (Projetos, Equipa…), Ficheiros | Todos |
| Site | Menus, Definições | Owner |
| Programadores | Coleções, Chaves de API, Webhooks | Owner |
| Equipa | Membros (owner), Utilizadores (super admin) | Owner e super admin |

O viewer só lê. O editor cria e muda conteúdo e ficheiros. O owner muda também a estrutura do site, os acessos e as integrações. O super admin (tu) é owner em tudo e gere as contas.

**3. Páginas.** A lista mostra as páginas em árvore, com estado e endereço. "Nova página" pede título, endereço e página-mãe, e abre o editor.

**4. Editor de página.** Ao centro vês a página como o visitante a vai ver. À esquerda, "Estrutura" lista os blocos (arrastar para ordenar) e "Adicionar" mostra os 10 componentes. Clicas num bloco na pré-visualização e os campos dele aparecem à direita; cada alteração redesenha a pré-visualização em menos de meio segundo, sem gravar. Sem bloco escolhido, a direita mostra o título, o endereço, a página-mãe e o SEO. Os botões de cima mudam a largura (computador, tablet, telemóvel). "Gravar" guarda como rascunho; "Publicar" põe a página no site. Se fechares sem gravar, o navegador guarda o rascunho e pergunta se o queres recuperar da próxima vez.

**5. Coleções e registos.** Cada coleção (ex.: Projetos) aparece na barra lateral. Abres a lista, filtras por estado ou pesquisas, e "Novo registo" abre o formulário com os campos da coleção. Cada registo tem estado (rascunho, publicado, arquivado), data de publicação (que pode ser no futuro) e um histórico de versões com "Repor".

**6. Ficheiros.** Carregas imagens, PDF ou vídeos, escreves o texto alternativo e escolhes os ficheiros a partir dos campos de imagem. Apagar um ficheiro apaga-o logo do disco, mesmo que esteja a ser usado.

**7. Menus** (owner). Escolhes o menu (topo ou rodapé), juntas ligações a páginas, registos ou URLs, ordenas com as setas, crias submenus de um nível e gravas o menu inteiro de uma vez.

**8. Definições** (owner). Identidade (logótipo, ícone, cores, frase), contactos, redes sociais e SEO por omissão. Aparecem no rodapé e no `<head>` das páginas; as cores ainda não.

**9. Programadores** (owner). Em **Coleções** crias tipos de conteúdo e os seus campos sem programar. Em **Chaves de API** crias a chave que um front-end externo usa. Em **Webhooks** dizes a que endereço avisar quando o conteúdo muda e vês as últimas entregas.

**10. Equipa.** Em **Utilizadores** (super admin) crias contas. Em **Membros** (owner) dás a cada conta um papel no site.

**11. Tema.** No fundo da barra lateral escolhes claro, automático ou escuro.
