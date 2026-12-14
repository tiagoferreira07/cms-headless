<?php

namespace Database\Seeders;

use App\Actions\SaveEntry;
use App\Actions\SaveMenu;
use App\Actions\SavePage;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Settings\SiteSettings;
use App\Support\ImageVariants;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Example content for a client demo, in Portuguese: a small design studio from Porto, with
 * pages built from every block, the header and footer menus, the site settings, and the
 * collections the pages and the public API read (Trabalhos, Equipa, Notícias).
 * Change it or remove it freely: it is only data, no code depends on it.
 */
class DemoContentSeeder extends Seeder
{
    /**
     * The demo's image library: flat geometric posters drawn by DemoPoster.
     *
     * @var array<string, array{string, string, string, string, int, int}> key => [filename, alt, composition, palette, width, height]
     */
    private const POSTERS = [
        'estudio' => ['oficina.png', 'Cartaz com um arco cor de tijolo e um círculo preto sobre fundo de areia', 'arch', 'barro', 1600, 900],
        'partilha' => ['partilha.png', 'Cartaz com um sol cor de tijolo a pôr-se sobre linhas finas', 'sun', 'noite', 1200, 630],
        'padaria' => ['padaria-central.png', 'Dois círculos sobrepostos, areia e tijolo, sobre verde-oliva', 'circles', 'oliva', 1200, 900],
        'quinta' => ['quinta-do-vale-escuro.png', 'Faixas verticais pretas e um círculo cor de tijolo sobre papel', 'stripes', 'papel', 1200, 900],
        'mesa' => ['mesa-ja.png', 'Padrão de quartos de círculo, como azulejos, em ardósia e tijolo', 'tiles', 'ardosia', 1200, 900],
        'clube' => ['clube-naval-do-douro.png', 'Sol claro a pôr-se sobre um mar cor de tijolo', 'sun', 'ardosia', 1200, 900],
        'mercearia' => ['mercearia-flor-de-sal.png', 'Arco cor de areia e círculo cor de tijolo sobre verde-oliva', 'arch', 'oliva', 1600, 900],
        'festival' => ['festival-mares.png', 'Padrão de quartos de círculo em tijolo e areia', 'tiles', 'barro', 1200, 900],
        'cores' => ['cores.png', 'Dois círculos sobrepostos, preto e tijolo, sobre papel', 'circles', 'papel', 1200, 900],
        'rapido' => ['site-rapido.png', 'Faixas verticais cor de tijolo sobre fundo escuro', 'stripes', 'noite', 1200, 900],
        'oficina' => ['estudio-por-dentro.png', 'Sol cor de tijolo a pôr-se sobre linhas, em fundo de areia', 'sun', 'barro', 1200, 900],
    ];

    /** @var array<string, string|null> media id of each poster (null when PNGs cannot be made) */
    private array $images = [];

    public function __construct(
        private SaveEntry $saveEntry,
        private SavePage $savePage,
        private SaveMenu $saveMenu,
        private SiteSettings $settings,
    ) {}

    public function run(Site $site, User $author): void
    {
        foreach (self::POSTERS as $key => $poster) {
            $this->images[$key] = $this->poster($site, $author, ...$poster);
        }

        $this->collections($author, $site);
        $pages = $this->pages($site, $author);
        $this->menus($site, $pages);
        $this->siteSettings($site);
    }

