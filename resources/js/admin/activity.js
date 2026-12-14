/**
 * The site's activity log in plain Portuguese, for the Início screen.
 *
 * Covers every action App\Support\Activity records (see who calls it in
 * app/). Each one has the verb for a sentence with a person ("Ana publicou
 * a página Serviços") and a short sentence for lines without one (a user
 * deleted since, or a failed sign-in). An action not listed here shows its
 * technical name, so a new action is never hidden.
 */
const ACTIONS = {
    'page.created': ['criou a página', 'Página criada'],
    'page.updated': ['alterou a página', 'Página alterada'],
    'page.published': ['publicou a página', 'Página publicada'],
    'page.draft_saved': ['gravou alterações por publicar na página', 'Alterações por publicar gravadas na página'],
    'page.draft_discarded': ['descartou as alterações por publicar da página', 'Alterações por publicar descartadas na página'],
    'page.unpublished': ['despublicou a página', 'Página despublicada'],
    'page.deleted': ['apagou a página', 'Página apagada'],
    'page.restored': ['repôs a página', 'Página reposta'],
    'page.purged': ['apagou de vez a página', 'Página apagada de vez'],
    'entry.created': ['criou o registo', 'Registo criado'],
    'entry.updated': ['alterou o registo', 'Registo alterado'],
    'entry.published': ['publicou o registo', 'Registo publicado'],
    'entry.unpublished': ['despublicou o registo', 'Registo despublicado'],
    'entry.deleted': ['apagou o registo', 'Registo apagado'],
    'entry.restored': ['repôs o registo', 'Registo reposto'],
    'entry.purged': ['apagou de vez o registo', 'Registo apagado de vez'],
    'collection.saved': ['gravou a coleção', 'Coleção gravada'],
    'collection.deleted': ['apagou a coleção', 'Coleção apagada'],
    'menu.created': ['criou o menu', 'Menu criado'],
    'menu.updated': ['alterou o menu', 'Menu alterado'],
    'menu.deleted': ['apagou o menu', 'Menu apagado'],
    'media.uploaded': ['enviou o ficheiro', 'Ficheiro enviado'],
    'media.deleted': ['apagou o ficheiro', 'Ficheiro apagado'],
    'media.restored': ['repôs o ficheiro', 'Ficheiro reposto'],
    'media.purged': ['apagou de vez o ficheiro', 'Ficheiro apagado de vez'],
    'settings.updated': ['alterou as', 'Alteradas as'],
    'api_key.created': ['criou a chave de API', 'Chave de API criada'],
    'api_key.revoked': ['revogou a chave de API', 'Chave de API revogada'],
    'webhook.created': ['criou o webhook', 'Webhook criado'],
    'webhook.updated': ['alterou o webhook', 'Webhook alterado'],
    'webhook.deleted': ['apagou o webhook', 'Webhook apagado'],
    'webhook.secret_rotated': ['trocou o segredo do webhook', 'Segredo do webhook trocado'],
    'member.added': ['deu acesso ao site a', 'Novo membro do site'],
    'member.role_changed': ['mudou o papel de', 'Papel de membro mudado'],
    'member.removed': ['tirou o acesso ao site a', 'Membro removido do site'],
    'user.created': ['criou a conta de', 'Conta criada'],
    'user.updated': ['alterou a conta de', 'Conta alterada'],
    'user.deleted': ['apagou a conta de', 'Conta apagada'],
    'user.password_changed': ['mudou a palavra-passe', 'Palavra-passe mudada'],
    'user.two_factor_enabled': ['ligou a verificação em dois passos', 'Verificação em dois passos ligada'],
    'user.two_factor_disabled': ['desligou a verificação em dois passos', 'Verificação em dois passos desligada'],
    'user.recovery_codes_regenerated': ['gerou códigos de recuperação novos', 'Códigos de recuperação novos'],
    'auth.login': ['entrou no painel', 'Entrada no painel'],
    'auth.failed': ['falhou a entrada no painel', 'Entrada falhada'],
    'auth.password_reset': ['redefiniu a palavra-passe por email', 'Palavra-passe redefinida por email'],
};

/** Actions whose subject is gone (or in the trash): the line keeps its name, without a link. */
const GONE = [
    'page.deleted', 'page.purged', 'entry.deleted', 'entry.purged', 'collection.deleted', 'menu.deleted', 'media.deleted', 'media.purged',
    'api_key.revoked', 'webhook.deleted', 'member.removed', 'user.deleted',
];

const ROLES = { owner: 'Owner', editor: 'Editor', viewer: 'Viewer' };

/**
 * { actor, text, label, suffix, colon }: the line reads "actor text label suffix",
 * or "text: label suffix" when there is no actor (text is then the short sentence;
 * colon says whether a colon goes before the label).
 */
