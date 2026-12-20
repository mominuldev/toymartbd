import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

// Separate from vite.config.ts so tests do not boot the Laravel plugin.
export default defineConfig({
    plugins: [react()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js/admin', import.meta.url)),
            '@tokens': fileURLToPath(new URL('./packages/tokens/src', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.{ts,tsx}'],
        restoreMocks: true,
        setupFiles: ['resources/js/admin/test/setup.ts'],
        // AUDIT F-5: 5 s (the default) is too tight for the heaviest render files under load
        // (catalog/products/matrix.test.tsx takes ~35 s for 11 tests on a busy machine).
        testTimeout: 15_000,
        // CI runners have 2–4 vCPUs; more workers than that only adds contention.
        maxWorkers: process.env.CI ? 2 : undefined,
    },
});
