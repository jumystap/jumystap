<?php

namespace App\Services\Monitoring;

use App\Enums\IncidentSeverity;
use App\Enums\Roles;
use App\Models\User;
use App\Repositories\AdminActionRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Журнал действий в админке и подозрительная активность админов: подбор пароля к админке,
 * вход с нового IP, массовые удаления и выгрузки, смена чужого пароля, работа ночью.
 */
class AdminMonitor
{
    private const MASKED_KEYS = ['password', 'password_confirmation', 'current_password', 'token'];

    private const DROPPED_KEYS = ['_token', '_method'];

    public function __construct(
        private IncidentService $incidentService,
        private AdminActionRepository $adminActionRepository
    ) {}

    /**
     * Действие в админке (вызывает middleware AuditAdminActions). Сбой журнала не ломает запрос.
     */
    public function record(Request $request, int $status): void
    {
        $user = $request->user();

        if (! $user) {
            return;
        }

        $action = $request->route()?->getName() ?? $request->method().' '.$request->path();

        if (! $this->store($request, $user->id, $action, $status)) {
            return;
        }

        if ($request->isMethodSafe()) {
            $this->detectMassExport($request, $user, $action);

            return;
        }

        $this->detectMassDestruction($request, $user, $action);
        $this->detectPasswordChange($request, $user, $action);
        $this->detectNightActivity($request, $user, $action);
    }

    public function loginSucceeded(Request $request, User $user): void
    {
        if (! $user->hasRole(Roles::ADMIN) && ! $user->hasRole(Roles::MODERATOR)) {
            return;
        }

        $ip = (string) $request->ip();
        $since = now()->subDays(config('monitoring.admin.new_ip_days'));
        // Без истории (первый вход после включения журнала) сравнивать не с чем.
        $isNewIp = $this->adminActionRepository->existsForUser($user->id)
            && ! $this->adminActionRepository->userHasIpSince($user->id, $ip, $since);

        $this->store($request, $user->id, 'admin.login', 200);

        if ($isNewIp) {
            $this->incidentService->report(
                'admin_new_ip',
                IncidentSeverity::LOW,
                'Вход в админку с нового IP',
                "{$this->who($user)} вошёл с IP, которого не было ".config('monitoring.admin.new_ip_days')
                    .' дней. Если это не он — смените пароль и заблокируйте доступ.',
                ['section' => 'POST /admin/login', 'user_id' => $user->id, 'ip' => $ip],
                'admin_new_ip|'.$user->id.'|'.$ip
            );
        }
    }

    public function loginFailed(Request $request): void
    {
        $this->store($request, null, 'admin.login.failed', 422);

        $ip = (string) $request->ip();
        $window = config('monitoring.admin.failed_logins_window_minutes');
        $attempts = RateLimiter::hit('monitoring:admin-login-failed:'.$ip, $window * 60);

        if ($attempts >= config('monitoring.admin.failed_logins')) {
            $this->incidentService->report(
                'admin_failed_logins',
                IncidentSeverity::HIGH,
                'Подбор пароля к админке',
                "{$attempts} неудачных входов в админку за {$window} мин. с одного IP (последний логин: "
                    .mb_strimwidth((string) $request->input('email'), 0, 100, '…').').',
                ['section' => 'POST /admin/login', 'ip' => $ip],
                'admin_failed_logins|'.$ip
            );
        }
    }

    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        // Даты из формы — целые дни включительно.
        $filters['start_date'] = isset($filters['start_date']) ? Carbon::parse($filters['start_date'])->startOfDay() : null;
        $filters['end_date'] = isset($filters['end_date']) ? Carbon::parse($filters['end_date'])->endOfDay() : null;

