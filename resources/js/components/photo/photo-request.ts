import { requestHeaders } from '@/lib/http';
import { store, destroy } from '@/routes/photo';
import type { Crop } from './crop-controls';

export function sendPhoto(
    actor: number,
    revision: number,
    selection: { file: File; crop: Crop } | null,
    progress: (value: number) => void,
    complete: (status: number) => void,
) {
    const request = new XMLHttpRequest();
    const headers = requestHeaders();
    const route = selection ? store() : destroy();
    request.open(route.method, route.url);
    request.setRequestHeader('Accept', headers.Accept);
    request.setRequestHeader('X-XSRF-TOKEN', headers['X-XSRF-TOKEN']);
    request.setRequestHeader('X-Photo-Scope', String(actor));
    request.responseType = 'json';
    request.timeout = 60000;
    request.onloadend = () => {
        const result: unknown = request.response;
        const saved =
            result &&
            typeof result === 'object' &&
            'saved' in result &&
            result.saved === true;
        complete(request.status === 200 && !saved ? 0 : request.status);
    };
    if (selection) {
        const data = new FormData();
        data.append('photo', selection.file);
        Object.entries({ revision, ...selection.crop }).forEach(
            ([key, value]) => data.append(key, String(value)),
        );
        request.upload.onprogress = (e) => {
            if (e.lengthComputable)
                progress(Math.round((e.loaded / e.total) * 100));
        };
        request.upload.onload = () => progress(100);
        request.send(data);
    } else {
        request.setRequestHeader('Content-Type', headers['Content-Type']);
        request.send(JSON.stringify({ revision }));
    }
    return request;
}

export function photoFailure(status: number) {
    switch (status) {
        case 0:
            return 'offline';
        case 401:
        case 403:
        case 419:
            return 'expired';
        case 409:
            return 'photoStale';
        case 413:
            return 'photoTooLarge';
        case 422:
            return 'photoInvalid';
        case 429:
            return 'wait';
        default:
            return 'failed';
    }
}
