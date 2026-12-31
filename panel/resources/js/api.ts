import axios, { AxiosError } from 'axios';

// Empty at a domain root; the folder path when served from a subfolder.
export const basePath = document.querySelector<HTMLMetaElement>('meta[name="base-path"]')?.content ?? '';

// Laravel sets the XSRF-TOKEN cookie; axios echoes it back as a header.
export const api = axios.create({
    baseURL: `${basePath}/api`,
    headers: { Accept: 'application/json' },
    withCredentials: true,
    withXSRFToken: true,
});

// A tab left open can hold a token its session has since retired. Fetch a live one and retry once.
api.interceptors.response.use(undefined, async (error: AxiosError) => {
    const config = error.config as (NonNullable<AxiosError['config']> & { csrfRetried?: boolean }) | undefined;

    if (error.response?.status !== 419 || !config || config.csrfRetried) throw error;

    config.csrfRetried = true;
    await api.get('/auth/config');

    return api(config);
});

/** Sent with requests the page makes by itself, so they do not count as the admin being active. */
export const background = { headers: { 'X-Background': '1' } };

// An admin signed out for being idle goes back to the login page, then returns here.
// Only admin API calls count: the app also checks /client/me on every load, and an admin
// without a customer session gets 401 there, which must not bounce them through the login page.
api.interceptors.response.use(undefined, (error: AxiosError) => {
    const path = window.location.pathname.slice(basePath.length);
    const url = error.config?.url ?? '';
    if (error.response?.status === 401 && path.startsWith('/admin') && !path.startsWith('/admin/login') && url !== '/me' && !url.startsWith('/client/')) {
        window.location.assign(`${basePath}/admin/login?redirect=${encodeURIComponent(path + window.location.search)}`);
    }
    throw error;
});

export function errorMessage(error: unknown): string {
    const { response, code, request } = error as AxiosError<{ message?: string; errors?: Record<string, string[]> }>;
    const data = response?.data;
    const first = data?.errors && Object.values(data.errors)[0]?.[0];
    if (first) return first;

    if (!response) {
        if (code === 'ECONNABORTED' || code === 'ETIMEDOUT') return 'The server took too long to answer. Reload the page to see if it went through before trying again.';
        if (request) return 'Could not reach the server. Check your internet connection, then reload the page to see if it went through.';

        return 'Something went wrong. Please try again.';
    }

    // Laravel's own texts for these ("Server Error", "Too Many Attempts.") do not say what to do.
    const generic = ['', 'Server Error', 'Too Many Attempts.', 'Unauthenticated.', 'CSRF token mismatch.', 'This action is unauthorized.', 'Forbidden', 'Not Found', 'Service Unavailable'];
    const message = data?.message ?? '';
    if (!generic.includes(message) && !message.startsWith('No query results for model') && !message.startsWith('The route ')) return message;

    switch (response.status) {
        case 401: return 'You are signed out. Sign in again to continue.';
        case 403: return 'You do not have permission to do this.';
        case 404: return 'This record was not found. It may have been deleted. Reload the page.';
        case 413: return 'The file is too large to upload.';
        case 419: return 'Your session has expired. Reload the page and try again.';
        case 429: return 'Too many tries. Wait a minute and try again.';
        case 502: case 503: case 504: return 'The server is busy or under maintenance. Try again in a few minutes.';
        default: return response.status >= 500
            ? `The server hit an error (HTTP ${response.status}), so this may not have finished. Reload the page to check before trying again.`
            : `The request was refused (HTTP ${response.status}). Reload the page and try again.`;
    }
}

export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number; from?: number | null; to?: number | null };

// The billing currency from Admin > Settings, set once the app has loaded its config.
let defaultCurrency = 'BDT';
export const setDefaultCurrency = (currency: string) => { defaultCurrency = currency; };

export const money = (value: string | number, currency = defaultCurrency) =>
    `${currency} ${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
