/** "Projetos de Verão" → "projetos_de_verao" (separator "_") or "projetos-de-verao" ("-"). */
export function slugify(value, separator = '_') {
    return value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, separator)
        .replace(new RegExp(`^\\${separator}+|\\${separator}+$`, 'g'), '')
        .replace(/^[0-9_-]+/, '');
}
