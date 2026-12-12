/**
 * The ten base components, as GET /api/admin/blocks will describe them.
 * The editor only uses this list while that route does not exist yet
 * (see pagesApi.js); once the backend registry ships, it comes from the API.
 */
export const DEMO_BLOCKS = [
    {
        type: 'hero',
        name: 'Herói',
        category: 'Destaque',
        description: 'Título grande, texto curto, imagem e botão.',
        fields: [
            { handle: 'eyebrow', label: 'Antetítulo', type: 'text', options: {} },
            { handle: 'title', label: 'Título', type: 'text', is_required: true, options: {} },
            { handle: 'text', label: 'Texto', type: 'textarea', options: {} },
            { handle: 'image', label: 'Imagem', type: 'media', options: { accept: 'image' } },
            { handle: 'button_label', label: 'Texto do botão', type: 'text', options: {} },
            { handle: 'button_url', label: 'Link do botão', type: 'url', options: {} },
            { handle: 'layout', label: 'Disposição', type: 'select', options: { choices: ['imagem à direita', 'imagem de fundo', 'só texto'] } },
        ],
    },
    {
        type: 'text',
        name: 'Texto',
        category: 'Texto',
        description: 'Um bloco de texto formatado.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            { handle: 'body', label: 'Texto', type: 'richtext', is_required: true, options: {} },
            { handle: 'width', label: 'Largura', type: 'select', options: { choices: ['estreita', 'larga'] } },
        ],
    },
    {
        type: 'image_text',
        name: 'Imagem e texto',
        category: 'Texto',
        description: 'Imagem ao lado de um texto, à esquerda ou à direita.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            { handle: 'body', label: 'Texto', type: 'richtext', options: {} },
            { handle: 'image', label: 'Imagem', type: 'media', options: { accept: 'image' } },
            { handle: 'image_right', label: 'Imagem à direita', type: 'boolean', options: {} },
        ],
    },
    {
        type: 'cards',
        name: 'Cartões',
        category: 'Listas',
        description: 'Grelha de cartões com título, texto e link.',
        fields: [
            { handle: 'title', label: 'Título da secção', type: 'text', options: {} },
            {
                handle: 'items',
                label: 'Cartões',
                type: 'repeater',
                options: {
                    item_label: 'title',
                    max: 6,
                    fields: [
                        { handle: 'title', label: 'Título', type: 'text', options: {} },
                        { handle: 'text', label: 'Texto', type: 'textarea', options: {} },
                        { handle: 'url', label: 'Link', type: 'url', options: {} },
                    ],
                },
            },
        ],
    },
    {
        type: 'gallery',
        name: 'Galeria',
        category: 'Imagens',
        description: 'Várias imagens em grelha.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            { handle: 'images', label: 'Imagens', type: 'media', options: { accept: 'image', multiple: true } },
            { handle: 'columns', label: 'Colunas', type: 'select', options: { choices: ['2', '3', '4'] } },
        ],
    },
    {
        type: 'testimonials',
        name: 'Testemunhos',
        category: 'Listas',
        description: 'Citações de clientes.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            {
                handle: 'items',
                label: 'Testemunhos',
                type: 'repeater',
                options: {
                    item_label: 'name',
                    fields: [
                        { handle: 'quote', label: 'Citação', type: 'textarea', options: {} },
                        { handle: 'name', label: 'Nome', type: 'text', options: {} },
                        { handle: 'role', label: 'Cargo e empresa', type: 'text', options: {} },
                    ],
                },
            },
        ],
    },
    {
        type: 'faq',
        name: 'Perguntas frequentes',
        category: 'Listas',
        description: 'Perguntas que abrem para mostrar a resposta.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            {
                handle: 'items',
                label: 'Perguntas',
                type: 'repeater',
                options: {
                    item_label: 'question',
                    fields: [
                        { handle: 'question', label: 'Pergunta', type: 'text', options: {} },
                        { handle: 'answer', label: 'Resposta', type: 'textarea', options: {} },
                    ],
                },
            },
        ],
    },
    {
        type: 'cta',
        name: 'Chamada para ação',
        category: 'Destaque',
        description: 'Faixa com uma frase e um botão.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', is_required: true, options: {} },
            { handle: 'text', label: 'Texto', type: 'textarea', options: {} },
            { handle: 'button_label', label: 'Texto do botão', type: 'text', options: {} },
            { handle: 'button_url', label: 'Link do botão', type: 'url', options: {} },
        ],
    },
    {
        type: 'contact_form',
        name: 'Formulário de contacto',
        category: 'Formulários',
        description: 'Nome, email e mensagem; as respostas chegam a Mensagens.',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            { handle: 'text', label: 'Texto', type: 'textarea', options: {} },
            { handle: 'success_message', label: 'Mensagem de sucesso', type: 'text', options: {} },
        ],
    },
    {
        type: 'collection_list',
        name: 'Lista de coleção',
        category: 'Listas',
        description: 'Os últimos registos de uma coleção (artigos, projetos…).',
        fields: [
            { handle: 'title', label: 'Título', type: 'text', options: {} },
            { handle: 'collection', label: 'Coleção', type: 'select', options: { choices: ['projetos', 'artigos', 'equipa'] } },
            { handle: 'limit', label: 'Quantos mostrar', type: 'number', options: { integer: true, min: 1, max: 12 } },
        ],
    },
];

