// The panel, signed in as the demonstration's administrator, on a computer (1280 px).
import { expect, test } from '@playwright/test';
import { SESSIONS, openPanel, watchForErrors } from './support.js';

test.use({ storageState: SESSIONS.admin });
test.skip(({ isMobile }) => isMobile, 'No telemóvel: panel-telemovel.spec.js');

test('criar uma página com um bloco e publicá-la', async ({ page }, testInfo) => {
    const errors = watchForErrors(page);
    const title = `Página de teste ${testInfo.project.name} ${Date.now()}`;
    const heading = `Olá do teste ${Date.now()}`;

    await openPanel(page, 'pages');
    await page.getByRole('button', { name: 'Nova página' }).click();
    await page.getByRole('dialog').getByLabel('Título').fill(title);
    await page.getByRole('button', { name: 'Criar e abrir' }).click();
    await expect(page).toHaveURL(/\/pages\/[^/]+$/);

    await page.getByRole('button', { name: 'Adicionar bloco' }).click();
    await page.getByRole('button', { name: 'Texto', exact: true }).click();
    await page.getByRole('textbox', { name: /^Título/ }).fill(heading);
    await expect(page.frameLocator('iframe').getByText(heading)).toBeVisible();

    await page.getByRole('button', { name: 'Publicar', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Página publicada.' })).toBeVisible();

    const path = await page.locator('header').getByText(/^\//).first().textContent();
    await page.goto(path.trim());
    await expect(page.getByText(heading)).toBeVisible();
    errors.assertNone();
});

test('mudar a forma do cabeçalho na Aparência', async ({ page }) => {
    await openPanel(page, 'appearance');
    const preview = page.frameLocator('iframe');
    await expect(preview.locator('[data-header-layout="classico"]')).toBeAttached();

    await page.getByText('Centrado', { exact: true }).click();
    await expect(preview.locator('[data-header-layout="centrado"]')).toBeAttached();
    await page.getByRole('button', { name: 'Gravar' }).first().click();
    await expect(page.getByRole('button', { name: 'Gravar' }).first()).toBeDisabled();

    await page.goto('/');
    await expect(page.locator('[data-site-header]')).toHaveAttribute('data-header-layout', 'centrado');

    // Back to the demonstration's header, for the other tests.
    await openPanel(page, 'appearance');
    await page.getByText('Clássico', { exact: true }).click();
    await page.getByRole('button', { name: 'Gravar' }).first().click();
    await expect(page.getByRole('button', { name: 'Gravar' }).first()).toBeDisabled();
});

test('enviar um ficheiro, apagá-lo e repô-lo do caixote', async ({ page }) => {
    await openPanel(page, 'media');
    await page.locator('input[type="file"]').setInputFiles('tests/e2e/fixtures/e2e-foto.png');
    const card = page.locator('figure').filter({ hasText: 'e2e-foto.png' }).first();
    await expect(card).toBeVisible();

    await card.getByRole('button', { name: 'Ações de «e2e-foto.png»' }).click();
    await page.getByRole('menuitem', { name: 'Apagar' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Apagar' }).click();
    await expect(page.locator('figure').filter({ hasText: 'e2e-foto.png' })).toHaveCount(0);

    await openPanel(page, 'trash');
    await page.getByRole('button', { name: /^Repor «e2e-foto\.png»/ }).first().click();
    await openPanel(page, 'media');
    await expect(page.locator('figure').filter({ hasText: 'e2e-foto.png' }).first()).toBeVisible();
});