    /** Trabalhos (shown on the Trabalhos page), Equipa (on Sobre) and Notícias (only in the API). */
    private function collections(User $author, Site $site): void
    {
        $works = $this->collection($site, 'Trabalhos', 'trabalhos', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['handle' => 'resumo', 'label' => 'Resumo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'categoria', 'label' => 'Categoria', 'type' => 'select', 'options' => ['choices' => ['Website', 'Identidade', 'Loja online', 'App']]],
            ['handle' => 'ano', 'label' => 'Ano', 'type' => 'number', 'options' => ['integer' => true]],
            ['handle' => 'link', 'label' => 'Link', 'type' => 'url'],
            ['handle' => 'descricao', 'label' => 'Descrição', 'type' => 'richtext'],
        ]);

        $team = $this->collection($site, 'Equipa', 'equipa', 'nome', [
            ['handle' => 'nome', 'label' => 'Nome', 'type' => 'text', 'is_required' => true],
            ['handle' => 'cargo', 'label' => 'Cargo', 'type' => 'text'],
            ['handle' => 'foto', 'label' => 'Foto', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'bio', 'label' => 'Biografia', 'type' => 'textarea'],
        ]);

        $news = $this->collection($site, 'Notícias', 'noticias', 'titulo', [
            ['handle' => 'titulo', 'label' => 'Título', 'type' => 'text', 'is_required' => true],
            ['handle' => 'resumo', 'label' => 'Resumo', 'type' => 'textarea'],
            ['handle' => 'imagem', 'label' => 'Imagem', 'type' => 'media', 'options' => ['accept' => 'image']],
            ['handle' => 'autor', 'label' => 'Autor', 'type' => 'relation', 'options' => ['collection' => 'equipa']],
            ['handle' => 'destaque', 'label' => 'Em destaque', 'type' => 'boolean'],
            ['handle' => 'conteudo', 'label' => 'Conteúdo', 'type' => 'richtext'],
        ]);

        $workData = [
            ['Padaria Central', 'Encomendas de pão feitas na véspera', 'Loja online', 2026, 'padaria',
                'Encomendas feitas até às 20h e levantadas na loja às 7h. Em seis meses, as encomendas online passaram a ser um quarto das vendas da manhã.'],
            ['Quinta do Vale Escuro', 'Identidade e rótulos para uma quinta do Douro', 'Identidade', 2025, 'quinta',
                'Um logótipo desenhado a partir das curvas de nível da quinta, aplicado a sete rótulos e à loja de vinhos no Pinhão.'],
            ['Mesa Já', 'Reservas de restaurante em três toques', 'App', 2025, 'mesa',
                'Uma app para 40 restaurantes do Porto e de Lisboa. O cliente escolhe a hora e o número de pessoas e recebe a confirmação por SMS.'],
            ['Mercearia Flor de Sal', 'Uma mercearia de bairro que passou a vender para o país todo', 'Loja online', 2024, 'mercearia',
                'Loja online com 300 produtos, portes calculados por peso e uma newsletter semanal escrita pela dona da mercearia.'],
            ['Clube Naval do Douro', 'Um site novo para um clube com 90 anos', 'Website', 2024, 'clube',
                'Calendário de regatas, inscrições nas aulas de vela e uma área de sócios. A secretaria publica tudo sem pedir ajuda.'],
            ['Festival Marés', 'Identidade para um festival de música à beira-rio', 'Identidade', 2023, 'festival',
                'Um sistema de padrões que muda de cor a cada dia do festival, dos cartazes às pulseiras e ao palco principal.'],
        ];
        foreach ($workData as $i => [$client, $title, $category, $year, $image, $summary]) {
            $this->entry($works, $author, [
                'titulo' => $title,
                'cliente' => $client,
                'resumo' => $summary,
                'imagem' => $this->images[$image],
                'categoria' => $category,
                'ano' => $year,
                'link' => 'https://example.com',
                'descricao' => "<p>{$summary}</p><p>O caso completo conta o ponto de partida, as decisões que tomámos com o cliente e o que mudou depois do lançamento.</p>",
            ], published: now()->subWeeks($i + 1));
        }

        $people = [];
        $peopleData = [
            ['Inês Moreira', 'Direção criativa', 'Fundou o estúdio em 2014, depois de oito anos em agências de Lisboa.'],
            ['Tomás Ribeiro', 'Desenvolvimento', 'Faz os sites e as apps. Gosta de páginas que abrem num segundo.'],
            ['Joana Lobo', 'Design gráfico', 'Desenha identidades, rótulos e tudo o que se imprime.'],
            ['Duarte Fonseca', 'Gestão de projeto', 'Fala com os clientes todas as semanas e garante que os prazos se cumprem.'],
        ];
        foreach ($peopleData as $i => [$name, $role, $bio]) {
            $people[] = $this->entry($team, $author, ['nome' => $name, 'cargo' => $role, 'bio' => $bio], published: now()->subMonths(6)->addMinutes($i));
        }

        $newsData = [
            ['O que mudou na Padaria Central seis meses depois', true, 'padaria',
                'As encomendas online já são um quarto das vendas da manhã. Contamos o que correu bem e o que mudámos pelo caminho.',
                '<p>Quando a Padaria Central nos procurou, as encomendas chegavam por telefone e por mensagem, e perdiam-se algumas todas as semanas.</p><h2>O que fizemos</h2><ul><li>Uma loja online com encomendas até às 20h para levantar no dia seguinte.</li><li>Uma lista de produtos que a equipa da loja atualiza sozinha.</li><li>Um resumo das encomendas impresso todas as noites para o forno.</li></ul><p>Seis meses depois, as encomendas esquecidas acabaram e a fila da manhã ficou mais curta.</p>'],
            ['Porque é que um site rápido vende mais', false, 'rapido',
                'Cada segundo a mais a abrir uma página faz desistir quem está do outro lado. Três coisas simples que fazemos em todos os sites.',
                '<p>A maior parte das visitas chega por telemóvel, muitas vezes com rede fraca. Um site que demora a abrir perde clientes antes de mostrar o que vende.</p><h2>Três hábitos</h2><ol><li>Imagens no tamanho certo para cada ecrã.</li><li>Só o código que a página precisa.</li><li>Medir a velocidade antes e depois de cada mudança.</li></ol>'],
            ['Como escolher as cores de uma marca sem seguir modas', false, 'cores',
                'As cores da moda envelhecem depressa. Começamos pelo negócio, pelo sítio e pelas pessoas, e só depois abrimos a paleta.',
                '<p>Uma marca vive anos em rótulos, fachadas e fardas. Por isso escolhemos as cores com o cliente, no sítio onde a marca vai viver.</p><p>Testamos sempre em papel, ao sol e no ecrã de um telemóvel antigo.</p>'],
        ];
        foreach ($newsData as $i => [$title, $featured, $image, $summary, $content]) {
            $this->entry($news, $author, [
                'titulo' => $title,
                'resumo' => $summary,
                'imagem' => $this->images[$image],
                'autor' => $people[$i % count($people)]->id,
                'destaque' => $featured,
                'conteudo' => $content,
            ], published: now()->subDays(($i + 1) * 6));
        }
        $this->entry($news, $author, [
            'titulo' => 'Rascunho: balanço do ano',
            'resumo' => 'Esta notícia é um rascunho: só aparece no painel e na pré-visualização.',
        ], status: 'draft');
    }

