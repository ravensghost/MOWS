import { defineConfig } from 'vitest/config';
import path from 'path';

export default defineConfig({
    test: {
        environment: 'jsdom',
        globals: true,
        include: ['tests/js/**/*.test.js'],
        clearMocks: true,
        restoreMocks: true,
    },
    resolve: {
        alias: {
            '@js': path.resolve(__dirname, 'resources/js'),
        },
    },
});