export function describeActivity(item) {
    const known = ACTIONS[item.action];
    const actor = item.user?.name ?? null;
    const changes = item.changes ?? {};
    const isSelf = item.subject_type === 'user' && item.user && String(item.user.id) === String(item.subject_id);
    let label = item.subject_label || (item.subject_id ? 'sem nome' : null);
    let suffix = null;
    let colon = true;

    if (!known) {
        return { actor, text: item.action, label, suffix, colon, technical: true };
    }

    let [verb, sentence] = known;

    switch (item.action) {
        case 'settings.updated':
            // "Ana alterou as definições do site" / "Alteradas as definições do site"
            label = 'definições do site';
            colon = false;
            break;
        case 'page.restored':
        case 'entry.restored':
            // The old address was taken meanwhile: "Ana repôs a página Sobre, com o endereço /sobre-2".
            suffix = changes.address?.to ? `, com o endereço ${changes.address.to}` : null;
            break;
        case 'member.added':
            suffix = changes.role ? `, como ${ROLES[changes.role] ?? changes.role}` : null;
            break;
        case 'member.role_changed':
            suffix = changes.to ? ` ${changes.from ? `de ${ROLES[changes.from] ?? changes.from} ` : ''}para ${ROLES[changes.to] ?? changes.to}` : null;
            break;
        case 'user.created':
            suffix = changes.is_super_admin ? ', como super admin' : null;
            break;
        case 'user.updated':
            if (isSelf) {
                [verb, sentence, label] = ['alterou a própria conta', 'Conta alterada', null];
            }
            break;
        case 'user.two_factor_disabled':
            // "Ana desligou a verificação em dois passos", or a super admin for someone else:
            // "Rui desligou a verificação em dois passos de Ana". From the server's console, without a person.
            if (actor && !isSelf) {
                verb = 'desligou a verificação em dois passos de';
            } else {
                label = actor ? null : label;
                suffix = changes.via === 'console' ? ', pela consola do servidor' : null;
            }
            break;
        case 'user.two_factor_enabled':
        case 'user.recovery_codes_regenerated':
        case 'user.password_changed':
        case 'auth.password_reset':
            // The person is the account: "Ana mudou a palavra-passe". Without them, whose it was.
            label = actor ? null : label;
            break;
        case 'auth.login':
            label = null;
            if (changes.via === 'token') {
                [verb, sentence] = ['pediu um token de acesso à API', 'Token de acesso à API pedido'];
            }
            suffix = changes.two_factor === 'recovery' ? ', com um código de recuperação' : null;
            break;
        case 'auth.failed':
            // No user: the email that was tried.
            label = changes.email ?? null;
            suffix = changes.reason === 'two_factor' ? ' (código de verificação errado)' : null;
            break;
    }

    return { actor, text: actor ? verb : sentence, label, suffix, colon, technical: false };
}

/**
 * Where the line leads in the panel, when the thing still exists and the reader may open it:
 * a route, or null. An entry's line brings its collection_id (null once the entry is gone).
 *
 * context: { siteId, pageIds: Set, collectionIds: Set, can(ability), isSuperAdmin, myId }
 */
export function activityTarget(item, context) {
    const { siteId } = context;
    if (GONE.includes(item.action) || !ACTIONS[item.action]) {
        return null;
    }
    const id = item.subject_id;
    const site = { siteId };

    switch (item.subject_type ?? item.action.split('.')[0]) {
        case 'page':
            return context.pageIds.has(id) ? { name: 'page.edit', params: { ...site, pageId: id } } : null;
        case 'entry':
            return id && item.collection_id ? { name: 'entry.edit', params: { ...site, collectionId: String(item.collection_id), entryId: id } } : null;
        case 'collection':
            if (!context.collectionIds.has(id)) {
                return null;
            }
            return context.can('manage') ? { name: 'collection.edit', params: { ...site, collectionId: id } } : { name: 'entries', params: { ...site, collectionId: id } };
        case 'menu':
            return context.can('edit') ? { name: 'menus', params: site } : null;
        case 'media':
            return { name: 'media', params: site };
        case 'site':
            return context.can('manage') ? { name: 'settings', params: site } : null;
        case 'api_key':
            return context.can('manage') ? { name: 'api-keys', params: site } : null;
        case 'webhook':
            return context.can('manage') ? { name: 'webhooks', params: site } : null;
        case 'user':
            if (item.action.startsWith('member.')) {
                return context.can('manage') ? { name: 'members', params: site } : null;
            }
            if (item.action.startsWith('auth.')) {
                return null;
            }
            if (String(id) === String(context.myId)) {
                return { name: 'account' };
            }
            return context.isSuperAdmin ? { name: 'users' } : null;
        default:
            return null;
    }
}