    /**
     * Five published pages (Início, Serviços, Trabalhos, Sobre, Contactos) and a published sub-page of Serviços,
     * a sub-page scheduled for next week and a draft. Together they use every block at least once.
     * Início opens with a slideshow of three photos (there is no demo video: it would be a big binary in the repository).
     *
     * @return array<string, Page>
     */
    private function pages(Site $site, User $author): array
    {
        $pages = [];

        $pages['inicio'] = $this->page($site, $author, 'Início', '', [
            ['type' => 'slideshow', 'data' => [
                'slides' => [
                    ['kind' => 'fotografia', 'image' => $this->images['estudio'], 'align' => 'esquerda',
                        'eyebrow' => 'Estúdio de design no Porto',
                        'title' => 'Marcas e sites para negócios que fazem as coisas bem',
                        'text' => 'Do primeiro esboço ao dia do lançamento, com a mesma equipa.',
                        'button_label' => 'Ver trabalhos', 'button_url' => '/trabalhos',
                        'button2_label' => 'Falar connosco', 'button2_url' => '/contactos'],
                    ['kind' => 'fotografia', 'image' => $this->images['quinta'], 'align' => 'esquerda',
                        'eyebrow' => 'Trabalho recente · Identidade',
                        'title' => 'Rótulos à altura do vinho de uma quinta do Douro',
                        'text' => 'Identidade, rótulos e site da Quinta do Vale Escuro.',
                        'button_label' => 'Ver o projeto', 'button_url' => '/trabalhos'],
                    ['kind' => 'fotografia', 'image' => $this->images['mesa'], 'align' => 'centro',
                        'eyebrow' => 'Trabalho recente · App',
                        'title' => 'Reservas de restaurante em três toques',
                        'text' => 'A Mesa Já liga os restaurantes do Porto a quem quer jantar fora hoje.',
                        'button_label' => 'Ver o projeto', 'button_url' => '/trabalhos',
                        'button2_label' => 'Todos os trabalhos', 'button2_url' => '/trabalhos'],
                ],
                'height' => 'ecrã inteiro',
                'autoplay' => true,
                'interval' => 6,
                'overlay' => 40,
            ]],
            ['type' => 'cards', 'data' => [
                'title' => 'O que fazemos',
                'intro' => 'Três serviços que se juntam num só projeto, ou que se contratam à parte.',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Identidade visual', 'text' => 'Logótipo, cores, letra e as regras para os usar bem, do rótulo à fachada.', 'link' => '/servicos'],
                    ['title' => 'Sites e lojas online', 'text' => 'Rápidos no telemóvel e fáceis de atualizar pela sua equipa.', 'link' => '/servicos/sites'],
                    ['title' => 'Direção de arte', 'text' => 'Fotografia, campanhas e redes sociais com um só olhar.', 'link' => '/servicos'],
                ],
            ]],
            ['type' => 'collection-list', 'data' => [
                'title' => 'Trabalhos recentes',
                'collection' => 'trabalhos',
                'limit' => 3,
                'layout' => 'grelha',
                'link_label' => 'Ver todos',
                'link_url' => '/trabalhos',
            ]],
            ['type' => 'testimonials', 'data' => [
                'title' => 'O que dizem os clientes',
                'items' => [
                    ['quote' => 'Passámos a receber encomendas enquanto dormimos. E é a equipa da loja que atualiza o site.', 'author' => 'Rosa Carvalho', 'role' => 'Padaria Central'],
                    ['quote' => 'Perceberam a quinta antes de desenharem o primeiro rótulo. Nota-se em cada garrafa.', 'author' => 'Henrique Morais', 'role' => 'Quinta do Vale Escuro'],
                    ['quote' => 'A secretaria publica o calendário das regatas sem nos ligar. Era isso que queríamos.', 'author' => 'Luísa Pacheco', 'role' => 'Clube Naval do Douro'],
                ],
            ]],
            ['type' => 'cta', 'data' => [
                'title' => 'Tem um projeto em mente?',
                'text' => 'Conte-nos a ideia num email curto. Respondemos em dois dias úteis.',
                'button_label' => 'Pedir orçamento',
                'button_url' => '/contactos',
                'style' => 'escuro',
            ]],
        ], ['title' => 'Estúdio de design no Porto', 'description' => 'Identidade visual, sites e lojas online para negócios que fazem as coisas bem.']);

