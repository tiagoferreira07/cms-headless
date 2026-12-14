# Guia para agentes: da maqueta de um cliente ao site

Este guia é para o agente (ou a pessoa) que recebe a maqueta de um cliente e tem de a transformar no site desse cliente. Segue os passos por ordem. Cada passo diz que ficheiros mudar, o que não mudar e como confirmar que ficou bem.

Antes de começar, lê [`PROJETO.md`](PROJETO.md) (regras e decisões), [`ESTRUTURA.md`](ESTRUTURA.md) (que ficheiro faz o quê) e [`FUNCIONALIDADES.md`](FUNCIONALIDADES.md) (o que o CMS já faz).

## 0. O que o CMS já resolve, e o que é teu

O site de um cliente é **Blade dentro deste projeto Laravel**. O cliente edita o conteúdo no painel (`/admin`); tu escreves o aspeto. Não há nada para inventar no servidor:

| Já existe, não refaças | É o teu trabalho |
| --- | --- |
| Páginas, caminhos, versões, publicação e agendamento | O layout (cabeçalho, menu, rodapé) |
| 11 componentes com campos validados e exemplos | O aspeto de cada componente (as views Blade) |
| Menus, Definições (logótipo, cores, contactos, redes, SEO) e Aparência (forma do cabeçalho e do rodapé) | Tipos de letra, cores e escala de letra |
| Formulário de contacto, mensagens, email ao cliente | Componentes novos que a maqueta pede e que não existem |
| Sitemap, robots, SEO por página, imagem de partilha | O conteúdo inicial do cliente (páginas e menus) |
| Segurança: escapes, CSP do painel, limites, validação | |

**Nunca** mudes `resources/js/admin/**` nem `resources/css/admin.css` para o site de um cliente: o painel é igual em todos os clientes.

## 1. Criar o projeto do cliente

Segue [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md): copiar a base, `php artisan cms:novo-cliente "Nome do Cliente" --seed`, `php artisan storage:link`, `npm run build`. A demonstração dá-te páginas com todos os componentes, para veres cada um enquanto mudas o aspeto.

## 2. Ler a maqueta e fazer a tabela de correspondência

Antes de escrever código, divide a maqueta em secções e escreve uma tabela (no PR ou num ficheiro de trabalho):

| Secção da maqueta | Componente do CMS | Campos usados | Falta alguma coisa? |
| --- | --- | --- | --- |
| Topo com imagem grande e título | Herói (`hero`) | título, texto, imagem, botão | Não |
| Três serviços com ícone | Cartões (`cards`) | título, texto, imagem por cartão | Ícone em vez de imagem: usar `image` com um ícone PNG |
| Mapa com horário | — | — | Componente novo (passo 5) |

Regras:

- **Primeiro reaproveita.** Um componente existente com outra view (passo 4) é melhor do que um componente novo. Só cria um componente quando os dados são diferentes (campos que não existem), não quando o aspeto é diferente.
- O que é igual em todas as páginas (logótipo, contactos, redes, horário) vem das **Definições**, não de um componente.
- O que se repete com a mesma forma (trabalhos, equipa, notícias) é uma **coleção**, mostrada com o componente Lista de coleção.

Componentes existentes (`app/Blocks/`, `type` entre parênteses): Slideshow (`slideshow`), Herói (`hero`), Texto (`text`), Imagem e texto (`image-text`), Galeria (`gallery`), Cartões (`cards`), Testemunhos (`testimonials`), Perguntas frequentes (`faq`), Chamada para ação (`cta`), Formulário de contacto (`contact-form`), Lista de coleção (`collection-list`). Os campos de cada um estão na classe; os exemplos em `example()`.

## 3. Tipos de letra, cores e escala (os "tokens")

Tudo o que é aspeto global está em dois sítios:

**`resources/css/app.css`, no bloco `@theme`:**