/** A small demo page tree, shaped like GET /api/admin/sites/{site}/pages. */
export const DEMO_PAGES = [
    { id: 'demo-home', parent_id: null, title: 'Início', slug: '', path: '/', status: 'published', sort_order: 0, updated_at: '2026-12-12T21:40:00Z', published_at: '2026-12-01T10:00:00Z' },
    { id: 'demo-servicos', parent_id: null, title: 'Serviços', slug: 'servicos', path: '/servicos', status: 'published', sort_order: 1, updated_at: '2026-12-11T16:12:00Z', published_at: '2026-12-01T10:00:00Z' },
    { id: 'demo-web', parent_id: 'demo-servicos', title: 'Sites e lojas online', slug: 'web', path: '/servicos/web', status: 'published', sort_order: 0, updated_at: '2026-12-10T09:30:00Z', published_at: '2026-12-02T10:00:00Z' },
    { id: 'demo-identidade', parent_id: 'demo-servicos', title: 'Identidade visual', slug: 'identidade', path: '/servicos/identidade', status: 'draft', sort_order: 1, updated_at: '2026-12-12T18:05:00Z', published_at: null },
    { id: 'demo-sobre', parent_id: null, title: 'Sobre nós', slug: 'sobre', path: '/sobre', status: 'published', sort_order: 2, updated_at: '2026-12-08T11:00:00Z', published_at: '2026-12-01T10:00:00Z' },
    { id: 'demo-natal', parent_id: null, title: 'Campanha de Natal', slug: 'natal', path: '/natal', status: 'published', sort_order: 3, updated_at: '2026-12-12T20:10:00Z', published_at: '2026-12-15T09:00:00Z' },
    { id: 'demo-contactos', parent_id: null, title: 'Contactos', slug: 'contactos', path: '/contactos', status: 'published', sort_order: 4, updated_at: '2026-12-05T15:45:00Z', published_at: '2026-12-01T10:00:00Z' },
];

/** The blocks of the demo home page. */
export function demoPage(id) {
    const page = DEMO_PAGES.find((p) => p.id === id) ?? DEMO_PAGES[0];
    return {
        ...page,
        seo: { title: '', description: 'Estúdio de design e desenvolvimento no Porto.', image: null, noindex: false },
        blocks: [
            {
                id: 'b1hero',
                type: 'hero',
                data: {
                    eyebrow: 'Estúdio no Porto, desde 2014',
                    title: 'Desenhamos marcas e sites que as pessoas lembram.',
                    text: 'Trabalhamos com empresas portuguesas que querem uma presença online à altura do que fazem.',
                    button_label: 'Ver projetos',
                    button_url: 'https://exemplo.pt/projetos',
                    layout: 'imagem à direita',
                },
            },
            {
                id: 'b2cards',
                type: 'cards',
                data: {
                    title: 'O que fazemos',
                    items: [
                        { title: 'Identidade visual', text: 'Logótipo, cores, tipografia e as regras para usar tudo.' },
                        { title: 'Sites e lojas', text: 'Sites rápidos, fáceis de atualizar, feitos à medida.' },
                        { title: 'Conteúdo', text: 'Fotografia, texto e campanhas para lançar a marca.' },
                    ],
                },
            },
            {
                id: 'b3text',
                type: 'image_text',
                data: {
                    title: 'Uma equipa pequena, de propósito.',
                    body: '<p>Somos seis. Quem fala consigo na primeira reunião é quem desenha e quem programa o projeto até ao fim.</p>',
                    image_right: true,
                },
            },
            {
                id: 'b4quotes',
                type: 'testimonials',
                data: {
                    title: 'O que dizem os clientes',
                    items: [
                        { quote: 'Entregaram antes do prazo e o site novo duplicou os pedidos de orçamento.', name: 'Marta Sousa', role: 'Quinta do Vale Escuro' },
                        { quote: 'Finalmente conseguimos mudar os textos do site sem pedir a ninguém.', name: 'Rui Almeida', role: 'Almeida & Filhos' },
                    ],
                },
            },
            {
                id: 'b5cta',
                type: 'cta',
                data: { title: 'Tem um projeto em mente?', text: 'Respondemos em dois dias úteis.', button_label: 'Falar connosco', button_url: 'https://exemplo.pt/contactos' },
            },
        ],
    };
}

