// End-to-end tests (tests/e2e): the panel and the public site in a real browser, at 1280 px and at 390 px.
//
// `npm run e2e` starts the CMS on http://127.0.0.1:8123 with its own SQLite database (database/e2e.sqlite),
// loads the demonstration into it and runs the tests. Your own database is never touched.
// It needs `npm run build` first and, once per computer, the browser: `npx playwright install chromium`.
// If something already answers on that address (a server you started yourself), the tests use it as it is.
import { fileURLToPath } from 'node:url';
import { defineConfig, devices } from '@playwright/test';
import { DEMO_PASSWORD } from './tests/e2e/support.js';

const PORT = 8123;
const BASE_URL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${PORT}`;

const DATABASE = fileURLToPath(new URL('./database/e2e.sqlite', import.meta.url));
// A config cache that never exists: with `php artisan config:cache` done, Laravel would read the cached
// database settings and not the ones below, and migrate:fresh would empty that database instead.
const NO_CONFIG_CACHE = fileURLToPath(new URL('./bootstrap/cache/e2e-never-cached-config.php', import.meta.url));

export default defineConfig({
    testDir: 'tests/e2e',
    // One worker: the tests share one database and some of them change it.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    timeout: 30_000,
    expect: { timeout: 7_000 },
    use: {
        baseURL: BASE_URL,
        locale: 'pt-PT',
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        // A browser other than the one Playwright downloads, when set (for example in a sandbox).
        launchOptions: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE } : {},
    },
    projects: [
        { name: 'sessao', testMatch: /auth\.setup\.js/ },
        {
            name: 'computador',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 } },
            dependencies: ['sessao'],
        },
        {
            name: 'telemovel',
            use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
            dependencies: ['sessao'],
        },
    ],
    webServer: {
        command: [
            `php -r "touch('${DATABASE}');"`,
            'php artisan migrate:fresh --seed --force --no-interaction',
            'php artisan storage:link --force',
            // --no-reload: the server passes all of the variables below to PHP. Without it, a PHP whose
            // variables_order has "E" would leave them out, and the app would read the .env (the real database).
            `php artisan serve --host=127.0.0.1 --port=${PORT} --no-reload`,
        ].join(' && '),
        url: `${BASE_URL}/up`,
        // Locally a server already on that address is used as it is (and its data kept); in CI, never.
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
        env: {
            APP_ENV: 'local',
            APP_URL: BASE_URL,
            APP_CONFIG_CACHE: NO_CONFIG_CACHE,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: DATABASE,
            DB_URL: '',
            CMS_DEMO_PASSWORD: DEMO_PASSWORD,
            MAIL_MAILER: 'log',
            QUEUE_CONNECTION: 'sync',
        },
    },
});
