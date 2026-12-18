// The panel, signed in as the demonstration's administrator, on a computer (1280 px).
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { SESSIONS, expectNotice, fixture, openPanel, watchForErrors } from './support.js';

test.use({ storageState: SESSIONS.admin });
test.skip(({ isMobile }) => isMobile, 'No telemóvel: panel-telemovel.spec.js');

test('criar uma página com um bloco, publicá-la e publicar uma alteração', async ({ page }, testInfo) => {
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
    await expectNotice(page, 'Página publicada.');

    const editorAddress = page.url();
    const address = await page.getByRole('link', { name: 'Ver no site' }).getAttribute('href');
    await page.goto(address);
    await expect(page.getByText(heading)).toBeVisible();

    // On a published page "Gravar" keeps the change aside: the site changes only with "Publicar alterações".
    const newHeading = `${heading} (alterado)`;
    await page.goto(editorAddress);
    await page.getByRole('button').filter({ hasText: heading }).first().click();
    await page.getByRole('textbox', { name: /^Título/ }).fill(newHeading);
    await page.getByRole('button', { name: 'Gravar', exact: true }).click();
    await expectNotice(page, 'O site só muda quando carregar');
    await expect(page.getByText('ainda por publicar')).toBeVisible();

    await page.goto(address);
    await expect(page.getByText(heading, { exact: true })).toBeVisible();
    await expect(page.getByText(newHeading)).toHaveCount(0);

    await page.goto(editorAddress);
    await page.getByRole('button').filter({ hasText: newHeading }).first().click();
    await expect(page.getByRole('textbox', { name: /^Título/ })).toHaveValue(newHeading);
    await page.getByRole('button', { name: 'Publicar alterações', exact: true }).click();
    await expectNotice(page, 'Página publicada.');
    await expect(page.getByText('ainda por publicar')).toHaveCount(0);

    await page.goto(address);
    await expect(page.getByText(newHeading)).toBeVisible();
    errors.assertNone();
});

test('mudar a forma do cabeçalho na Aparência', async ({ page }) => {
    const save = async (layout) => {
        await page.getByText(layout, { exact: true }).click();
        const button = page.getByRole('button', { name: 'Gravar' }).first();
        if (await button.isEnabled()) {
            await button.click();
            await expectNotice(page, 'Aparência gravada');
        }
    };

    await openPanel(page, 'appearance');
    try {
        await page.getByText('Centrado', { exact: true }).click();
        // The preview loads each new version in a second, invisible iframe before it takes the place of the first.
        await expect(page.frameLocator('iframe:not(.invisible)').locator('[data-header-layout="centrado"]')).toBeAttached();
        await save('Centrado');

        await page.goto('/');
        await expect(page.locator('[data-site-header]')).toHaveAttribute('data-header-layout', 'centrado');
    } finally {
        // Back to the demonstration's header, for the other tests and the next run.
        await openPanel(page, 'appearance');
        await save('Clássico');
    }
});

