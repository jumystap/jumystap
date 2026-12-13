<?php

namespace App\Repositories;

use App\Models\Code;
use Carbon\CarbonInterface;

class CodeRepository
{
    /**
     * Последний невыгашенный код — именно его ждёт пользователь (новый запрос гасит прежний).
     */
    public function latestActive(string $receiver, string $type): ?Code
    {
        return Code::query()->where(['receiver' => $receiver, 'type' => $type])->latest('id')->first();
    }

    /**
     * Сколько кодов этого типа отправлено номеру сегодня, включая погашенные.
     */
    public function countSentToday(string $receiver, string $type): int
    {
        return Code::query()
            ->withTrashed()
            ->where(['receiver' => $receiver, 'type' => $type])
            ->whereDate('created_at', today())
            ->count();
    }

    public function wasIssuedToday(string $receiver, string $type, string $code): bool
    {
        return Code::query()
            ->withTrashed()
            ->where(['receiver' => $receiver, 'type' => $type, 'code' => $code])
            ->whereDate('created_at', today())
            ->exists();
    }

    /**
     * Попытка проверки — атомарно, чтобы параллельные запросы не обошли лимит.
     */
    public function takeAttempt(Code $code, int $maxAttempts): bool
    {
        $taken = Code::query()->whereKey($code->id)->where('attempts', '<', $maxAttempts)->increment('attempts') === 1;
        $code->refresh();

        return $taken;
    }

    public function markVerified(Code $code): void
    {
        $code->update(['verified_at' => now()]);
    }

    public function findVerified(string $receiver, string $type, string $code, CarbonInterface $since): ?Code
    {
        return Code::query()
            ->where(['receiver' => $receiver, 'type' => $type, 'code' => $code])
            ->where('verified_at', '>=', $since)
            ->latest('id')
            ->first();
    }

    public function delete(Code $code): void
    {
        $code->delete();
    }
}
