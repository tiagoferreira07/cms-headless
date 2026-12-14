import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/js/admin/main.js'],
            refresh: true,
            fonts: [
                // Admin panel.
                google('Geist', { weights: [400, 500, 600] }),
                google('Geist Mono', { weights: [400, 500] }),
                // Client website: Inter for text, Inter Tight for headings (resources/css/app.css, @fonts in site/default).
                google('Inter', { weights: [400, 500, 600] }),
                google('Inter Tight', { weights: [500, 600] }),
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
