<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Repositories\IncidentRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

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
            $now = now();
            $incident = $this->incidentRepository->findOpenByFingerprint($fingerprint);

            if ($incident) {
                $this->incidentRepository->registerOccurrence($incident, $now);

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
                'last_notified_at' => $now,
            ]);

            $this->notifier->notifyDetected($incident);

            return $incident;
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
     * Необработанное исключение (ошибка 500, упавшая команда или задача очереди).
     */
    public function reportException(Throwable $exception): void
    {
        // В тестах PHP тоже «консольный», но запрос там настоящий — его и описываем.
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $file = str_replace(base_path().'/', '', $exception->getFile());
        $section = $request
            ? $request->method().' /'.ltrim($request->path(), '/')
            : 'console: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 2));

        $this->report(
            'server_error',
            $this->isDatabaseUnavailable($exception) ? IncidentSeverity::CRITICAL : IncidentSeverity::HIGH,
            'Ошибка на сайте: '.class_basename($exception),
            mb_strimwidth($exception->getMessage(), 0, 500, '…')."\n{$file}:{$exception->getLine()}",
            [
                'section' => $section,
                'user_id' => $this->currentUserId(),
                'ip' => $request?->ip(),
                'extra' => ['exception' => $exception::class, 'url' => $request?->fullUrl()],
            ],
            // Одна и та же ошибка в одном месте — один инцидент, сколько бы раз она ни повторилась.
            'server_error|'.$exception::class.'|'.$file.':'.$exception->getLine()
        );
    }

    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        return $this->incidentRepository->paginateForAdmin($filters);
    }

    public function countOpenBySeverity(): array
    {
        return $this->incidentRepository->countOpenBySeverity();
    }

    public function changeStatus(Incident $incident, IncidentStatus $status, string $changedBy): void
    {
        if ($incident->status === $status) {
            return;
        }

        $this->incidentRepository->update($incident, [
            'status' => $status,
            'status_changed_by' => mb_substr($changedBy, 0, 255),
            'status_changed_at' => now(),
            'resolved_at' => $status === IncidentStatus::RESOLVED ? now() : null,
        ]);

        $this->notifier->notifyStatusChanged($incident);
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

    public function remindUnresolved(): int
    {
        $due = $this->incidentRepository->dueForReminder(now());

        foreach ($due as $incident) {
            $this->notifier->notifyReminder($incident);
            $this->incidentRepository->update($incident, ['last_notified_at' => now()]);
        }

        return $due->count();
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

    private function notifyWithoutDatabase(IncidentSeverity $severity, string $title, ?string $description, string $fingerprint): void
    {
        try {
            if (! Cache::store('file')->add('incident-fallback:'.$fingerprint, true, now()->addMinutes(10))) {
                return;
            }

            $this->notifier->sendText(
                $severity->icon().' <b>'.$severity->label()."</b> (не записано в базу)\n<b>"
                .htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</b>'
                .($description ? "\n📝 ".htmlspecialchars(mb_strimwidth($description, 0, 1000, '…'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '')
            );
        } catch (Throwable) {
            // Здесь сообщать уже некуда.
        }
    }

    private function isDatabaseUnavailable(Throwable $exception): bool
    {
        return $exception instanceof QueryException
            && preg_match('/SQLSTATE\[HY000\] \[(2002|2006|1045|1049)\]|server has gone away|Connection refused/', $exception->getMessage()) === 1;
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