        $pages['servicos'] = $this->page($site, $author, 'Serviços', 'servicos', [
            ['type' => 'hero', 'data' => [
                'eyebrow' => 'Serviços',
                'title' => 'Do logótipo à loja online, com a mesma equipa',
                'subtitle' => 'Começamos sempre por ouvir. Passamos tempo no seu negócio antes de desenhar a primeira página, e entregamos um site que a sua equipa consegue gerir.',
            ]],
            ['type' => 'cards', 'data' => [
                'title' => 'Quatro coisas que fazemos bem',
                'columns' => '2',
                'cards' => [
                    ['title' => 'Identidade visual', 'text' => 'Uma marca pensada para durar: logótipo, paleta, letra e um guia simples para quem a usa.', 'image' => $this->images['quinta']],
                    ['title' => 'Sites', 'text' => 'Páginas montadas com componentes, que a sua equipa muda no painel sem programar.', 'image' => $this->images['clube'], 'link' => '/servicos/sites'],
                    ['title' => 'Lojas online', 'text' => 'Encomendas, pagamentos e portes, ligados ao que já usa na loja física.', 'image' => $this->images['padaria'], 'link' => '/servicos/sites'],
                    ['title' => 'Acompanhamento', 'text' => 'Alojamento, cópias de segurança e pequenas mudanças todos os meses.', 'image' => $this->images['mesa']],
                ],
            ]],
            ['type' => 'faq', 'data' => [
                'title' => 'Perguntas frequentes',
                'items' => [
                    ['question' => 'Quanto tempo demora um site?', 'answer' => '<p>Entre quatro e oito semanas, conforme o número de páginas e se há loja online. Combinamos as datas na primeira reunião.</p>'],
                    ['question' => 'Como é feito o orçamento?', 'answer' => '<p>Depois da primeira conversa enviamos uma proposta fechada, com o preço e o prazo de cada fase. Nada é cobrado à hora sem aviso.</p>'],
                    ['question' => 'Consigo atualizar o site sozinho?', 'answer' => '<p>Sim. Textos, imagens, páginas e menus mudam-se no painel, sem programar. Na entrega fazemos uma formação de uma hora com a sua equipa.</p>'],
                    ['question' => 'Quem trata do alojamento?', 'answer' => '<p>Podemos tratar nós, com um plano mensal que inclui cópias de segurança e atualizações, ou entregar tudo à sua equipa técnica.</p>'],
                ],
            ]],
            ['type' => 'cta', 'data' => [
                'title' => 'Peça um orçamento sem compromisso',
                'text' => 'Diga-nos o que precisa e quando. Enviamos uma proposta numa semana.',
                'button_label' => 'Pedir orçamento',
                'button_url' => '/contactos',
                'style' => 'destaque',
            ]],
        ], ['description' => 'Identidade visual, sites, lojas online e acompanhamento, com a mesma equipa do princípio ao fim.']);

