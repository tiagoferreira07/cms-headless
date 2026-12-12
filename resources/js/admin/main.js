import { createApp } from 'vue';
import App from './App.vue';
import { setUnauthorizedHandler } from './api';
import { router } from './router';
import { session } from './session';

setUnauthorizedHandler(() => {
    session.user = null;
    router.push({ name: 'login' });
});

createApp(App).use(router).mount('#admin');
