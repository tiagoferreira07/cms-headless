/**
 * Small wrapper around fetch for the admin API.
 * The panel signs in with Sanctum's session cookie, so every request sends
 * the XSRF token Laravel puts in the XSRF-TOKEN cookie.
 */
export class ApiError extends Error {
    constructor(status, body, retryAfter = null) {
        super(body?.message || `Erro ${status}`);
        this.status = status;
        this.errors = body?.errors || {};
        this.body = body ?? {};
        /** Seconds to wait, from the Retry-After header of a 429. */
        this.retryAfter = retryAfter;
    }

    /** First message for a field key, e.g. "data.title". */
    field(key) {
        return this.errors[key]?.[0] ?? null;
    }
}

let csrfReady = false;
let onUnauthorized = () => {};

export function setUnauthorizedHandler(handler) {
    onUnauthorized = handler;
}

function readCookie(name) {
    const match = document.cookie.split('; ').find((c) => c.startsWith(name + '='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

async function ensureCsrf() {
    if (!csrfReady) {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        csrfReady = true;
    }
}

export async function api(path, { method = 'GET', body, query } = {}, retried = false) {
    if (method !== 'GET') {
        await ensureCsrf();
    }

    let url = '/api/admin' + path;
    if (query) {
        const params = new URLSearchParams(
            Object.entries(query).filter(([, v]) => v !== undefined && v !== null && v !== ''),
        );
        if ([...params].length) {
            url += '?' + params;
        }
    }

    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    let payload = body;
    if (body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    const response = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' });

    if (response.status === 419 && !retried) {
        csrfReady = false; // the CSRF token expired: get a new one and try once more
        return api(path, { method, body, query }, true);
    }
    if (response.status === 204) {
        return null;
    }

    const data = await response.json().catch(() => null);

    if (!response.ok) {
        if (response.status === 401 && path !== '/me' && path !== '/login') {
            onUnauthorized();
        }
        const retryAfter = Number.parseInt(response.headers.get('Retry-After') ?? '', 10);
        throw new ApiError(response.status, data, Number.isNaN(retryAfter) ? null : retryAfter);
    }

    return data;
}

/**
 * The server's message for a refused request. After a 429 it says how long
 * to wait (Retry-After), unless the message already does.
 */
export function errorMessage(error) {
    const message = error.message;
    if (error.status !== 429 || !error.retryAfter || /\d|minuto|segundo/i.test(message)) {
        return message;
    }
    const seconds = error.retryAfter;
    const wait = seconds <= 60 ? `${seconds} ${seconds === 1 ? 'segundo' : 'segundos'}` : `${Math.ceil(seconds / 60)} minutos`;
    return `${message} Pode tentar outra vez daqui a ${wait}.`;
}