        $pages['sites'] = $this->page($site, $author, 'Sites e lojas online', 'sites', [
            ['type' => 'image-text', 'data' => [
                'title' => 'Sites que a sua equipa consegue gerir',
                'body' => '<p>Cada página é montada com componentes: um destaque, um texto, uma galeria, um formulário. A sua equipa escolhe, preenche e vê o resultado antes de publicar.</p><ul><li>Rápidos no telemóvel.</li><li>Prontos para os motores de pesquisa.</li><li>Com histórico de cada alteração.</li></ul>',
                'image' => $this->images['clube'],
                'image_position' => 'direita',
                'button_label' => 'Ver trabalhos',
                'button_url' => '/trabalhos',
            ]],
            ['type' => 'cta', 'data' => [
                'title' => 'Quer ver o painel por dentro?',
                'text' => 'Mostramos-lhe numa videochamada de meia hora.',
                'button_label' => 'Marcar demonstração',
                'button_url' => '/contactos',
                'style' => 'claro',
            ]],
        ], ['description' => 'Sites e lojas online rápidos no telemóvel e fáceis de atualizar.'], parent: 'servicos', pages: $pages);

        $pages['formacao'] = $this->page($site, $author, 'Formação', 'formacao', [
            ['type' => 'hero', 'data' => [
                'eyebrow' => 'Novo',
                'title' => 'Aprenda a gerir o seu site numa manhã',
                'subtitle' => 'Uma sessão prática para a sua equipa: páginas, imagens, menus e mensagens do formulário.',
                'button_label' => 'Inscrever a minha equipa',
                'button_url' => '/contactos',
            ]],
            ['type' => 'text', 'data' => [
                'title' => 'Para quem é',
                'body' => '<p>Para quem vai atualizar o site no dia a dia. Não é preciso saber programar: basta trazer um computador e as fotografias que quer publicar.</p>',
                'align' => 'esquerda',
            ]],
        ], [], parent: 'servicos', pages: $pages, publishedAt: now()->addWeek()->setTime(9, 0));

        $pages['trabalhos'] = $this->page($site, $author, 'Trabalhos', 'trabalhos', [
            ['type' => 'text', 'data' => [
                'title' => 'Trabalhos',
                'body' => '<p>Alguns dos projetos que fizemos nos últimos anos, de rótulos de vinho a lojas online. Cada um começou com uma conversa.</p>',
                'align' => 'centro',
            ]],
            ['type' => 'collection-list', 'data' => [
                'collection' => 'trabalhos',
                'limit' => 12,
                'layout' => 'grelha',
            ]],
            ['type' => 'cta', 'data' => [
                'title' => 'O próximo pode ser o seu',
                'button_label' => 'Falar connosco',
                'button_url' => '/contactos',
                'style' => 'claro',
            ]],
        ], ['description' => 'Identidades, sites, lojas online e apps feitos pelo estúdio.', 'image' => $this->images['mesa']]);

