// The public site of the demonstration, as a visitor sees it, at 1280 px and at 390 px.
import { expect, test } from '@playwright/test';
import { expectNoSidewaysScroll, watchForErrors } from './support.js';

test('a página inicial abre com o slideshow e sem erros', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto('/');

    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.locator('[data-block-type="slideshow"]')).toBeVisible();
    await expectNoSidewaysScroll(page);
    errors.assertNone();
});

test('o slideshow muda de slide e pára', async ({ page }) => {
    await page.goto('/');
    const slideshow = page.locator('[data-slideshow]');

    await slideshow.getByRole('button', { name: /^Ver o slide 2/ }).click();
    await expect(slideshow.locator('[data-slide][data-current]')).toHaveAttribute('aria-label', /^2 de /);

    const toggle = slideshow.locator('[data-slideshow-toggle]');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', /^Continuar/);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-label', /^Pausar/);
});

test('o menu leva a outra página', async ({ page, isMobile }) => {
    await page.goto('/');
    const header = page.locator('[data-site-header]');
    if (isMobile) {
        await header.getByRole('button', { name: 'Menu' }).click();
    }
    await header.getByRole('link', { name: 'Contactos' }).first().click();

    await expect(page).toHaveURL(/\/contactos$/);
    await expect(page).toHaveTitle(/Contactos/);
    await expectNoSidewaysScroll(page);
});

test('o formulário de contacto envia a mensagem', async ({ page }, testInfo) => {
    await page.goto('/contactos');
    await page.getByLabel('Nome').fill(`Visitante ${testInfo.project.name}`);
    await page.getByLabel('Email').fill('visitante@example.test');
    await page.getByLabel('Mensagem').fill('Gostava de saber o preço de um site com loja.');
    await page.getByRole('button', { name: 'Enviar mensagem' }).click();

    await expect(page.getByRole('status')).toContainText(/Obrigad/);
});
