// fetch wrappers for the booking site's three JSON endpoints. Every failure
// becomes an ApiError with a code (taken, limit, blocked, throttled, invalid,
// closed, expired, network or server) and a message fit to show a customer.

export class ApiError extends Error {
    constructor(code, message, field = null) {
        super(message);
        this.code = code;
        this.field = field;
    }
}

const OFFLINE = "We couldn't reach the club. Check your connection and try again.";
const EXPIRED = 'This page has been open a while. Reload it and try again.';
const BROKEN = 'Something went wrong on our side. Please try again, or call us.';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function call(url, options = {}) {
    let res;
    try {
        res = await fetch(url, {
            ...options,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            },
        });
    } catch {
        throw new ApiError('network', OFFLINE);
    }

    let data = null;
    try {
        data = await res.json();
    } catch {
        // not JSON: an error page from the server or a proxy
    }

    if (res.status === 419) {
        throw new ApiError('expired', EXPIRED);
    }
    if (!res.ok) {
        throw new ApiError(data?.error ?? 'server', data?.message ?? BROKEN, data?.field ?? null);
    }
    if (data === null) {
        throw new ApiError('server', BROKEN);
    }
    return data;
}

export const getLive = (url) => call(url);

export const getTimes = (url, params) => call(url + '?' + new URLSearchParams(params));

export const postBooking = (url, body) => call(url, { method: 'POST', body: JSON.stringify(body) });
