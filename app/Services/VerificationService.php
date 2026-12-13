<?php

namespace App\Services;

use App\Models\Code;
use App\Repositories\CodeRepository;
use App\Services\Monitoring\SiteMonitor;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Проверка кодов подтверждения из SMS. Регистрация и смена пароля опираются на неё на сервере:
 * раньше код проверял только браузер, и POST /restore_password менял пароль любого номера.
 */
class VerificationService
{
    /** Сколько живёт отправленный код. */
    private const CODE_TTL_MINUTES = 10;

    /** Неверных попыток на один код — дальше нужен новый. */
    private const MAX_ATTEMPTS = 5;

    /** Сколько после проверки кодом можно завершить регистрацию или смену пароля. */
    private const VERIFIED_TTL_MINUTES = 30;

    /** Проверок кода с одного IP в минуту (по всем номерам). */
    private const CHECKS_PER_IP_PER_MINUTE = 20;

    /** SMS на один номер в сутки (по каждому типу: регистрация, смена пароля). */
    private const SMS_PER_RECEIVER_PER_DAY = 5;

    /** SMS на один IP: в час и в сутки. Весь сайт в пиковый день отправлял ~150. */
    private const SMS_PER_IP_PER_HOUR = 10;

    private const SMS_PER_IP_PER_DAY = 20;

    public function __construct(
        private readonly CodeRepository $codeRepository,
        private readonly SiteMonitor $siteMonitor
    ) {}

    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone);
    }

    /**
     * Можно ли отправить ещё одно SMS. Лимиты считают только отправленные SMS — это деньги.
     *
     * @return string|null текст ошибки для пользователя или null, если можно
     */
    public function sendLimitError(string $receiver, string $type, string $ip): ?string
    {
        if ($this->codeRepository->countSentToday($receiver, $type) >= self::SMS_PER_RECEIVER_PER_DAY) {
            return trans('verification.limit');
        }

        $dailyLimit = (int) config('services.smsc.daily_limit');

        // Общий потолок — защита бюджета: перебор по тысячам номеров с разных IP.
        if (RateLimiter::tooManyAttempts($this->siteDailyKey(), $dailyLimit)) {
            $this->siteMonitor->smsDailyLimitReached($dailyLimit);

            return trans('verification.sms_unavailable');
        }

        if (RateLimiter::tooManyAttempts('sms:ip-hour:'.$ip, self::SMS_PER_IP_PER_HOUR)
            || RateLimiter::tooManyAttempts($this->ipDailyKey($ip), self::SMS_PER_IP_PER_DAY)) {
            $this->siteMonitor->smsIpLimitReached($ip);

            return trans('verification.limit');
        }

        return null;
    }

    public function recordSent(string $ip): void
    {
        RateLimiter::hit('sms:ip-hour:'.$ip, 3600);
        RateLimiter::hit($this->ipDailyKey($ip), 86400);
        RateLimiter::hit($this->siteDailyKey(), 86400);
    }

    /**
     * @return string|null текст ошибки для пользователя или null, если код подошёл
     */
    public function verify(string $receiver, string $type, string $code, string $ip): ?string
    {
        if (RateLimiter::tooManyAttempts('verify-code:'.$ip, self::CHECKS_PER_IP_PER_MINUTE)) {
            $this->siteMonitor->verificationThrottled($ip);

            return trans('verification.too_many_attempts');
        }

        RateLimiter::hit('verify-code:'.$ip, 60);
        $code = trim($code);
        $active = $this->codeRepository->latestActive($receiver, $type);

        if (! $active) {
            return $this->codeRepository->wasIssuedToday($receiver, $type, $code)
                ? trans('verification.code_expired')
                : trans('verification.error');
        }

        if ($active->created_at->lt(now()->subMinutes(self::CODE_TTL_MINUTES))) {
            return trans('verification.code_expired');
        }

        if (! $this->codeRepository->takeAttempt($active, self::MAX_ATTEMPTS)) {
            return trans('verification.too_many_attempts');
        }

        if (! hash_equals((string) $active->code, $code)) {
            if ($active->attempts >= self::MAX_ATTEMPTS) {
                $this->siteMonitor->verificationCodeExhausted($receiver, $type, $ip);

                return trans('verification.too_many_attempts');
            }

            return trans('verification.error');
        }

        $this->codeRepository->markVerified($active);

        return null;
    }

    /**
     * Подтверждён ли номер этим кодом недавно. Ничего не гасит — см. consume().
     */
    public function isVerified(string $receiver, string $type, mixed $code): bool
    {
        return is_string($code) && $code !== '' && $this->findVerified($receiver, $type, $code) !== null;
    }

    /**
     * Использовать подтверждение: второй раз тот же код не сработает.
     */
    public function consume(string $receiver, string $type, mixed $code): bool
    {
        $verified = is_string($code) && $code !== '' ? $this->findVerified($receiver, $type, $code) : null;

        if (! $verified) {
            return false;
        }

        $this->codeRepository->delete($verified);

        return true;
    }

    private function siteDailyKey(): string
    {
        return 'sms:site-day:'.now()->toDateString();
    }

    private function ipDailyKey(string $ip): string
    {
        return 'sms:ip-day:'.$ip.':'.now()->toDateString();
    }

    private function findVerified(string $receiver, string $type, string $code): ?Code
    {
        return $this->codeRepository->findVerified(
            $receiver,
            $type,
            trim($code),
            now()->subMinutes(self::VERIFIED_TTL_MINUTES)
        );
    }
}
