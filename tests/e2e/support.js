// Shared by the end-to-end tests (playwright.config.js).
import { fileURLToPath } from 'node:url';
import { expect } from '@playwright/test';

/** The demonstration's password for admin@example.test and editor@example.test, the same in every run. */
export const DEMO_PASSWORD = 'e2e-Demo-Senha-2026';

/** Signed-in sessions saved by auth.setup.js, one per demonstration account. */
export const SESSIONS = {
    admin: fileURLToPath(new URL('./.auth/admin.json', import.meta.url)),
    editor: fileURLToPath(new URL('./.auth/editor.json', import.meta.url)),
};

/** A file in tests/e2e/fixtures, by its name. */
export const fixture = (name) => fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/** Waits for the panel's notice (the toast in the corner) with this text: the save or restore is done. */
export async function expectNotice(page, text) {
    await expect(page.getByRole('status').filter({ hasText: text })).toBeVisible();
}

/** The id of the demonstration site, read from the panel's own links (the panel must be open). */
export async function siteId(page) {
    const href = await page.locator('a[href*="/admin/s/"]').first().getAttribute('href');
    return href.match(/\/admin\/s\/([^/]+)/)[1];
}

/** Opens a screen of the demonstration site in the panel, e.g. "pages" or "appearance". */
export async function openPanel(page, screen) {
    await page.goto('/admin');
    const id = await siteId(page);
    await page.goto(`/admin/s/${id}/${screen}`);
    return id;
}

/** Fails the test on any error in the browser's console or an uncaught exception. */
export function watchForErrors(page) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });
    return {
        assertNone: () => expect(errors, 'erros na consola do navegador').toEqual([]),
    };
}

/** Nothing on the page is wider than the screen (no sideways scrolling on a phone). */
export async function expectNoSidewaysScroll(page) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, 'a página desliza para o lado').toBeLessThanOrEqual(0);
}