/** The site's menus, shaped like GET /api/admin/sites/{site}/menus. */
export const DEMO_MENUS = [
    {
        id: 'menu-topo',
        handle: 'topo',
        name: 'Menu do topo',
        items: [
            { id: 'm1', parent_id: null, label: 'Serviços', type: 'page', page_id: 'demo-servicos', url: null, open_in_new_tab: false, sort_order: 0 },
            { id: 'm2', parent_id: 'm1', label: 'Sites e lojas online', type: 'page', page_id: 'demo-web', url: null, open_in_new_tab: false, sort_order: 0 },
            { id: 'm3', parent_id: 'm1', label: 'Identidade visual', type: 'page', page_id: 'demo-identidade', url: null, open_in_new_tab: false, sort_order: 1 },
            { id: 'm4', parent_id: null, label: 'Projetos', type: 'url', page_id: null, url: '/projetos', open_in_new_tab: false, sort_order: 1 },
            { id: 'm5', parent_id: null, label: 'Sobre nós', type: 'page', page_id: 'demo-sobre', url: null, open_in_new_tab: false, sort_order: 2 },
            { id: 'm6', parent_id: null, label: 'Contactos', type: 'page', page_id: 'demo-contactos', url: null, open_in_new_tab: false, sort_order: 3 },
        ],
    },
    {
        id: 'menu-rodape',
        handle: 'rodape',
        name: 'Menu do rodapé',
        items: [
            { id: 'r1', parent_id: null, label: 'Contactos', type: 'page', page_id: 'demo-contactos', url: null, open_in_new_tab: false, sort_order: 0 },
            { id: 'r2', parent_id: null, label: 'Instagram', type: 'url', page_id: null, url: 'https://instagram.com/exemplo', open_in_new_tab: true, sort_order: 1 },
        ],
    },
];

/** The site settings declared in code, shaped like GET /api/admin/sites/{site}/settings. */
export const DEMO_SETTINGS = {
    groups: [
        {
            handle: 'identidade',
            label: 'Identidade',
            description: 'O nome, o logótipo e as cores que o site usa.',
            fields: [
                { handle: 'site_name', label: 'Nome do site', type: 'text', is_required: true, options: {} },
                { handle: 'logo', label: 'Logótipo', type: 'media', options: { accept: 'image' } },
                { handle: 'primary_color', label: 'Cor principal', type: 'color', options: {} },
                { handle: 'tagline', label: 'Frase curta', type: 'text', options: {} },
            ],
        },
        {
            handle: 'contactos',
            label: 'Contactos',
            description: 'Aparecem no rodapé e no formulário de contacto.',
            fields: [
                { handle: 'email', label: 'Email', type: 'email', options: {} },
                { handle: 'phone', label: 'Telefone', type: 'text', options: {} },
                { handle: 'address', label: 'Morada', type: 'textarea', options: {} },
            ],
        },
        {
            handle: 'redes',
            label: 'Redes sociais',
            description: 'Deixe vazio o que não usa.',
            fields: [
                { handle: 'instagram', label: 'Instagram', type: 'url', options: {} },
                { handle: 'linkedin', label: 'LinkedIn', type: 'url', options: {} },
                { handle: 'facebook', label: 'Facebook', type: 'url', options: {} },
            ],
        },
        {
            handle: 'seo',
            label: 'Motores de busca',
            description: 'Usado nas páginas que não têm o seu próprio título ou descrição.',
            fields: [
                { handle: 'seo_title_suffix', label: 'Sufixo do título', type: 'text', options: {} },
                { handle: 'seo_description', label: 'Descrição por omissão', type: 'textarea', options: {} },
                { handle: 'seo_image', label: 'Imagem para partilhas', type: 'media', options: { accept: 'image' } },
            ],
        },
    ],
    values: {
        site_name: 'Oficina Norte',
        primary_color: '#c2410c',
        tagline: 'Design e desenvolvimento no Porto',
        email: 'ola@oficinanorte.pt',
        phone: '+351 220 000 000',
        address: 'Rua de Cedofeita 100\n4050-000 Porto',
        instagram: 'https://instagram.com/oficinanorte',
        seo_title_suffix: ' · Oficina Norte',
        seo_description: 'Estúdio de design e desenvolvimento no Porto.',
    },
};
