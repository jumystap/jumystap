<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentSeverity;
use App\Repositories\VisitRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Детекторы второго этапа: всплески активности пользователей, медленные ответы,
 * недоступные разделы, ошибки JavaScript в браузере, упор в дневные лимиты.
 */
class ActivityMonitor
{
    private const LAST_VISIT_KEY = 'monitoring:activity:last-visit-id';

    public function __construct(
        private IncidentService $incidentService,
        private VisitRepository $visitRepository
    ) {}

    /**
     * Раз в 5 минут: кто сделал слишком много запросов с прошлой проверки. Окно — диапазон
     * id в visits после последнего проверенного (по created_at там нет индекса).
     */
    public function checkActivity(): int
    {
        $config = config('monitoring.activity');
        $toId = $this->visitRepository->maxId();
        $afterId = Cache::get(self::LAST_VISIT_KEY);
        Cache::forever(self::LAST_VISIT_KEY, $toId);

        if ($afterId === null || $toId <= $afterId) {
            return 0;
        }

        // Планировщик долго стоял — накопленное окно не «пять минут», сравнивать не с чем.
        $windowStart = $this->visitRepository->firstCreatedAtAfter($afterId);

        if (! $windowStart || $windowStart->lt(now()->subMinutes($config['max_gap_minutes']))) {
            return 0;
        }

        $minutes = max(1, (int) ceil($windowStart->diffInMinutes(now())));
        // Пороги — на 5 минут; пропущенная проверка удлиняет окно, и порог растёт вместе с ним.
        $scale = max(1, $minutes / 5);
        $found = 0;

        foreach ($this->visitRepository->busyUsersBetween($afterId, $toId, (int) ceil($config['user_requests'] * $scale)) as $row) {
            $found++;
            $this->incidentService->report(
                'user_activity_burst',
                IncidentSeverity::MEDIUM,
                'Подозрительно высокая активность пользователя',
                "{$row->total} запросов примерно за {$minutes} мин. Чаще всего: "
                    .$this->describeUrls($afterId, $toId, (int) $row->user_id, null)
                    .'. Возможен парсинг или бот.',
                ['section' => 'Сайт', 'user_id' => (int) $row->user_id],
                'user_activity_burst|'.$row->user_id
            );
        }

        foreach ($this->visitRepository->busyGuestIpsBetween($afterId, $toId, (int) ceil($config['guest_ip_requests'] * $scale)) as $row) {
            $found++;
            $this->incidentService->report(
                'ip_activity_burst',
                IncidentSeverity::MEDIUM,
                'Подозрительно высокая активность с одного IP',
                "{$row->total} запросов без входа примерно за {$minutes} мин. Чаще всего: "
                    .$this->describeUrls($afterId, $toId, null, $row->ip_address)
                    .'. Возможен NAT мобильного оператора, но и парсер.',
                ['section' => 'Сайт', 'ip' => $row->ip_address],
                'ip_activity_burst|'.$row->ip_address
            );
        }

        return $found;
    }

    /**
     * Медленный ответ (вызывает middleware MonitorSlowRequests): тревога, если маршрут
     * регулярно отвечает дольше порога, а не из-за одного тяжёлого запроса.
     */
    public function slowRequest(Request $request, int $milliseconds): void
    {
        $this->incidentService->quietly(fn () => $this->detectSlowRoute($request, $milliseconds));
    }

    private function detectSlowRoute(Request $request, int $milliseconds): void
    {
        $config = config('monitoring.slow_requests');
        $route = $request->route()?->getName() ?? $request->method().' /'.ltrim($request->path(), '/');
        $count = RateLimiter::hit('monitoring:slow:'.$route, $config['window_minutes'] * 60);

        if ($count < $config['count']) {
            return;
        }

        $this->incidentService->report(
            'slow_responses',
            IncidentSeverity::MEDIUM,
            'Сайт отвечает медленно',
            "{$count} ответов дольше {$config['threshold_ms']} мс за {$config['window_minutes']} мин. "
                ."Последний: {$milliseconds} мс, ".$request->method().' '.$request->getPathInfo(),
            ['section' => $route, 'user_id' => $request->user()?->id],
            'slow_responses|'.$route
        );
    }

    /**
     * Раз в 5 минут: открываются ли основные разделы. Сайт, упавший целиком, отсюда
     * не увидеть — для этого внешний сторож (tools/uptime-watcher).
     */
    public function checkSections(): array
    {
        $config = config('monitoring.sections');
        $base = rtrim(config('app.url'), '/');
        $results = [];

        foreach ($config['paths'] as $path => $name) {
            $problem = $this->probe($base.$path, $config['timeout_seconds'], $config['slow_ms']);
            $results[$path] = $problem ?? 'ok';
            $fingerprint = 'section_unavailable|'.$path;
            $failuresKey = 'monitoring:section-failures:'.$path;

            if ($problem === null) {
                Cache::forget($failuresKey);
                $this->incidentService->resolveIfOpen($fingerprint, 'раздел снова открывается');

                continue;
            }

            // Две неудачи подряд: перезапуск при деплое или разовый сбой — не повод для тревоги.
            // Не Cache::increment: database-кэш не создаёт отсутствующий ключ.
            $failures = (int) Cache::get($failuresKey, 0) + 1;
            Cache::put($failuresKey, $failures, now()->addDay());

            if ($failures < 2) {
                continue;
            }

            $slow = str_starts_with($problem, 'Медленно');

            // Тот же отпечаток для «медленно» и «недоступен»: падение после замедления
            // повышает важность открытого инцидента и присылает новое сообщение.
            $this->incidentService->report(
                'section_unavailable',
                $slow ? IncidentSeverity::MEDIUM : IncidentSeverity::HIGH,
                $slow ? "Раздел «{$name}» открывается медленно" : "Раздел «{$name}» недоступен",
                "{$base}{$path}: {$problem}",
                ['section' => $name.' ('.$path.')'],
                $fingerprint
            );
        }

        return $results;
    }

