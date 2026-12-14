<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentSeverity;
use App\Models\FeedbackApplication;
use App\Models\User;
use App\Repositories\FeedbackApplicationRepository;
use App\Repositories\PlacementSurveyRepository;
use App\Repositories\UserRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Детекторы бота обнаружения ошибок. Счётчики «N событий за окно» держим в RateLimiter
 * (кэш), а не в отдельной таблице: нужен только факт превышения порога. Пороги — в
 * config/monitoring.php. Ничего не блокирует — только сообщает через IncidentService.
 */
class SiteMonitor
{
    public function __construct(
        private IncidentService $incidentService,
        private UserRepository $userRepository,
        private FeedbackApplicationRepository $feedbackApplicationRepository,
        private PlacementSurveyRepository $placementSurveyRepository
    ) {}

    /**
     * Вызовы из запросов пользователей: любая ошибка детектора глушится (IncidentService::quietly).
     */
    public function loginFailed(Request $request, mixed $phone): void
    {
        // phone[]=… проходит в Auth::attempt как whereIn — здесь такое просто не считаем по номеру.
        $this->incidentService->quietly(fn () => $this->detectFailedLogin($request, is_string($phone) ? $phone : null));
    }

    public function registrationFailed(): void
    {
        $this->incidentService->quietly(fn () => $this->detectFailedRegistration());
    }

    public function registrationError(Request $request, Throwable $exception): void
    {
        $this->incidentService->quietly(fn () => $this->detectRegistrationError($request, $exception));
    }

    public function registered(User $user, Request $request): void
    {
        $this->incidentService->quietly(fn () => $this->detectMassRegistration($user, $request));
    }

    public function applicationSubmitted(FeedbackApplication $application): void
    {
        $this->incidentService->quietly(fn () => $this->detectDuplicateApplication($application));
    }

    public function applicationNotDelivered(FeedbackApplication $application, string $reason): void
    {
        $this->incidentService->quietly(fn () => $this->reportUndeliveredApplication($application, $reason));
    }

    public function surveySubmitted(): void
    {
        $this->incidentService->quietly(
            fn () => $this->incidentService->resolveIfOpen('no_new_placement_surveys', 'появился новый ответ')
        );
    }

    /**
     * Пять неверных кодов подряд для одного номера: код сгорел. Бывает и у человека, который
     * ошибся, но чаще — подбор кода, чтобы зарегистрировать чужой номер или сменить пароль.
     */
    public function verificationCodeExhausted(string $receiver, string $type, string $ip): void
    {
        $this->incidentService->quietly(fn () => $this->incidentService->report(
            'sms_code_bruteforce',
            IncidentSeverity::MEDIUM,
            'Подбор кода подтверждения',
            'Код для номера '.$this->maskPhone($receiver).' ('.($type === 'forgot' ? 'смена пароля' : 'регистрация')
                .') сгорел после 5 неверных попыток.',
            ['section' => 'POST /api/verify-code', 'ip' => $ip, 'user_id' => $this->userRepository->findIdByPhone($receiver)],
            'sms_code_bruteforce|'.sha1($type.'|'.$receiver)
        ));
    }

    /**
     * С одного IP слишком много проверок кода в минуту — перебор по многим номерам.
     */
    public function verificationThrottled(string $ip): void
    {
        $this->incidentService->quietly(fn () => $this->incidentService->report(
            'sms_code_bruteforce_ip',
            IncidentSeverity::HIGH,
            'Перебор кодов подтверждения с одного IP',
            'Больше 20 проверок кода в минуту — запросы отклоняются.',
            ['section' => 'POST /api/verify-code', 'ip' => $ip],
            'sms_code_bruteforce_ip|'.$ip
        ));
    }

    /**
     * Сайт отправил суточный максимум SMS — дальше коды не уходят никому.
     */
    public function smsDailyLimitReached(int $limit): void
    {
        $this->incidentService->quietly(fn () => $this->incidentService->report(
            'sms_daily_limit',
            IncidentSeverity::CRITICAL,
            'Исчерпан суточный лимит SMS',
            "Отправлено {$limit} SMS за сутки — новые коды не уходят, регистрация и смена пароля стоят. "
                .'Обычно это массовая отправка на чужие номера; если нагрузка настоящая — поднимите SMS_DAILY_LIMIT.',
            ['section' => 'POST /api/send-verification-code'],
            'sms_daily_limit|'.now()->toDateString()
        ));
    }

