import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
                /*
                 * Rounded font of the "Colourful" style. Not preloaded: browsers only download a declared font once some
                 * text uses it, so that the other styles do not fetch it.
                 */
                bunny('Fredoka', {
                    weights: [400, 500, 600, 700],
                    preload: false,
                }),
                /* Lively grotesque of the titles of the "Spring" style. Not preloaded, like Fredoka. */
                bunny('Bricolage Grotesque', {
                    weights: [600, 700],
                    preload: false,
                }),
                /* Friendly rounded grotesque of the titles of the "Summer" style. Not preloaded, like Fredoka. */
                bunny('Rubik', {
                    weights: [600, 700],
                    preload: false,
                }),
                /* Warm, soft serif of the titles of the "Autumn" style. Not preloaded, like Fredoka. */
                bunny('Young Serif', {
                    weights: [400],
                    preload: false,
                }),
                /* Storybook serif of the titles of the "Christmas" style, the default one: preloaded. */
                bunny('Fraunces', {
                    weights: [500, 600],
                }),
            ],
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    define: {
        __VUE_I18N_FULL_INSTALL__: true,
        __VUE_I18N_LEGACY_API__: false,
        __INTLIFY_PROD_DEVTOOLS__: false,
    },
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
