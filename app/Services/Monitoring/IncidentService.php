<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Repositories\IncidentRepository;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Ядро бота обнаружения ошибок: заводит инциденты, склеивает повторы, меняет статусы,
 * напоминает о нерешённых и собирает недельную сводку. Детекторы — в SiteMonitor.
 */
class IncidentService
{
    private static bool $reporting = false;

    public function __construct(
        private IncidentRepository $incidentRepository,
        private IncidentNotifier $notifier
    ) {}

    /**
     * Сообщить о проблеме. Пока инцидент с тем же отпечатком не устранён, повторы только
     * увеличивают счётчик — без новых сообщений (о них напомнит remindUnresolved()).
     * Никогда не бросает исключений: мониторинг не должен ломать запрос.
     *
     * @param  array{section?: ?string, user_id?: ?int, ip?: ?string, extra?: array}  $context
     */
    public function report(
        string $type,
        IncidentSeverity $severity,
        string $title,
        ?string $description = null,
        array $context = [],
        ?string $fingerprint = null
    ): ?Incident {
        if (self::$reporting) {
            return null;
        }

        self::$reporting = true;
        $fingerprint = sha1($fingerprint ?? $type.'|'.$title.'|'.($context['section'] ?? ''));

        try {
            // Одна и та же ошибка в параллельных запросах (сломанный деплой на популярной странице)
            // иначе создала бы несколько инцидентов и несколько тревог: «найти или создать» — под замком.
            return Cache::lock('monitoring:incident:'.$fingerprint, 10)->block(
                config('monitoring.lock_wait_seconds'),
                fn () => $this->recordIncident($type, $severity, $title, $description, $context, $fingerprint)
            );
        } catch (LockTimeoutException) {
            Log::warning('Incident lock timed out, occurrence skipped.', ['type' => $type]);

            return null;
        } catch (Throwable $exception) {
            // Базы нет (или сломалась запись) — всё равно сообщаем, но не чаще раза в 10 минут
            // на одну проблему: файловый кэш живёт и без базы.
            Log::error('Failed to record incident.', ['type' => $type, 'exception' => $exception::class]);
            $this->notifyWithoutDatabase($severity, $title, $description, $fingerprint);

            return null;
        } finally {
            self::$reporting = false;
        }
    }

