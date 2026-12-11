// Ошибки JavaScript и сбои загрузки страниц — боту мониторинга (POST /monitoring/client-error).
// Сервер сам решает, что из этого инцидент: единичные ошибки (расширения, плохая сеть) он
// пропускает. Здесь — только защита от лавины: одна и та же ошибка уходит раз за загрузку
// страницы, всего не больше MAX_REPORTS.

export const REPORT_URL = '/monitoring/client-error';
const MAX_REPORTS = 10;
// 500 сервер уже сам записал как инцидент; 502–504 — сайт за nginx не ответил, это видно только здесь.
const GATEWAY_STATUSES = [502, 503, 504];

let sent = new Set();

function cut(value, max) {
    return typeof value === 'string' ? value.slice(0, max) : undefined;
}

export function reportClientError(http, { type, message, source, line, column, stack }) {
    if (!message) {
        return;
    }

    const key = [type, message, source, line].join('|');

    if (sent.has(key) || sent.size >= MAX_REPORTS) {
        return;
    }

    sent.add(key);

    http.post(REPORT_URL, {
        type,
        message: cut(String(message), 1000),
        source: cut(source, 500),
        line: Number.isInteger(line) ? line : undefined,
        column: Number.isInteger(column) ? column : undefined,
        stack: cut(stack, 4000),
        url: cut(window.location.href, 1000),
    }).catch(() => {});
}

export function installErrorReporter({ http, router, target = window }) {
    target.addEventListener('error', (event) => {
        reportClientError(http, {
            type: 'error',
            message: event.message || event.error?.message,
            source: event.filename,
            line: event.lineno,
            column: event.colno,
            stack: event.error?.stack,
        });
    });

    target.addEventListener('unhandledrejection', (event) => {
        const reason = event.reason;

        // Неудачные запросы axios разбирает перехватчик ниже: 422 и 429 — не ошибки сайта.
        if (reason?.isAxiosError) {
            return;
        }

        reportClientError(http, {
            type: 'rejection',
            message: reason?.message || String(reason),
            stack: reason?.stack,
        });
    });

    // Inertia получила вместо страницы ответ nginx (сайт не ответил).
    router?.on('invalid', (event) => {
        const status = event.detail?.response?.status;

        if (GATEWAY_STATUSES.includes(status)) {
            reportClientError(http, { type: 'inertia_invalid', message: `HTTP ${status} при открытии страницы` });
        }
    });

    http.interceptors.response.use(undefined, (error) => {
        const status = error.response?.status;
        const config = error.config ?? {};

        // Переходы Inertia идут через тот же axios — их уже сообщил обработчик 'invalid'.
        const isInertiaVisit = Boolean(config.headers?.['X-Inertia']);

        if (GATEWAY_STATUSES.includes(status) && config.url !== REPORT_URL && !isInertiaVisit) {
            // Без параметров: иначе один и тот же сбой дробился бы по URL на разные ошибки.
            reportClientError(http, {
                type: 'http',
                message: `HTTP ${status} ${String(config.method ?? 'get').toUpperCase()} ${String(config.url).split('?')[0]}`,
            });
        }

        return Promise.reject(error);
    });
}

// Для тестов.
export function resetErrorReporter() {
    sent = new Set();
}
