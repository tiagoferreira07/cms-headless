// Two-step verification, from A minha conta to the sign-in with a code, with the editor's account.
// It signs in on its own (a new session), so the session saved by auth.setup.js stays as it was.
import { createHmac } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { DEMO_PASSWORD, expectNotice } from './support.js';

test.skip(({ isMobile }) => isMobile, 'O mesmo no telemóvel');

const EMAIL = 'editor@example.test';

/** The 6-digit code an authenticator app shows for this key (TOTP, RFC 6238), `steps` periods of 30 s from now. */
function totp(key, steps = 0) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...key.replace(/\s+/g, '').toUpperCase()].map((c) => alphabet.indexOf(c).toString(2).padStart(5, '0')).join('');
    const secret = Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + steps));
    const hash = createHmac('sha1', secret).update(counter).digest();
    const offset = hash[hash.length - 1] & 0xf;
    return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0');
}

async function signIn(page) {
    await page.goto('/admin/login');
    await page.getByLabel('Email').fill(EMAIL);
    await page.getByLabel('Palavra-passe').fill(DEMO_PASSWORD);
    await page.getByRole('button', { name: 'Entrar' }).click();
}

test('ligar a verificação em dois passos e entrar com o código da aplicação', async ({ page, browser, baseURL }) => {
    await signIn(page);
    await expect(page.getByRole('link', { name: 'Páginas' }).first()).toBeVisible();

    try {
        await page.goto('/admin/account');
        const section = page.getByRole('region', { name: 'Verificação em dois passos' });
        await section.getByRole('button', { name: 'Ligar' }).click();
        await section.getByLabel('Palavra-passe atual').fill(DEMO_PASSWORD);
        await section.getByRole('button', { name: 'Continuar' }).click();

        await expect(section.getByRole('img', { name: 'Código QR para a aplicação de autenticação' })).toBeVisible();
        const key = await section.locator('code').innerText();
        await section.getByLabel('Código da aplicação').fill(totp(key));
        await section.getByRole('button', { name: 'Confirmar e ligar' }).click();
        await expectNotice(page, 'Verificação em dois passos ligada.');
        await expect(section.getByRole('list', { name: 'Códigos de recuperação' }).getByRole('listitem')).toHaveCount(8);
        await section.getByRole('button', { name: 'Já guardei' }).click();
        await expect(section.getByText('Ligada. Restam 8 códigos de recuperação.')).toBeVisible();

        // Another browser: the password alone is not enough. The code of the next 30 s is also accepted,
        // so the test does not wait for the one used above to change.
        const other = await browser.newContext({ baseURL });
        const second = await other.newPage();
        await signIn(second);
        await expect(second.getByRole('heading', { name: 'Verificação em dois passos' })).toBeVisible();
        await second.getByLabel('Código', { exact: true }).fill(totp(key, 1));
        await second.getByRole('button', { name: 'Entrar' }).click();
        await expect(second.getByRole('link', { name: 'Páginas' }).first()).toBeVisible();
        await other.close();

        await section.getByRole('button', { name: 'Desligar' }).click();
        await section.getByLabel('Palavra-passe atual').fill(DEMO_PASSWORD);
        await section.getByRole('button', { name: 'Desligar' }).click();
        await expectNotice(page, 'Verificação em dois passos desligada.');
        await expect(section.getByText('Desligada.')).toBeVisible();
    } finally {
        // Leaves the editor as the demonstration has it, also after a failure half-way.
        const xsrf = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN')?.value ?? '';
        await page.request.delete('/api/admin/me/two-factor', {
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(xsrf), Referer: `${baseURL}/admin/account` },
            data: { current_password: DEMO_PASSWORD },
        });
    }
});
