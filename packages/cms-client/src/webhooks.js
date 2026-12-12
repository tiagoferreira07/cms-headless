/**
 * Verifies that a webhook request really comes from the CMS.
 *
 * The CMS signs every delivery:
 *   X-CMS-Timestamp: <unix seconds>
 *   X-CMS-Signature: sha256=<hex HMAC-SHA256(secret, "<timestamp>.<raw body>")>
 *
 * Uses Web Crypto, so it works in Node 18+, edge runtimes, Deno and Bun.
 * Pass the RAW body (await request.text()), not a re-serialised object.
 */

export class WebhookVerificationError extends Error {
    constructor(message) {
        super(message);
        this.name = 'WebhookVerificationError';
    }
}

function header(headers, name) {
    if (typeof headers?.get === 'function') return headers.get(name);
    const key = Object.keys(headers ?? {}).find((k) => k.toLowerCase() === name.toLowerCase());
    const value = key ? headers[key] : null;
    return Array.isArray(value) ? value[0] : value;
}

function toHex(buffer) {
    return [...new Uint8Array(buffer)].map((b) => b.toString(16).padStart(2, '0')).join('');
}

/** Compares in constant time, so the signature cannot be guessed byte by byte. */
function safeEqual(a, b) {
    if (a.length !== b.length) return false;
    let diff = 0;
    for (let i = 0; i < a.length; i++) diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
    return diff === 0;
}

export async function sign(secret, timestamp, body) {
    const encoder = new TextEncoder();
    const key = await globalThis.crypto.subtle.importKey('raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
    const payload = typeof body === 'string' ? body : new TextDecoder().decode(body);
    return 'sha256=' + toHex(await globalThis.crypto.subtle.sign('HMAC', key, encoder.encode(`${timestamp}.${payload}`)));
}

/**
 * @param {import('./webhooks').VerifyOptions} options
 * @returns {Promise<import('./webhooks').WebhookEvent>} the parsed payload
 */
export async function verifyWebhook({ secret, body, headers, tolerance = 300, now = Date.now() }) {
    if (!secret) throw new TypeError('verifyWebhook: "secret" is required.');

    const timestamp = header(headers, 'x-cms-timestamp');
    const signature = header(headers, 'x-cms-signature');
    if (!timestamp || !signature) {
        throw new WebhookVerificationError('Missing X-CMS-Timestamp or X-CMS-Signature header.');
    }

    // Old deliveries are refused, so a captured request cannot be replayed later.
    const age = Math.abs(now / 1000 - Number(timestamp));
    if (!Number.isFinite(age) || age > tolerance) {
        throw new WebhookVerificationError('Timestamp is too old or invalid.');
    }

    if (!safeEqual(await sign(secret, timestamp, body), signature)) {
        throw new WebhookVerificationError('Invalid signature.');
    }

    return JSON.parse(typeof body === 'string' ? body : new TextDecoder().decode(body));
}
