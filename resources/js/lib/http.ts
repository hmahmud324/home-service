/** Tiny JSON POST helper for the live price quote. Sends Laravel's CSRF cookie token. */

function xsrfToken(): string {
    const part = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return part ? decodeURIComponent(part.substring('XSRF-TOKEN='.length)) : '';
}

export interface JsonResult<T> {
    ok: boolean;
    status: number;
    data: T;
}

export async function postJson<T>(
    url: string,
    body: unknown,
    signal?: AbortSignal,
): Promise<JsonResult<T>> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        signal,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    const data = (await response.json().catch(() => ({}))) as T;

    return { ok: response.ok, status: response.status, data };
}
