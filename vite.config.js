// vite.config.js
import { defineConfig } from 'vitest/config';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';

const isVitest = Boolean(process.env.VITEST);

export default defineConfig({
    plugins: [
        // Skip Vite asset plugins during Vitest runs so they do not alter module resolution or write a hot file
        !isVitest && tailwindcss(),
        !isVitest &&
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
    ].filter(Boolean),

    resolve: {
        alias: {
            '@js': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },

    test: {
        environment: 'jsdom',
        globals: true,
        include: ['tests/js/**/*.test.js'],
        clearMocks: true,
        restoreMocks: true,
    },
});