        $pages['sobre'] = $this->page($site, $author, 'Sobre', 'sobre', [
            ['type' => 'image-text', 'data' => [
                'title' => 'Um estúdio pequeno, de propósito',
                'body' => '<p>Somos quatro, num segundo andar da Rua do Almada. Ser pequenos quer dizer que quem desenha o seu projeto é quem fala consigo todas as semanas.</p>',
                'image' => $this->images['oficina'],
                'image_position' => 'esquerda',
            ]],
            ['type' => 'text', 'data' => [
                'title' => 'Como trabalhamos',
                'body' => '<ol><li><strong>Ouvir.</strong> Passamos um dia no seu negócio.</li><li><strong>Desenhar.</strong> Mostramos uma página antes de desenhar as outras.</li><li><strong>Construir.</strong> Testamos em telemóveis reais, com rede fraca.</li><li><strong>Entregar.</strong> A sua equipa aprende a gerir tudo no painel.</li></ol>',
                'align' => 'esquerda',
            ]],
            ['type' => 'gallery', 'data' => [
                'title' => 'O estúdio',
                'images' => array_values(array_filter([$this->images['festival'], $this->images['cores'], $this->images['rapido']])),
                'columns' => '3',
            ]],
            ['type' => 'collection-list', 'data' => [
                'title' => 'A equipa',
                'collection' => 'equipa',
                'limit' => 8,
                'layout' => 'lista',
            ]],
        ], ['description' => 'Quatro pessoas num segundo andar da Rua do Almada, no Porto.']);

        $pages['contactos'] = $this->page($site, $author, 'Contactos', 'contactos', [
            ['type' => 'contact-form', 'data' => [
                'title' => 'Fale connosco',
                'intro' => 'Conte-nos o que precisa, para quando e, se já souber, o orçamento. Respondemos em dois dias úteis.',
                'button_label' => 'Enviar mensagem',
                'success_message' => 'Obrigado pela mensagem. Respondemos em dois dias úteis.',
            ]],
            ['type' => 'text', 'data' => [
                'title' => 'Visite-nos',
                'body' => '<p>O estúdio fica num segundo andar da Rua do Almada, a cinco minutos a pé da estação de São Bento. Combine connosco antes de vir: muitas vezes estamos em casa dos clientes.</p>',
                'align' => 'esquerda',
            ]],
        ], ['description' => 'Escreva-nos ou visite o estúdio no Porto.']);

        $pages['recrutamento'] = $this->page($site, $author, 'Recrutamento', 'recrutamento', [
            ['type' => 'text', 'data' => [
                'title' => 'Procuramos um designer júnior',
                'body' => '<p>Esta página é um rascunho: só aparece no painel e na pré-visualização, até ser publicada.</p>',
                'align' => 'esquerda',
            ]],
            ['type' => 'cta', 'data' => [
                'title' => 'Mande-nos o seu portefólio',
                'button_label' => 'Enviar email',
                'button_url' => 'mailto:'.$this->email($site),
                'style' => 'claro',
            ]],
        ], [], status: 'draft');

