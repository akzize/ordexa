/**
 * Same-origin JSON/form requests for background endpoints (editor autosave and
 * uploads). Laravel accepts the XSRF-TOKEN cookie echoed back as a header.
 */
export async function backgroundRequest(
    url: string,
    init: { method: string; body: BodyInit; json?: boolean },
): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
    };

    if (init.json) {
        headers['Content-Type'] = 'application/json';
    }

    return fetch(url, {
        method: init.method,
        body: init.body,
        headers,
        credentials: 'same-origin',
    });
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** The first validation message of a 422 response, if any. */
export async function firstError(response: Response): Promise<string> {
    try {
        const body = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
        };

        return Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? '';
    } catch {
        return '';
    }
}
