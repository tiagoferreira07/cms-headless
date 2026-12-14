// The panel on a phone (390 px): the menu drawer, the lists and the Aparência screen fit the screen.
import { expect, test } from '@playwright/test';
import { SESSIONS, expectNoSidewaysScroll, openPanel } from './support.js';

test.use({ storageState: SESSIONS.admin });
test.skip(({ isMobile }) => !isMobile, 'No computador: panel.spec.js');

test('o menu do painel abre e leva às Páginas', async ({ page }) => {
    await page.goto('/admin');
    await page.getByRole('button', { name: 'Abrir o menu' }).click();
    await page.getByRole('navigation', { name: 'Conteúdo' }).getByRole('link', { name: 'Páginas' }).click();

    await expect(page.getByRole('heading', { name: 'Páginas' })).toBeVisible();
    await expectNoSidewaysScroll(page);
});

test('o ecrã Aparência cabe no telemóvel', async ({ page }) => {
    await openPanel(page, 'appearance');
    await expect(page.frameLocator('iframe:not(.invisible)').locator('[data-header-layout]')).toBeAttached();
    await expectNoSidewaysScroll(page);
});
