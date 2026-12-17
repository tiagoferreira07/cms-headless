// Signs in once with each demonstration account and keeps the session for the other tests
// (the panel limits sign-in attempts per minute, so the tests do not sign in each time).
import { expect, test as setup } from '@playwright/test';
import { DEMO_PASSWORD, SESSIONS } from './support.js';

for (const [account, file] of Object.entries(SESSIONS)) {
    setup(`entrar como ${account}`, async ({ page }) => {
        await page.goto('/admin/login');
        await page.getByLabel('Email').fill(`${account}@example.test`);
        await page.getByLabel('Palavra-passe').fill(DEMO_PASSWORD);
        await page.getByRole('button', { name: 'Entrar' }).click();
        await expect(page).not.toHaveURL(/\/login/);
        await expect(page.getByRole('link', { name: 'Páginas' }).first()).toBeVisible();
        await page.context().storageState({ path: file });
    });
}