    /**
     * С одного IP запрашивают SMS на много номеров — массовая рассылка за наш счёт.
     */
    public function smsIpLimitReached(string $ip): void
    {
        $this->incidentService->quietly(fn () => $this->incidentService->report(
            'sms_ip_limit',
            IncidentSeverity::HIGH,
            'Массовые запросы SMS с одного IP',
            'IP упёрся в лимит SMS (10 в час или 20 в сутки) — новые запросы отклоняются.',
            ['section' => 'POST /api/send-verification-code', 'ip' => $ip],
            'sms_ip_limit|'.$ip
        ));
    }

    /**
     * Ночная простановка точек (app:announcement-addresses:geocode) упёрлась в отказ геокодера.
     * Ключ тот же, что у выбора адреса в форме вакансии, поэтому это и сигнал, что работодатели
     * сейчас могут не суметь разместить вакансию.
     */
    public function geocoderUnavailable(): void
    {
        $this->incidentService->quietly(fn () => $this->incidentService->report(
            'geocoder_unavailable',
            IncidentSeverity::MEDIUM,
            'Геокодер Яндекса не отвечает',
            'Ночная простановка точек на карте остановилась: геокодер отказал (лимит запросов, ключ или сеть, '
                .'подробности в laravel.log — «Yandex geocode failed»). Тот же ключ у выбора адреса в форме '
                .'вакансии — проверьте, что работодатель может отметить адрес.',
            ['section' => 'console: app:announcement-addresses:geocode'],
            'geocoder_unavailable'
        ));
    }

    public function geocoderAnswered(): void
    {
        $this->incidentService->quietly(
            fn () => $this->incidentService->resolveIfOpen('geocoder_unavailable', 'геокодер снова отвечает')
        );
    }

    private function detectFailedLogin(Request $request, ?string $phone): void
    {
        $config = config('monitoring.failed_logins');
        $window = $config['window_minutes'];
        $ip = (string) $request->ip();

        $ipAttempts = $this->hit('monitoring:login-failed:ip:'.$ip, $window);

        if ($ipAttempts >= $config['per_ip']) {
            $this->incidentService->report(
                'failed_logins_ip',
                IncidentSeverity::HIGH,
                'Много неудачных входов с одного IP',
                "{$ipAttempts} неудачных попыток входа за {$window} мин. с одного IP — возможен подбор паролей.",
                ['section' => 'POST /login', 'ip' => $ip],
                'failed_logins_ip|'.$ip
            );
        }

        if (blank($phone)) {
            return;
        }

        // Только существующие аккаунты: перебор случайных номеров иначе давал бы по инциденту
        // на номер, а его и так видно по счётчику на IP выше.
        $userId = $this->userRepository->findIdByPhone($phone);

        if (! $userId) {
            return;
        }

        $phoneAttempts = $this->hit('monitoring:login-failed:account:'.$userId, $window);

        if ($phoneAttempts >= $config['per_phone']) {
            $this->incidentService->report(
                'failed_logins_account',
                IncidentSeverity::MEDIUM,
                'Многократные неудачные входы в один аккаунт',
                "{$phoneAttempts} неудачных попыток входа за {$window} мин. для номера ".$this->maskPhone($phone).'.',
                ['section' => 'POST /login', 'ip' => $ip, 'user_id' => $userId],
                'failed_logins_account|'.$userId
            );
        }
    }

    private function detectFailedRegistration(): void
    {
        $config = config('monitoring.failed_registrations');
        $window = $config['window_minutes'];
        $failures = $this->hit('monitoring:registration-failed', $window);

        if ($failures >= $config['limit']) {
            $this->incidentService->report(
                'failed_registrations_spike',
                IncidentSeverity::MEDIUM,
                'Резкий рост неудачных регистраций',
                "{$failures} неудачных попыток регистрации за {$window} мин. по сайту — проверьте форму и SMS-коды.",
                ['section' => 'POST /register'],
                'failed_registrations_spike'
            );
        }
    }

    private function detectRegistrationError(Request $request, Throwable $exception): void
    {
        $this->detectFailedRegistration();

        $this->incidentService->report(
            'registration_error',
            IncidentSeverity::HIGH,
            'Ошибка регистрации',
            class_basename($exception).': '.$this->incidentService->describeException($exception),
            ['section' => 'POST /register', 'ip' => $request->ip()],
            'registration_error|'.$exception::class.'|'.$exception->getLine()
        );
    }