- `--font-sans` (texto, Inter na base), `--font-display` (títulos, Inter Tight na base) e `--font-mono` (números dos cartões, contador do Slideshow).
- Cores, por função: `--color-paper` (fundo), `--color-ink` (tinta: títulos, links, botões), `--color-body` (texto corrido), `--color-muted` (texto secundário), `--color-line` e `--color-line-strong` (linhas), `--color-surface` (superfícies cinzentas), `--color-accent` e `--color-on-accent` (destaque e o texto sobre ele), `--color-danger` (erros do formulário) e as do escuro (`--color-night`, `--color-night-soft`, `--color-night-muted`: rodapé escuro, menu de ecrã inteiro, caixa escura). Muda os valores; os componentes já usam os nomes (`bg-paper`, `text-body`, `border-line`…). Se a maqueta tiver mais cores, junta tokens novos aqui, com nomes de função, nunca valores soltos nas views.
- Raios: `--radius-button` (botões, 8 px), `--radius-image` (imagens) e `--radius-panel` (a caixa da Chamada para ação).
- Escala de letra fluída: `--text-display` (título do Slideshow e do Herói), `--text-statement` (título do rodapé grande), `--text-headline` (Chamada para ação), `--text-title` (título de cada bloco), `--text-card`, `--text-quote` e `--text-lead`. Cada uma é um `clamp()` cujo mínimo é o tamanho num telemóvel de 390 px e o máximo o tamanho a partir de 1280 px. Mede os dois na maqueta.
- `--spacing-section` (espaço entre dois blocos) e `--spacing-page-top` (entre o cabeçalho e o primeiro bloco, quando não é um Slideshow). O layout aplica-os; os blocos não têm margens por fora.

**`vite.config.js`, em `fonts`:** os tipos de letra que o Vite descarrega e serve do próprio site (`google(...)` ou `bunny(...)`, com os pesos usados). O layout carrega-os com `Vite::fonts(['inter', 'inter-tight'])` em `site/default.blade.php`: se mudares as letras, muda também esses nomes. Tira os da base que o cliente não usa; deixa Geist e Geist Mono, que são do painel.

**`resources/css/app.css` só para o geral:** os tokens, o espaço entre blocos, o texto rico e os contentores (`site-container` para o conteúdo, `site-container-wide` para caixas um pouco mais largas). O cabeçalho, o rodapé e o Slideshow têm o CSS deles em `resources/css/site/` (`header.css`, `footer.css`, `slideshow.css`), importado no topo do `app.css`.

As cores das Definições ("Cor principal" e "Cor de destaque") sobrepõem-se a `--color-ink` e `--color-accent` em cada página. Se o design do cliente não deve mudar pelo painel, diz ao cliente para deixar esses campos vazios (a demonstração deixa-os vazios).

## 4. Layout e aspeto dos componentes existentes

**Layout:** `resources/views/site/default.blade.php` monta a página com duas partials:

| Ficheiro | O que faz |
| --- | --- |
| `site/_header.blade.php` | Barra de aviso e cabeçalho, numa de quatro formas: `classico`, `centrado`, `flutuante`, `ecra-inteiro`. Usa `_logo`, `_header-toggle`, `_header-menu` e `_menu-item`. |
| `site/_footer.blade.php` | Rodapé numa de três formas: `simples`, `colunas`, `grande` (esta com a chamada para contacto e o nome em letra enorme). Claro ou escuro. |
| `resources/css/site/header.css`, `footer.css` | Aspeto de cada forma e estados (transparente, fixo, menu aberto). As cores do cabeçalho e do rodapé são variáveis locais (`--hd-*`, `--ft-*`): cada estado só troca valores. |
| `resources/js/site/header.js` | Alturas reais (`--header-h`, `--announcement-h`), cabeçalho sólido ao descer, menu e submenus, menu de ecrã inteiro com foco preso. |
| `resources/js/site/slideshow.js` | O carrossel do bloco Slideshow. |

A forma e os interruptores vêm do ecrã **Site → Aparência**, já com os valores por omissão: a view lê sempre `$appearance` (ver o docblock de `App\Support\Appearance`), nunca as Definições à mão. O botão de destaque do cabeçalho está desligado por omissão.

Mantém, seja qual for o design:

- `<main id="conteudo" data-cms-blocks>` **sem contentor**: o editor troca o conteúdo dele durante a pré-visualização, e cada bloco traz o seu contentor (ver abaixo), para um Slideshow ou uma faixa de cor poderem ir de lado a lado;
- `data-site-header` e `data-header-layout` no `<header>`, `data-footer-layout` no `<footer>` (os testes e o CSS usam-nos);
- `@vite(['resources/css/app.css', 'resources/js/app.js'])`, o `<head>` com o SEO, as letras e o `<style>` das cores das Definições;
- o botão de menu com `aria-expanded` e `aria-controls`, Esc para fechar e o foco de volta ao botão, submenus que abrem com rato, teclado e toque, "Saltar para o conteúdo" e `aria-current="page"`;
- o menu a funcionar sem JavaScript (lista visível, submenus abertos);
- nada de scripts de terceiros no layout sem falar com o Tiago (estatísticas, chat): correm na mesma origem que o painel.

**Cabeçalho por cima do Slideshow.** Quando o primeiro bloco da página é um Slideshow, o cabeçalho fica por cima da primeira imagem: com "Transparente" fica sem fundo, com o texto em branco (e o "Logótipo claro", se existir); a forma flutuante fica sempre por cima, com a barra branca. Isto é só CSS (`:root:has([data-cms-blocks] > [data-block-type='slideshow']:first-child)` em `header.css`), por isso continua certo quando o editor troca os blocos. Com "Fixo no topo", o `header.js` põe `data-scrolled` ao descer e o cabeçalho volta a ter fundo.

**Acrescentar uma forma de cabeçalho ou de rodapé:**

1. Junta o nome a `HEADER_LAYOUTS` ou `FOOTER_LAYOUTS` em `app/Support/Appearance.php` (é o backend que valida as escolhas do painel; combina com quem trata do backend e do ecrã Aparência).
2. Acrescenta um ramo `@elseif ($layout === '…')` em `_header.blade.php` ou `_footer.blade.php`. No cabeçalho, mantém `#menu-principal` (com `_header-menu` para um menu em barra) e o botão `_header-toggle`; `data-nav-mode` diz ao JavaScript se o menu é uma barra (`bar`) ou um ecrã por cima da página (`overlay`).
3. O CSS próprio vai para `header.css` ou `footer.css`, com o seletor `[data-header-layout='…']`. Se a altura do cabeçalho mudar, atualiza o valor de arranque de `--header-h` no topo de `header.css` (o JavaScript mede a real).
4. Junta a forma ao data provider de `tests/Feature/SiteLayoutTest.php`.

**Componentes:** cada view está em `resources/views/blocks/<type>.blade.php`. Recebe:

| Variável | O que tem |
| --- | --- |
| `$data` | Os campos do bloco, já validados. Ficheiros já vêm como `{url, alt, width, height}`; links já foram verificados. |
| `$block` | `id`, `type` e `data` (os blocos escondidos no editor nunca chegam à view). |
| `$site` | O site. |
| `$preview` | `true` na pré-visualização do editor (desliga envios, por exemplo). |
| outras | O que o `viewData()` da classe devolver (ex.: `$entries` na Lista de coleção). |

Regras para as views:

