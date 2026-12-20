export function requestHeaders(accept = 'application/json') {
    const token = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);
    return {
        Accept: accept,
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
    };
}