    private function detectMassRegistration(User $user, Request $request): void
    {
        $ip = (string) $request->ip();

        if ($ip === '') {
            return;
        }

        $config = config('monitoring.registrations_per_ip');
        $accounts = $this->userRepository->getRegisteredFromIpSince($ip, now()->subMinutes($config['window_minutes']));

        if ($accounts->count() < $config['limit']) {
            return;
        }

        $this->incidentService->report(
            'mass_registration_ip',
            IncidentSeverity::HIGH,
            'Массовая регистрация аккаунтов с одного IP',
            $accounts->count()." аккаунтов за {$config['window_minutes']} мин.: "
                .$accounts->take(10)->map(fn (User $account) => "#{$account->id} {$account->name}")->implode(', ')
                .'. Возможен NAT мобильного оператора — проверьте аккаунты в админке.',
            ['section' => 'POST /register', 'ip' => $ip, 'user_id' => $user->id, 'extra' => ['user_ids' => $accounts->pluck('id')->all()]],
            'mass_registration_ip|'.$ip
        );
    }

    private function detectDuplicateApplication(FeedbackApplication $application): void
    {
        $since = now()->subMinutes(config('monitoring.duplicate_application_minutes'));

        if ($this->feedbackApplicationRepository->hasDuplicateSince($application, $since)) {
            $this->incidentService->report(
                'application_duplicate',
                IncidentSeverity::LOW,
                'Дублирование заявок на курсы',
                "Повторная одинаковая заявка #{$application->id} (тот же телефон и курсы) — возможна двойная отправка формы.",
                ['section' => 'POST /feedback-applications', 'extra' => ['application_id' => $application->id]],
                'application_duplicate|'.now()->toDateString()
            );
        }

        // Заявки снова идут — тревога «нет заявок» больше не актуальна.
        $this->incidentService->resolveIfOpen('no_new_feedback_applications', 'появилась новая заявка');
    }

    private function reportUndeliveredApplication(FeedbackApplication $application, string $reason): void
    {
        $this->incidentService->report(
            'application_not_delivered',
            IncidentSeverity::HIGH,
            'Заявка на курсы не отправлена в Telegram',
            "Заявка #{$application->id} сохранена на сайте (админка → «Заявки»), но в чат заявок не ушла: {$reason}",
            ['section' => 'POST /feedback-applications', 'extra' => ['application_id' => $application->id]],
            'application_not_delivered|'.$reason
        );
    }

    /**
     * Ежедневно: неделя без заявок на курсы или без ответов опроса «Нашли работу?».
     */
    public function checkApplicationFlow(): void
    {
        $days = config('monitoring.no_new_applications_days');
        $threshold = now()->subDays($days);

        $flows = [
            'no_new_feedback_applications' => [
                'title' => 'Нет новых заявок на курсы',
                'latest' => $this->feedbackApplicationRepository->latestCreatedAt(),
                'section' => 'Баннер «Оставить заявку»',
            ],
            'no_new_placement_surveys' => [
                'title' => 'Нет новых ответов опроса «Нашли работу?»',
                'latest' => $this->placementSurveyRepository->latestCreatedAt(),
                'section' => 'Баннер опроса «Нашли работу?»',
            ],
        ];

        foreach ($flows as $fingerprint => $flow) {
            if ($flow['latest'] && $flow['latest']->greaterThanOrEqualTo($threshold)) {
                $this->incidentService->resolveIfOpen($fingerprint, 'новые заявки появились');

                continue;
            }

            $last = $flow['latest']?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? 'ни одной';

            $this->incidentService->report(
                $fingerprint,
                IncidentSeverity::MEDIUM,
                $flow['title'],
                "Больше {$days} дней без новых записей (последняя: {$last}). Проверьте, виден ли баннер и работает ли форма.",
                ['section' => $flow['section']],
                $fingerprint
            );
        }
    }

    private function hit(string $key, int $windowMinutes): int
    {
        return RateLimiter::hit($key, $windowMinutes * 60);
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return strlen($digits) > 4 ? str_repeat('•', strlen($digits) - 4).substr($digits, -4) : '••••';
    }
}