    /**
     * Найти открытый инцидент с этим отпечатком или завести новый. Вызывается под замком.
     */
    private function recordIncident(
        string $type,
        IncidentSeverity $severity,
        string $title,
        ?string $description,
        array $context,
        string $fingerprint
    ): Incident {
        $now = now();
        $incident = $this->incidentRepository->findOpenByFingerprint($fingerprint);

        if ($incident) {
            $this->incidentRepository->registerOccurrence($incident, $now);

            // Раздел сначала тормозил (средняя), потом упал (высокая) — это уже другая тревога.
            if ($severity->rank() > $incident->severity->rank()) {
                $this->escalate($incident, $severity, $title, $description);
            }

            return $incident;
        }

        $incident = $this->incidentRepository->create([
            'type' => $type,
            'severity' => $severity,
            'status' => IncidentStatus::DETECTED,
            'fingerprint' => $fingerprint,
            'title' => mb_substr($title, 0, 255),
            'description' => $description,
            'section' => isset($context['section']) ? mb_substr($context['section'], 0, 255) : null,
            'user_id' => $context['user_id'] ?? null,
            'ip' => $context['ip'] ?? null,
            'context' => $context['extra'] ?? null,
            'occurrences' => 1,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        $this->announce($incident);

        return $incident;
    }

    /**
     * Необработанное исключение (ошибка 500, упавшая команда или задача очереди).
     */
    public function reportException(Throwable $exception): void
    {
        // В тестах PHP тоже «консольный», но запрос там настоящий — его и описываем.
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $place = $this->placeInOurCode($exception);
        $section = $request
            ? $request->method().' /'.ltrim($request->path(), '/')
            : 'console: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 2));
        $databaseDown = $this->isDatabaseUnavailable($exception);

        $this->report(
            'server_error',
            $databaseDown ? IncidentSeverity::CRITICAL : IncidentSeverity::HIGH,
            $databaseDown ? 'База данных недоступна' : 'Ошибка на сайте: '.class_basename($exception),
            $this->describeException($exception)."\n{$place}",
            [
                'section' => $section,
                'user_id' => $this->currentUserId(),
                'ip' => $request?->ip(),
                'extra' => ['exception' => $exception::class, 'url' => $request?->fullUrl()],
            ],
            // Одна и та же ошибка в одном месте — один инцидент, сколько бы раз она ни повторилась.
            // Место — в нашем коде: SQL-ошибки все бросаются из одной строки Laravel и иначе
            // склеились бы в один инцидент. Недоступная база — одна проблема, откуда бы ни упало.
            $databaseDown ? 'server_error|database_unavailable' : 'server_error|'.$exception::class.'|'.$place
        );
    }

    /**
     * Текст ошибки для Telegram и админки. У SQL-ошибки — код и запрос без значений:
     * в обычном сообщении Laravel подставляет данные (телефон, email, хэш пароля).
     */
    public function describeException(Throwable $exception): string
    {
        if ($exception instanceof QueryException) {
            $driverMessage = $exception->getPrevious()?->getMessage() ?? $exception->getMessage();
            // Значения попадают и в текст драйвера: «Duplicate entry '7701…'», «Incorrect integer value: 'abc'».
            $driverMessage = preg_replace("/(entry|value:?) '[^']*'/i", "\$1 '?'", $driverMessage);
            $driverMessage = preg_replace('/ \(Connection: .*$/s', '', $driverMessage);

            return mb_strimwidth($driverMessage, 0, 300, '…')."\nSQL: ".mb_strimwidth($exception->getSql(), 0, 300, '…');
        }

        return mb_strimwidth($exception->getMessage(), 0, 500, '…');
    }

    /**
     * Детекторы вызываются посреди запросов пользователей: любая их ошибка (база, кэш)
     * пишется в лог, а запрос идёт дальше — мониторинг только сообщает, никогда не мешает.
     */
    public function quietly(Closure $detector): void
    {
        try {
            $detector();
        } catch (Throwable $exception) {
            Log::error('Monitoring detector failed.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
        }
    }

    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        return $this->incidentRepository->paginateForAdmin($filters);
    }

    public function countOpenBySeverity(): array
    {
        return $this->incidentRepository->countOpenBySeverity();
    }

    /**
     * Статус идёт только вперёд: обнаружена → в работе → устранена. Кнопки под старыми
     * сообщениями в Telegram остаются, и без этого «В работу» открывало бы устранённое заново.
     */
    public function changeStatus(Incident $incident, IncidentStatus $status, string $changedBy): bool
    {
        if ($incident->status === $status || $incident->status === IncidentStatus::RESOLVED || $status === IncidentStatus::DETECTED) {
            return false;
        }

        $this->incidentRepository->update($incident, [
            'status' => $status,
            'status_changed_by' => mb_substr($changedBy, 0, 255),
            'status_changed_at' => now(),
            'resolved_at' => $status === IncidentStatus::RESOLVED ? now() : null,
        ]);

        $this->notifier->notifyStatusChanged($incident);

        return true;
    }

    /**
     * Проблема ушла сама (например, снова пошли заявки) — закрываем инцидент от имени системы.
     */
    public function resolveIfOpen(string $fingerprint, string $reason): void
    {
        $incident = $this->incidentRepository->findOpenByFingerprint(sha1($fingerprint));

        if ($incident) {
            $this->changeStatus($incident, IncidentStatus::RESOLVED, 'автоматически: '.$reason);
        }
    }

    /**
     * Напоминания о нерешённом и повторная отправка того, что Telegram не принял.
     */
    public function remindUnresolved(): int
    {
        if (! $this->notifier->isConfigured()) {
            return 0;
        }

        $due = $this->incidentRepository->dueForReminder(now());

        // Много сразу (например, после настройки чата или долгого сбоя Telegram) — одним сообщением.
        if ($due->count() > config('monitoring.flood.per_type')) {
            $lines = ['⏰ <b>Не решено: '.$due->count().'</b>'];

            foreach ($due->sortBy(fn (Incident $incident) => -$incident->severity->rank())->take(15) as $incident) {
                $lines[] = $incident->severity->icon().' #'.$incident->id.' '.$this->escape($incident->title);
            }

            $lines[] = 'Полный список — в админке «Инциденты».';

            if ($this->notifier->sendText(implode("\n", $lines))) {
                $this->incidentRepository->markNotified($due->pluck('id')->all(), now());
            }

            return $due->count();
        }

        $sent = 0;

        foreach ($due as $incident) {
            $delivered = $incident->last_notified_at === null
                ? $this->notifier->notifyDetected($incident)
                : $this->notifier->notifyReminder($incident);

            if ($delivered) {
                $this->incidentRepository->update($incident, ['last_notified_at' => now()]);
                $sent++;
            }
        }

        return $sent;
    }

    public function sendWeeklyDigest(): void
    {
        $to = now();
        $from = $to->copy()->subWeek();
        $detected = $this->incidentRepository->detectedBetween($from, $to);
        $resolved = $this->incidentRepository->resolvedBetween($from, $to);
        $open = $this->incidentRepository->getOpen();
        $tz = config('app.timezone');

        $lines = [
            '📊 <b>Сводка за неделю</b> ('.$from->timezone($tz)->format('d.m').' — '.$to->timezone($tz)->format('d.m.Y').')',
            '',
            'Выявлено: <b>'.$detected->count().'</b>',
        ];

        foreach (IncidentSeverity::cases() as $severity) {
            $count = $detected->where('severity', $severity)->count();

            if ($count > 0) {
                $lines[] = '   '.$severity->icon().' '.$severity->label().': '.$count;
            }
        }

        $lines[] = 'Устранено: <b>'.$resolved->count().'</b>';
        $lines[] = 'Не решено сейчас: <b>'.$open->count().'</b>';

        foreach ($open->take(10) as $incident) {
            $lines[] = '   '.$incident->severity->icon().' #'.$incident->id.' '
                .htmlspecialchars($incident->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                .' — '.mb_strtolower($incident->status->label())
                .', с '.$incident->first_seen_at->timezone($tz)->format('d.m');
        }

        if ($open->count() > 10) {
            $lines[] = '   … и ещё '.($open->count() - 10).' — список в админке «Инциденты».';
        }

        $this->notifier->sendText(implode("\n", $lines));
    }

    /**
     * Первое сообщение о новом инциденте. Поток однотипных (перебор номеров, сочинённые
     * ошибки браузера) — одна сводка, а не сотня сообщений: Telegram ограничивает группу
     * ~20 сообщениями в минуту, и настоящая тревога потерялась бы в этом потоке.
     */
    private function announce(Incident $incident): void
    {
        $config = config('monitoring.flood');
        $key = 'monitoring:alerts:'.$incident->type;

        if (RateLimiter::tooManyAttempts($key, $config['per_type'])) {
            // Считаем уведомлённым: в сводку попал, напоминание придёт по обычному графику.
            $this->incidentRepository->update($incident, ['last_notified_at' => now()]);

            if (Cache::add('monitoring:alerts-flood:'.$incident->type, true, now()->addMinutes($config['window_minutes']))) {
                $this->deliver(fn () => $this->notifier->sendText(
                    '⚠️ <b>Много однотипных инцидентов</b>: «'.$this->escape($incident->title).'» и похожие. '
                    ."Следующие {$config['window_minutes']} мин. такие не присылаю — список в админке «Инциденты»."
                ));
            }

            return;
        }

        RateLimiter::hit($key, $config['window_minutes'] * 60);

        // Не дошло — last_notified_at остаётся пустым, и remindUnresolved() отправит заново.
        $this->deliver(function () use ($incident) {
            if ($this->notifier->notifyDetected($incident)) {
                $this->incidentRepository->update($incident, ['last_notified_at' => now()]);
            }
        });
    }

    private function escalate(Incident $incident, IncidentSeverity $severity, string $title, ?string $description): void
    {
        $this->incidentRepository->update($incident, [
            'severity' => $severity,
            'title' => mb_substr($title, 0, 255),
            'description' => $description,
        ]);

        $this->deliver(function () use ($incident) {
            if ($this->notifier->notifyEscalated($incident)) {
                $this->incidentRepository->update($incident, ['last_notified_at' => now()]);
            }
        });
    }

    /**
     * Отправка в Telegram. В веб-запросе — после того, как ответ ушёл пользователю: Telegram
     * может отвечать до 30 с, и пользователь ждал бы его. always — и после ответа 500, ради
     * которого тревога чаще всего и отправляется. В консоли отложенное не выполняется — сразу.
     */
    private function deliver(Closure $send): void
    {
        $safely = function () use ($send) {
            try {
                $send();
            } catch (Throwable $exception) {
                Log::error('Failed to deliver monitoring alert.', ['exception' => $exception::class]);
            }
        };

        if (app()->runningInConsole()) {
            $safely();

            return;
        }

        defer($safely, always: true);
    }

    /**
     * Первая строка стека вне vendor/ — место в нашем коде, откуда пришла ошибка.
     */
    private function placeInOurCode(Throwable $exception): string
    {
        $vendor = base_path('vendor').DIRECTORY_SEPARATOR;
        $frames = array_merge([['file' => $exception->getFile(), 'line' => $exception->getLine()]], $exception->getTrace());

        foreach ($frames as $frame) {
            if (isset($frame['file']) && ! str_starts_with($frame['file'], $vendor)) {
                return str_replace(base_path().'/', '', $frame['file']).':'.($frame['line'] ?? '?');
            }
        }

        return str_replace(base_path().'/', '', $exception->getFile()).':'.$exception->getLine();
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function notifyWithoutDatabase(IncidentSeverity $severity, string $title, ?string $description, string $fingerprint): void
    {
        try {
            if (! Cache::store('file')->add('incident-fallback:'.$fingerprint, true, now()->addMinutes(10))) {
                return;
            }

            $this->deliver(fn () => $this->notifier->sendText(
                $severity->icon().' <b>'.$severity->label()."</b> (не записано в базу)\n<b>"
                .htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</b>'
                .($description ? "\n📝 ".htmlspecialchars(mb_strimwidth($description, 0, 1000, '…'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '')
            ));
        } catch (Throwable) {
            // Здесь сообщать уже некуда.
        }
    }

    private function isDatabaseUnavailable(Throwable $exception): bool
    {
        return $exception instanceof QueryException
            && preg_match('/SQLSTATE\[HY000\] \[(2002|2006|2013|1040|1045|1049)\]|server has gone away|Connection refused/', $exception->getMessage()) === 1;
    }

    private function currentUserId(): ?int
    {
        try {
            return Auth::id();
        } catch (Throwable) {
            return null;
        }
    }
}