        return $this->adminActionRepository->paginateForAdmin($filters);
    }

    /**
     * Сбой записи в журнал не должен ломать вход или действие админа.
     */
    private function store(Request $request, ?int $userId, string $action, int $status): bool
    {
        try {
            $this->adminActionRepository->create([
                'user_id' => $userId,
                'action' => mb_substr($action, 0, 128),
                'method' => $request->method(),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'input' => $this->sanitize($request->all()) ?: null,
                'status' => $status,
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to record admin action.', ['action' => $action, 'exception' => $exception::class]);

            return false;
        }

        return true;
    }

    private function detectMassDestruction(Request $request, User $user, string $action): void
    {
        $config = config('monitoring.admin');
        $count = $this->adminActionRepository->countDestructiveSince($user->id, now()->subMinutes($config['window_minutes']));

        if ($count < $config['destructive_actions']) {
            return;
        }

        $this->incidentService->report(
            'admin_mass_actions',
            IncidentSeverity::HIGH,
            'Массовые удаления в админке',
            "{$this->who($user)}: {$count} удалений/отклонений/массовых действий за {$config['window_minutes']} мин. "
                ."(последнее: {$action}). Проверьте журнал действий.",
            ['section' => 'Админка', 'user_id' => $user->id, 'ip' => $request->ip()],
            'admin_mass_actions|'.$user->id
        );
    }

    private function detectMassExport(Request $request, User $user, string $action): void
    {
        if (! str_ends_with($action, '.export')) {
            return;
        }

        $count = $this->adminActionRepository->countActionSince($user->id, $action, now()->subHour());

        if ($count < config('monitoring.admin.exports_per_hour')) {
            return;
        }

        $this->incidentService->report(
            'admin_mass_export',
            IncidentSeverity::MEDIUM,
            'Частые выгрузки данных из админки',
            "{$this->who($user)}: {$count} выгрузок ({$action}) за час.",
            ['section' => 'Админка', 'user_id' => $user->id, 'ip' => $request->ip()],
            'admin_mass_export|'.$user->id
        );
    }

    /**
     * Админ задал пароль чужому аккаунту — так можно войти под пользователем.
     */
    private function detectPasswordChange(Request $request, User $user, string $action): void
    {
        $target = $request->route('user');

        if ($action !== 'admin.users.update' || $request->isNotFilled('password') || ! $target instanceof User || $target->id === $user->id) {
            return;
        }

        $this->incidentService->report(
            'admin_password_changed',
            IncidentSeverity::LOW,
            'Админ сменил пароль пользователю',
            "{$this->who($user)} задал новый пароль аккаунту #{$target->id} {$target->name}.",
            ['section' => 'Админка → Пользователи', 'user_id' => $user->id, 'ip' => $request->ip(), 'extra' => ['target_user_id' => $target->id]],
            'admin_password_changed|'.$target->id.'|'.now()->toDateString()
        );
    }

    private function detectNightActivity(Request $request, User $user, string $action): void
    {
        [$from, $to] = config('monitoring.admin.night_hours');
        $now = now()->timezone(config('app.timezone'));

        if ($now->hour < $from || $now->hour >= $to) {
            return;
        }

        $this->incidentService->report(
            'admin_night_activity',
            IncidentSeverity::LOW,
            'Действия в админке ночью',
            "{$this->who($user)} вносит изменения в {$now->format('H:i')} (первое: {$action}).",
            ['section' => 'Админка', 'user_id' => $user->id, 'ip' => $request->ip()],
            'admin_night_activity|'.$user->id.'|'.$now->toDateString()
        );
    }

    /**
     * Ввод для журнала: пароли и токены скрыты, длинные строки обрезаны, файлы — по имени.
     */
    private function sanitize(array $input, int $depth = 0): array
    {
        $clean = [];

        foreach (array_slice($input, 0, 50, true) as $key => $value) {
            if (in_array($key, self::DROPPED_KEYS, true)) {
                continue;
            }

            $clean[$key] = match (true) {
                in_array($key, self::MASKED_KEYS, true) => filled($value) ? '***' : null,
                $value instanceof UploadedFile => 'file: '.$value->getClientOriginalName(),
                is_array($value) => $depth < 2 ? $this->sanitize($value, $depth + 1) : '[…]',
                is_string($value) => mb_strimwidth($value, 0, 200, '…'),
                default => $value,
            };
        }

        return $clean;
    }

    private function who(User $user): string
    {
        return ($user->hasRole(Roles::ADMIN) ? 'Админ' : 'Модератор')." #{$user->id} {$user->name}";
    }
}
