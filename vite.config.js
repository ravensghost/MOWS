// vite.config.js
import { defineConfig } from 'vitest/config';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath, URL } from 'node:url';

const isVitest = Boolean(process.env.VITEST);

export default defineConfig({
    plugins: [
        // Skip laravel-vite-plugin during Vitest runs so it does not alter module resolution or write a hot file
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