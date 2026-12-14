// What an editor (editor@example.test) can and cannot do in the panel.
import { expect, test } from '@playwright/test';
import { SESSIONS, openPanel } from './support.js';

test.use({ storageState: SESSIONS.editor });
test.skip(({ isMobile }) => isMobile, 'O mesmo no telemóvel');

test('um editor vê o conteúdo mas não a Aparência nem as Definições', async ({ page }) => {
    await page.goto('/admin');
    await expect(page.getByRole('link', { name: 'Páginas' }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: 'Aparência' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Definições' })).toHaveCount(0);

    await openPanel(page, 'appearance');
    await expect(page.getByText('Só quem gere o site pode mudar a aparência.')).toBeVisible();

    // A file goes to the trash ("Apagar"); only who manages the site takes one off the disk at once ("Apagar já").
    await openPanel(page, 'media');
    await page.getByRole('button', { name: /^Ações de «/ }).first().click();
    await expect(page.getByRole('menuitem', { name: 'Apagar', exact: true })).toBeVisible();
    await expect(page.getByRole('menuitem', { name: 'Apagar já' })).toHaveCount(0);
});
