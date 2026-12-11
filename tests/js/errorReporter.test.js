import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installErrorReporter, REPORT_URL, reportClientError, resetErrorReporter } from '@/utils/errorReporter';

function makeHttp() {
    const http = {
        post: vi.fn(() => Promise.resolve()),
        interceptors: { response: { use: vi.fn() } },
    };

    return http;
}

function makeRouter() {
    const handlers = {};

    return {
        on: vi.fn((name, handler) => {
            handlers[name] = handler;
        }),
        fire: (name, detail) => handlers[name]?.({ detail }),
    };
}

describe('errorReporter', () => {
    let http;
    let router;
    let target;

    beforeEach(() => {
        resetErrorReporter();
        http = makeHttp();
        router = makeRouter();
        target = new EventTarget();
        installErrorReporter({ http, router, target });
    });

    it('отправляет ошибку JavaScript с местом и стеком', () => {
        const event = new Event('error');
        Object.assign(event, {
            message: 'Cannot read properties of undefined',
            filename: 'https://jumystap.kz/build/assets/app.js',
            lineno: 12,
            colno: 5,
            error: { stack: 'TypeError: at Form' },
        });
        target.dispatchEvent(event);

        expect(http.post).toHaveBeenCalledWith(REPORT_URL, expect.objectContaining({
            type: 'error',
            message: 'Cannot read properties of undefined',
            source: 'https://jumystap.kz/build/assets/app.js',
            line: 12,
            stack: 'TypeError: at Form',
        }));
    });

    it('одна и та же ошибка уходит один раз, всего не больше десяти', () => {
        reportClientError(http, { type: 'error', message: 'same' });
        reportClientError(http, { type: 'error', message: 'same' });
        expect(http.post).toHaveBeenCalledTimes(1);

        for (let i = 0; i < 20; i++) {
            reportClientError(http, { type: 'error', message: `other ${i}` });
        }
        expect(http.post).toHaveBeenCalledTimes(10);
    });

    it('не шлёт отказы axios как необработанные ошибки', () => {
        const event = new Event('unhandledrejection');
        event.reason = { isAxiosError: true, message: 'Request failed with status code 422' };
        target.dispatchEvent(event);

        expect(http.post).not.toHaveBeenCalled();
    });

    it('сообщает о странице, которую nginx не отдал, но не о 500 и 419', () => {
        router.fire('invalid', { response: { status: 500 } });
        router.fire('invalid', { response: { status: 419 } });
        expect(http.post).not.toHaveBeenCalled();

        router.fire('invalid', { response: { status: 502 } });
        expect(http.post).toHaveBeenCalledWith(REPORT_URL, expect.objectContaining({ type: 'inertia_invalid' }));
    });

    it('перехватчик axios сообщает о 504, но не о собственном запросе отчёта', async () => {
        const onRejected = http.interceptors.response.use.mock.calls[0][1];

        await expect(onRejected({ response: { status: 504 }, config: { url: REPORT_URL, method: 'post' } })).rejects.toBeTruthy();
        expect(http.post).not.toHaveBeenCalled();

        await expect(onRejected({ response: { status: 504 }, config: { url: '/announcements?page=2', method: 'get' } })).rejects.toBeTruthy();
        expect(http.post).toHaveBeenCalledWith(REPORT_URL, expect.objectContaining({
            type: 'http',
            message: 'HTTP 504 GET /announcements',
        }));
    });

    it('не дублирует переходы Inertia: о них сообщает обработчик invalid', async () => {
        const onRejected = http.interceptors.response.use.mock.calls[0][1];

        await expect(onRejected({
            response: { status: 502 },
            config: { url: '/ads', method: 'get', headers: { 'X-Inertia': true } },
        })).rejects.toBeTruthy();

        expect(http.post).not.toHaveBeenCalled();
    });
});
