/** The field types the API accepts (App\Fields\FieldTypes), with labels for the builder. */
export const FIELD_TYPES = [
    { type: 'text', label: 'Texto curto' },
    { type: 'textarea', label: 'Texto longo' },
    { type: 'richtext', label: 'Texto formatado' },
    { type: 'number', label: 'Número' },
    { type: 'boolean', label: 'Sim / Não' },
    { type: 'date', label: 'Data' },
    { type: 'datetime', label: 'Data e hora' },
    { type: 'email', label: 'Email' },
    { type: 'url', label: 'URL' },
    { type: 'link', label: 'Link' },
    { type: 'select', label: 'Escolha' },
    { type: 'media', label: 'Imagem / ficheiro' },
    { type: 'relation', label: 'Relação' },
    { type: 'json', label: 'JSON' },
    { type: 'blocks', label: 'Blocos' },
];

/** What a media field accepts (options.accept), in the builder's order. */
export const MEDIA_ACCEPT = [
    { value: 'image', label: 'Só imagens' },
    { value: 'video', label: 'Só vídeos' },
    { value: 'any', label: 'Qualquer ficheiro' },
];

/** Default options when a field of that type is added. */
export function defaultOptions(type) {
    return { select: { choices: ['opcao_1'] }, media: { accept: 'image' }, relation: { collection: '' } }[type] ?? {};
}

/** An example value for the API preview. */
export function exampleValue(field) {
    const o = field.options ?? {};
    const many = (v) => (o.multiple ? [v] : v);
    return {
        text: 'Texto',
        textarea: 'Texto mais longo…',
        richtext: '<p>Texto <strong>formatado</strong></p>',
        number: o.integer ? 2025 : 9.5,
        boolean: true,
        date: '2026-12-12',
        datetime: '2026-12-12T14:00:00Z',
        email: 'ola@exemplo.pt',
        url: 'https://exemplo.pt',
        link: '/contactos',
        select: many(o.choices?.[0] ?? 'opcao'),
        media: many(o.accept === 'video' ? { url: '…/video.mp4', mime_type: 'video/mp4', alt: null, width: null, height: null } : { url: '…/imagem.jpg', alt: '…', width: 1600, height: 1067 }),
        relation: many('01a2…'),
        json: {},
        blocks: [{ type: o.blocks?.[0] ?? 'texto', data: {} }],
        repeater: [{}],
    }[field.type];
}

/**
 * Whether a field shows, given the values next to it. A field with options.show_if
 * ({ handle: value } or { handle: [values] }) only shows while each named field has one of those
 * values: a slide's video only when its "kind" is "Vídeo". The value it may have is kept.
 */
export function isShown(field, values) {
    const conditions = field.options?.show_if;
    if (!conditions) {
        return true;
    }
    return Object.entries(conditions).every(([handle, expected]) => (Array.isArray(expected) ? expected : [expected]).includes(values?.[handle] ?? null));
}

/**
 * Shared by the screens that show content fields (Definições, a registo, the page editor).
 * The screen provides FIELDS_READONLY (a computed true for someone who may only read);
 * a field that a disabled <fieldset> does not cover on its own, like the rich text, injects it.
 */
export const FIELDS_READONLY = Symbol('fields-readonly');