- **Cada bloco traz o seu contentor**: `<section class="site-container">` para conteúdo, `site-container-wide` para uma caixa um pouco mais larga (a Chamada para ação), ou nenhum para ir de lado a lado (o Slideshow; os Testemunhos têm a faixa cinzenta de lado a lado e o contentor dentro). Não ponhas margens por fora do bloco: o espaço entre blocos é do layout (`[data-cms-blocks]` em `app.css`).
- O título de um bloco, com a introdução ou um link à direita a partir de 768 px, sai de `@include('blocks._heading', ['title' => …, 'intro' => …, 'link' => …])`.
- Escreve sempre `{{ }}`. Só o texto rico usa `{!! !!}`, porque já vem limpo pelo `HtmlCleaner`. Um teste falha se trocares isto.
- Não envolvas o bloco num `div` com `data-block-id`: o `BlockRenderer` já o faz.
- Imagens com `@include('blocks._image', ['media' => $data['image'], 'class' => 'aspect-[4/3] w-full object-cover', 'sizes' => '(min-width: 768px) 50vw, 100vw'])`: dá sempre uma proporção (`aspect-*`) e só a imagem do topo da página leva `'eager' => true`. O `sizes` diz a largura que a imagem ocupa no ecrã, para o navegador escolher a cópia certa do `srcset` (sem ele, a largura do ecrã inteiro). Num `<img>` escrito à mão, usa `App\Support\ResponsiveImage::sources($media)`.
- Botões com `@include('blocks._button', ['label' => …, 'url' => …, 'variant' => …])` (`primary`, `secondary`, `light`, `outline-light` ou `on-accent`; com `'class' => 'w-full sm:w-auto'` ocupam a largura do telemóvel). Ligações com, no mínimo, `min-h-11` (44 px).
- Campos opcionais podem vir vazios: cada `@if` protege o seu elemento.

## 5. Um componente novo

Só quando a maqueta pede dados que nenhum componente tem. Dois ficheiros novos e dois testes a atualizar (o `BlockRegistry` encontra a classe sozinho, e o painel mostra-o no catálogo):

**1. `app/Blocks/<Nome>Block.php`** (copia um parecido, como `CallToActionBlock.php`):

```php
class OpeningHoursBlock extends Block
{
    public function type(): string { return 'opening-hours'; }   // também o nome da view
    public function name(): string { return 'Horário e mapa'; }    // aparece no catálogo do painel
    public function category(): string { return 'Contactos'; }
    public function description(): string { return 'Horário de abertura com o link do mapa.'; }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 120]],
            ['handle' => 'rows', 'label' => 'Dias', 'type' => 'repeater', 'options' => ['max' => 7, 'fields' => [
                ['handle' => 'day', 'label' => 'Dia', 'type' => 'text', 'is_required' => true],
                ['handle' => 'hours', 'label' => 'Horas', 'type' => 'text'],
            ]]],
            ['handle' => 'map_url', 'label' => 'Link do mapa', 'type' => 'link'],
        ];
    }

    public function example(): array
    {
        return ['title' => 'Horário', 'rows' => [['day' => 'Segunda a sexta', 'hours' => '9h–19h']], 'map_url' => 'https://maps.example.com/oficina'];
    }
}
```

- Os 17 tipos de campo e as suas opções estão em `app/Fields/FieldTypes.php`. Para ligações usa `link` (aceita caminhos internos, `https`, `mailto:` e `tel:`), nunca `text`.
- O `example()` tem de preencher todos os campos obrigatórios e passar a validação: é o que o painel insere quando o cliente junta o bloco, e o que os testes desenham.
- `position()` decide o lugar no catálogo (número mais baixo primeiro; os da base vão de 5, o Slideshow, a 100). Não precisas de `icon()`: o catálogo do painel ainda não mostra ícones.

**2. `resources/views/blocks/<type>.blade.php`**, com as regras do passo 4 (o contentor incluído). Se o componente precisar de JavaScript, põe-no em `resources/js/site/<nome>.js`, importa-o em `resources/js/app.js` e faz como o `slideshow.js`: arranca também nos blocos que aparecem depois (o editor troca o conteúdo de `[data-cms-blocks]`, por isso usa um `MutationObserver`) e limpa o que deixou nos que saem.

**3. Testes.** O `tests/Feature/BlockComponentsTest.php` cobre o componente novo sem mudares nada: o exemplo valida, a view desenha com o exemplo e só com os obrigatórios, o texto sai escapado, e os links perigosos são recusados (também pela pré-visualização). Se o componente tiver lógica própria (um `viewData()` que procura registos, por exemplo), junta um teste a esse ficheiro para essa lógica. Se um texto do exemplo só aparece depois de uma ação (como a mensagem de sucesso do formulário), põe-no em `SHOWN_ELSEWHERE`.

Dois testes falham de propósito até os atualizares, para nenhum componente entrar sem ser visto:

