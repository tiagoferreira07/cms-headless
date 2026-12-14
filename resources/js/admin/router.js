import { createRouter, createWebHistory } from 'vue-router';
import { loadSites, loadUser, session } from './session';

const routes = [
    { path: '/admin/login', name: 'login', component: () => import('./views/LoginView.vue'), meta: { guest: true } },
    { path: '/admin/recuperar-palavra-passe', name: 'password.forgot', component: () => import('./views/ForgotPasswordView.vue'), meta: { guest: true } },
    // Opened from the link in the password email (POST /api/admin/forgot-password); it also opens while signed in.
    { path: '/admin/redefinir-palavra-passe', name: 'password.reset', component: () => import('./views/ResetPasswordView.vue'), meta: { guest: true, alsoSignedIn: true } },
    { path: '/admin', name: 'home', component: () => import('./views/HomeView.vue') },
    { path: '/admin/account', name: 'account', component: () => import('./views/AccountView.vue') },
    { path: '/admin/users', name: 'users', component: () => import('./views/UsersView.vue') },
    { path: '/admin/s/:siteId', name: 'site', component: () => import('./views/HomeView.vue') },
    { path: '/admin/s/:siteId/content/:collectionId', name: 'entries', component: () => import('./views/EntriesView.vue') },
    { path: '/admin/s/:siteId/content/:collectionId/new', name: 'entry.new', component: () => import('./views/EntryEditView.vue') },
    { path: '/admin/s/:siteId/content/:collectionId/:entryId', name: 'entry.edit', component: () => import('./views/EntryEditView.vue') },
    { path: '/admin/s/:siteId/collections', name: 'collections', component: () => import('./views/CollectionsView.vue') },
    { path: '/admin/s/:siteId/collections/new', name: 'collection.new', component: () => import('./views/CollectionBuilderView.vue') },
    { path: '/admin/s/:siteId/collections/:collectionId', name: 'collection.edit', component: () => import('./views/CollectionBuilderView.vue') },
    { path: '/admin/s/:siteId/pages', name: 'pages', component: () => import('./views/PagesView.vue') },
    { path: '/admin/s/:siteId/pages/:pageId', name: 'page.edit', component: () => import('./views/PageEditorView.vue') },
    { path: '/admin/s/:siteId/menus', name: 'menus', component: () => import('./views/MenusView.vue') },
    { path: '/admin/s/:siteId/appearance', name: 'appearance', component: () => import('./views/AppearanceView.vue') },
    { path: '/admin/s/:siteId/settings', name: 'settings', component: () => import('./views/SettingsView.vue') },
    { path: '/admin/s/:siteId/media', name: 'media', component: () => import('./views/MediaView.vue') },
    { path: '/admin/s/:siteId/messages', name: 'messages', component: () => import('./views/MessagesView.vue') },
    { path: '/admin/s/:siteId/trash', name: 'trash', component: () => import('./views/TrashView.vue') },
    { path: '/admin/s/:siteId/api-keys', name: 'api-keys', component: () => import('./views/ApiKeysView.vue') },
    { path: '/admin/s/:siteId/webhooks', name: 'webhooks', component: () => import('./views/WebhooksView.vue') },
    { path: '/admin/s/:siteId/members', name: 'members', component: () => import('./views/MembersView.vue') },
    { path: '/admin/:pathMatch(.*)*', redirect: '/admin' },
];

export const router = createRouter({ history: createWebHistory(), routes });

router.beforeEach(async (to) => {
    if (!session.loaded) {
        await loadUser();
    }
    if (!session.user && !to.meta.guest) {
        return { name: 'login', query: to.fullPath !== '/admin' ? { next: to.fullPath } : {} };
    }
    if (session.user && to.meta.guest && !to.meta.alsoSignedIn) {
        return { name: 'home' };
    }
    if (session.user && !session.sites.length) {
        await loadSites();
    }
    // One site per install: /admin opens its Início, with the site in the address like every other screen.
    if (to.name === 'home' && session.sites[0]) {
        return { name: 'site', params: { siteId: session.sites[0].id } };
    }
});
