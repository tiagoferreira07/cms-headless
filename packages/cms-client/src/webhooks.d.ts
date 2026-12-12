export type WebhookEventName =
    | 'ping'
    | 'entry.created' | 'entry.updated' | 'entry.published' | 'entry.unpublished' | 'entry.deleted'
    | 'collection.saved' | 'collection.deleted'
    | 'media.uploaded' | 'media.deleted';

export interface WebhookEvent {
    /** Delivery id: the same on retries, so you can ignore duplicates. */
    id: string;
    event: WebhookEventName;
    occurred_at: string;
    site: { id: string; slug: string };
    data: {
        entry?: { id: string; collection: string; slug: string | null; status: string; published_at: string | null };
        collection?: { id: string; handle: string; kind: string };
        media?: { id: string; filename: string; mime_type: string };
        message?: string;
    };
}

export interface VerifyOptions {
    /** The webhook's signing secret ("whsec_…"). */
    secret: string;
    /** The raw request body, exactly as received. */
    body: string | Uint8Array;
    headers: Headers | Record<string, string | string[] | undefined>;
    /** Max age in seconds. Default 300. */
    tolerance?: number;
    /** For tests: current time in ms. */
    now?: number;
}

export declare class WebhookVerificationError extends Error {}

/** Throws WebhookVerificationError when the request is not a genuine, recent delivery. */
export declare function verifyWebhook(options: VerifyOptions): Promise<WebhookEvent>;

export declare function sign(secret: string, timestamp: string | number, body: string | Uint8Array): Promise<string>;
