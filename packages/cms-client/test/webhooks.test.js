import assert from 'node:assert/strict';
import { test } from 'node:test';
import { sign, verifyWebhook, WebhookVerificationError } from '../src/webhooks.js';

const secret = 'whsec_test';
const body = JSON.stringify({ id: 'd-1', event: 'entry.published', data: { entry: { id: 'e-1' } } });
const now = 1_800_000_000_000;
const timestamp = String(now / 1000);

test('a correctly signed, recent delivery is accepted and parsed', async () => {
    const headers = new Headers({ 'X-CMS-Timestamp': timestamp, 'X-CMS-Signature': await sign(secret, timestamp, body) });

    const event = await verifyWebhook({ secret, body, headers, now });

    assert.equal(event.event, 'entry.published');
});

test('plain header objects work too (Express, Node http)', async () => {
    const headers = { 'x-cms-timestamp': timestamp, 'x-cms-signature': await sign(secret, timestamp, body) };

    assert.equal((await verifyWebhook({ secret, body, headers, now })).id, 'd-1');
});

test('a wrong secret, a changed body, an old timestamp or missing headers are refused', async () => {
    const signature = await sign(secret, timestamp, body);
    const headers = { 'x-cms-timestamp': timestamp, 'x-cms-signature': signature };

    await assert.rejects(verifyWebhook({ secret: 'whsec_other', body, headers, now }), WebhookVerificationError);
    await assert.rejects(verifyWebhook({ secret, body: body.replace('e-1', 'e-2'), headers, now }), WebhookVerificationError);
    await assert.rejects(verifyWebhook({ secret, body, headers, now: now + 10 * 60 * 1000 }), /too old/);
    await assert.rejects(verifyWebhook({ secret, body, headers: {}, now }), /Missing/);
});

test('matches the signature PHP produces (hash_hmac sha256 over "timestamp.body")', async () => {
    // php -r 'echo hash_hmac("sha256", "1800000000.{\"a\":1}", "whsec_test");'
    const expected = process.env.PHP_SIGNATURE;
    if (!expected) return; // run via the CMS test script to compare with PHP

    assert.equal(await sign(secret, '1800000000', '{"a":1}'), 'sha256=' + expected);
});
