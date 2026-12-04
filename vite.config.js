import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/mars.js',
                'resources/css/mars.scss',
                'resources/css/auth-intro.scss',
                'resources/metis/scripts/auth.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '~bootstrap': 'bootstrap',
            '~bootstrap-icons': 'bootstrap-icons',
        },
    },
    build: {
        // Blade resolves this original template image by its manifest key.
        assetsInlineLimit: (filePath) => filePath.endsWith('avatar-placeholder.svg') ? false : undefined,
    },
    css: {
        preprocessorOptions: {
            scss: {
                // Match Metis's Sass deprecation settings without changing its source.
                quietDeps: true,
                silenceDeprecations: ['legacy-js-api', 'import', 'global-builtin', 'color-functions', 'if-function'],
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