        return $pages;
    }

    /**
     * The header menu (with the sub-pages of Serviços as a submenu) and the footer menu.
     *
     * @param  array<string, Page>  $pages
     */
    private function menus(Site $site, array $pages): void
    {
        $page = fn (string $id, string $label, string $key, ?string $parent = null) => [
            'id' => $id, 'parent_id' => $parent, 'label' => $label, 'type' => 'page', 'page_id' => $pages[$key]->id,
        ];

        ($this->saveMenu)($site, null, ['handle' => 'topo', 'name' => 'Menu do topo', 'items' => [
            $page('servicos', 'Serviços', 'servicos'),
            $page('sites', 'Sites e lojas online', 'sites', 'servicos'),
            $page('formacao', 'Formação', 'formacao', 'servicos'),
            $page('trabalhos', 'Trabalhos', 'trabalhos'),
            $page('sobre', 'Sobre', 'sobre'),
            $page('contactos', 'Contactos', 'contactos'),
        ]]);

        ($this->saveMenu)($site, null, ['handle' => 'rodape', 'name' => 'Menu do rodapé', 'items' => [
            $page('sobre', 'O estúdio', 'sobre'),
            $page('trabalhos', 'Trabalhos', 'trabalhos'),
            $page('contactos', 'Contactos', 'contactos'),
            ['id' => 'reclamacoes', 'parent_id' => null, 'label' => 'Livro de Reclamações', 'type' => 'url',
                'url' => 'https://www.livroreclamacoes.pt/', 'open_in_new_tab' => true],
        ]]);
    }

    /**
     * Identity, contacts, social networks, default SEO, and the header and footer of the "Aparência" screen.
     * Logo, icon and colors stay empty: the design's own apply. The header is the classic one, fixed and transparent
     * over the slideshow, without a button; the footer is in columns. Its call to action shows in the "grande" footer.
     */
    private function siteSettings(Site $site): void
    {
        $this->settings->update($site, [
            'header_layout' => 'classico',
            'header_sticky' => true,
            'header_transparent' => true,
            'header_button' => false,
            'footer_layout' => 'colunas',
            'footer_cta_title' => 'Tem um projeto em mente?',
            'footer_cta_text' => 'Conte-nos a ideia num email curto. Respondemos em dois dias úteis.',
            'footer_cta_button_label' => 'Pedir orçamento',
            'footer_cta_button_url' => '/contactos',
            'tagline' => 'Estúdio de design e desenvolvimento no Porto.',
            'email' => $this->email($site),
            'phone' => '+351 222 000 000',
            'address' => "Rua do Almada, 120, 2.º\n4050-031 Porto",
            'opening_hours' => "Segunda a sexta, das 9h30 às 18h\nSábado, por marcação",
            'map_url' => 'https://www.openstreetmap.org/search?query=Rua%20do%20Almada%2C%20Porto',
            'instagram' => 'https://www.instagram.com/',
            'facebook' => 'https://www.facebook.com/',
            'linkedin' => 'https://www.linkedin.com/',
            'seo_title_suffix' => '· '.$site->name,
            'seo_description' => 'Estúdio de design no Porto: identidade visual, sites e lojas online para negócios que fazem as coisas bem.',
            'seo_image' => $this->images['partilha'],
        ]);
    }

    /** A made-up address on a reserved domain, so messages from a demo put online never reach a real inbox. */
    private function email(Site $site): string
    {
        return 'ola@'.(Str::slug($site->name, '') ?: 'estudio').'.example';
    }

    /** @param  list<array<string, mixed>>  $fields */
    private function collection(Site $site, string $name, string $handle, string $slugFrom, array $fields): ContentCollection
    {
        $collection = $site->collections()->create([
            'name' => $name, 'handle' => $handle, 'kind' => 'collection', 'settings' => ['slug_from' => $slugFrom],
        ]);
        foreach ($fields as $i => $field) {
            $collection->fields()->create($field + ['sort_order' => $i]);
        }

        return $collection->load('fields');
    }

    /** @param  array<string, mixed>  $data */
    private function entry(ContentCollection $collection, User $author, array $data, string $status = 'published', mixed $published = null): Entry
    {
        return ($this->saveEntry)($collection, null, array_filter([
            'status' => $status,
            'published_at' => $published?->toIso8601String(),
            'data' => array_filter($data, fn ($value) => $value !== null),
        ], fn ($value) => $value !== null), $author);
    }

    /**
     * Saves a page through SavePage, like the admin does. Published now unless $status or $publishedAt say otherwise.
     *
     * @param  list<array{type: string, data: array<string, mixed>}>  $blocks
     * @param  array<string, mixed>  $seo
     * @param  array<string, Page>  $pages
     */
    private function page(Site $site, User $author, string $title, string $slug, array $blocks, array $seo,
        string $status = 'published', ?string $parent = null, array $pages = [], mixed $publishedAt = null): Page
    {
        return ($this->savePage)($site, null, array_filter([
            'title' => $title,
            'slug' => $slug,
            'parent_id' => $parent ? $pages[$parent]->id : null,
            'status' => $status,
            'published_at' => $publishedAt?->toIso8601String(),
            'blocks' => $blocks,
            'seo' => array_filter($seo, fn ($value) => $value !== null) ?: null,
        ], fn ($value) => $value !== null), $author);
    }

    /**
     * A DemoPoster PNG saved to the media library on the configured disk.
     * Returns null when PHP cannot make PNG files (no zlib): the content is seeded without images.
     */
    private function poster(Site $site, User $author, string $filename, string $alt, string $composition, string $palette, int $width, int $height): ?string
    {
        if (! DemoPoster::available()) {
            return null;
        }

        $png = DemoPoster::png($composition, $palette, $width, $height);
        $disk = config('cms.media.disk');
        $path = 'sites/'.$site->id.'/demo/'.$filename;
        Storage::disk($disk)->put($path, $png);

        $media = new Media(['alt' => $alt]);
        $media->forceFill([
            'site_id' => $site->id,
            'disk' => $disk,
            'path' => $path,
            'filename' => $filename,
            'mime_type' => 'image/png',
            'size' => strlen($png),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $author->id,
        ])->save();
        app(ImageVariants::class)->generate($media);

        return $media->id;
    }
}
