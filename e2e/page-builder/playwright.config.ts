import { defineConfig, devices } from '@playwright/test';

// The page builder with nothing mocked: the real Laravel API and admin (8125) and the real Next.js
// storefront of the sibling repository (3825), on a throwaway SQLite database. Kept apart from the admin
// E2E suite because it builds both apps, which takes minutes.
//
//   npx playwright test --config e2e/page-builder/playwright.config.ts
//
// PB_KEEP=1 reuses the last database and builds, PB_REUSE=1 uses servers you started yourself (sh
// e2e/page-builder/serve-api.sh, then serve-storefront.sh), SHOTS_DIR=<dir> saves pictures to look at.
const api = `http://localhost:${process.env.PB_API_PORT ?? 8125}`;
const shop = `http://localhost:${process.env.PB_STOREFRONT_PORT ?? 3825}`;
const server = { reuseExistingServer: process.env.PB_REUSE === '1', stdout: 'ignore', stderr: 'pipe' } as const;

export default defineConfig({
    testDir: '.',
    outputDir: './test-results',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120_000,
    expect: { timeout: 15_000 },
    reporter: 'list',
    use: {
        baseURL: api,
        trace: 'retain-on-failure',
        timezoneId: 'Asia/Dhaka',
        viewport: { width: 1600, height: 1000 },
        actionTimeout: 15_000,
        navigationTimeout: 45_000,
    },
    projects: [{ name: 'chrome', use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 1000 }, channel: process.env.CI ? undefined : 'chrome' } }],
    webServer: [
        { command: 'sh ./serve-api.sh', url: `${api}/up`, timeout: 600_000, ...server },
        // `/api/health` would do without a build; the page proves the API answers it too.
        { command: 'sh ./serve-storefront.sh', url: `${shop}/en`, timeout: 900_000, ...server },
    ],
});