    /**
     * Ошибка JavaScript из браузера (POST /monitoring/client-error). Отдельная ошибка — шум
     * (расширения, обрыв сети), поэтому инцидент — когда одна и та же повторяется.
     */
    public function clientError(array $error, Request $request): void
    {
        $this->incidentService->quietly(fn () => $this->detectRepeatedClientError($error, $request));
    }

    private function detectRepeatedClientError(array $error, Request $request): void
    {
        $haystack = ($error['message'] ?? '').' '.($error['source'] ?? '').' '.($error['stack'] ?? '');

        if (Str::contains($haystack, config('monitoring.client_errors.ignore'))) {
            return;
        }

        $config = config('monitoring.client_errors');
        $source = isset($error['source']) ? strtok($error['source'], '?') : null;
        $place = $source ? $source.':'.($error['line'] ?? '?') : null;
        $key = sha1($error['type'].'|'.$error['message'].'|'.$place);
        $count = RateLimiter::hit('monitoring:client-error:'.$key, $config['window_minutes'] * 60);
        $ips = $this->rememberReporterIp('monitoring:client-error-ips:'.$key, (string) $request->ip(), $config['window_minutes']);

        if ($count < $config['count'] || $ips < $config['min_ips']) {
            return;
        }

        $page = parse_url((string) ($error['url'] ?? ''), PHP_URL_PATH) ?: '/';

        $this->incidentService->report(
            'client_error',
            IncidentSeverity::MEDIUM,
            $this->clientErrorTitle($error['type']),
            mb_strimwidth($error['message'], 0, 300, '…')
                .($place ? "\n{$place}" : '')
                .(filled($error['stack'] ?? null) ? "\n".mb_strimwidth($error['stack'], 0, 600, '…') : '')
                ."\n{$count} раз за {$config['window_minutes']} мин. Браузер: "
                .mb_strimwidth((string) $request->userAgent(), 0, 150, '…'),
            ['section' => 'Страница '.$page, 'user_id' => $request->user()?->id, 'ip' => $request->ip()],
            'client_error|'.$key
        );
    }

    /**
     * Пользователь упёрся в суточный лимит откликов/обращений — признак парсинга номеров.
     */
    public function dailyLimitReached(Request $request, string $kind): void
    {
        $this->incidentService->quietly(fn () => $this->reportDailyLimit($request, $kind));
    }

    private function reportDailyLimit(Request $request, string $kind): void
    {
        $user = $request->user();

        $this->incidentService->report(
            'daily_limit_reached',
            IncidentSeverity::MEDIUM,
            'Пользователь исчерпал дневной лимит '.($kind === 'ads' ? 'обращений к объявлениям' : 'откликов'),
            "Аккаунт #{$user?->id} {$user?->name} исчерпал суточный лимит и пытается дальше. "
                .'Номера раскрываются только так — проверьте, не парсинг ли это.',
            ['section' => $request->method().' /'.ltrim($request->path(), '/'), 'user_id' => $user?->id, 'ip' => $request->ip()],
            'daily_limit_reached|'.$kind.'|'.$user?->id
        );
    }

    /**
     * Сколько разных IP прислали эту ошибку за окно (хранятся хэши, не больше десяти).
     */
    private function rememberReporterIp(string $key, string $ip, int $windowMinutes): int
    {
        $ips = Cache::get($key, []);

        if (! in_array(sha1($ip), $ips, true) && count($ips) < 10) {
            $ips[] = sha1($ip);
            Cache::put($key, $ips, now()->addMinutes($windowMinutes));
        }

        return count($ips);
    }

    private function probe(string $url, int $timeout, int $slowMs): ?string
    {
        try {
            $started = microtime(true);
            $response = Http::timeout($timeout)->withoutRedirecting()->get($url);
            $milliseconds = (int) ((microtime(true) - $started) * 1000);
        } catch (Throwable $exception) {
            return 'нет ответа: '.mb_strimwidth($exception->getMessage(), 0, 200, '…');
        }

        // Редирект (на https, на вход) — раздел отвечает; недоступен — 4xx/5xx и тишина.
        if (! $response->successful() && ! $response->redirect()) {
            return 'HTTP '.$response->status();
        }

        return $milliseconds > $slowMs ? "Медленно: {$milliseconds} мс" : null;
    }

    private function describeUrls(int $afterId, int $toId, ?int $userId, ?string $ip): string
    {
        return $this->visitRepository->topUrlsBetween($afterId, $toId, $userId, $ip)
            ->map(fn ($row) => (parse_url($row->url, PHP_URL_PATH) ?: '/').' ×'.$row->total)
            ->implode(', ');
    }

    private function clientErrorTitle(string $type): string
    {
        return match ($type) {
            'inertia_invalid' => 'Страница не загрузилась (ошибка сервера)',
            'http' => 'Запрос со страницы завершился ошибкой сервера',
            default => 'Ошибка JavaScript на странице',
        };
    }
}