test('enviar um ficheiro, apagá-lo e repô-lo do caixote', async ({ page }) => {
    // A new name each run, so a file restored by an earlier run is never mistaken for this one.
    const name = `e2e-foto-${Date.now()}.png`;
    const card = page.locator('figure').filter({ hasText: name });

    await openPanel(page, 'media');
    await page.locator('input[type="file"]').setInputFiles({ name, mimeType: 'image/png', buffer: readFileSync(fixture('e2e-foto.png')) });
    await expect(card).toBeVisible();

    await card.getByRole('button', { name: `Ações de «${name}»` }).click();
    await page.getByRole('menuitem', { name: 'Apagar', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Apagar', exact: true }).click();
    await expect(card).toHaveCount(0);

    await openPanel(page, 'trash');
    const restore = page.getByRole('button', { name: `Repor «${name}»` });
    await restore.click();
    await expect(restore).toHaveCount(0);

    await openPanel(page, 'media');
    await expect(card).toBeVisible();
});

test('«Apagar já» tira um ficheiro do disco sem passar pelo caixote', async ({ page, request }) => {
    const name = `e2e-apagar-ja-${Date.now()}.png`;
    const card = page.locator('figure').filter({ hasText: name });

    await openPanel(page, 'media');
    await page.locator('input[type="file"]').setInputFiles({ name, mimeType: 'image/png', buffer: readFileSync(fixture('e2e-foto.png')) });
    await expect(card).toBeVisible();
    const address = await card.locator('img').getAttribute('src');
    expect((await request.get(address)).status()).toBe(200);

    await card.getByRole('button', { name: `Ações de «${name}»` }).click();
    await page.getByRole('menuitem', { name: 'Apagar já' }).click();
    await expect(page.getByRole('dialog')).toContainText('não pode ser reposto');
    await page.getByRole('dialog').getByRole('button', { name: 'Apagar já' }).click();
    await expectNotice(page, 'Ficheiro apagado de vez.');
    await expect(card).toHaveCount(0);

    // Gone from the disk: php artisan serve answers 403 (Laravel's own /storage route), a web server 404.
    expect((await request.get(address)).status()).not.toBe(200);
    await openPanel(page, 'trash');
    await expect(page.getByText(name)).toHaveCount(0);
});

test('«Tornar página inicial» troca a página do endereço / e a antiga fica com um endereço próprio', async ({ page }) => {
    const errors = watchForErrors(page);
    const accept = (dialog) => dialog.accept();
    page.on('dialog', accept);

    await openPanel(page, 'pages');
    const home = page.getByRole('row').filter({ has: page.getByRole('cell', { name: '/', exact: true }) });
    const homeTitle = (await home.getByRole('link').innerText()).trim();
    const other = page.getByRole('row').filter({ has: page.getByRole('cell', { name: '/contactos', exact: true }) });
    const otherTitle = (await other.getByRole('link').innerText()).trim();

    await other.getByRole('button', { name: `Ações de «${otherTitle}»` }).click();
    await page.getByRole('menuitem', { name: 'Tornar página inicial' }).click();
    await expectNotice(page, `«${otherTitle}» é agora a página inicial.`);
    const moved = page.getByRole('row').filter({ hasText: homeTitle });
    await expect(moved.getByRole('cell', { name: '/', exact: true })).toHaveCount(0);

    await page.goto('/');
    await expect(page).toHaveTitle(new RegExp(otherTitle));

    // Put the demonstration back as it was, for the other tests.
    await openPanel(page, 'pages');
    await moved.getByRole('button', { name: `Ações de «${homeTitle}»` }).click();
    await page.getByRole('menuitem', { name: 'Tornar página inicial' }).click();
    await expectNotice(page, `«${homeTitle}» é agora a página inicial.`);
    await expect(other).toBeVisible();
    await expect(home).toContainText(homeTitle);

    page.off('dialog', accept);
    errors.assertNone();
});

test('duas pessoas na mesma página: a segunda gravação é recusada e as alterações voltam ao recarregar', async ({ page, context }, testInfo) => {
    const title = `Página partilhada ${testInfo.project.name} ${Date.now()}`;
    await openPanel(page, 'pages');
    await page.getByRole('button', { name: 'Nova página' }).click();
    await page.getByRole('dialog').getByLabel('Título').fill(title);
    await page.getByRole('button', { name: 'Criar e abrir' }).click();
    await expect(page).toHaveURL(/\/pages\/[^/]+$/);
    const address = page.url();
    const titleField = (tab) => tab.getByRole('textbox', { name: 'Título', exact: true });

    // A colleague (another tab) changes and saves the page first.
    const colleague = await context.newPage();
    await colleague.goto(address);
    await titleField(colleague).fill(`${title} (colega)`);
    await colleague.getByRole('button', { name: 'Gravar', exact: true }).first().click();
    await expectNotice(colleague, 'Página gravada.');
    await colleague.close();

    await titleField(page).fill(`${title} (meu)`);
    await page.getByRole('button', { name: 'Gravar', exact: true }).first().click();
    await expectNotice(page, 'Outra pessoa gravou esta página');

    await page.reload();
    await expect(titleField(page)).toHaveValue(`${title} (colega)`);
    await expect(page.getByText('Este navegador tem alterações a esta página')).toBeVisible();
});