- `tests/Feature/PageBlocksTest.php`: junta o `type` novo à lista de `test_the_block_catalogue_lists_…`, no lugar do catálogo (por `position()` e depois pelo nome).
- `tests/Feature/DemoContentTest.php`: as páginas publicadas da demonstração têm de usar todos os componentes. Junta um bloco do tipo novo a uma página publicada em `database/seeders/DemoContentSeeder.php`.

## 6. Conteúdo do cliente

- Coleções que a maqueta pede (equipa, produtos, notícias): cria-as no painel em **Programadores → Coleções**, ou no seeder do cliente.
- Páginas e menus: no painel, ou num seeder do cliente (ex.: `database/seeders/ClienteSeeder.php`, que usa `Site::current()` e copia a forma do `DemoContentSeeder`). As imagens do cliente carregam-se em **Ficheiros**, com o texto alternativo.
- Em produção a demonstração nunca entra: o `DatabaseSeeder` pára logo se `APP_ENV=production`. O conteúdo inicial do cliente vai para lá com `php artisan db:seed --class=ClienteSeeder --force`, uma só vez, ou é criado no painel.
- Definições: nome, contactos, redes e SEO em **Site → Definições**.
- Retira no painel as páginas e coleções da demonstração que o cliente não usa. Deixa o `DemoContentSeeder` como está (fora o bloco do passo 5): serve a demonstração local e os testes. Se o mudares mesmo assim, atualiza o `tests/Feature/DemoContentTest.php` no mesmo commit, porque ele confirma as páginas, os menus, as Definições e as imagens da demonstração.

## 7. Lista de verificação mobile-first

Desenha primeiro para 390 px e junta colunas a partir de `md:` (768 px) e `lg:` (1024 px). Antes de dar o site por feito, confirma em 390×844, 768×1024 e 1280×800:

- [ ] Nenhuma página desliza para o lado (`document.documentElement.scrollWidth <= innerWidth`).
- [ ] Botões, ligações do menu e campos com pelo menos 44 px de altura.
- [ ] Letra do texto com pelo menos 16 px no telemóvel; campos de formulário com 16 px (senão o iPhone aproxima).
- [ ] Menu: abre e fecha com toque, com teclado (Tab, Enter, Esc) e com rato; os submenus também.
- [ ] Imagens com proporção fixa (não saltam ao carregar), `loading="lazy"` exceto a do topo, texto alternativo vindo do ficheiro, e o `sizes` certo para o lugar que ocupam.
- [ ] Foco visível em tudo o que se pode carregar.
- [ ] Contraste suficiente nos dois sentidos (texto claro em fundo escuro também).
- [ ] O formulário de contacto envia, mostra os erros junto a cada campo e a mensagem de sucesso, sem JavaScript.
- [ ] Sem erros na consola do navegador.
- [ ] Cada componente usado na pré-visualização do editor, nas três larguras.

## 8. Antes de abrir o PR

- `php artisan test --compact` passa (o `BlockComponentsTest` cobre as views; com um componente novo, o `PageBlocksTest` e o `DemoContentTest` já foram atualizados como no passo 5); `vendor/bin/pint --dirty` sem alterações; `npm run build` sem erros; `npm run e2e` passa (os testes ponta a ponta em `tests/e2e` procuram textos e papéis, como o botão "Menu" do cabeçalho e o "Enviar mensagem" do formulário: se o design do cliente os mudar, ajusta os testes no mesmo PR).
- Nada de valores de cor ou tamanhos soltos nas views: tudo pelos tokens do passo 3.
- Nada que pareça feito por IA: sem gradientes (a única exceção é o escurecimento das imagens do Slideshow), sem sombras exageradas, sem animações que não estejam na maqueta, e tudo o que mexe sozinho pára com `prefers-reduced-motion`. As referências do Tiago estão em [`PROJETO.md`](PROJETO.md) (regra 8).
- O PR passa pela revisão de código (`revisor-de-codigo`) antes de pedir o merge ao Tiago.
- Em produção, segue a lista de verificação de [`NOVO-CLIENTE.md`](../NOVO-CLIENTE.md) §7.
