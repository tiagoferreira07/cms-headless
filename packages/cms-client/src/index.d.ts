export type Operator = 'eq' | 'ne' | 'gt' | 'gte' | 'lt' | 'lte' | 'contains' | 'in' | 'null';

/**
 * - `{ category: 'web' }`               equals
 * - `{ year: { gte: 2025 } }`           operator
 * - `{ category: ['web', 'app'] }`      any of (same as `{ in: [...] }`)
 * - `{ link: null }`                    is empty
 */
export type Filter = Record<string, string | number | boolean | null | Array<string | number> | Partial<Record<Operator, string | number | boolean | Array<string | number>>>>;

export interface QueryOptions {
    filter?: Filter;
    /** "-published_at" or ["-year", "title"]. "-" = descending. */
    sort?: string | string[];
    page?: number;
    /** Max 100. */
    perPage?: number;
    /** Only these fields in `data`. */
    fields?: string | string[];
    /** Relation fields to expand into the related entries. */
    include?: string | string[];
    /** Drafts too. Needs a key with the "preview" ability. Server-side only. */
    preview?: boolean;
}

export interface Media {
    id: string;
    url: string;
    filename: string;
    mime_type: string;
    size: number;
    width: number | null;
    height: number | null;
    alt: string | null;
}

export interface Entry<TData = Record<string, unknown>> {
    id: string;
    slug?: string;
    /** Only in preview mode. */
    status?: 'draft' | 'published' | 'archived';
    published_at?: string;
    created_at: string;
    updated_at: string;
    data: TData;
}

export interface Paginated<TData = Record<string, unknown>> {
    data: Entry<TData>[];
    meta: { current_page: number; per_page: number; total: number; last_page: number };
    links: { next: string | null; prev: string | null };
}

export interface FieldSchema {
    handle: string;
    label: string;
    type: string;
    required: boolean;
    options: Record<string, unknown>;
}

export interface CollectionSchema {
    handle: string;
    name: string;
    kind: 'collection' | 'singleton';
    fields: FieldSchema[];
}

export interface ClientConfig {
    /** The CMS address, e.g. "https://cms.example.com". */
    url: string;
    /** An API key of the site ("cms_…"). */
    apiKey: string;
    /** Send preview=1 on every request (key needs the "preview" ability). */
    preview?: boolean;
    headers?: Record<string, string>;
    /** Extra options for every fetch, e.g. Next.js `{ next: { revalidate: 60 } }`. */
    fetchOptions?: RequestInit & Record<string, unknown>;
    fetch?: typeof fetch;
}

export interface CmsClient {
    collections(perCall?: RequestInit & Record<string, unknown>): Promise<CollectionSchema[]>;
    list<TData = Record<string, unknown>>(collection: string, options?: QueryOptions, perCall?: RequestInit & Record<string, unknown>): Promise<Paginated<TData>>;
    /** null when it does not exist or is not published. */
    get<TData = Record<string, unknown>>(collection: string, idOrSlug: string, options?: Pick<QueryOptions, 'fields' | 'include' | 'preview'>, perCall?: RequestInit & Record<string, unknown>): Promise<Entry<TData> | null>;
    /** The entry of a singleton collection, or null. */
    single<TData = Record<string, unknown>>(collection: string, options?: Pick<QueryOptions, 'fields' | 'include' | 'preview'>, perCall?: RequestInit & Record<string, unknown>): Promise<Entry<TData> | null>;
    /** Every entry, page after page. */
    all<TData = Record<string, unknown>>(collection: string, options?: Omit<QueryOptions, 'page'>, perCall?: RequestInit & Record<string, unknown>): AsyncGenerator<Entry<TData>>;
    request(path: string, options?: QueryOptions, perCall?: RequestInit & Record<string, unknown>): Promise<any>;
}

export declare class CmsError extends Error {
    status: number;
    errors: Record<string, string[]>;
    constructor(status: number, message: string, errors?: Record<string, string[]>);
}

export declare function createClient(config: ClientConfig): CmsClient;
export declare function buildQuery(options?: QueryOptions): string;
