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

/**
 * The panel's password rule (the same as the server's: 12 characters or more, with letters and numbers),
 * checked before sending so the message comes in Portuguese. Returns the problem, or null.
 */
export function passwordProblem(password, confirmation) {
    if ([...password].length < 12) {
        return 'A palavra-passe precisa de pelo menos 12 caracteres.';
    }
    if (!/\p{L}/u.test(password) || !/\p{N}/u.test(password)) {
        return 'A palavra-passe precisa de letras e números.';
    }
    if (password !== confirmation) {
        return 'As duas palavras-passe não são iguais.';
    }
    return null;
}
