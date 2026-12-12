import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny, google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/js/admin/main.js'],
            refresh: true,
            fonts: [
                google('Geist', { weights: [400, 500, 600] }),
                google('Geist Mono', { weights: [400, 500] }),
                bunny('Newsreader', { weights: [400, 500], styles: ['normal', 'italic'] }),
                bunny('Inter Tight', { weights: [400, 500, 600] }),
            ],
        }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
